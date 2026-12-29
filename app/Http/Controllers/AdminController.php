<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Component;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\UserModule;
use App\Services\Access;
use App\Services\MachineStandbyService;
use App\Services\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    private const MODELS = [
        'locations' => Location::class,
        'machines' => Machine::class,
        'components' => Component::class,
        'checklists' => Checklist::class,
        'schedules' => MaintenanceSchedule::class,
        'users' => User::class,
    ];

    public function index(Request $request)
    {
        $default = collect(array_keys(self::MODELS))->first(fn ($m) => auth()->user()->can($m.'.view'));
        abort_unless($default, 403);
        $tab = $request->query('tab', $default);
        abort_unless(isset(self::MODELS[$tab]), 404);
        Access::require($tab.'.view');

        $action = $request->query('action');
        $isCreate = $action === 'create';
        $isEdit = $request->filled('edit');
        $mode = ($isCreate || $isEdit) ? 'form' : 'list';

        $record = null;
        if ($isCreate) {
            Access::require($tab.'.create');
        } elseif ($isEdit) {
            $record = self::MODELS[$tab]::findOrFail($request->edit);
            Access::object($record);
            Access::require($tab.'.update');
        }

        $records = null;
        $status = $request->query('status', 'active');
        $q = trim((string) $request->query('q', ''));

        if ($mode === 'list') {
            $query = Access::scope(self::MODELS[$tab]::query());
            $table = (new (self::MODELS[$tab]))->getTable();

            // Filter active/inactive (all master tables have an active column)
            if ($status === 'active') {
                $query->where($table.'.active', true);
            } elseif ($status === 'inactive') {
                $query->where($table.'.active', false);
            }

            // Keyword search
            if ($q !== '') {
                match ($tab) {
                    'machines' => $query->where(fn ($sq) => $sq->where('code', 'like', "%{$q}%")
                        ->orWhere('name', 'like', "%{$q}%")
                        ->orWhere('brand', 'like', "%{$q}%")
                        ->orWhere('qr_value', 'like', "%{$q}%")),
                    'locations' => $query->where(fn ($sq) => $sq->where('name', 'like', "%{$q}%")
                        ->orWhere('area', 'like', "%{$q}%")),
                    'checklists' => $query->where('name', 'like', "%{$q}%"),
                    'components' => $query->where(fn ($sq) => $sq->where('name', 'like', "%{$q}%")
                        ->orWhere('code', 'like', "%{$q}%")),
                    'users' => $query->where(fn ($sq) => $sq->where('name', 'like', "%{$q}%")
                        ->orWhere('username', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('position', 'like', "%{$q}%")),
                    'schedules' => $query->whereHas('machine', fn ($mq) => $mq->where('code', 'like', "%{$q}%")
                        ->orWhere('name', 'like', "%{$q}%")),
                    default => null,
                };
            }

            match ($tab) {
                'machines' => $query->with(['location:id,name,area']),
                'schedules' => $query->with(['machine:id,code,name', 'checklist:id,name']),
                'users' => $query->with(['locations:id,name,area', 'modules']),
                'components' => $query->with(['machine:id,code,name']),
                'checklists' => $query->withCount(['dailySchedules as machines_count' => fn ($sq) => $sq->where('active', true)]),
                default => null,
            };

            $records = $query->latest($table.'.id')->paginate(20)->withQueryString();
        }

        $viewName = match ($mode) {
            'form' => $record ? "admin.{$tab}.edit" : "admin.{$tab}.create",
            default => "admin.{$tab}.index",
        };

        $tabs = [
            'locations' => 'Lokasi',
            'machines' => 'Mesin',
            'checklists' => 'Checklist',
            'schedules' => 'Jadwal',
            'users' => 'Akun',
        ];

        $needsLocs = $mode === 'form' && in_array($tab, ['machines', 'users'], true);
        $needsMachines = $mode === 'form' && in_array($tab, ['schedules', 'components'], true);
        $needsChecklists = $mode === 'form' && in_array($tab, ['machines', 'schedules'], true);

        $viewData = [
            'tab' => $tab,
            'tabs' => $tabs,
            'mode' => $mode,
            'record' => $record,
            'records' => $records,
            'status' => $status,
            'q' => $q,
            'departments' => collect(),
            'locations' => $needsLocs ? Access::scope(Location::query())->select(['id', 'name', 'area', 'branch_id'])->where('active', true)->orderBy('area')->orderBy('name')->get() : collect(),
            'machines' => $needsMachines ? Access::scope(Machine::query())->select(['id', 'code', 'name', 'branch_id'])->where('active', true)->orderBy('code')->get() : collect(),
            'checklists' => $needsChecklists ? Access::scope(Checklist::query())->select(['id', 'name', 'branch_id'])->where('active', true)->orderBy('name')->get() : collect(),
            'moduleCatalog' => Modules::all(),
        ];

        if (view()->exists($viewName)) {
            return view($viewName, $viewData);
        }

        return view('admin', $viewData);
    }

    public function save(Request $request, string $type)
    {
        abort_unless(isset(self::MODELS[$type]), 404);
        $request->validate(['id' => 'nullable|integer']);
        Access::require($type.($request->filled('id') ? '.update' : '.create'));
        $record = $request->filled('id') ? self::MODELS[$type]::findOrFail($request->id) : new (self::MODELS[$type]);
        if ($record->exists) {
            Access::object($record);
        }
        if ($type === 'users') {
            return $this->saveUser($request, $record);
        }
        $branch = $record->exists ? Access::branch($record) : (auth()->user()->branch_id ?? Branch::firstOrFail()->id);
        if ($type === 'checklists') {
            $data = ChecksheetController::validatePayload($request);
            $data['branch_id'] = $branch;
            DB::transaction(function () use ($record, $data) {
                $oldName = $record->exists ? $record->name : null;
                $before = $record->getAttributes();
                $record->fill($data)->save();
                if ($oldName !== null && $oldName !== $record->name) {
                    $machineIds = MaintenanceSchedule::where('checklist_id', $record->id)->pluck('machine_id');
                    if ($machineIds->isNotEmpty()) {
                        Machine::whereIn('id', $machineIds)->update(['form_name' => $record->name]);
                    }
                }
                ActivityLog::record($record, 'master_saved', ['before' => $before, 'after' => $record->getAttributes()]);
            });

            return redirect()->route('admin', ['tab' => 'checklists'])->with('success', 'Data berhasil disimpan.');
        }
        // Infer the retained internal data boundary from the selected master reference.
        if (! $record->exists && auth()->user()->is_admin) {
            if ($request->filled('machine_id')) {
                $branch = Machine::findOrFail($request->machine_id)->branch_id;
            } elseif ($request->filled('location_id')) {
                $branch = Location::findOrFail($request->location_id)->branch_id;
            }
        }
        $id = $record->id;
        $rules = match ($type) {
            'locations' => [
                'name' => 'required|string|max:100',
                'area' => 'required|string|max:100',
                'active' => 'sometimes|boolean',
            ],
            'machines' => [
                'code' => ['required', 'string', 'max:100', Rule::unique(Machine::class)->ignore($id)],
                'name' => 'required|string|max:150',
                'qr_value' => ['nullable', 'string', 'max:255', Rule::unique(Machine::class)->ignore($id)],
                'location_id' => ['required', 'exists:'.(new Location)->getTable().',id'],
                'active' => 'required|boolean',
                'brand' => 'nullable|string|max:100',
                'machine_type' => 'nullable|string|max:50',
                'model' => 'nullable|string|max:100',
                'serial_number' => 'nullable|string|max:100',
                'asset_number' => 'nullable|string|max:100',
                'asset_description' => 'nullable|string',
                'origin_country' => 'nullable|string|max:100',
                'manufacture_year' => 'nullable|integer',
                'received_date' => 'nullable|date',
                'operational_date' => 'nullable|date',
                'condition' => 'nullable|string|max:50',
                'power_kw' => 'nullable|numeric',
                'power_hp' => 'nullable|numeric',
                'capacity' => 'nullable|string|max:100',
                'machine_status' => 'nullable|string|max:50',
                'condition_percentage' => 'nullable|integer|between:0,100',
                'quantity' => 'nullable|integer|min:1',
                'po_number' => 'nullable|string|max:100',
                'image_url' => 'nullable|string',
                'form_name' => 'nullable|string|max:150',
            ],
            'components' => [
                'machine_id' => ['required', 'exists:'.(new Machine)->getTable().',id'],
                'name' => 'required|string|max:150',
                'code' => 'nullable|string|max:100',
                'specification' => 'nullable|string',
                'quantity' => 'required|integer|min:1',
                'condition' => 'required|string|max:50',
                'notes' => 'nullable|string',
                'active' => 'sometimes|boolean',
            ],
            'checklists' => [
                'name' => 'required|string|max:150',
                'items' => 'required|array|min:1|max:100',
                'items.*.label' => 'required|string|max:200',
                'items.*.type' => 'required|in:condition,number',
                'items.*.unit' => 'nullable|string|max:30',
                'active' => 'sometimes|boolean',
            ],
            'schedules' => [
                'machine_id' => ['required', 'exists:'.(new Machine)->getTable().',id', Rule::unique(MaintenanceSchedule::class)->where(fn ($q) => $q->where('period', $request->period))->ignore($id)],
                'checklist_id' => ['required', 'exists:'.(new Checklist)->getTable().',id'],
                'period' => 'required|in:daily,monthly,quarterly,semiannual',
                'starts_on' => 'required|date_format:Y-m-d',
                'weekdays' => 'required|array|min:1',
                'weekdays.*' => 'required|integer|between:1,7|distinct',
                'active' => 'required|boolean',
            ],
        };
        $data = $request->validate($rules);
        foreach (['location_id' => Location::class, 'machine_id' => Machine::class, 'checklist_id' => Checklist::class] as $field => $model) {
            if (! empty($data[$field])) {
                abort_unless(Access::branch($model::findOrFail($data[$field])) === $branch, 422, 'Referensi data tidak sesuai.');
            }
        }
        if (! in_array($type, ['schedules', 'components'], true)) {
            $data['branch_id'] = $branch;
        }
        if ($type === 'machines' && empty($data['qr_value'])) {
            $data['qr_value'] = Machine::formatQrValue($data['name'], $data['code'], $data['form_name'] ?? null);
        }
        DB::transaction(function () use ($record, $data) {
            $before = $record->getAttributes();
            $record->fill($data)->save();
            ActivityLog::record($record, 'master_saved', ['before' => $before, 'after' => $record->getAttributes()]);

            if ($record instanceof Machine) {
                app(MachineStandbyService::class)->syncFromMachineStatus($record, auth()->user());
            }

            if ($record instanceof Machine && ! empty($record->form_name)) {
                $checklist = Checklist::where('name', $record->form_name)->first();
                if ($checklist) {
                    MaintenanceSchedule::updateOrCreate(
                        ['machine_id' => $record->id, 'period' => 'daily'],
                        [
                            'checklist_id' => $checklist->id,
                            'starts_on' => today(),
                            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
                            'active' => $record->active,
                        ]
                    );
                }
            }
        });

        return redirect()->route('admin', ['tab' => $type])->with('success', 'Data berhasil disimpan.');
    }

    public function toggleActive(Request $request, string $type, int $id)
    {
        abort_unless(isset(self::MODELS[$type]), 404);
        Access::require($type.'.update');
        $record = self::MODELS[$type]::findOrFail($id);
        Access::object($record);

        if ($type === 'users') {
            abort_unless(auth()->user()->is_admin, 403);
            if ($record->is_admin && $record->active) {
                $admins = User::where('is_admin', true)->where('active', true)->count();
                abort_if($admins <= 1, 422, 'Admin aktif terakhir harus dipertahankan.');
            }
        }

        DB::transaction(function () use ($record) {
            $record->active = ! $record->active;
            $record->save();

            if ($record instanceof Machine) {
                $record->schedules()->update(['active' => $record->active]);
            }

            ActivityLog::record($record, 'master_status_toggled', [
                'active' => $record->active,
                'status' => $record->active ? 'Diaktifkan' : 'Dinonaktifkan',
            ]);
        });

        $statusLabel = $record->active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('admin', ['tab' => $type, 'status' => $request->query('status', 'all')])
            ->with('success', "Status data berhasil {$statusLabel}.");
    }

    private function saveUser(Request $request, User $record)
    {
        abort_unless(auth()->user()->is_admin, 403);
        $request->merge([
            'username' => mb_strtolower(trim((string) $request->input('username', ''))),
            'email' => filled($request->input('email')) ? mb_strtolower(trim((string) $request->input('email'))) : null,
        ]);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9._-]+$/', Rule::unique(User::class)->ignore($record->id)],
            'email' => ['nullable', 'email', 'max:150', Rule::unique(User::class)->ignore($record->id)],
            'position' => 'nullable|string|max:100',
            'password' => [$record->exists ? 'nullable' : 'required', 'string', 'min:10', 'max:100'],
            'is_admin' => 'required|boolean',
            'active' => 'required|boolean',
            'location_id' => ['nullable', 'exists:'.(new Location)->getTable().',id'],
            'location_ids' => 'sometimes|array',
            'location_ids.*' => ['required', 'integer', 'distinct', 'exists:'.(new Location)->getTable().',id'],
            'modules' => 'sometimes|array',
            'modules.*' => ['required', 'string', 'distinct', Rule::in(array_keys(Modules::all()))],
        ], [
            'username.regex' => 'Username hanya boleh berisi huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).',
        ]);

        $modules = $data['modules'] ?? [];
        unset($data['modules']);

        $locationIds = array_values(array_unique(array_filter(
            array_map('intval', $data['location_ids'] ?? (! empty($data['location_id']) ? [$data['location_id']] : [])),
            fn ($id) => $id > 0
        )));
        unset($data['location_ids']);

        if (in_array('daily', $modules, true) && ! $data['is_admin'] && $locationIds === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'location_ids' => 'Akun dengan modul Pemeriksaan Harian wajib memiliki minimal 1 area/lokasi penugasan.',
            ]);
        }

        $selectedLocations = $locationIds !== []
            ? Location::whereIn('id', $locationIds)->get(['id', 'branch_id'])
            : collect();

        $distinctBranches = $selectedLocations->pluck('branch_id')->filter()->unique()->values();
        if ($distinctBranches->count() > 1) {
            abort(422, 'Seluruh lokasi penugasan akun harus berada dalam satu cabang yang sama.');
        }

        $branch = $distinctBranches->first() ?? ($record->branch_id ?? Branch::firstOrFail()->id);
        if ($record->exists && ! $record->is_admin && $record->branch_id && $distinctBranches->isNotEmpty()) {
            abort_unless((int) $branch === (int) $record->branch_id, 422, 'Lokasi penugasan akun tidak sesuai dengan cabang data yang sudah ada.');
        }

        $data['branch_id'] = $data['is_admin'] ? null : $branch;
        $data['department_id'] = null;
        $data['location_id'] = $locationIds[0] ?? null;

        if (! empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        DB::transaction(function () use ($record, $data, $modules, $locationIds) {
            $admins = User::where('is_admin', true)->where('active', true)->orderBy('id')->lockForUpdate()->get();
            $current = $record->exists ? User::whereKey($record->id)->lockForUpdate()->firstOrFail() : null;
            abort_if($current?->is_admin && $current->active && (! $data['is_admin'] || ! $data['active']) && $admins->count() <= 1, 422, 'Admin aktif terakhir harus dipertahankan.');
            $before = $record->getAttributes();
            unset($before['password'], $before['remember_token']);
            $before['modules'] = $record->exists ? $record->modules()->pluck('module')->all() : [];
            $before['location_ids'] = $record->exists ? $record->assignedLocationIds() : [];
            $record->fill($data)->save();
            $record->syncLocations($locationIds);
            UserModule::where('user_id', $record->id)->delete();
            foreach ($data['is_admin'] ? [] : $modules as $module) {
                UserModule::create(['user_id' => $record->id, 'module' => $module]);
            }
            $after = $record->getAttributes();
            unset($after['password'], $after['remember_token']);
            $after['modules'] = $data['is_admin'] ? [] : $modules;
            $after['location_ids'] = $locationIds;
            ActivityLog::record($record, 'account_access_saved', ['before' => $before, 'after' => $after]);
        });

        return redirect()->route('admin', ['tab' => 'users'])->with('success', 'Akun dan akses modul berhasil disimpan.');
    }
}
