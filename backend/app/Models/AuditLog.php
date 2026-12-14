<?php

namespace App\Models;

use App\Domain\Audit\AuditLogException;
use Illuminate\Database\Eloquent\Model;

/**
 * Baris log audit perusahaan. Hanya boleh ditambah lewat AuditLogger; ubah/hapus ditolak.
 *
 * @property string $event
 * @property array<string, mixed>|null $context
 */
class AuditLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'context' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new AuditLogException('Log audit tidak boleh diubah.'));
        static::deleting(fn () => throw new AuditLogException('Log audit tidak boleh dihapus.'));
    }
}
