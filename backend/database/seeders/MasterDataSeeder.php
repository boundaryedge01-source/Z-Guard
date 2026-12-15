<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Setting;
use App\Models\Shift;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    /**
     * Pengaturan bawaan setiap perusahaan; nilai yang sudah diubah HR tidak ditimpa.
     *
     * @var array<string, string>
     */
    public const DEFAULT_SETTINGS = [
        'company_name' => 'PT. Zeta Karya CIGS',
        'attendance.check_in_open_minutes' => '120',
        'attendance.late_deduction_enabled' => '0',
        'attendance.correction_max_days' => '30',
        'leave.annual_days' => '12',
        'leave.exclude_weekends' => '0',
        'leave.max_backdate_days' => '7',
        'overtime.max_backdate_days' => '7',
        'overtime.workdays_per_week' => '6',
        'resignation.notice_days' => '30',
        'payroll.late_deduction_per_minute' => '0',
        'payroll.loan_max_tenor' => '12',
        'payroll.loan_max_amount' => '0',
    ];

    /**
     * Data master bawaan: divisi, jabatan, shift, jenis izin, pengaturan.
     */
    public function run(): void
    {
        $departments = [
            'HO' => 'Head Office',
            'OPS' => 'Operasional',
            'SS' => 'Security Services',
        ];
        foreach ($departments as $code => $name) {
            Department::query()->firstOrCreate(['code' => $code], ['name' => $name]);
        }

        $positions = [
            ['Anggota', 1], ['Custody ATM', 1], ['Danru', 2], ['Koordinator', 3], ['HRD', 4],
            ['Ass. Manager', 4], ['Branch Manager', 5], ['Manager', 5], ['Direktur', 6],
        ];
        foreach ($positions as [$name, $level]) {
            Position::query()->firstOrCreate(['name' => $name], ['level' => $level]);
        }

        $shifts = [
            ['Office Hour', '08:00:00', '17:30:00'],
            ['CMO Pagi', '08:00:00', '20:00:00'],
            ['CMO Malam', '20:00:00', '08:00:00'],
            ['Ops. ATM', '08:30:00', '17:30:00'],
            ['Ops. CIT', '08:30:00', '17:30:00'],
        ];
        foreach ($shifts as [$name, $start, $end]) {
            Shift::query()->firstOrCreate(['name' => $name], ['start_time' => $start, 'end_time' => $end]);
        }

        // [kode, nama, status kehadiran, potong gaji, wajib lampiran, pakai saldo cuti]
        $leaveTypes = [
            ['SAKIT', 'Sakit (surat dokter)', 'sakit', false, true, false],
            ['ISTRI_MELAHIRKAN', 'Istri melahirkan / keguguran', 'izin', false, true, false],
            ['KHITANAN_ANAK', 'Khitanan / baptis anak', 'izin', false, false, false],
            ['MENIKAH', 'Menikah / menikahkan anak', 'izin', false, false, false],
            ['DUKA', 'Keluarga inti meninggal', 'izin', false, false, false],
            ['CUTI_TAHUNAN', 'Cuti tahunan', 'cuti', false, false, true],
            ['ACARA_KELUARGA', 'Acara keluarga', 'izin', true, false, false],
            ['IZIN_PRIBADI', 'Izin pribadi lainnya', 'izin', true, false, false],
        ];
        foreach ($leaveTypes as [$code, $name, $status, $deducts, $attachment, $balance]) {
            LeaveType::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'attendance_status' => $status,
                'deducts_salary' => $deducts,
                'requires_attachment' => $attachment,
                'uses_leave_balance' => $balance,
            ]);
        }

        self::seedSettings();
    }

    public static function seedSettings(): void
    {
        foreach (self::DEFAULT_SETTINGS as $key => $value) {
            Setting::query()->firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
