<?php

namespace App\Models;

use App\Casts\Encrypted;
use App\Enums\EmploymentStatus;
use App\Models\Concerns\HasBlindIndex;
use App\Support\Crypto\BlindIndex;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'nip', 'name', 'nickname', 'photo_path', 'gender', 'birth_date', 'phone', 'address',
    'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no',
    'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone',
    'department_id', 'position_id', 'branch_id', 'area_id', 'supervisor_id',
    'employment_status', 'join_date', 'contract_start', 'contract_end',
    'bank_name', 'bank_account_no', 'bank_account_name', 'is_active',
])]
#[Hidden(['nik_hash', 'npwp_hash', 'phone_hash', 'bank_account_no_hash'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasBlindIndex, HasFactory, SoftDeletes;

    /**
     * Kolom identitas & keuangan yang hanya boleh dilihat pemegang permission employees.sensitive.
     *
     * @var list<string>
     */
    public const SENSITIVE_FIELDS = [
        'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'birth_date', 'address',
        'bank_account_no', 'bank_account_name',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            // Data pribadi & keuangan: AES-256-GCM dengan kunci per perusahaan.
            'nik' => 'encrypted',
            'npwp' => 'encrypted',
            'bpjs_kesehatan_no' => 'encrypted',
            'bpjs_ketenagakerjaan_no' => 'encrypted',
            'birth_date' => Encrypted::class.':date',
            'phone' => 'encrypted',
            'address' => 'encrypted',
            'emergency_contact_name' => 'encrypted',
            'emergency_contact_relation' => 'encrypted',
            'emergency_contact_phone' => 'encrypted',
            'bank_account_no' => 'encrypted',
            'bank_account_name' => 'encrypted',
            'join_date' => 'date',
            'contract_start' => 'date',
            'contract_end' => 'date',
            'employment_status' => EmploymentStatus::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function blindIndexes(): array
    {
        return [
            'nik' => BlindIndex::DIGITS,
            'npwp' => BlindIndex::DIGITS,
            'phone' => BlindIndex::PHONE,
            'bank_account_no' => BlindIndex::DIGITS,
        ];
    }

    /**
     * Apakah user yang login boleh melihat NIK, NPWP, BPJS, rekening, alamat, dan tanggal lahir.
     */
    public static function canViewSensitive(): bool
    {
        return auth()->user()?->can('employees.sensitive') ?? false;
    }

    /**
     * Tampilkan hanya 4 digit terakhir, mis. "************3456".
     */
    public static function mask(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $visible = mb_substr($value, -4);

        return str_repeat('•', max(mb_strlen($value) - 4, 4)).$visible;
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return BelongsTo<Position, $this>
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Area, $this>
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }

    /**
     * @return HasMany<Employee, $this>
     */
    public function subordinates(): HasMany
    {
        return $this->hasMany(Employee::class, 'supervisor_id');
    }

    /**
     * @return HasOne<User, $this>
     */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * @return HasOne<EmployeePayrollProfile, $this>
     */
    public function payrollProfile(): HasOne
    {
        return $this->hasOne(EmployeePayrollProfile::class);
    }

    /**
     * @return HasMany<EmployeeSalaryItem, $this>
     */
    public function salaryItems(): HasMany
    {
        return $this->hasMany(EmployeeSalaryItem::class);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Tanggal mulai berhak cuti tahunan (12 bulan sejak tanggal masuk).
     */
    public function annualLeaveEligibleFrom(): ?CarbonInterface
    {
        return $this->join_date?->copy()->addMonthsNoOverflow(12);
    }

    /**
     * Nama panggilan untuk greeting, atau kata pertama nama lengkap.
     */
    public function getCallNameAttribute(): string
    {
        return $this->nickname ?: strtok($this->name, ' ');
    }
}
