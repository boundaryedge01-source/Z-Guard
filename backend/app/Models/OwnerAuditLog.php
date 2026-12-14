<?php

namespace App\Models;

use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * Log audit panel pemilik di database pusat.
 */
class OwnerAuditLog extends AuditLog
{
    use CentralConnection;

    protected $table = 'owner_audit_logs';
}
