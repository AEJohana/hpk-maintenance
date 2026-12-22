<?php

namespace App\Services;

use App\Models\ReminderSetting;
use App\Models\RepairRequest;
use App\Models\User;

class PpmNotificationService
{
    public function statusFor(User $user): array
    {
        if (! $user->active || ! $user->can('ppm.view')) {
            return $this->emptyResponse();
        }

        $setting = ReminderSetting::forBranch($user->branch_id);
        $actionStatuses = $this->actionStatusesFor($user);
        $badgeCount = RepairRequest::pendingActionCountFor($user);

        if (empty($actionStatuses)) {
            return $this->emptyResponse($badgeCount, $setting);
        }

        $candidates = RepairRequest::visibleQueryFor($user)
            ->with(['machine', 'department', 'location'])
            ->whereIn('status', $actionStatuses)
            ->orderByRaw("CASE WHEN urgency = 'mendesak' THEN 0 ELSE 1 END")
            ->latest('updated_at')
            ->get()
            ->filter(fn (RepairRequest $ppm) => $this->requiresUserAction($ppm, $user))
            ->values();

        $inProgressCount = ($user->can('ppm.work') || $user->can('ppm.report'))
            ? RepairRequest::visibleQueryFor($user)->where('status', RepairRequest::STATUS_IN_PROGRESS)->count()
            : 0;

        $actionCount = $candidates->count();
        $urgentCount = $candidates->where('urgency', RepairRequest::URGENCY_MENDESAK)->count();

        $items = $candidates->take(5)->map(function (RepairRequest $ppm) {
            return [
                'id' => $ppm->id,
                'pp_number' => $ppm->pp_number,
                'machine_code' => $ppm->machine_code ?: ($ppm->machine?->code ?? '-'),
                'machine_name' => $ppm->machine_name ?: ($ppm->machine?->name ?? 'Mesin'),
                'urgency' => $ppm->urgency,
                'urgency_label' => $ppm->urgencyLabel(),
                'status' => $ppm->status,
                'status_label' => $ppm->statusLabel(),
                'action_label' => $this->actionLabelForStatus($ppm->status),
                'url' => route('ppm.show', $ppm),
                'updated_at' => $ppm->updated_at?->toIso8601String(),
            ];
        })->all();

        $fingerprint = $candidates
            ->map(fn (RepairRequest $ppm) => $ppm->id.':'.$ppm->status.':'.($ppm->updated_at?->timestamp ?? 0))
            ->implode('|');

        $title = $this->buildTitle($actionCount, $urgentCount);
        $body = $this->buildBody($items, $actionCount);
        $firstUrl = $items[0]['url'] ?? route('ppm.index');

        return [
            'eligible' => true,
            'has_notifications' => $actionCount > 0,
            'action_count' => $actionCount,
            'urgent_count' => $urgentCount,
            'in_progress_count' => $inProgressCount,
            'badge_count' => $badgeCount,
            'fingerprint' => $fingerprint,
            'title' => $title,
            'body' => $body,
            'items' => $items,
            'urls' => [
                'index' => route('ppm.index'),
                'target' => $actionCount === 1 ? $firstUrl : route('ppm.index'),
            ],
            'config' => [
                'repeat_minutes' => $urgentCount > 0
                    ? min(15, max(5, (int) $setting->repeat_minutes))
                    : max(5, (int) $setting->repeat_minutes),
                'sound_enabled' => (bool) $setting->sound_enabled,
            ],
        ];
    }

    private function actionStatusesFor(User $user): array
    {
        $statuses = [];
        if ($user->can('ppm.know')) {
            $statuses[] = RepairRequest::STATUS_WAITING_FUNCTION_HEAD;
        }
        if ($user->can('ppm.receive')) {
            $statuses[] = RepairRequest::STATUS_WAITING_MAINTENANCE;
        }
        if ($user->can('ppm.approve')) {
            $statuses[] = RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD;
        }
        if ($user->can('ppm.handover')) {
            $statuses[] = RepairRequest::STATUS_WAITING_HANDOVER;
        }

        return array_values(array_unique($statuses));
    }

    private function requiresUserAction(RepairRequest $ppm, User $user): bool
    {
        return match ($ppm->status) {
            RepairRequest::STATUS_WAITING_FUNCTION_HEAD => $ppm->canUserKnow($user),
            RepairRequest::STATUS_WAITING_MAINTENANCE => $user->can('ppm.receive'),
            RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD => $user->can('ppm.approve'),
            RepairRequest::STATUS_WAITING_HANDOVER => $ppm->canUserHandover($user),
            default => false,
        };
    }

    private function actionLabelForStatus(string $status): string
    {
        return match ($status) {
            RepairRequest::STATUS_WAITING_FUNCTION_HEAD => 'Perlu Tanda Tangan Kepala Fungsi',
            RepairRequest::STATUS_WAITING_MAINTENANCE => 'Perlu Diterima Maintenance',
            RepairRequest::STATUS_WAITING_MAINTENANCE_HEAD => 'Perlu Persetujuan Kepala Maintenance',
            RepairRequest::STATUS_WAITING_HANDOVER => 'Perlu Konfirmasi Serah Terima',
            default => 'Perlu Tindakan',
        };
    }

    private function buildTitle(int $actionCount, int $urgentCount): string
    {
        if ($actionCount <= 0) {
            return 'Tidak ada antrean PPM';
        }

        $base = "{$actionCount} PPM Menunggu Tindakan";
        if ($urgentCount > 0) {
            return "{$base} ({$urgentCount} Mendesak)";
        }

        return $base;
    }

    private function buildBody(array $items, int $actionCount): string
    {
        if ($actionCount <= 0 || empty($items)) {
            return 'Semua permohonan perbaikan pada peran Anda sudah ditindaklanjuti.';
        }

        $first = $items[0];
        $ref = $first['pp_number'] ?: ('PPM #'.$first['id']);
        $urgentTag = $first['urgency'] === RepairRequest::URGENCY_MENDESAK ? ' [MENDESAK]' : '';
        $summary = "{$ref} ({$first['machine_code']} / {$first['machine_name']}){$urgentTag}: {$first['action_label']}.";

        if ($actionCount > 1) {
            $rest = $actionCount - 1;
            $summary .= " Serta {$rest} permohonan perbaikan lainnya.";
        }

        return $summary;
    }

    private function emptyResponse(int $badgeCount = 0, ?ReminderSetting $setting = null): array
    {
        return [
            'eligible' => false,
            'has_notifications' => false,
            'action_count' => 0,
            'urgent_count' => 0,
            'in_progress_count' => 0,
            'badge_count' => $badgeCount,
            'fingerprint' => '',
            'title' => 'Tidak ada antrean PPM',
            'body' => '',
            'items' => [],
            'urls' => [
                'index' => route('ppm.index'),
                'target' => route('ppm.index'),
            ],
            'config' => [
                'repeat_minutes' => max(5, (int) ($setting?->repeat_minutes ?? 30)),
                'sound_enabled' => (bool) ($setting?->sound_enabled ?? true),
            ],
        ];
    }
}
