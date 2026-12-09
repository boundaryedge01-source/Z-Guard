<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ApprovalStepStatus: string implements HasColor, HasLabel
{
    /** Belum giliran. */
    case Waiting = 'waiting';
    /** Sedang menunggu keputusan approver. */
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    /** Dilewati karena tidak ada approver yang memenuhi syarat. */
    case Skipped = 'skipped';
    /** Tidak diproses karena pengajuan ditolak/dibatalkan sebelum giliran. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Belum giliran',
            self::Pending => 'Menunggu',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Skipped => 'Dilewati',
            self::Cancelled => 'Tidak diproses',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting, self::Skipped, self::Cancelled => 'gray',
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return $this->color();
    }
}
