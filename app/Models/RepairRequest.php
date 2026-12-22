<?php

namespace App\Models;

use App\Services\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RepairRequest extends Model
{
    public const STATUS_WAITING_FUNCTION_HEAD = 'waiting_function_head';
    public const STATUS_WAITING_MAINTENANCE = 'waiting_maintenance';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_WAITING_MAINTENANCE_HEAD = 'waiting_maintenance_head';
    public const STATUS_WAITING_HANDOVER = 'waiting_handover';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_REJECTED = 'rejected';

    public const URGENCY_MENDESAK = 'mendesak';
    public const URGENCY_NORMAL = 'normal';

    public const SIGNATURE_SLOTS = [
        'requested' => 'requested_signature_path',
        'known' => 'known_signature_path',
        'received' => 'received_signature_path',
        'reported' => 'reported_signature_path',
        'approved' => 'approved_signature_path',
        'handover' => 'handover_signature_path',
    ];

    protected $table = 'trnks_repair_requests';

    protected $guarded = ['id'];

    protected $casts = [
        'branch_id' => 'integer',
        'department_id' => 'integer',
        'location_id' => 'integer',
        'machine_id' => 'integer',
        'pp_sequence' => 'integer',
        'pp_year' => 'integer',
        'pp_month' => 'integer',
        'broken_at' => 'datetime',
        'requested_by' => 'integer',
        'requested_at' => 'datetime',
        'known_by' => 'integer',
        'known_at' => 'datetime',
        'received_at' => 'datetime',
        'received_by' => 'integer',
        'received_signed_at' => 'datetime',
        'finished_at' => 'datetime',
        'reported_by' => 'integer',
        'reported_at' => 'datetime',
        'add_to_checklist' => 'boolean',
        'provide_sparepart' => 'boolean',
        'approved_by' => 'integer',
        'approved_at' => 'datetime',
        'handover_received_at' => 'datetime',
        'handover_by' => 'integer',
        'handover_signed_at' => 'datetime',
    ];

    public static function statusLabels(): array
    {
        return [
            self::STATUS_WAITING_FUNCTION_HEAD => 'Menunggu Kepala Fungsi',
            self::STATUS_WAITING_MAINTENANCE => 'Menunggu Maintenance',
            self::STATUS_IN_PROGRESS => 'Dalam Perbaikan',
            self::STATUS_WAITING_MAINTENANCE_HEAD => 'Menunggu Kepala Maintenance',
            self::STATUS_WAITING_HANDOVER => 'Menunggu Serah Terima',
            self::STATUS_COMPLETED => 'Selesai & Diterima',
            self::STATUS_REJECTED => 'Ditolak',
        ];
    }

    public static function urgencyLabels(): array
    {
        return [
            self::URGENCY_MENDESAK => 'Mendesak',
            self::URGENCY_NORMAL => 'Normal',
        ];
    }

    public function statusLabel(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    public function urgencyLabel(): string
    {
        return self::urgencyLabels()[$this->urgency] ?? ucfirst((string) $this->urgency);
    }

    public function signaturePath(string $slot): ?string
    {
        $column = self::SIGNATURE_SLOTS[$slot] ?? null;

        return $column ? $this->{$column} : null;
    }

    public function getPrintQrSvg(int $size = 112): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle($size, 1),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $writer = new \BaconQrCode\Writer($renderer);

        return $writer->writeString(route('ppm.print', $this));
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function machine()
    {
        return $this->belongsTo(Machine::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function knower()
    {
        return $this->belongsTo(User::class, 'known_by');
    }

    public function receiver()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function handoverUser()
    {
        return $this->belongsTo(User::class, 'handover_by');
    }

    public function technicians()
    {
        return $this->hasMany(RepairRequestTechnician::class)->orderBy('sort_order')->orderBy('id');
    }

    public function parts()
    {
        return $this->hasMany(RepairRequestPart::class)->orderBy('sort_order')->orderBy('id');
    }

    public static function canViewMaintenanceSection(User $user): bool
    {
        return $user->is_admin
            || $user->can('ppm.receive')
            || $user->can('ppm.work')
            || $user->can('ppm.report')
            || $user->can('ppm.approve');
    }

    public static function visibleQueryFor(User $user): Builder
    {
        $query = Access::scope(self::query());

        if (! self::canViewMaintenanceSection($user) && ! ($user->can('ppm.know') && ! $user->department_id)) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('requested_by', $user->id);
                if ($user->department_id) {
                    $q->orWhere('department_id', $user->department_id);
                }
            });
        }

        return $query;
    }

    public function canUserView(User $user): bool
    {
        if (self::canViewMaintenanceSection($user)) {
            return true;
        }

        if ($user->can('ppm.know') && ! $user->department_id) {
            return true;
        }

        if ((int) $this->requested_by === (int) $user->id) {
            return true;
        }

        return (bool) ($user->department_id && $this->department_id && (int) $this->department_id === (int) $user->department_id);
    }

    public function canUserKnow(User $user): bool
    {
        if ($this->status !== self::STATUS_WAITING_FUNCTION_HEAD || ! $user->can('ppm.know')) {
            return false;
        }

        if ($user->is_admin || ! $user->department_id || ! $this->department_id) {
            return true;
        }

        return (int) $this->department_id === (int) $user->department_id;
    }

    public function canUserHandover(User $user): bool
    {
        if ($this->status !== self::STATUS_WAITING_HANDOVER || ! $user->can('ppm.handover')) {
            return false;
        }

        if ($user->is_admin || (int) $this->requested_by === (int) $user->id) {
            return true;
        }

        return (bool) ($user->department_id && $this->department_id && (int) $this->department_id === (int) $user->department_id);
    }

    public static function pendingActionCountFor(User $user): int
    {
        if (! $user->can('ppm.view')) {
            return 0;
        }

        $statuses = [];
        if ($user->can('ppm.know')) {
            $statuses[] = self::STATUS_WAITING_FUNCTION_HEAD;
        }
        if ($user->can('ppm.receive')) {
            $statuses[] = self::STATUS_WAITING_MAINTENANCE;
        }
        if ($user->can('ppm.work') || $user->can('ppm.report')) {
            $statuses[] = self::STATUS_IN_PROGRESS;
        }
        if ($user->can('ppm.approve')) {
            $statuses[] = self::STATUS_WAITING_MAINTENANCE_HEAD;
        }
        if ($user->can('ppm.handover')) {
            $statuses[] = self::STATUS_WAITING_HANDOVER;
        }

        if (empty($statuses)) {
            return 0;
        }

        return self::visibleQueryFor($user)->whereIn('status', array_unique($statuses))->count();
    }
}
