<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PmReport extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_WAITING_EXAMINATION = 'waiting_examination';
    public const STATUS_WAITING_APPROVAL = 'waiting_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED_EXAMINATION = 'rejected_examination';
    public const STATUS_REJECTED_APPROVAL = 'rejected_approval';

    public const OUTPUT_NOT_READY = 'not_ready';
    public const OUTPUT_READY_PDF = 'ready_pdf';
    public const OUTPUT_READY_XLSX = 'ready_xlsx';
    public const OUTPUT_FAILED = 'failed';

    public const SIGNATURE_SLOTS = [
        'examination' => 'examination_signature_path',
        'approval' => 'approval_signature_path',
    ];

    protected $table = 'trnks_pm_reports';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'machine_id' => 'integer',
        'pm_form_id' => 'integer',
        'pm_excel_template_id' => 'integer',
        'inspection_date' => 'date',
        'machine_snapshot' => 'array',
        'form_snapshot' => 'array',
        'answers' => 'array',
        'photos' => 'array',
        'created_by' => 'integer',
        'submitted_at' => 'datetime',
        'examined_by' => 'integer',
        'examined_at' => 'datetime',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
        'printed_at' => 'datetime',
        'printed_by' => 'integer',
        'print_count' => 'integer',
    ];

    public static function statusLabels(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_WAITING_EXAMINATION => 'Menunggu Pemeriksaan',
            self::STATUS_WAITING_APPROVAL => 'Menunggu Persetujuan',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED_EXAMINATION => 'Ditolak pada Pemeriksaan',
            self::STATUS_REJECTED_APPROVAL => 'Ditolak pada Persetujuan',
        ];
    }

    public static function outputStatusLabels(): array
    {
        return [
            self::OUTPUT_NOT_READY => 'Belum Siap',
            self::OUTPUT_READY_PDF => 'PDF Tersedia',
            self::OUTPUT_READY_XLSX => 'Excel Tersedia',
            self::OUTPUT_FAILED => 'Gagal Generate',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    public function outputStatusLabel(): string
    {
        return self::outputStatusLabels()[$this->output_status] ?? $this->output_status;
    }

    public function periodLabel(): string
    {
        return config('pm.periods')[$this->period] ?? $this->period;
    }

    public function isEditable(): bool
    {
        if ($this->status === self::STATUS_DRAFT) {
            return true;
        }

        if (config('pm.allow_resubmit_rejected', false) && $this->isRejected()) {
            return true;
        }

        return false;
    }

    public function isRejected(): bool
    {
        return in_array($this->status, [
            self::STATUS_REJECTED_EXAMINATION,
            self::STATUS_REJECTED_APPROVAL,
        ], true);
    }

    public function isFinal(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isPrinted(): bool
    {
        return $this->printed_at !== null || $this->print_count > 0;
    }

    public function hasFinalPdf(): bool
    {
        return ! empty($this->final_pdf_path) && $this->output_status === self::OUTPUT_READY_PDF;
    }

    public function hasFinalXlsx(): bool
    {
        return ! empty($this->final_xlsx_path) && in_array($this->output_status, [self::OUTPUT_READY_PDF, self::OUTPUT_READY_XLSX], true);
    }

    public function hasPrintableDocument(): bool
    {
        return $this->isFinal() && ($this->hasFinalPdf() || $this->hasFinalXlsx());
    }

    public function hasNg(): bool
    {
        foreach (($this->answers ?? []) as $entry) {
            $val = is_array($entry) ? ($entry['value'] ?? null) : $entry;
            if (is_string($val) && strtoupper(trim($val)) === 'NG') {
                return true;
            }
        }

        return false;
    }

    public function signaturePath(string $slot): ?string
    {
        $column = self::SIGNATURE_SLOTS[$slot] ?? null;

        return $column ? $this->{$column} : null;
    }

    public static function pendingActionCountFor(User $user): int
    {
        $statuses = [];
        if ($user->can('pm.examine')) {
            $statuses[] = self::STATUS_WAITING_EXAMINATION;
        }
        if ($user->can('pm.approve')) {
            $statuses[] = self::STATUS_WAITING_APPROVAL;
        }
        if ($statuses === []) {
            return 0;
        }

        return \App\Services\Access::scope(self::query())
            ->whereIn('status', $statuses)
            ->count();
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function pmForm()
    {
        return $this->belongsTo(PmForm::class, 'pm_form_id');
    }

    public function excelTemplate()
    {
        return $this->belongsTo(PmExcelTemplate::class, 'pm_excel_template_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function examiner()
    {
        return $this->belongsTo(User::class, 'examined_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function printer()
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
