<?php

namespace Database\Seeders;

use App\Domain\Approvals\ApprovalService;
use App\Domain\Leave\LeaveRequestService;
use App\Domain\Overtime\OvertimeRequestService;
use App\Domain\Requests\AttendanceCorrectionService;
use App\Enums\AttendanceStatus;
use App\Enums\RequestStatus;
use App\Models\Area;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    /**
     * NIP akun pegawai contoh yang bisa login (password awal "password"; ganti dengan zguard:demo-password).
     */
    public const ACCOUNT_NIPS = ['A0100', 'A0225', 'A0226', 'A1516', 'BA214'];

    /**
     * Data contoh untuk uji coba (bukan untuk production).
     */
    public function run(): void
    {
        $jakarta = Branch::query()->firstOrCreate(['name' => 'Head Office Jakarta'], ['address' => 'Jakarta Selatan']);
        $aceh = Branch::query()->firstOrCreate(['name' => 'Cabang Banda Aceh'], ['address' => 'Banda Aceh']);

        $client = Client::query()->firstOrCreate(['name' => 'Head Office'], [
            'address' => 'Jl. Raya Cilandak KKO No. 1 Jakarta Selatan 12550',
        ]);
        $bank = Client::query()->firstOrCreate(['name' => 'Bank Serambi Nusantara'], ['address' => 'Banda Aceh']);

        $headOffice = Area::query()->firstOrCreate(['name' => 'Head Office'], [
            'client_id' => $client->id,
            'branch_id' => $jakarta->id,
            'address' => 'Jl. Raya Cilandak KKO No. 1 Jakarta Selatan 12550',
            'latitude' => -6.2915000,
            'longitude' => 106.8075000,
            'radius_m' => 100,
        ]);
        $bnaOffice = Area::query()->firstOrCreate(['name' => 'BNA Office'], [
            'client_id' => $bank->id,
            'branch_id' => $aceh->id,
            'address' => 'Jl. Al Ikhlas No. 16 Banda Aceh',
            'latitude' => 5.5483000,
            'longitude' => 95.3238000,
            'radius_m' => 100,
        ]);

        $shiftIds = Shift::query()->pluck('id', 'name');
        $headOffice->shifts()->syncWithoutDetaching([$shiftIds['Office Hour'], $shiftIds['CMO Pagi'], $shiftIds['CMO Malam']]);
        $bnaOffice->shifts()->syncWithoutDetaching([$shiftIds['Ops. ATM'], $shiftIds['Ops. CIT']]);

        $departments = Department::query()->pluck('id', 'code');
        $positions = Position::query()->pluck('id', 'name');

        $supervisor = $this->employee('A0100', 'Budi Santoso', 'Budi', $departments['SS'], $positions['Danru'], $jakarta->id, $headOffice->id, null, 'tetap');
        $this->panelUser($supervisor, 'danru@zetakarya.co.id', User::ROLE_SUPERVISOR);

        $this->employee('A0225', 'Sarifudin', 'Udin', $departments['SS'], $positions['Anggota'], $jakarta->id, $headOffice->id, $supervisor->id);
        $this->employee('A0226', 'Rahmat Hidayat', 'Rahmat', $departments['SS'], $positions['Anggota'], $jakarta->id, $headOffice->id, $supervisor->id);
        $this->employee('A1516', 'Diana Utami', 'Diana', $departments['HO'], $positions['Branch Manager'], $jakarta->id, $headOffice->id, null, 'tetap');
        $this->employee('BA214', 'Maliki Akbar', 'Maliki', $departments['OPS'], $positions['Custody ATM'], $aceh->id, $bnaOffice->id, null);

        $this->attendanceHistory();
        $this->sampleRequests();
    }

    /**
     * Contoh pengajuan (menunggu, sebagian disetujui, disetujui, ditolak) agar inbox approval dan riwayat terisi.
     * Semua lewat service sehingga alur approval terbentuk seperti pengajuan asli.
     */
    private function sampleRequests(): void
    {
        if (LeaveRequest::query()->exists()) {
            return;
        }

        $users = User::query()->with('employee')->whereIn('nip', ['A0100', 'A0225', 'A0226'])->get()->keyBy('nip');
        $danru = $users['A0100'];
        $udin = $users['A0225'];
        $rahmat = $users['A0226'];
        $superadmin = User::role(User::ROLE_SUPERADMIN)->first();
        $leaveTypes = LeaveType::query()->pluck('id', 'code');
        $today = CarbonImmutable::today();
        $approvals = app(ApprovalService::class);

        app(LeaveRequestService::class)->create($udin->employee, [
            'leave_type_id' => $leaveTypes['CUTI_TAHUNAN'],
            'start_date' => $today->addDays(7)->toDateString(),
            'end_date' => $today->addDays(8)->toDateString(),
            'reason' => 'Menghadiri pernikahan saudara di kampung',
        ], null, $udin);

        $overtime = app(OvertimeRequestService::class)->create($udin->employee, [
            'work_date' => $today->subDay()->toDateString(),
            'start_time' => '17:30',
            'end_time' => '20:00',
            'reason' => 'Pengamanan tambahan acara kantor',
        ], null, $udin);
        $approvals->approve($overtime, $danru, 'Sesuai perintah Danru');

        $correction = app(AttendanceCorrectionService::class)->create($rahmat->employee, [
            'work_date' => $today->subDays(3)->toDateString(),
            'requested_status' => AttendanceStatus::Hadir->value,
            'shift_id' => Shift::query()->where('name', 'CMO Pagi')->value('id'),
            'requested_check_in' => '06:55',
            'requested_check_out' => '15:05',
            'reason' => 'Lupa absen karena HP mati, ada di buku jaga',
        ], null, $rahmat);
        $approvals->reject($correction, $danru, 'Tidak tercatat di buku jaga pos');

        $leave = app(LeaveRequestService::class)->create($rahmat->employee, [
            'leave_type_id' => $leaveTypes['IZIN_PRIBADI'],
            'start_date' => $today->subDays(2)->toDateString(),
            'end_date' => $today->subDays(2)->toDateString(),
            'reason' => 'Mengurus perpanjangan KTA satpam',
        ], null, $rahmat);

        if ($superadmin !== null) {
            while ($leave->refresh()->status === RequestStatus::Pending) {
                $approvals->approve($leave, $superadmin);
            }
        }
    }

    /**
     * Riwayat absensi 3 minggu terakhir (tanpa foto) agar dashboard dan laporan terisi.
     */
    private function attendanceHistory(): void
    {
        if (Attendance::query()->exists()) {
            return;
        }

        mt_srand(2026);
        $shifts = Shift::query()->get()->keyBy('name');
        $shiftByNip = ['A0100' => 'Office Hour', 'A0225' => 'CMO Pagi', 'A0226' => 'CMO Pagi', 'A1516' => 'Office Hour', 'BA214' => 'Ops. ATM'];
        $now = CarbonImmutable::now();

        foreach (Employee::query()->whereIn('nip', array_keys($shiftByNip))->with('area')->get() as $employee) {
            $shift = $shifts[$shiftByNip[$employee->nip]];

            for ($daysAgo = 21; $daysAgo >= 0; $daysAgo--) {
                $workDate = $now->subDays($daysAgo)->startOfDay();
                if ($workDate->isSunday() || mt_rand(1, 100) <= 5) {
                    continue;
                }

                [$start, $end] = $shift->scheduleFor($workDate);
                $lateMinutes = mt_rand(1, 100) <= 15 ? $shift->late_tolerance_minutes + mt_rand(3, 45) : 0;
                $checkIn = $lateMinutes > 0 ? $start->addMinutes($lateMinutes) : $start->subMinutes(mt_rand(5, 25));
                if ($checkIn->isAfter($now)) {
                    continue;
                }
                $checkOut = $end->addMinutes(mt_rand(0, 20));

                Attendance::query()->create([
                    'employee_id' => $employee->id,
                    'work_date' => $workDate->toDateString(),
                    'shift_id' => $shift->id,
                    'area_id' => $employee->area_id,
                    'scheduled_start' => $start,
                    'scheduled_end' => $end,
                    'check_in_at' => $checkIn,
                    'check_in_lat' => $employee->area->latitude,
                    'check_in_lng' => $employee->area->longitude,
                    'check_in_distance_m' => mt_rand(3, 60),
                    'check_out_at' => $checkOut->isAfter($now) ? null : $checkOut,
                    'check_out_lat' => $checkOut->isAfter($now) ? null : $employee->area->latitude,
                    'check_out_lng' => $checkOut->isAfter($now) ? null : $employee->area->longitude,
                    'check_out_distance_m' => $checkOut->isAfter($now) ? null : mt_rand(3, 60),
                    'status' => $lateMinutes > 0 ? AttendanceStatus::Terlambat : AttendanceStatus::Hadir,
                    'late_minutes' => $lateMinutes,
                    'note' => null,
                ]);
            }
        }
    }

    private function employee(
        string $nip,
        string $name,
        string $nickname,
        int $departmentId,
        int $positionId,
        int $branchId,
        int $areaId,
        ?int $supervisorId,
        string $status = 'kontrak',
    ): Employee {
        $employee = Employee::query()->firstOrCreate(['nip' => $nip], [
            'name' => $name,
            'nickname' => $nickname,
            'department_id' => $departmentId,
            'position_id' => $positionId,
            'branch_id' => $branchId,
            'area_id' => $areaId,
            'supervisor_id' => $supervisorId,
            'employment_status' => $status,
            'join_date' => '2020-01-01',
            'contract_start' => '2025-01-01',
            'contract_end' => '2027-12-31',
        ]);

        $user = User::query()->firstOrCreate(['nip' => $nip], [
            'employee_id' => $employee->id,
            'name' => $name,
            'password' => 'password',
        ]);
        $user->assignRole(User::ROLE_PEGAWAI);

        return $employee;
    }

    private function panelUser(Employee $employee, string $email, string $role): void
    {
        $user = $employee->user;
        $user->update(['email' => $email]);
        $user->assignRole($role);
    }
}
