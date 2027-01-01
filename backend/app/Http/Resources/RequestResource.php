<?php

namespace App\Http\Resources;

use App\Domain\Approvals\Approvable;
use App\Domain\Approvals\ApprovalService;
use App\Domain\Assets\ExpenditureService;
use App\Domain\Overtime\OvertimeCalculator;
use App\Domain\Reports\SupplyRequestService;
use App\Models\ApprovalStep;
use App\Models\AttendanceCorrection;
use App\Models\Expenditure;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\OvertimeRequest;
use App\Models\Resignation;
use App\Models\Setting;
use App\Models\SupplyRequest;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bentuk JSON bersama untuk semua jenis pengajuan (izin, lembur, resign, koreksi, kasbon, pengeluaran).
 *
 * @property-read Model&Approvable $resource
 */
class RequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $model = $this->resource;
        $type = $model->requestType();
        $user = $request->user();
        $isOwner = $user?->employee_id !== null && $user->employee_id === $model->employee_id;
        $editable = $model->isEditable();

        return [
            'id' => $model->getKey(),
            'type' => $type->value,
            'type_label' => $type->label(),
            'status' => $model->status->value,
            'status_label' => $model->status->label(),
            'summary' => $model->summary(),
            'reason' => $model->reason,
            'employee' => [
                'id' => $model->employee?->id,
                'nip' => $model->employee?->nip,
                'name' => $model->employee?->name,
                'position' => $model->employee?->position?->name,
                'department' => $model->employee?->department?->name,
            ],
            'details' => $this->details($model, $request),
            'attachment_url' => $model->attachment_path
                ? route('api.v1.requests.attachment', [$type->value, $model->getKey()])
                : null,
            'current_step' => $model->current_step,
            'steps' => $model->approvalSteps->map(fn (ApprovalStep $step): array => [
                'sequence' => $step->sequence,
                'label' => $step->label,
                'status' => $step->status->value,
                'status_label' => $step->status->label(),
                'acted_by' => $step->actor?->name,
                'is_override' => $step->is_override,
                'note' => $step->note,
                'acted_at' => $step->acted_at?->toIso8601String(),
            ])->values(),
            'can_edit' => $isOwner && $editable,
            'can_cancel' => $isOwner && $editable,
            'can_approve' => $user !== null && ! $isOwner && app(ApprovalService::class)->canAct($model, $user),
            'submitted_at' => $model->created_at?->toIso8601String(),
            'decided_at' => $model->decided_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function details(Model $model, Request $request): array
    {
        return match (true) {
            $model instanceof LeaveRequest => [
                'leave_type' => [
                    'id' => $model->leaveType?->id,
                    'name' => $model->leaveType?->name,
                    'deducts_salary' => (bool) $model->leaveType?->deducts_salary,
                ],
                'start_date' => $model->start_date->toDateString(),
                'end_date' => $model->end_date->toDateString(),
                'days' => $model->days,
            ],
            $model instanceof OvertimeRequest => [
                'work_date' => $model->work_date->toDateString(),
                'start_at' => $model->start_at->toIso8601String(),
                'end_at' => $model->end_at->toIso8601String(),
                'start_time' => $model->start_at->format('H:i'),
                'end_time' => $model->end_at->format('H:i'),
                'minutes' => $model->minutes,
                'hours_label' => $model->hoursLabel(),
                'day_type' => $model->day_type->value,
                'day_type_label' => $model->day_type->label(),
                'multipliers' => OvertimeCalculator::breakdown(
                    $model->minutes,
                    $model->day_type,
                    (int) Setting::get('overtime.workdays_per_week', 6),
                ),
            ],
            $model instanceof Resignation => [
                'last_working_date' => $model->last_working_date->toDateString(),
                'applied_at' => $model->applied_at?->toIso8601String(),
            ],
            $model instanceof AttendanceCorrection => [
                'work_date' => $model->work_date->toDateString(),
                'shift' => $model->shift ? ['id' => $model->shift->id, 'name' => $model->shift->name] : null,
                'requested_status' => $model->requested_status->value,
                'requested_status_label' => $model->requested_status->label(),
                'requested_check_in' => $model->requested_check_in ? substr($model->requested_check_in, 0, 5) : null,
                'requested_check_out' => $model->requested_check_out ? substr($model->requested_check_out, 0, 5) : null,
            ],
            $model instanceof Loan => [
                'amount' => (int) $model->amount,
                'amount_label' => Money::format($model->amount),
                'tenor_months' => $model->tenor_months,
                'outstanding' => $model->outstanding(),
                'installments' => $model->installments->map(fn (LoanInstallment $installment): array => [
                    'sequence' => $installment->sequence,
                    'period' => $installment->period,
                    'amount' => (int) $installment->amount,
                    'paid' => $installment->paid_at !== null,
                ])->values(),
            ],
            $model instanceof Expenditure => [
                'kind' => $model->kind->value,
                'kind_label' => $model->kind->label(),
                'category' => $model->category ? ['id' => $model->category->id, 'name' => $model->category->name] : null,
                'vendor' => $model->vendor,
                'items' => collect($model->items ?? [])->map(fn (array $item): array => [
                    'name' => (string) $item['name'],
                    'qty' => (int) $item['qty'],
                    'price' => (int) $item['price'],
                    'subtotal' => (int) $item['qty'] * (int) $item['price'],
                ])->values(),
                'amount' => (int) $model->amount,
                'amount_label' => Money::format($model->amount),
                'budget_warning' => app(ExpenditureService::class)->budgetWarning($model),
                'realized' => $model->isRealized(),
                'realized_on' => $model->realized_on?->toDateString(),
                'actual_amount' => $model->actual_amount !== null ? (int) $model->actual_amount : null,
            ],
            $model instanceof SupplyRequest => [
                'item_name' => $model->item_name,
                'quantity' => $model->quantity,
                'unit' => $model->unit,
                'area' => $model->area?->name,
                'delivery_status' => $model->deliveryStatus(),
                'delivery_label' => $model->deliveryLabel(),
                'shipped_at' => $model->shipped_at?->toIso8601String(),
                'shipped_by' => $model->shipper?->name,
                'shipping_note' => $model->shipping_note,
                'received_at' => $model->received_at?->toIso8601String(),
                'can_mark_shipped' => $request->user() !== null && $model->deliveryStatus() === 'to_ship'
                    && app(SupplyRequestService::class)->canShip($request->user(), $model),
                'can_mark_received' => $request->user()?->employee_id === $model->employee_id && $model->deliveryStatus() === 'shipped',
            ],
            default => [],
        };
    }
}
