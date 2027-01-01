<?php

namespace Database\Seeders;

use App\Enums\ApproverType;
use App\Enums\RequestType;
use App\Models\ApprovalFlow;
use App\Models\Position;
use App\Models\User;
use Illuminate\Database\Seeder;

class ApprovalFlowSeeder extends Seeder
{
    /**
     * Alur approval bawaan (berlaku semua divisi). Hanya dibuat bila belum ada, agar ubahan HR tidak tertimpa.
     */
    public function run(): void
    {
        $manager = Position::query()->firstOrCreate(['name' => 'Manager'], ['level' => 5]);
        $director = Position::query()->firstOrCreate(['name' => 'Direktur'], ['level' => 6]);

        $supervisor = ['approver_type' => ApproverType::Supervisor];
        $hr = ['approver_type' => ApproverType::Role, 'role_name' => User::ROLE_ADMIN_HR];
        $divisionManager = ['approver_type' => ApproverType::Position, 'position_id' => $manager->id, 'same_department' => true];
        $directorStep = ['approver_type' => ApproverType::Position, 'position_id' => $director->id, 'same_department' => false];

        $flows = [
            [RequestType::Leave, 'Izin / cuti: atasan lalu HRD', [$supervisor, $hr]],
            [RequestType::Overtime, 'Lembur: atasan, manager divisi, HRD', [$supervisor, $divisionManager, $hr]],
            [RequestType::Resignation, 'Resign: manager divisi, HRD, direktur', [$divisionManager, $hr, $directorStep]],
            [RequestType::AttendanceCorrection, 'Koreksi absensi: atasan lalu HRD', [$supervisor, $hr]],
            [RequestType::Loan, 'Kasbon: atasan lalu HRD', [$supervisor, $hr]],
            [RequestType::PayrollRun, 'Penggajian: HRD lalu direktur', [$hr, $directorStep]],
            [RequestType::SupplyRequest, 'Permintaan barang pos: atasan langsung', [$supervisor]],
        ];

        foreach ($flows as [$type, $name, $steps]) {
            $flow = ApprovalFlow::query()->firstOrCreate(
                ['request_type' => $type->value, 'department_id' => null],
                ['name' => $name, 'is_active' => true],
            );

            if (! $flow->wasRecentlyCreated) {
                continue;
            }

            foreach ($steps as $index => $step) {
                $flow->steps()->create([...$step, 'sequence' => $index + 1]);
            }
        }
    }
}
