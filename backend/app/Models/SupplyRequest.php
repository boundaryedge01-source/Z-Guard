<?php

namespace App\Models;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\HasApprovalWorkflow;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Permintaan barang untuk pos (baterai senter, lampu, buku mutasi): yang dikirim barangnya, bukan uang.
 * Alurnya: diajukan, disetujui atasan, ditandai dikirim, lalu ditandai diterima oleh petugas.
 */
#[Fillable([
    'employee_id', 'area_id', 'item_name', 'quantity', 'unit', 'reason', 'attachment_path', 'submitted_by',
    'shipped_at', 'shipped_by', 'shipping_note', 'received_at',
])]
class SupplyRequest extends Model implements Approvable
{
    use HasApprovalWorkflow;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            ...$this->approvalCasts(),
            'quantity' => 'integer',
            'shipped_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function requestType(): RequestType
    {
        return RequestType::SupplyRequest;
    }

    public function summary(): string
    {
        return sprintf('%s × %d%s', $this->item_name, $this->quantity, $this->unit ? ' '.$this->unit : '');
    }

    /**
     * Status pengiriman setelah disetujui: menunggu dikirim, dikirim, atau diterima.
     */
    public function deliveryStatus(): ?string
    {
        return match (true) {
            $this->status !== RequestStatus::Approved => null,
            $this->received_at !== null => 'received',
            $this->shipped_at !== null => 'shipped',
            default => 'to_ship',
        };
    }

    public function deliveryLabel(): ?string
    {
        return match ($this->deliveryStatus()) {
            'to_ship' => 'Menunggu dikirim',
            'shipped' => 'Sudah dikirim',
            'received' => 'Sudah diterima',
            default => null,
        };
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function shipper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipped_by');
    }
}
