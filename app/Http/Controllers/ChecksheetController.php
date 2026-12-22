<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Services\Access;
use App\Services\ChecklistSchema;
use App\Services\MonthlyReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChecksheetController extends Controller
{
    public function index(Request $request)
    {
        Access::require('checklists.view');

        $status = $request->query('status', 'active');
        $q = trim((string) $request->query('q', ''));

        $query = Access::scope(Checklist::query())->withCount([
            'dailySchedules as machines_count' => fn ($sq) => $sq->where('active', true),
        ]);

        if ($status === 'active') {
            $query->where('active', true);
        } elseif ($status === 'inactive') {
            $query->where('active', false);
        }

        if ($q !== '') {
            $query->where(fn ($sq) => $sq->where('name', 'like', "%{$q}%")
                ->orWhere('document_code', 'like', "%{$q}%")
                ->orWhere('description', 'like', "%{$q}%"));
        }

        $records = $query->latest('id')->paginate(20)->withQueryString();

        return view('checksheets.index', compact('records', 'status', 'q'));
    }

    public function create()
    {
        Access::require('checklists.create');

        return view('checksheets.create', ['record' => null]);
    }

    public function store(Request $request)
    {
        Access::require('checklists.create');
        $data = self::validatePayload($request);
        $data['branch_id'] = auth()->user()->branch_id ?? Branch::firstOrFail()->id;

        $checklist = DB::transaction(function () use ($data) {
            $record = Checklist::create($data);
            ActivityLog::record($record, 'master_saved', ['before' => [], 'after' => $record->getAttributes()]);

            return $record;
        });

        return redirect()->route('checksheets.index')->with('success', "Template checksheet \"{$checklist->name}\" berhasil dibuat.");
    }

    public function edit(Checklist $checklist)
    {
        Access::require('checklists.update');
        Access::object($checklist);

        return view('checksheets.edit', ['record' => $checklist]);
    }

    public function update(Request $request, Checklist $checklist)
    {
        Access::require('checklists.update');
        Access::object($checklist);

        $data = self::validatePayload($request);

        DB::transaction(function () use ($checklist, $data) {
            $oldName = $checklist->name;
            $before = $checklist->getAttributes();
            $checklist->fill($data)->save();

            // Sync form_name on linked machines if template name changed (preserves existing physical QR stickers)
            if ($oldName !== $checklist->name) {
                $machineIds = MaintenanceSchedule::where('checklist_id', $checklist->id)->pluck('machine_id');
                if ($machineIds->isNotEmpty()) {
                    Machine::whereIn('id', $machineIds)->update(['form_name' => $checklist->name]);
                }
            }

            ActivityLog::record($checklist, 'master_saved', ['before' => $before, 'after' => $checklist->getAttributes()]);
        });

        return redirect()->route('checksheets.index')->with('success', "Template checksheet \"{$checklist->name}\" berhasil diperbarui.");
    }

    public function toggleActive(Request $request, Checklist $checklist)
    {
        Access::require('checklists.update');
        Access::object($checklist);

        DB::transaction(function () use ($checklist) {
            $checklist->active = ! $checklist->active;
            $checklist->save();

            ActivityLog::record($checklist, 'master_status_toggled', [
                'active' => $checklist->active,
                'status' => $checklist->active ? 'Diaktifkan' : 'Dinonaktifkan',
            ]);
        });

        $label = $checklist->active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('checksheets.index', ['status' => $request->query('status', 'all')])
            ->with('success', "Template checksheet berhasil {$label}.");
    }

    public function duplicate(Checklist $checklist)
    {
        Access::require('checklists.create');
        Access::object($checklist);

        $copy = DB::transaction(function () use ($checklist) {
            $baseName = $checklist->name.' (Salinan)';
            $name = $baseName;
            $n = 2;
            while (Checklist::where('branch_id', $checklist->branch_id)->where('name', $name)->exists()) {
                $name = $checklist->name." (Salinan {$n})";
                $n++;
            }

            $record = Checklist::create([
                'branch_id' => $checklist->branch_id,
                'name' => $name,
                'document_code' => $checklist->document_code,
                'description' => $checklist->description,
                'items' => $checklist->normalizedItems(),
                'active' => true,
            ]);

            ActivityLog::record($record, 'checklist_cloned', ['source_checklist_id' => $checklist->id]);

            return $record;
        });

        return redirect()->route('checksheets.edit', $copy)
            ->with('success', "Template berhasil diduplikasi sebagai \"{$copy->name}\". Silakan sesuaikan butir pemeriksaannya.");
    }

    public function preview(Checklist $checklist)
    {
        Access::require('checklists.view');
        Access::object($checklist);

        $structured = $checklist->structuredItems();
        $hasAllowNa = ChecklistSchema::hasAllowNa($checklist->items ?? []);

        return view('checksheets.preview', compact('checklist', 'structured', 'hasAllowNa'));
    }

    public function assignForm(Request $request, Checklist $checklist)
    {
        Access::require('checklists.assign');
        Access::object($checklist);

        $machineName = trim((string) $request->query('machine_name', ''));
        $departmentId = $request->query('department_id');
        $locationId = $request->query('location_id');
        $q = trim((string) $request->query('q', ''));

        $machinesQuery = Access::scope(Machine::query())
            ->select(['id', 'code', 'name', 'form_name', 'department_id', 'location_id'])
            ->with([
                'department:id,name',
                'location:id,name',
                'schedules' => fn ($sq) => $sq->select(['id', 'machine_id', 'checklist_id', 'period'])->where('period', 'daily')->with('checklist:id,name'),
            ])
            ->where('active', true);

        if ($machineName !== '') {
            $machinesQuery->where('name', $machineName);
        }
        if ($departmentId) {
            $machinesQuery->where('department_id', $departmentId);
        }
        if ($locationId) {
            $machinesQuery->where('location_id', $locationId);
        }
        if ($q !== '') {
            $machinesQuery->where(fn ($sq) => $sq->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('form_name', 'like', "%{$q}%"));
        }

        $machines = $machinesQuery->orderBy('name')->orderBy('code')->paginate(50)->withQueryString();
        $assignedIds = MaintenanceSchedule::where('checklist_id', $checklist->id)
            ->where('period', 'daily')
            ->pluck('machine_id')
            ->all();
        $assignedSet = array_fill_keys($assignedIds, true);

        $machineNames = Access::scope(Machine::query())->where('active', true)->select('name')->distinct()->orderBy('name')->pluck('name');
        $departments = Access::scope(Department::query())->select(['id', 'name'])->where('active', true)->orderBy('name')->get();
        $locations = Access::scope(Location::query())->select(['id', 'name'])->where('active', true)->orderBy('name')->get();

        return view('checksheets.assign', compact(
            'checklist',
            'machines',
            'assignedIds',
            'assignedSet',
            'machineNames',
            'departments',
            'locations',
            'machineName',
            'departmentId',
            'locationId',
            'q'
        ));
    }

    public function assign(Request $request, Checklist $checklist)
    {
        Access::require('checklists.assign');
        Access::object($checklist);

        $data = $request->validate([
            'machine_ids' => 'required|array|min:1',
            'machine_ids.*' => ['required', 'integer', 'exists:'.(new Machine)->getTable().',id'],
            'weekdays' => 'nullable|array|min:1',
            'weekdays.*' => 'integer|between:1,7|distinct',
        ]);

        $weekdays = ! empty($data['weekdays']) ? array_map('intval', $data['weekdays']) : [1, 2, 3, 4, 5, 6, 7];
        $branch = Access::branch($checklist);
        $machines = Machine::whereIn('id', $data['machine_ids'])->get();

        foreach ($machines as $machine) {
            abort_unless(Access::branch($machine) === $branch, 422, 'Mesin berada di luar lingkup cabang template.');
        }

        $count = DB::transaction(function () use ($machines, $checklist, $weekdays) {
            $updated = 0;
            foreach ($machines as $machine) {
                $machine->update(['form_name' => $checklist->name]);
                MaintenanceSchedule::updateOrCreate(
                    ['machine_id' => $machine->id, 'period' => 'daily'],
                    [
                        'checklist_id' => $checklist->id,
                        'starts_on' => today(),
                        'weekdays' => $weekdays,
                        'active' => $machine->active,
                    ]
                );
                $updated++;
            }

            ActivityLog::record($checklist, 'checklist_bulk_assigned', [
                'machine_count' => $updated,
                'machine_ids' => $machines->pluck('id')->all(),
            ]);

            return $updated;
        });

        return redirect()->route('checksheets.index')
            ->with('success', "Template \"{$checklist->name}\" berhasil diterapkan ke {$count} mesin dan jadwal daily disinkronkan.");
    }

    public function monthlyIndex(Request $request)
    {
        $this->authorizeReportAccess();

        $year = (int) $request->query('year', today()->year);
        $month = (int) $request->query('month', today()->month);
        if ($month < 1 || $month > 12) {
            $month = (int) today()->month;
        }
        $q = trim((string) $request->query('q', ''));
        $departmentId = $request->query('department_id');
        $locationId = $request->query('location_id');
        $statusFilter = $request->query('status', 'all');

        $start = now()->setDate($year, $month, 1)->startOfDay();
        $end = $start->copy()->endOfMonth()->endOfDay();

        $machinesQuery = Access::scope(Machine::query())
            ->with([
                'department',
                'location',
                'schedules' => fn ($sq) => $sq->where('period', 'daily')->with('checklist'),
                'standbys' => fn ($stq) => $stq->notCancelled()
                    ->whereDate('started_on', '<=', $end->toDateString())
                    ->where(fn ($w) => $w->whereNull('ended_on')->orWhereDate('ended_on', '>=', $start->toDateString())),
            ])
            ->withCount([
                'inspections as monthly_submitted_count' => fn ($iq) => $iq
                    ->where('period', 'daily')
                    ->where('status', '!=', 'draft')
                    ->whereBetween('inspection_date', [$start->toDateString(), $end->toDateString()]),
            ])
            ->where('active', true);

        if ($statusFilter === 'standby') {
            $machinesQuery->whereHas('standbys', fn ($stq) => $stq->notCancelled()
                ->whereDate('started_on', '<=', $end->toDateString())
                ->where(fn ($w) => $w->whereNull('ended_on')->orWhereDate('ended_on', '>=', $start->toDateString())));
        } elseif ($statusFilter === 'operating') {
            $machinesQuery->whereDoesntHave('standbys', fn ($stq) => $stq->ongoing()->whereDate('started_on', '<=', $start->toDateString()));
        }

        if ($departmentId) {
            $machinesQuery->where('department_id', $departmentId);
        }
        if ($locationId) {
            $machinesQuery->where('location_id', $locationId);
        }
        if ($q !== '') {
            $machinesQuery->where(fn ($sq) => $sq->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('form_name', 'like', "%{$q}%"));
        }

        $machines = $machinesQuery->orderBy('name')->orderBy('code')->paginate(25)->withQueryString();
        $departments = Access::scope(Department::query())->where('active', true)->orderBy('name')->get();
        $locations = Access::scope(Location::query())->where('active', true)->orderBy('name')->get();
        $months = MonthlyReportService::MONTHS_ID;

        return view('checksheets.monthly-index', compact(
            'machines',
            'departments',
            'locations',
            'months',
            'year',
            'month',
            'q',
            'departmentId',
            'locationId',
            'statusFilter'
        ));
    }

    public function monthlyReport(Request $request, Machine $machine, MonthlyReportService $reportService)
    {
        $this->authorizeReportAccess();
        Access::object($machine);

        [$year, $month] = $this->resolveYearMonth($request);
        $report = $reportService->build($machine, $year, $month);
        $months = MonthlyReportService::MONTHS_ID;

        return view('checksheets.monthly-report', compact('report', 'months'));
    }

    public function monthlyPrint(Request $request, Machine $machine, MonthlyReportService $reportService)
    {
        $this->authorizeReportAccess();
        Access::object($machine);

        [$year, $month] = $this->resolveYearMonth($request);
        $report = $reportService->build($machine, $year, $month);
        $kasieProduksi = trim((string) $request->query('kasie_produksi', ''));
        $kasieMtc = trim((string) $request->query('kasie_mtc', ''));

        return view('checksheets.monthly-print', compact('report', 'kasieProduksi', 'kasieMtc'));
    }

    public static function validatePayload(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'document_code' => 'nullable|string|max:120',
            'description' => 'nullable|string|max:1000',
            'active' => 'sometimes|boolean',
            'items' => 'required|array|min:1|max:100',
            'items.*.key' => 'nullable|string|max:80',
            'items.*.is_group' => 'sometimes|boolean',
            'items.*.title' => 'nullable|string|max:200',
            'items.*.label' => 'nullable|string|max:200',
            'items.*.standard' => 'nullable|string|max:300',
            'items.*.type' => 'nullable|in:condition,number',
            'items.*.allow_na' => 'sometimes|boolean',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.photo_rule' => 'nullable|in:optional,required_on_ng,required',
            'items.*.children' => 'nullable|array|max:30',
            'items.*.children.*.key' => 'nullable|string|max:80',
            'items.*.children.*.title' => 'nullable|string|max:200',
            'items.*.children.*.label' => 'nullable|string|max:200',
            'items.*.children.*.standard' => 'nullable|string|max:300',
            'items.*.children.*.type' => 'nullable|in:condition,number',
            'items.*.children.*.allow_na' => 'sometimes|boolean',
            'items.*.children.*.unit' => 'nullable|string|max:30',
            'items.*.children.*.photo_rule' => 'nullable|in:optional,required_on_ng,required',
        ]);

        $normalizedItems = ChecklistSchema::normalize($validated['items']);
        if ($normalizedItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal harus terdapat satu butir pemeriksaan yang valid.',
            ]);
        }

        return [
            'name' => trim($validated['name']),
            'document_code' => trim((string) ($validated['document_code'] ?? '')) ?: ChecklistSchema::DEFAULT_DOCUMENT_CODE,
            'description' => trim((string) ($validated['description'] ?? '')) ?: null,
            'active' => array_key_exists('active', $validated) ? (bool) $validated['active'] : true,
            'items' => $normalizedItems,
        ];
    }

    private function authorizeReportAccess(): void
    {
        $u = auth()->user();
        abort_unless(
            $u && ($u->is_admin || $u->can('checklists.report') || $u->can('monitoring.view') || $u->can('inspections.verify')),
            403
        );
    }

    private function resolveYearMonth(Request $request): array
    {
        $year = (int) $request->query('year', today()->year);
        $month = (int) $request->query('month', today()->month);

        if ($year < 2000 || $year > 2100) {
            $year = (int) today()->year;
        }
        if ($month < 1 || $month > 12) {
            $month = (int) today()->month;
        }

        return [$year, $month];
    }
}
