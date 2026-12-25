<?php

use App\Filament\Support\AuditLogTable;

it('describes audit details in plain Indonesian instead of raw JSON', function () {
    expect(AuditLogTable::describeContext(['guard' => 'web', 'remember' => false]))
        ->toBe('Panel: admin · Ingat saya: tidak')
        ->and(AuditLogTable::describeContext(['type' => 'loan', 'status' => 'pending', 'step' => 1]))
        ->toBe('Jenis: Kasbon · Status: menunggu · Tahap: 1')
        ->and(AuditLogTable::describeContext(['fields' => ['password'], 'employee_id' => 7]))
        ->toBe('Kolom: password · Pegawai #7');
});
