<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\PmForm;
use App\Services\Access;
use App\Services\PmDataRoutingImportService;
use App\Services\PmFormSchema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class PmFormController extends Controller
{
    public function index(Request $request)
    {
        Access::require('pm.forms.manage');

        $status = $request->query('status', 'active');
        $q = trim((string) $request->query('q', ''));

        $query = Access::scope(PmForm::query())->withCount([
            'machines as machines_count' => fn ($sq) => $sq->where('mstrs_machines.active', true)->where('mstrs_pm_form_machines.active', true),
            'activeExcelTemplates as active_templates_count',
            'reports as reports_count',
        ]);

        if ($status === 'active') {
            $query->where('active', true);
        } elseif ($status === 'inactive') {
            $query->where('active', false);
        }

        if ($q !== '') {
            $query->where(function ($sq) use ($q) {
                $sq->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('source_sheet_name', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            });
        }

        $forms = $query->orderBy('name')->paginate(20)->withQueryString();
        $periods = config('pm.periods', []);

        return view('pm.forms.index', compact('forms', 'status', 'q', 'periods'));
    }

    public function create()
    {
        Access::require('pm.forms.manage');

        $record = null;
        $periods = config('pm.periods', []);
        $fieldTypes = PmFormSchema::FIELD_TYPES;
        $photoRules = PmFormSchema::PHOTO_RULES;

        return view('pm.forms.form', compact('record', 'periods', 'fieldTypes', 'photoRules'));
    }

    public function store(Request $request)
    {
        Access::require('pm.forms.manage');

        $branchId = auth()->user()->branch_id ?? Branch::firstOrFail()->id;
        $data = $this->validatePayload($request, $branchId);
        $data['branch_id'] = $branchId;

        $form = DB::transaction(function () use ($data) {
            $record = PmForm::create($data);
            ActivityLog::record($record, 'pm_form_created', [
                'name' => $record->name,
                'item_count' => count($record->schema ?? []),
            ]);

            return $record;
        });

        return redirect()->route('pm.forms.index')
            ->with('success', "Form PM \"{$form->name}\" berhasil dibuat.");
    }

    public function edit(PmForm $pmForm)
    {
        Access::require('pm.forms.manage');
        Access::object($pmForm);

        $record = $pmForm;
        $periods = config('pm.periods', []);
        $fieldTypes = PmFormSchema::FIELD_TYPES;
        $photoRules = PmFormSchema::PHOTO_RULES;

        return view('pm.forms.form', compact('record', 'periods', 'fieldTypes', 'photoRules'));
    }

    public function update(Request $request, PmForm $pmForm)
    {
        Access::require('pm.forms.manage');
        Access::object($pmForm);

        $data = $this->validatePayload($request, (int) $pmForm->branch_id, $pmForm->id);

        DB::transaction(function () use ($pmForm, $data) {
            $before = ['name' => $pmForm->name, 'item_count' => count($pmForm->schema ?? [])];
            $pmForm->fill($data)->save();
            ActivityLog::record($pmForm, 'pm_form_updated', [
                'before' => $before,
                'after' => ['name' => $pmForm->name, 'item_count' => count($pmForm->schema ?? [])],
            ]);
        });

        return redirect()->route('pm.forms.index')
            ->with('success', "Form PM \"{$pmForm->name}\" berhasil diperbarui.");
    }

    public function toggleActive(Request $request, PmForm $pmForm)
    {
        Access::require('pm.forms.manage');
        Access::object($pmForm);

        DB::transaction(function () use ($pmForm) {
            $pmForm->active = ! $pmForm->active;
            $pmForm->save();
            ActivityLog::record($pmForm, 'pm_form_status_toggled', ['active' => $pmForm->active]);
        });

        $label = $pmForm->active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('pm.forms.index', ['status' => $request->query('status', 'all')])
            ->with('success', "Form PM \"{$pmForm->name}\" berhasil {$label}.");
    }

    public function assignForm(Request $request, PmForm $pmForm)
    {
        Access::require('pm.forms.manage');
        Access::object($pmForm);

        $machineName = trim((string) $request->query('machine_name', ''));
        $locationId = $request->query('location_id');
        $q = trim((string) $request->query('q', ''));

        $machinesQuery = Access::scope(Machine::query())
            ->select(['id', 'code', 'name', 'brand', 'model', 'form_name', 'location_id'])
            ->with([
                'location:id,name,area',
                'pmForms:id,name',
            ])
            ->where('active', true);

        if ($machineName !== '') {
            $machinesQuery->where('name', $machineName);
        }
        if ($locationId) {
            $machinesQuery->where('location_id', $locationId);
        }
        if ($q !== '') {
            $machinesQuery->where(function ($sq) use ($q) {
                $sq->where('code', 'like', "%{$q}%")
                    ->orWhere('name', 'like', "%{$q}%")
                    ->orWhere('brand', 'like', "%{$q}%")
                    ->orWhere('form_name', 'like', "%{$q}%");
            });
        }

        $machines = $machinesQuery->orderBy('name')->orderBy('code')->paginate(50)->withQueryString();
        $assignedIds = $pmForm->machines()->wherePivot('active', true)->pluck('mstrs_machines.id')->all();
        $assignedSet = array_fill_keys($assignedIds, true);

        $machineNames = Access::scope(Machine::query())->where('active', true)->select('name')->distinct()->orderBy('name')->pluck('name');
        $locations = Access::scope(Location::query())->where('active', true)->orderBy('area')->orderBy('name')->get(['id', 'name', 'area']);

        return view('pm.forms.assign', compact(
            'pmForm',
            'machines',
            'assignedIds',
            'assignedSet',
            'machineNames',
            'locations',
            'machineName',
            'locationId',
            'q'
        ));
    }

    public function assign(Request $request, PmForm $pmForm)
    {
        Access::require('pm.forms.manage');
        Access::object($pmForm);

        $data = $request->validate([
            'action' => 'nullable|in:attach,detach',
            'machine_ids' => 'required|array|min:1',
            'machine_ids.*' => ['required', 'integer', 'exists:'.(new Machine)->getTable().',id'],
        ]);

        $branchId = Access::branch($pmForm);
        $machines = Machine::whereIn('id', $data['machine_ids'])->get();
        foreach ($machines as $machine) {
            abort_unless(Access::branch($machine) === $branchId, 422, 'Mesin berada di luar lingkup cabang form.');
        }

        $mode = $data['action'] ?? 'attach';
        DB::transaction(function () use ($pmForm, $machines, $mode) {
            if ($mode === 'detach') {
                $pmForm->machines()->detach($machines->pluck('id')->all());
            } else {
                $sync = [];
                foreach ($machines as $m) {
                    $sync[$m->id] = ['active' => true];
                }
                $pmForm->machines()->syncWithoutDetaching($sync);
            }

            ActivityLog::record($pmForm, $mode === 'detach' ? 'pm_form_machines_detached' : 'pm_form_machines_assigned', [
                'machine_count' => $machines->count(),
                'machine_codes' => $machines->pluck('code')->take(25)->all(),
            ]);
        });

        $verb = $mode === 'detach' ? 'dilepas dari' : 'dihubungkan ke';

        return back()->with('success', $machines->count()." mesin berhasil {$verb} Form PM \"{$pmForm->name}\".");
    }

    public function importForm(Request $request)
    {
        Access::require('pm.import');

        $preview = $request->session()->get('pm_import_preview');
        $periods = config('pm.periods', []);

        return view('pm.forms.import', compact('preview', 'periods'));
    }

    public function importPreview(Request $request, PmDataRoutingImportService $importService)
    {
        Access::require('pm.import');

        $maxKb = (int) config('pm.max_template_kb', 10240);
        $request->validate([
            'routing_file' => "required|file|mimes:xlsx,xls|max:{$maxKb}",
        ]);

        $file = $request->file('routing_file');
        $branchId = auth()->user()->branch_id ?? Branch::firstOrFail()->id;
        $tmpRel = 'pm-temp/import_'.Str::random(10).'.'.$file->getClientOriginalExtension();
        Storage::disk('local')->put($tmpRel, file_get_contents($file->getRealPath()));
        $tmpAbs = Storage::disk('local')->path($tmpRel);

        try {
            $preview = $importService->preview($tmpAbs, (int) $branchId);
        } catch (RuntimeException $e) {
            return redirect()->route('pm.forms.import.form')->withErrors(['routing_file' => $e->getMessage()]);
        } finally {
            @unlink($tmpAbs);
        }

        if ($preview['total_forms'] === 0) {
            return redirect()->route('pm.forms.import.form')->withErrors([
                'routing_file' => 'Tidak ada form pemeriksaan yang terdeteksi dari file Data Routing tersebut.',
            ]);
        }

        $request->session()->put('pm_import_preview', $preview);

        return redirect()->route('pm.forms.import.form')
            ->with('success', "Preview berhasil dibaca: {$preview['total_forms']} form & {$preview['total_items']} item pemeriksaan ditemukan. Tinjau lalu klik Simpan Import.");
    }

    public function importCommit(Request $request, PmDataRoutingImportService $importService)
    {
        Access::require('pm.import');

        $preview = $request->session()->get('pm_import_preview');
        if (! is_array($preview) || empty($preview['forms'])) {
            return redirect()->route('pm.forms.import.form')->withErrors([
                'routing_file' => 'Data preview import sudah kedaluwarsa. Silakan unggah ulang file Excel Data Routing.',
            ]);
        }

        $data = $request->validate([
            'selected_indices' => 'required|array|min:1',
            'selected_indices.*' => 'integer|min:0',
            'auto_link_machines' => 'nullable|boolean',
        ], [
            'selected_indices.required' => 'Pilih minimal 1 form untuk diimpor.',
        ]);

        $selectedForms = [];
        foreach ($data['selected_indices'] as $idx) {
            if (isset($preview['forms'][$idx])) {
                $selectedForms[] = $preview['forms'][$idx];
            }
        }

        if ($selectedForms === []) {
            return redirect()->route('pm.forms.import.form')->withErrors(['selected_indices' => 'Pilihan form tidak valid.']);
        }

        $branchId = auth()->user()->branch_id ?? Branch::firstOrFail()->id;
        $result = $importService->commit(
            $selectedForms,
            (int) $branchId,
            $request->boolean('auto_link_machines', true)
        );

        $request->session()->forget('pm_import_preview');

        return redirect()->route('pm.forms.index')->with(
            'success',
            "Import Data Routing selesai: {$result['created']} form baru dibuat, {$result['updated']} form diperbarui, {$result['linked_machines']} relasi mesin terhubung."
        );
    }

    private function validatePayload(Request $request, int $branchId, ?int $ignoreId = null): array
    {
        $validPeriods = array_keys(config('pm.periods', []));

        $data = $request->validate([
            'code' => 'nullable|string|max:60',
            'name' => [
                'required',
                'string',
                'max:180',
                Rule::unique((new PmForm)->getTable(), 'name')
                    ->where('branch_id', $branchId)
                    ->ignore($ignoreId),
            ],
            'description' => 'nullable|string|max:1000',
            'supported_periods' => 'required|array|min:1',
            'supported_periods.*' => ['required', Rule::in($validPeriods)],
            'items' => 'required|array|min:1',
            'items.*.label' => 'required|string|max:255',
            'items.*.section' => 'nullable|string|max:120',
            'items.*.excel_tag' => 'nullable|string|max:255',
            'items.*.type' => ['required', Rule::in(array_keys(PmFormSchema::FIELD_TYPES))],
            'items.*.options' => 'nullable',
            'items.*.unit' => 'nullable|string|max:40',
            'items.*.required' => 'nullable',
            'items.*.allow_na' => 'nullable',
            'items.*.photo_rule' => ['nullable', Rule::in(array_keys(PmFormSchema::PHOTO_RULES))],
            'items.*.period_scopes' => 'nullable|array',
            'items.*.period_scopes.*' => Rule::in($validPeriods),
            'active' => 'nullable|boolean',
        ]);

        $schema = PmFormSchema::normalize($data['items']);
        if ($schema === []) {
            abort(422, 'Minimal harus terdapat 1 item pertanyaan pemeriksaan yang valid.');
        }

        return [
            'code' => trim((string) ($data['code'] ?? '')) ?: null,
            'name' => trim($data['name']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'supported_periods' => array_values(array_unique($data['supported_periods'])),
            'schema' => $schema,
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];
    }
}
