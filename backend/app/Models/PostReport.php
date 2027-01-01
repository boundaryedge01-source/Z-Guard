<?php

namespace App\Models;

use App\Enums\PostReportAudience;
use App\Enums\PostReportKind;
use App\Enums\PostReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Laporan dari pos: informasi (mis. paket untuk Pak X) atau temuan (kejanggalan saat patroli).
 */
#[Fillable([
    'kind', 'employee_id', 'user_id', 'area_id', 'audience', 'title', 'body', 'photo_path',
    'patrol_scan_id', 'status', 'closed_by', 'closed_at',
])]
class PostReport extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'open',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PostReportKind::class,
            'audience' => PostReportAudience::class,
            'status' => PostReportStatus::class,
            'closed_at' => 'datetime',
        ];
    }

    public function isFinding(): bool
    {
        return $this->kind === PostReportKind::Finding;
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<PatrolScan, $this>
     */
    public function patrolScan(): BelongsTo
    {
        return $this->belongsTo(PatrolScan::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<PostReportReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(PostReportReply::class)->orderBy('created_at')->orderBy('id');
    }
}
