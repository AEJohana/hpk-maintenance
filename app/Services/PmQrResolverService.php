<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\PmForm;
use Illuminate\Support\Collection;

class PmQrResolverService
{
    /**
     * Resolusi mesin dari string QR:
     * 1. Pencocokan persis terhadap `qr_value`
     * 2. Pemecahan multi-slash `[Nama Mesin] / [No. Mesin] / [Nama Form]`
     *    (mendukung nama mesin yang mengandung `/` serta perbedaan tanda kutip/spasi)
     * 3. Fallback segmen ke-2 terhadap `mstrs_machines.code`
     */
    public function resolveMachine(string $qrContent): ?Machine
    {
        $raw = trim($qrContent);
        if ($raw === '') {
            return null;
        }

        $exact = Access::scope(Machine::query())->where('qr_value', $raw)->first();
        if ($exact) {
            return $exact;
        }

        $parts = array_values(array_map('trim', explode('/', $raw)));
        if (count($parts) < 2) {
            return null;
        }

        // Cari kandidat mesin yang `code`-nya cocok dengan salah satu segmen QR (k >= 1)
        $candidateCodes = array_values(array_unique(array_filter(array_slice($parts, 1), static fn ($s) => $s !== '' && $s !== '...')));
        if ($candidateCodes === []) {
            return null;
        }

        $candidates = Access::scope(Machine::query())
            ->where(function ($q) use ($candidateCodes) {
                foreach ($candidateCodes as $c) {
                    $q->orWhereRaw('LOWER(code) = ?', [mb_strtolower($c, 'UTF-8')]);
                }
            })
            ->get();

        // Prioritas 1: Nama Mesin + No. Mesin cocok bersamaan
        foreach ($candidates as $machine) {
            $sheetNameNorm = $this->normalizeComparable($machine->name);
            $sheetCodeLower = mb_strtolower(trim((string) $machine->code), 'UTF-8');

            for ($k = 1; $k < count($parts); $k++) {
                $candNameNorm = $this->normalizeComparable(implode(' / ', array_slice($parts, 0, $k)));
                $candCodeLower = mb_strtolower($parts[$k], 'UTF-8');
                if ($candCodeLower === $sheetCodeLower && $candNameNorm === $sheetNameNorm) {
                    return $machine;
                }
            }
        }

        // Prioritas 2: Fallback langsung kecocokan `code` pada segmen ke-2 (standar GEMINI.md)
        $seg2Lower = mb_strtolower($parts[1], 'UTF-8');
        $bySeg2 = $candidates->first(fn (Machine $m) => mb_strtolower(trim((string) $m->code), 'UTF-8') === $seg2Lower);

        return $bySeg2 ?: $candidates->first();
    }

    /**
     * Ekstrak segmen ke-3 (`Nama Form`) dari QR berdasarkan posisi `code` mesin.
     */
    public function extractFormHint(string $qrContent, ?Machine $machine = null): ?string
    {
        $parts = array_values(array_map('trim', explode('/', trim($qrContent))));
        if (count($parts) < 3) {
            return null;
        }

        $formSliceStart = 2;
        if ($machine) {
            $codeLower = mb_strtolower(trim((string) $machine->code), 'UTF-8');
            for ($k = 1; $k < count($parts); $k++) {
                if (mb_strtolower($parts[$k], 'UTF-8') === $codeLower) {
                    $formSliceStart = $k + 1;
                    break;
                }
            }
        }

        if ($formSliceStart >= count($parts)) {
            return null;
        }

        $hint = trim(implode(' / ', array_slice($parts, $formSliceStart)));
        if ($hint === '' || $hint === '...') {
            return null;
        }

        return $hint;
    }

    /**
     * Cari daftar Form PM aktif yang tepat untuk mesin hasil scan.
     *
     * Prioritas 1 (Paling Akurat — Anti Salah Form seperti Bandsaw 98 vs Bandsaw):
     *   Relasi eksplisit di tabel pivot `mstrs_pm_form_machines`.
     * Prioritas 2 (Fallback transisi bila pivot belum diisi):
     *   Pencocokan ternormalisasi (kebal tanda kutip inci `"`, spasi ganda, dan huruf besar/kecil)
     *   antara `formHint` dari QR terhadap `mstrs_pm_forms.name`.
     *
     * @return Collection<int, PmForm>
     */
    public function resolveFormsForMachine(Machine $machine, ?string $formHint = null): Collection
    {
        $linked = $machine->pmForms()
            ->where('mstrs_pm_forms.active', true)
            ->wherePivot('active', true)
            ->orderBy('mstrs_pm_forms.name')
            ->get();

        if ($linked->isNotEmpty()) {
            if ($formHint !== null && $formHint !== '') {
                $hintNorm = $this->normalizeComparable($formHint);
                $linked = $linked->sortByDesc(fn (PmForm $f) => $this->normalizeComparable($f->name) === $hintNorm ? 1 : 0)->values();
            }

            return $linked;
        }

        // Fallback transisi: cocokkan formHint secara ketat namun kebal tanda kutip & spasi
        if ($formHint !== null && $formHint !== '') {
            $hintNorm = $this->normalizeComparable($formHint);
            $allActive = PmForm::query()
                ->where('branch_id', $machine->branch_id)
                ->where('active', true)
                ->orderBy('name')
                ->get();

            $matched = $allActive->filter(function (PmForm $form) use ($hintNorm): bool {
                $formNorm = $this->normalizeComparable($form->name);
                if ($formNorm === $hintNorm) {
                    return true;
                }
                // Cocokkan juga versi tanpa prefix "Maintenance - " / "PRD Maintenance - "
                $strippedForm = $this->stripFormPrefix($formNorm);
                $strippedHint = $this->stripFormPrefix($hintNorm);

                return $strippedForm !== '' && $strippedForm === $strippedHint;
            })->values();

            if ($matched->isNotEmpty()) {
                return $matched;
            }
        }

        return collect();
    }

    public function normalizeComparable(?string $value): string
    {
        $clean = mb_strtolower(trim((string) $value), 'UTF-8');
        $clean = str_replace(['"', '“', '”', "'", '’', '`'], '', $clean);
        $clean = (string) preg_replace('/\s*\/\s*/', '/', $clean);
        $clean = (string) preg_replace('/\s*-\s*/', ' - ', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', $clean);

        return trim($clean);
    }

    private function stripFormPrefix(string $normalized): string
    {
        return trim((string) preg_replace('/^(prd\s+)?maintenance\s*-\s*/i', '', $normalized));
    }
}
