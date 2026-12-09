<?php

namespace App\Models;

use App\Enums\ApproverType;
use App\Filament\Resources\Users\UserResource;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['approval_flow_id', 'sequence', 'approver_type', 'position_id', 'same_department', 'role_name', 'user_id'])]
class ApprovalFlowStep extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'approver_type' => ApproverType::class,
            'same_department' => 'boolean',
            'sequence' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ApprovalFlow, $this>
     */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(ApprovalFlow::class, 'approval_flow_id');
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Nama langkah yang tampil di timeline, misalnya "Atasan langsung" atau "Jabatan Manager (divisi sama)".
     */
    public function label(): string
    {
        return match ($this->approver_type) {
            ApproverType::Supervisor => 'Atasan langsung',
            ApproverType::Position => 'Jabatan '.($this->position?->name ?? '-').($this->same_department ? ' (divisi sama)' : ''),
            ApproverType::Role => UserResource::ROLE_LABELS[$this->role_name] ?? (string) $this->role_name,
            ApproverType::User => $this->user?->name ?? 'Akun tertentu',
        };
    }
}
