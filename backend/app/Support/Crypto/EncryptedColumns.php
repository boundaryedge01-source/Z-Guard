<?php

namespace App\Support\Crypto;

use App\Models\Employee;

/**
 * Daftar kolom terenkripsi per tabel, dipakai perintah rotasi kunci.
 * Tambahkan di sini setiap kali ada kolom terenkripsi baru.
 */
class EncryptedColumns
{
    /**
     * @return array<string, array{columns: list<string>, blind: array<string, string>}>
     */
    public static function tenant(): array
    {
        $requestReason = ['columns' => ['reason'], 'blind' => []];

        return [
            'employees' => [
                'columns' => [
                    'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'birth_date', 'phone', 'address',
                    'emergency_contact_name', 'emergency_contact_relation', 'emergency_contact_phone',
                    'bank_account_no', 'bank_account_name',
                ],
                'blind' => (new Employee)->blindIndexes(),
            ],
            'users' => [
                'columns' => ['fcm_token', 'app_authentication_secret', 'app_authentication_recovery_codes'],
                'blind' => [],
            ],
            'attendances' => [
                'columns' => ['check_in_lat', 'check_in_lng', 'check_out_lat', 'check_out_lng', 'device_info'],
                'blind' => [],
            ],
            'attendance_rejections' => ['columns' => ['latitude', 'longitude', 'device_info'], 'blind' => []],
            'leave_requests' => $requestReason,
            'overtime_requests' => $requestReason,
            'resignations' => $requestReason,
            'attendance_corrections' => $requestReason,
            'position_salary_items' => ['columns' => ['amount'], 'blind' => []],
            'employee_salary_items' => ['columns' => ['amount'], 'blind' => []],
            'loans' => ['columns' => ['amount', 'reason'], 'blind' => []],
            'loan_installments' => ['columns' => ['amount'], 'blind' => []],
            'payroll_runs' => ['columns' => ['reason', 'totals'], 'blind' => []],
            'payroll_adjustments' => ['columns' => ['amount', 'reason'], 'blind' => []],
            'payslips' => [
                'columns' => ['gross', 'deductions', 'net', 'tax_bruto', 'pph21', 'bpjs_employee', 'bpjs_company', 'snapshot'],
                'blind' => [],
            ],
            'payslip_items' => ['columns' => ['amount'], 'blind' => []],
            // Pembukuan & aset (Fase 3C-3D).
            'journals' => ['columns' => ['description', 'void_reason', 'reason'], 'blind' => []],
            'journal_lines' => ['columns' => ['debit', 'credit', 'memo'], 'blind' => []],
            'account_balances' => ['columns' => ['debit', 'credit'], 'blind' => []],
            'opening_balances' => ['columns' => ['debit', 'credit'], 'blind' => []],
            'budgets' => ['columns' => ['amount'], 'blind' => []],
            'expenditures' => ['columns' => ['items', 'amount', 'reason', 'actual_amount'], 'blind' => []],
            'assets' => ['columns' => ['cost', 'residual', 'notes'], 'blind' => []],
            'asset_assignments' => ['columns' => ['confirm_device', 'note'], 'blind' => []],
            'asset_depreciations' => ['columns' => ['amount'], 'blind' => []],
            'asset_disposals' => ['columns' => ['proceeds', 'book_value', 'note'], 'blind' => []],
        ];
    }

    /**
     * @return array<string, array{columns: list<string>, blind: array<string, string>}>
     */
    public static function central(): array
    {
        return [
            'owners' => ['columns' => ['app_authentication_secret', 'app_authentication_recovery_codes'], 'blind' => []],
        ];
    }
}
