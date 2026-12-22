<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\RepairRequest;
use App\Models\TransferRequest;
use App\Services\Access;
use App\Services\DailyCheckService;
use App\Services\MachineStandbyService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        Access::require('monitoring.view');
        $request->validate([
            'date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'department' => ['nullable', 'exists:'.(new Department)->getTable().',id'],
            'status' => 'nullable|in:all,pending,checked,standby',
            'q' => 'nullable|string|max:100',
        ]);
        if ($request->filled('department')) {
            Access::object(Department::findOrFail($request->department));
        }
        $date = Carbon::parse($request->query('date', today()->toDateString()));
        $department = auth()->user()->hasModule('daily') && ! auth()->user()->is_admin && ! auth()->user()->hasModule('verification') ? auth()->user()->department_id : $request->query('department');
        $branch = auth()->user()->role === 'admin' ? null : auth()->user()->branch_id;
        if ($branch) {
            Branch::findOrFail($branch);
        }
        $statusFilter = (string) $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));

        $baseQuery = Access::scope(Machine::query())
            ->when($department, fn ($query) => $query->where('department_id', $department))
            ->when($branch, fn ($query) => $query->where('branch_id', $branch))
            ->when($q !== '', fn ($query) => $query->where(fn ($sq) => $sq->where('code', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")));

        // Lightweight summary scan for accurate KPI counters & O(1) sets
        $summaryMachines = (clone $baseQuery)
            ->select(['id', 'code', 'active'])
            ->with([
                'schedules:id,machine_id,period,starts_on,weekdays,active',
                'inspections' => fn ($iq) => $iq->select(['id', 'machine_id', 'inspection_date', 'status'])->whereDate('inspection_date', $date),
                'standbys' => fn ($sq) => $sq->select(['id', 'machine_id', 'started_on', 'ended_on', 'verification_status'])->activeOn($date),
            ])
            ->orderBy('code')
            ->get();

        $standbyMachines = $summaryMachines->filter(fn ($m) => $m->active && $m->isStandbyOn($date));
        $standbyIdSet = array_fill_keys($standbyMachines->pluck('id')->all(), true);

        $due = $summaryMachines->filter(fn ($m) => $m->active && ! isset($standbyIdSet[$m->id]) && $m->schedules->contains(fn ($s) => $s->dueOn($date)));
        $dueIdSet = array_fill_keys($due->pluck('id')->all(), true);

        $uncheckedDueCount = $due->filter(fn ($m) => $m->inspections->isEmpty())->count();

        $filteredIds = match ($statusFilter) {
            'pending' => $due->filter(fn ($m) => $m->inspections->isEmpty())->pluck('id')->values(),
            'checked' => $summaryMachines->filter(fn ($m) => $m->inspections->isNotEmpty())->pluck('id')->values(),
            'standby' => $standbyMachines->pluck('id')->values(),
            default => $summaryMachines->pluck('id')->values(),
        };

        $perPage = 25;
        $page = max(1, (int) $request->query('page', 1));
        $pageIds = $filteredIds->forPage($page, $perPage)->values();

        $pageRecords = $pageIds->isEmpty()
            ? collect()
            : Machine::query()
                ->select(['id', 'code', 'name', 'department_id', 'location_id', 'active', 'machine_status'])
                ->with([
                    'department:id,name',
                    'location:id,name,area',
                    'inspections' => fn ($iq) => $iq->select(['id', 'machine_id', 'inspection_date', 'status'])->whereDate('inspection_date', $date),
                ])
                ->whereIn('id', $pageIds)
                ->orderBy('code')
                ->get();

        $machines = new LengthAwarePaginator(
            $pageRecords,
            $filteredIds->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $results = Access::scope(Inspection::query())
            ->with(['machine:id,code,name,branch_id,department_id', 'department:id,name'])
            ->whereDate('inspection_date', $date)
            ->when($department, fn ($query) => $query->where(fn ($sq) => $sq->where('department_id', $department)->orWhere('owner_department_id', $department)
                ->orWhereHas('machine', fn ($m) => $m->where('department_id', $department))))
            ->when($branch, fn ($query) => $query->whereHas('machine', fn ($m) => $m->where('branch_id', $branch)))
            ->get();

        return view('dashboard', [
            'branches' => Branch::select(['id', 'name'])->get(),
            'branch' => $branch,
            'departments' => Access::scope(Department::query())->select(['id', 'name'])->get(),
        ] + compact(
            'machines',
            'due',
            'dueIdSet',
            'standbyMachines',
            'standbyIdSet',
            'uncheckedDueCount',
            'results',
            'date',
            'department',
            'statusFilter',
            'q'
        ));
    }

    public function machine(Machine $machine, MachineStandbyService $standbyService)
    {
        Access::require('machines.history');
        Access::object($machine);
        abort_unless(! auth()->user()->hasModule('daily') || auth()->user()->is_admin || auth()->user()->hasModule('verification') || auth()->user()->department_id === $machine->department_id, 403);
        $history = $machine->inspections()->with('department', 'ownerDepartment')->latest('inspection_date')->paginate(20);
        $transfers = TransferRequest::with('fromDepartment', 'toDepartment')->where('machine_id', $machine->id)->latest()->get();
        $repairRequests = auth()->user()->can('ppm.view')
            ? RepairRequest::visibleQueryFor(auth()->user())->where('machine_id', $machine->id)->latest('id')->limit(15)->get()
            : collect();
        $standbys = $machine->standbys()->with(['setter', 'resumer', 'verifier'])->limit(20)->get();
        $activeStandby = $machine->activeStandby()->with(['setter', 'verifier'])->first();
        $canManageStandby = $standbyService->canOperateMachineStandby(auth()->user(), $machine);

        return view('machine', compact('machine', 'history', 'transfers', 'repairRequests', 'standbys', 'activeStandby', 'canManageStandby'));
    }

    public function printQr(Machine $machine)
    {
        Access::object($machine);
        $qrSvg = $machine->getQrSvg(240);

        return view('machines.print-qr', compact('machine', 'qrSvg'));
    }

    public function qrCodeSvg(Machine $machine)
    {
        Access::object($machine);
        $qrSvg = $machine->getQrSvg(300);

        return response($qrSvg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'inline; filename="qr-'.$machine->code.'.svg"',
        ]);
    }

    public function myAssets(Request $request, MachineStandbyService $standbyService)
    {
        $user = auth()->user();
        abort_unless($user->is_admin || $user->hasModule('daily') || $user->hasModule('monitoring') || $user->department_id || $user->location_id, 403);

        $selectedLocation = $request->query('location_id', $user->location_id);
        $statusFilter = (string) $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));
        $today = today();

        $baseQuery = Machine::query()->where('active', true);

        // Scope to user's assigned line/department
        if (! $user->is_admin) {
            if ($user->branch_id) {
                $baseQuery->where('branch_id', $user->branch_id);
            }
            $baseQuery->where(function ($sq) use ($user, $selectedLocation) {
                if ($selectedLocation) {
                    $sq->where('location_id', $selectedLocation);
                } elseif ($user->location_id && $user->department_id) {
                    $sq->where('location_id', $user->location_id)
                        ->orWhere('department_id', $user->department_id);
                } elseif ($user->location_id) {
                    $sq->where('location_id', $user->location_id);
                } elseif ($user->department_id) {
                    $sq->where('department_id', $user->department_id);
                }
            });
        } elseif ($selectedLocation) {
            $baseQuery->where('location_id', $selectedLocation);
        }

        if ($q !== '') {
            $baseQuery->where(fn ($sq) => $sq->where('code', 'like', "%{$q}%")
                ->orWhere('name', 'like', "%{$q}%")
                ->orWhere('brand', 'like', "%{$q}%"));
        }

        // Lightweight summary query for accurate KPI cards & O(1) lookup sets
        $allMachines = (clone $baseQuery)
            ->select(['id', 'code', 'active'])
            ->with([
                'schedules:id,machine_id,period,starts_on,weekdays,active',
                'inspections' => fn ($iq) => $iq->select(['id', 'machine_id', 'inspection_date', 'status', 'answers'])->whereDate('inspection_date', $today),
                'standbys' => fn ($sq) => $sq->select(['id', 'machine_id', 'started_on', 'ended_on', 'verification_status'])->activeOn($today),
            ])
            ->orderBy('code')
            ->get();

        // Calculate statistics for today (standby machines excluded from daily due & pending)
        $standbyMachines = $allMachines->filter(fn ($m) => $m->isStandbyOn($today));
        $standbyIdSet = array_fill_keys($standbyMachines->pluck('id')->all(), true);

        $dueMachines = $allMachines->filter(fn ($m) => ! isset($standbyIdSet[$m->id]) && $m->schedules->contains(fn ($s) => $s->dueOn($today)));
        $dueIdSet = array_fill_keys($dueMachines->pluck('id')->all(), true);

        $checkedToday = $allMachines->filter(fn ($m) => $m->inspections->isNotEmpty());
        $ngMachines = $checkedToday->filter(fn ($m) => $m->inspections->contains(fn ($i) => $i->hasNg()));
        $okMachines = $checkedToday->filter(fn ($m) => ! $m->inspections->contains(fn ($i) => $i->hasNg()));
        $pendingMachines = $allMachines->filter(fn ($m) => isset($dueIdSet[$m->id]) && $m->inspections->isEmpty());

        $ngCount = $ngMachines->count();
        $okCount = $okMachines->count();
        $pendingCount = $pendingMachines->count();

        $filteredIds = match ($statusFilter) {
            'checked' => $checkedToday->pluck('id')->values(),
            'ok' => $okMachines->pluck('id')->values(),
            'ng' => $ngMachines->pluck('id')->values(),
            'pending' => $pendingMachines->pluck('id')->values(),
            'standby' => $standbyMachines->pluck('id')->values(),
            default => $allMachines->pluck('id')->values(),
        };

        $perPage = 25;
        $page = max(1, (int) $request->query('page', 1));
        $pageIds = $filteredIds->forPage($page, $perPage)->values();

        // Hydrate full details ONLY for the 25 machines on the active page
        $pageRecords = $pageIds->isEmpty()
            ? collect()
            : Machine::query()
                ->select([
                    'id', 'branch_id', 'department_id', 'location_id', 'code', 'name',
                    'brand', 'model', 'form_name', 'condition', 'condition_percentage',
                    'machine_status', 'power_kw', 'capacity', 'active',
                ])
                ->with([
                    'department:id,name',
                    'location:id,name,area',
                    'inspections' => fn ($iq) => $iq->with(['submitter:id,name', 'creator:id,name'])->whereDate('inspection_date', $today),
                    'activeStandby.setter:id,name',
                ])
                ->whereIn('id', $pageIds)
                ->orderBy('code')
                ->get();

        $machines = new LengthAwarePaginator(
            $pageRecords,
            $filteredIds->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $availableLocations = Location::query()
            ->select(['id', 'name', 'area'])
            ->where('active', true)
            ->orderBy('name')
            ->get();

        $canScan = $user->can('inspections.scan');

        return view('my-assets', compact(
            'user',
            'machines',
            'allMachines',
            'dueMachines',
            'dueIdSet',
            'standbyMachines',
            'standbyIdSet',
            'checkedToday',
            'ngCount',
            'okCount',
            'pendingCount',
            'selectedLocation',
            'statusFilter',
            'q',
            'availableLocations',
            'today',
            'standbyService',
            'canScan'
        ));
    }
}
