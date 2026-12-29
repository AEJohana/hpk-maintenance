<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Services\Access;
use App\Services\PmDocumentGeneratorService;
use App\Services\PmExcelTemplateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class PmExcelTemplateController extends Controller
{
    public function index(Request $request, PmDocumentGeneratorService $documentGenerator)
    {
        Access::require('pm.templates.manage');

        $filters = $request->validate([
            'pm_form_id' => ['nullable', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'period' => ['nullable', Rule::in(array_keys(config('pm.periods', [])))],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'all'])],
        ]);

        $status = $filters['status'] ?? 'active';

        $query = Access::scope(PmExcelTemplate::query())
            ->with(['pmForm:id,name', 'uploader:id,name']);

        if (! empty($filters['pm_form_id'])) {
            $query->where('pm_form_id', (int) $filters['pm_form_id']);
        }
        if (! empty($filters['period'])) {
            $query->where('period', $filters['period']);
        }
        if ($status === 'active') {
            $query->where('active', true);
        } elseif ($status === 'inactive') {
            $query->where('active', false);
        }

        $templates = $query->orderBy('pm_form_id')->orderBy('period')->orderByDesc('version')->paginate(25)->withQueryString();
        $forms = Access::scope(PmForm::query())->where('active', true)->orderBy('name')->get(['id', 'name', 'supported_periods']);
        $periods = config('pm.periods', []);
        $systemTags = PmExcelTemplateService::systemTagCatalog();
        $pdfEngineReady = $documentGenerator->isPdfEngineAvailable();
        $sofficeBinary = $documentGenerator->detectSofficeBinary();

        return view('pm.templates.index', compact(
            'templates',
            'forms',
            'periods',
            'filters',
            'status',
            'systemTags',
            'pdfEngineReady',
            'sofficeBinary'
        ));
    }

    public function store(Request $request, PmExcelTemplateService $templateService)
    {
        Access::require('pm.templates.manage');

        $maxKb = (int) config('pm.max_template_kb', 10240);
        $validPeriods = array_keys(config('pm.periods', []));

        $data = $request->validate([
            'pm_form_id' => ['required', 'integer', 'exists:'.(new PmForm)->getTable().',id'],
            'period' => ['required', Rule::in($validPeriods)],
            'brand_filter' => 'nullable|string|max:100',
            'name' => 'required|string|max:180',
            'document_code' => 'nullable|string|max:120',
            'template_file' => "required|file|mimes:xlsx|max:{$maxKb}",
        ]);

        $form = PmForm::findOrFail($data['pm_form_id']);
        Access::object($form);

        $brandFilter = trim((string) ($data['brand_filter'] ?? '')) ?: null;
        $file = $request->file('template_file');

        $nextVersion = (int) PmExcelTemplate::query()
            ->where('pm_form_id', $form->id)
            ->where('period', $data['period'])
            ->where(function ($q) use ($brandFilter) {
                if ($brandFilter === null) {
                    $q->whereNull('brand_filter')->orWhere('brand_filter', '');
                } else {
                    $q->where('brand_filter', $brandFilter);
                }
            })
            ->max('version') + 1;

        $relPath = "pm-templates/{$form->id}/{$data['period']}_v{$nextVersion}_".Str::random(6).'.xlsx';
        Storage::disk('local')->put($relPath, file_get_contents($file->getRealPath()));
        $absPath = Storage::disk('local')->path($relPath);

        try {
            $inspection = $templateService->inspect($absPath, $form);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($relPath);

            return back()->withErrors([
                'template_file' => 'Gagal membaca file Excel (.xlsx): '.$e->getMessage(),
            ])->withInput();
        }

        $branchId = $form->branch_id ?? auth()->user()->branch_id ?? Branch::firstOrFail()->id;

        $template = DB::transaction(function () use ($branchId, $form, $data, $brandFilter, $nextVersion, $relPath, $file, $inspection) {
            // Nonaktifkan versi sebelumnya pada kombinasi (form, periode, brand_filter) yang sama
            PmExcelTemplate::query()
                ->where('pm_form_id', $form->id)
                ->where('period', $data['period'])
                ->where('active', true)
                ->where(function ($q) use ($brandFilter) {
                    if ($brandFilter === null) {
                        $q->whereNull('brand_filter')->orWhere('brand_filter', '');
                    } else {
                        $q->where('brand_filter', $brandFilter);
                    }
                })
                ->update(['active' => false]);

            $tpl = PmExcelTemplate::create([
                'branch_id' => $branchId,
                'pm_form_id' => $form->id,
                'period' => $data['period'],
                'brand_filter' => $brandFilter,
                'name' => trim($data['name']),
                'document_code' => trim((string) ($data['document_code'] ?? '')) ?: null,
                'version' => $nextVersion,
                'file_path' => $relPath,
                'original_filename' => $file->getClientOriginalName(),
                'detected_tags' => $inspection['detected_tags'],
                'tag_validation' => [
                    'system_tags' => $inspection['system_tags'],
                    'matched_fields' => $inspection['matched_fields'],
                    'unmatched' => $inspection['unmatched'],
                ],
                'active' => true,
                'uploaded_by' => auth()->id(),
            ]);

            ActivityLog::record($tpl, 'pm_template_uploaded', [
                'form_name' => $form->name,
                'period' => $tpl->period,
                'version' => $tpl->version,
                'detected_count' => count($inspection['detected_tags']),
                'unmatched_count' => count($inspection['unmatched']),
            ]);

            return $tpl;
        });

        $matchedCount = count($inspection['matched_fields']) + count($inspection['system_tags']);
        $unmatchedCount = count($inspection['unmatched']);
        $msg = "Template \"{$template->name}\" (v{$template->version}) berhasil diunggah. {$matchedCount} tag cocok";
        if ($unmatchedCount > 0) {
            $msg .= ", {$unmatchedCount} tag tidak dikenali (periksa daftar peringatan di bawah).";
        } else {
            $msg .= ', semua tag valid!';
        }

        return redirect()->route('pm.templates.index', ['pm_form_id' => $form->id])->with('success', $msg);
    }

    public function download(PmExcelTemplate $pmExcelTemplate)
    {
        Access::require('pm.templates.manage');
        Access::object($pmExcelTemplate);

        if (! Storage::disk('local')->exists($pmExcelTemplate->file_path)) {
            abort(404, 'Berkas template Excel tidak ditemukan di server.');
        }

        return response()->download(
            Storage::disk('local')->path($pmExcelTemplate->file_path),
            $pmExcelTemplate->original_filename ?: "template_v{$pmExcelTemplate->version}.xlsx"
        );
    }

    public function toggleActive(PmExcelTemplate $pmExcelTemplate)
    {
        Access::require('pm.templates.manage');
        Access::object($pmExcelTemplate);

        DB::transaction(function () use ($pmExcelTemplate) {
            $willActivate = ! $pmExcelTemplate->active;
            if ($willActivate) {
                $brand = $pmExcelTemplate->brand_filter;
                PmExcelTemplate::query()
                    ->where('pm_form_id', $pmExcelTemplate->pm_form_id)
                    ->where('period', $pmExcelTemplate->period)
                    ->where('id', '!=', $pmExcelTemplate->id)
                    ->where(function ($q) use ($brand) {
                        if (empty($brand)) {
                            $q->whereNull('brand_filter')->orWhere('brand_filter', '');
                        } else {
                            $q->where('brand_filter', $brand);
                        }
                    })
                    ->update(['active' => false]);
            }

            $pmExcelTemplate->active = $willActivate;
            $pmExcelTemplate->save();
            ActivityLog::record($pmExcelTemplate, 'pm_template_status_toggled', [
                'active' => $pmExcelTemplate->active,
                'version' => $pmExcelTemplate->version,
            ]);
        });

        $label = $pmExcelTemplate->active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Template \"{$pmExcelTemplate->name}\" (v{$pmExcelTemplate->version}) berhasil {$label}.");
    }

    public function revalidate(PmExcelTemplate $pmExcelTemplate, PmExcelTemplateService $templateService)
    {
        Access::require('pm.templates.manage');
        Access::object($pmExcelTemplate);

        $absPath = Storage::disk('local')->path($pmExcelTemplate->file_path);
        try {
            $inspection = $templateService->inspect($absPath, $pmExcelTemplate->pmForm);
        } catch (RuntimeException $e) {
            return back()->withErrors(['template' => $e->getMessage()]);
        }

        $pmExcelTemplate->forceFill([
            'detected_tags' => $inspection['detected_tags'],
            'tag_validation' => [
                'system_tags' => $inspection['system_tags'],
                'matched_fields' => $inspection['matched_fields'],
                'unmatched' => $inspection['unmatched'],
            ],
        ])->save();

        return back()->with('success', 'Validasi tag template berhasil diperbarui.');
    }
}
