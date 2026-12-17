<?php

namespace App\Models;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalAmount;
use App\Enums\ApproverType;
use App\Enums\ExpenditureKind;
use App\Filament\Resources\Users\UserResource;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['approval_flow_id', 'sequence', 'approver_type', 'position_id', 'same_department', 'role_name', 'user_id', 'min_amount', 'max_amount', 'kind'])]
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
            'min_amount' => 'integer',
            'max_amount' => 'integer',
            'kind' => ExpenditureKind::class,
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

    /**
     * Apakah langkah ini berlaku untuk pengajuan: syarat nominal (min/maks) dan jenis CAPEX/OPEX bila diisi.
     */
    public function appliesTo(Approvable $request): bool
    {
        if (! $request instanceof HasApprovalAmount) {
            return true;
        }

        $amount = $request->approvalAmount();

        return ($this->kind === null || $this->kind->value === $request->approvalKind())
            && ($this->min_amount === null || $amount >= $this->min_amount)
            && ($this->max_amount === null || $amount <= $this->max_amount);
    }

    /**
     * Ringkasan syarat langkah, misalnya "OPEX, > Rp 5.000.000".
     */
    public function conditionLabel(): ?string
    {
        $parts = [];
        if ($this->kind !== null) {
            $parts[] = $this->kind === ExpenditureKind::Capex ? 'CAPEX' : 'OPEX';
        }
        if ($this->min_amount !== null) {
            $parts[] = '≥ '.Money::format($this->min_amount);
        }
        if ($this->max_amount !== null) {
            $parts[] = '≤ '.Money::format($this->max_amount);
        }

        return $parts === [] ? null : implode(', ', $parts);
    }
}
