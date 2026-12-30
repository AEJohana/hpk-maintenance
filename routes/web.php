<?php

use App\Http\Controllers\AccessController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChecksheetController;
use App\Http\Controllers\DailyCheckController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MachineStandbyController;
use App\Http\Controllers\PmExcelTemplateController;
use App\Http\Controllers\PmFormController;
use App\Http\Controllers\PmReportController;
use App\Http\Controllers\PmScheduleController;
use App\Http\Controllers\PpmController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\ReviewController;
use App\Http\Middleware\AccountAccess;
use App\Models\TransferRequest;
use App\Services\Access;
use App\Services\Modules;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::view('/login', 'login')->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
});
Route::middleware(['auth', AccountAccess::class])->group(function () {
    Route::get('/access', [AccessController::class, 'index'])->name('access');
    Route::post('/access/{type}', [AccessController::class, 'save'])->name('access.save');
    Route::get('/audit', [AccessController::class, 'audit'])->name('audit');
    Route::get('/', function () {
        $user = auth()->user();
        $user->loadMissing('locations');
        $modules = collect(Modules::all())->filter(fn ($module, $key) => $user->hasModule($key) && ($key !== 'daily' || $user->is_admin || $user->hasAssignedLocations()));
        $pendingTransfers = $user->can('transfers.decide') ? Access::scope(TransferRequest::query())->where('status', 'pending')->count() : 0;

        $today = today();
        $myMachines = $user->myMachinesQuery()
            ->select(['id', 'location_id', 'active'])
            ->where('active', true)
            ->with([
                'inspections' => fn ($q) => $q->select(['id', 'machine_id', 'inspection_date', 'status', 'answers'])->whereDate('inspection_date', $today),
                'standbys' => fn ($q) => $q->select(['id', 'machine_id', 'started_on', 'ended_on', 'verification_status'])->activeOn($today),
            ])
            ->get();
        $myStandby = $myMachines->filter(fn ($m) => $m->isStandbyOn($today))->count();
        $myOperating = $myMachines->filter(fn ($m) => ! $m->isStandbyOn($today));
        $myTotal = $myOperating->count();
        $myChecked = $myOperating->filter(fn ($m) => $m->inspections->isNotEmpty())->count();
        $myNg = $myOperating->filter(fn ($m) => $m->inspections->contains(fn ($i) => $i->hasNg()))->count();

        return view('home', compact('modules', 'pendingTransfers', 'myTotal', 'myChecked', 'myNg', 'myStandby', 'user'));
    })->name('home');
    Route::get('/monitoring', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/my-assets', [DashboardController::class, 'myAssets'])->name('my-assets');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/machines/{machine}', [DashboardController::class, 'machine'])->name('machines.show');
    Route::post('/machines/{machine}/standby', [MachineStandbyController::class, 'store'])->name('machines.standby.store');
    Route::post('/machines/{machine}/standby/resume', [MachineStandbyController::class, 'resume'])->name('machines.standby.resume');
    Route::get('/machines/{machine}/print-qr', [DashboardController::class, 'printQr'])->name('machines.print-qr');
    Route::get('/machines/{machine}/qr-code.svg', [DashboardController::class, 'qrCodeSvg'])->name('machines.qr-svg');
    Route::get('/machines/{machine}/monthly-report', [ChecksheetController::class, 'monthlyReport'])->name('machines.monthly-report');
    Route::get('/machines/{machine}/monthly-report/print', [ChecksheetController::class, 'monthlyPrint'])->name('machines.monthly-report.print');
    Route::get('/inspections/{inspection}', [DailyCheckController::class, 'show'])->name('inspections.show');
    Route::get('/inspections/{inspection}/photos/{index}', [DailyCheckController::class, 'photo'])->whereNumber('index')->name('inspections.photo');
    Route::get('/inspections/{inspection}/completion-photo', [DailyCheckController::class, 'completionPhoto'])->name('inspections.completion-photo');
    Route::group([], function () {
        Route::view('/daily-check', 'scan')->middleware('can:inspections.scan')->name('daily');
        Route::post('/daily-check', [DailyCheckController::class, 'scan'])->name('daily.scan');
        Route::post('/daily-check/resume-standby', [DailyCheckController::class, 'resumeStandby'])->name('daily.resume-standby');
        Route::get('/daily-check/reminder-status', [ReminderController::class, 'status'])->name('reminders.status');
        Route::post('/inspections/{inspection}', [DailyCheckController::class, 'save'])->name('inspections.save');
        Route::post('/inspections/{inspection}/transfer', [DailyCheckController::class, 'transfer'])->name('inspections.transfer');
    });
    Route::group([], function () {
        Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews');
        Route::post('/reviews/inspections/{inspection}', [ReviewController::class, 'inspection'])->name('reviews.inspection');
        Route::post('/reviews/transfers/{transfer}', [ReviewController::class, 'transfer'])->name('reviews.transfer');
        Route::post('/reviews/standbys/{standby}', [ReviewController::class, 'standby'])->name('reviews.standby');
    });
    Route::prefix('ppm')->name('ppm.')->group(function () {
        Route::get('/', [PpmController::class, 'index'])->name('index');
        Route::get('/notifications/status', [PpmController::class, 'notificationStatus'])->name('notifications.status');
        Route::get('/create', [PpmController::class, 'create'])->name('create');
        Route::post('/', [PpmController::class, 'store'])->name('store');
        Route::post('/lookup-machine', [PpmController::class, 'lookupMachine'])->name('lookup-machine');
        Route::get('/{repairRequest}', [PpmController::class, 'show'])->whereNumber('repairRequest')->name('show');
        Route::get('/{repairRequest}/print', [PpmController::class, 'print'])->whereNumber('repairRequest')->name('print');
        Route::get('/{repairRequest}/print-compact', [PpmController::class, 'printCompact'])->whereNumber('repairRequest')->name('print-compact');
        Route::get('/{repairRequest}/signatures/{slot}', [PpmController::class, 'signature'])->whereNumber('repairRequest')->name('signature');
        Route::post('/{repairRequest}/know', [PpmController::class, 'know'])->whereNumber('repairRequest')->name('know');
        Route::post('/{repairRequest}/receive', [PpmController::class, 'receive'])->whereNumber('repairRequest')->name('receive');
        Route::post('/{repairRequest}/work', [PpmController::class, 'updateWork'])->whereNumber('repairRequest')->name('work');
        Route::post('/{repairRequest}/report', [PpmController::class, 'report'])->whereNumber('repairRequest')->name('report');
        Route::post('/{repairRequest}/approve', [PpmController::class, 'approve'])->whereNumber('repairRequest')->name('approve');
        Route::post('/{repairRequest}/handover', [PpmController::class, 'handover'])->whereNumber('repairRequest')->name('handover');
    });
    Route::prefix('pm')->name('pm.')->group(function () {
        Route::get('/', [PmReportController::class, 'index'])->name('index');
        Route::get('/notifications/status', [PmScheduleController::class, 'notificationStatus'])->name('notifications.status');
        Route::get('/schedules', [PmScheduleController::class, 'index'])->name('schedules.index');
        Route::post('/schedules', [PmScheduleController::class, 'storeSingle'])->name('schedules.store');
        Route::post('/schedules/bulk', [PmScheduleController::class, 'bulkAssign'])->name('schedules.bulk');
        Route::post('/schedules/auto-generate', [PmScheduleController::class, 'autoGenerate'])->name('schedules.auto-generate');
        Route::post('/schedules/{pmSchedule}', [PmScheduleController::class, 'update'])->whereNumber('pmSchedule')->name('schedules.update');
        Route::post('/schedules/{pmSchedule}/toggle-active', [PmScheduleController::class, 'toggleActive'])->whereNumber('pmSchedule')->name('schedules.toggle-active');
        Route::get('/scan', [PmReportController::class, 'scanPage'])->name('scan');
        Route::post('/scan', [PmReportController::class, 'resolveScan'])->name('scan.resolve');
        Route::post('/scan/clear', [PmReportController::class, 'clearScan'])->name('scan.clear');
        Route::post('/', [PmReportController::class, 'store'])->name('store');
        Route::post('/batch-zip', [PmReportController::class, 'batchZip'])->name('batch-zip');
        Route::get('/{pmReport}', [PmReportController::class, 'show'])->whereNumber('pmReport')->name('show');
        Route::post('/{pmReport}/save', [PmReportController::class, 'save'])->whereNumber('pmReport')->name('save');
        Route::post('/{pmReport}/examine', [PmReportController::class, 'examine'])->whereNumber('pmReport')->name('examine');
        Route::post('/{pmReport}/approve', [PmReportController::class, 'approve'])->whereNumber('pmReport')->name('approve');
        Route::post('/{pmReport}/regenerate', [PmReportController::class, 'regenerate'])->whereNumber('pmReport')->name('regenerate');
        Route::get('/{pmReport}/preview', [PmReportController::class, 'preview'])->whereNumber('pmReport')->name('preview');
        Route::get('/{pmReport}/download/{format}', [PmReportController::class, 'download'])
            ->whereNumber('pmReport')->whereIn('format', ['pdf', 'xlsx'])->name('download');
        Route::get('/{pmReport}/photos/{fieldKey}', [PmReportController::class, 'photo'])->whereNumber('pmReport')->name('photo');
        Route::get('/{pmReport}/signatures/{slot}', [PmReportController::class, 'signature'])
            ->whereNumber('pmReport')->whereIn('slot', ['examination', 'approval'])->name('signature');

        Route::prefix('forms')->name('forms.')->group(function () {
            Route::get('/', [PmFormController::class, 'index'])->name('index');
            Route::get('/create', [PmFormController::class, 'create'])->name('create');
            Route::post('/', [PmFormController::class, 'store'])->name('store');
            Route::get('/import', [PmFormController::class, 'importForm'])->name('import.form');
            Route::post('/import/preview', [PmFormController::class, 'importPreview'])->name('import.preview');
            Route::post('/import/commit', [PmFormController::class, 'importCommit'])->name('import.commit');
            Route::get('/{pmForm}/edit', [PmFormController::class, 'edit'])->whereNumber('pmForm')->name('edit');
            Route::post('/{pmForm}', [PmFormController::class, 'update'])->whereNumber('pmForm')->name('update');
            Route::post('/{pmForm}/toggle-active', [PmFormController::class, 'toggleActive'])->whereNumber('pmForm')->name('toggle-active');
            Route::get('/{pmForm}/assign', [PmFormController::class, 'assignForm'])->whereNumber('pmForm')->name('assign.form');
            Route::post('/{pmForm}/assign', [PmFormController::class, 'assign'])->whereNumber('pmForm')->name('assign');
        });

        Route::prefix('templates')->name('templates.')->group(function () {
            Route::get('/', [PmExcelTemplateController::class, 'index'])->name('index');
            Route::post('/', [PmExcelTemplateController::class, 'store'])->name('store');
            Route::get('/{pmExcelTemplate}/download', [PmExcelTemplateController::class, 'download'])->whereNumber('pmExcelTemplate')->name('download');
            Route::post('/{pmExcelTemplate}/toggle-active', [PmExcelTemplateController::class, 'toggleActive'])->whereNumber('pmExcelTemplate')->name('toggle-active');
            Route::post('/{pmExcelTemplate}/revalidate', [PmExcelTemplateController::class, 'revalidate'])->whereNumber('pmExcelTemplate')->name('revalidate');
        });
    });
    Route::prefix('checksheets')->name('checksheets.')->group(function () {
        Route::get('/', [ChecksheetController::class, 'index'])->name('index');
        Route::get('/create', [ChecksheetController::class, 'create'])->name('create');
        Route::post('/', [ChecksheetController::class, 'store'])->name('store');
        Route::get('/reports/monthly', [ChecksheetController::class, 'monthlyIndex'])->name('reports.index');
        Route::get('/{checklist}/edit', [ChecksheetController::class, 'edit'])->whereNumber('checklist')->name('edit');
        Route::post('/{checklist}', [ChecksheetController::class, 'update'])->whereNumber('checklist')->name('update');
        Route::post('/{checklist}/toggle-active', [ChecksheetController::class, 'toggleActive'])->whereNumber('checklist')->name('toggle-active');
        Route::post('/{checklist}/clone', [ChecksheetController::class, 'duplicate'])->whereNumber('checklist')->name('clone');
        Route::get('/{checklist}/preview', [ChecksheetController::class, 'preview'])->whereNumber('checklist')->name('preview');
        Route::get('/{checklist}/assign', [ChecksheetController::class, 'assignForm'])->whereNumber('checklist')->name('assign.form');
        Route::post('/{checklist}/assign', [ChecksheetController::class, 'assign'])->whereNumber('checklist')->name('assign');
    });
    Route::group([], function () {
        Route::get('/admin', [AdminController::class, 'index'])->name('admin');
        Route::get('/admin/reminders', [ReminderController::class, 'edit'])->name('admin.reminders.edit');
        Route::post('/admin/reminders', [ReminderController::class, 'update'])->name('admin.reminders.update');
        Route::post('/admin/reminders/pm', [ReminderController::class, 'updatePm'])->name('admin.reminders.pm.update');
        Route::post('/admin/{type}', [AdminController::class, 'save'])->name('admin.save');
        Route::post('/admin/{type}/{id}/toggle-active', [AdminController::class, 'toggleActive'])->name('admin.toggle-active');
    });
});
