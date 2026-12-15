<?php

namespace App\Models;

use App\Enums\PayrollPeriodStatus;
use App\Enums\RequestStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

/**
 * Periode gaji satu bulan kalender.
 */
#[Fillable(['year', 'month', 'start_date', 'end_date', 'status', 'employee_count', 'calculated_at', 'calculated_by', 'approved_at', 'released_at', 'locked_at'])]
class PayrollPeriod extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'employee_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'status' => PayrollPeriodStatus::class,
            'employee_count' => 'integer',
            'calculated_at' => 'datetime',
            'approved_at' => 'datetime',
            'released_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    /**
     * Buat (atau ambil) periode untuk bulan kalender tertentu.
     */
    public static function forMonth(int $year, int $month): self
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfDay();

        return static::query()->firstOrCreate(
            ['year' => $year, 'month' => $month],
            ['start_date' => $start->toDateString(), 'end_date' => $start->endOfMonth()->toDateString()],
        );
    }

    /**
     * Periode yang sudah disetujui/dirilis/dikunci dan mencakup tanggal ini, bila ada.
     */
    public static function frozenOn(CarbonInterface|string $date): ?self
    {
        $date = CarbonImmutable::parse($date);

        return static::query()
            ->where('year', $date->year)
            ->where('month', $date->month)
            ->whereIn('status', array_map(
                fn (PayrollPeriodStatus $status): string => $status->value,
                array_filter(PayrollPeriodStatus::cases(), fn (PayrollPeriodStatus $status): bool => $status->freezesAttendance()),
            ))
            ->first();
    }

    /**
     * Tolak pengajuan yang mengubah kehadiran pada periode gaji yang sudah disetujui.
     *
     * @throws ValidationException
     */
    public static function ensureOpen(CarbonInterface|string $date, string $field): void
    {
        $period = static::frozenOn($date);
        if ($period !== null) {
            throw ValidationException::withMessages([$field => "Periode gaji {$period->label()} sudah disetujui, tanggal ini tidak bisa diajukan lagi."]);
        }
    }

    public function label(): string
    {
        return CarbonImmutable::create($this->year, $this->month, 1)->locale('id')->translatedFormat('F Y');
    }

    /**
     * Kode periode "YYYY-MM" (dipakai jadwal cicilan kasbon).
     */
    public function code(): string
    {
        return sprintf('%04d-%02d', $this->year, $this->month);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return HasMany<PayrollAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /**
     * @return HasMany<PayrollRun, $this>
     */
    public function runs(): HasMany
    {
        return $this->hasMany(PayrollRun::class);
    }

    /**
     * @return HasOne<PayrollRun, $this>
     */
    public function latestRun(): HasOne
    {
        return $this->hasOne(PayrollRun::class)->latestOfMany();
    }

    /**
     * Pengajuan persetujuan yang masih berjalan.
     */
    public function pendingRun(): ?PayrollRun
    {
        return $this->runs()->where('status', RequestStatus::Pending->value)->latest('id')->first();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function calculator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by');
    }
}
