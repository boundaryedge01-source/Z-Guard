<?php

namespace App\Http\Resources;

use App\Domain\Reports\PostReportService;
use App\Models\PostReport;
use App\Models\PostReportReply;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PostReport
 */
class PostReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canManage = $user !== null && app(PostReportService::class)->canManage($user, $this->resource);

        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(),
            'audience' => $this->audience->value,
            'audience_label' => $this->audience->label(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'title' => $this->title,
            'body' => $this->body,
            'photo_url' => $this->photo_path ? route('api.v1.reports.photo', $this->id) : null,
            'reporter' => [
                'name' => $this->employee?->name ?? $this->user?->name,
                'nip' => $this->employee?->nip,
            ],
            'area' => $this->area?->name,
            'is_mine' => $user !== null && $user->id === $this->user_id,
            'from_patrol' => $this->patrol_scan_id !== null,
            'patrol' => $this->whenLoaded('patrolScan', fn (): ?array => $this->patrolScan ? [
                'checkpoint' => $this->patrolScan->checkpoint?->name,
                'scanned_at' => $this->patrolScan->scanned_at->toIso8601String(),
                'round_id' => $this->patrolScan->patrol_round_id,
            ] : null),
            'replies_count' => $this->whenCounted('replies'),
            'replies' => $this->whenLoaded('replies', fn () => $this->replies->map(fn (PostReportReply $reply): array => [
                'id' => $reply->id,
                'kind' => $reply->kind->value,
                'kind_label' => $reply->kind->label(),
                'author' => $reply->user?->name,
                'is_mine' => $user !== null && $user->id === $reply->user_id,
                'body' => $reply->body,
                'photo_url' => $reply->photo_path ? route('api.v1.reports.replies.photo', [$this->id, $reply->id]) : null,
                'created_at' => $reply->created_at?->toIso8601String(),
            ])->values()),
            'can_reply' => $this->status->value !== 'closed',
            'can_command' => $canManage && $this->isFinding() && $this->status->value !== 'closed' && $user?->id !== $this->user_id,
            'can_close' => $canManage && $this->status->value !== 'closed',
            'closed_at' => $this->closed_at?->toIso8601String(),
            'closed_by' => $this->closer?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
