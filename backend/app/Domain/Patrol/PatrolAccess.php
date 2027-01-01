<?php

namespace App\Domain\Patrol;

use App\Models\Employee;
use App\Models\User;

/**
 * Siapa yang boleh melihat patroli seorang petugas: petugas itu sendiri, atasan langsungnya,
 * atau admin dengan izin patroli.
 */
class PatrolAccess
{
    public static function canView(User $user, Employee|int $employee): bool
    {
        $employee = $employee instanceof Employee ? $employee : Employee::query()->find($employee);
        if ($employee === null) {
            return false;
        }

        if ($user->employee_id !== null && $user->employee_id === $employee->id) {
            return true;
        }

        if ($user->employee_id !== null && $employee->supervisor_id === $user->employee_id) {
            return true;
        }

        return $user->can('patrol.view') && ! $user->isScopedToTeam();
    }
}
