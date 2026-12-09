<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Leave\LeaveBalanceService;
use App\Http\Controllers\Controller;
use App\Models\LeaveType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaveController extends Controller
{
    /**
     * Jenis izin yang aktif beserta aturannya untuk form pengajuan.
     */
    public function types(): JsonResponse
    {
        $types = LeaveType::query()->where('is_active', true)->orderBy('name')->get()->map(fn (LeaveType $type): array => [
            'id' => $type->id,
            'code' => $type->code,
            'name' => $type->name,
            'attendance_status' => $type->attendance_status,
            'deducts_salary' => $type->deducts_salary,
            'requires_attachment' => $type->requires_attachment,
            'uses_leave_balance' => $type->uses_leave_balance,
            'quota_days' => $type->quota_days,
        ]);

        return response()->json(['data' => $types]);
    }

    public function balance(Request $request, LeaveBalanceService $balances): JsonResponse
    {
        $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);

        return response()->json([
            'data' => $balances->summary($request->user()->employee, (int) $request->integer('year', now()->year)),
        ]);
    }
}
