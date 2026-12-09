<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\FeeBill;
use App\Models\FeeBillAssignmentLink;
use App\Models\FeeBillInstallment;
use App\Models\FeeBillItem;
use App\Models\FeeComponent;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentFeeAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Creates a bill and its existing-ledger assignments in one transaction. */
class FeeBillService
{
    public function __construct(private readonly FeeBillAllocationService $allocationService)
    {
    }

    /**
     * Save new charges and an optional initial payment without modifying prior dues.
     *
     * @return array{bill: FeeBill, payment: ?Payment}
     */
    public function create(User $actor, Student $student, array $input): array
    {
        abort_unless($actor->hasPermission('fees.assign') && $actor->hasPermission('payments.collect'), 403);
        abort_unless($actor->canAccessBranch($student->branch_id), 403);

        $data = Validator::make($input, [
            'request_key' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.fee_structure_id' => ['required', 'integer', 'distinct'],
            'items.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'paid_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'payment_mode' => ['nullable', 'in:cash,upi,card,bank_transfer,online'],
            'payment_modes' => ['nullable', 'array', 'min:1', 'max:5'],
            'payment_modes.*' => ['required', 'distinct', 'in:cash,upi,card,bank_transfer,online'],
            'method_amounts' => ['nullable', 'array'],
            'method_amounts.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'payment_reference' => ['nullable', 'string', 'max:100'],
            'installments' => ['nullable', 'array', 'max:100'],
            'installments.*.amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'installments.*.due_date' => ['required', 'date_format:Y-m-d'],
        ])->validate();

        $data['items'] = array_values($data['items']);
        $paidCents = (int) round((float) $data['paid_amount'] * 100);
        $itemCents = array_map(fn (array $item): int => (int) round((float) $item['amount'] * 100), $data['items']);
        $totalCents = array_sum($itemCents);
        $installments = array_values($data['installments'] ?? []);
        $scheduleCents = array_map(fn (array $row): int => (int) round((float) $row['amount'] * 100), $installments);

        if ($totalCents > 999999999999 || $paidCents > $totalCents || $paidCents + array_sum($scheduleCents) !== $totalCents) {
            throw ValidationException::withMessages(['installments' => 'The amount received and installments must equal the bill total.']);
        }
        $paymentModes = array_values(array_unique($data['payment_modes'] ?? (empty($data['payment_mode']) ? [] : [$data['payment_mode']])));
        if ($paidCents > 0 && $paymentModes === []) {
            throw ValidationException::withMessages(['payment_mode' => 'Choose a payment method for the amount received.']);
        }
        $tenderAmounts = [];
        if ($paidCents > 0 && count($paymentModes) === 1) {
            if (! empty($data['method_amounts'])) {
                throw ValidationException::withMessages(['method_amounts' => 'Method amounts are only needed for multiple payment methods.']);
            }
            $tenderAmounts[$paymentModes[0]] = $paidCents;
        } elseif ($paidCents > 0) {
            $provided = $data['method_amounts'] ?? [];
            if (array_diff(array_keys($provided), $paymentModes) !== []) {
                throw ValidationException::withMessages(['method_amounts' => 'Remove amounts for unselected payment methods.']);
            }
            foreach ($paymentModes as $mode) {
                $tenderAmounts[$mode] = (int) round((float) ($provided[$mode] ?? 0) * 100);
                if ($tenderAmounts[$mode] < 1) {
                    throw ValidationException::withMessages(['method_amounts' => 'Enter an amount for each payment method.']);
                }
            }
            if (array_sum($tenderAmounts) !== $paidCents) {
                throw ValidationException::withMessages(['method_amounts' => 'Payment method amounts must equal the amount received.']);
            }
        } elseif ($paymentModes !== [] || ! empty($data['method_amounts'])) {
            throw ValidationException::withMessages(['payment_mode' => 'Payment methods are only needed when an amount is received.']);
        }

        $schedule = $paidCents > 0 ? array_merge([$paidCents], $scheduleCents) : $scheduleCents;
        $matrix = $this->allocationService->allocate($itemCents, $schedule);

        return DB::transaction(function () use ($actor, $student, $data, $paidCents, $totalCents, $installments, $matrix, $paymentModes, $tenderAmounts): array {
            $student = Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            if (FeeBill::query()->where('request_key', $data['request_key'])->exists()) {
                throw ValidationException::withMessages(['request_key' => 'This bill request has already been recorded. Refresh and review the student’s fees.']);
            }
            $yearId = (int) $data['academic_year_id'];
            if (! AcademicYear::query()->whereKey($yearId)->where('branch_id', $student->branch_id)->exists()) {
                throw ValidationException::withMessages(['academic_year_id' => 'Choose an academic year from the student’s campus.']);
            }
            abort_unless($actor->canAccessBranch($student->branch_id), 403);
            $enrollment = $student->enrollments()->where('status', 'active')->where('branch_id', $student->branch_id)
                ->where('academic_year_id', $yearId)->latest()->first();
            if (! $enrollment) {
                throw ValidationException::withMessages(['academic_year_id' => 'The student needs an active enrollment in this year.']);
            }

            $plans = [];
            foreach ($data['items'] as $index => $item) {
                $plan = FeeStructure::query()->whereKey($item['fee_structure_id'])->where('branch_id', $student->branch_id)->where('is_active', true)->first();
                if (! $plan || (float) $plan->default_amount <= 0 || ($plan->academic_year_id && (int) $plan->academic_year_id !== $yearId)
                    || ($plan->school_class_id && (int) $plan->school_class_id !== (int) $enrollment->school_class_id)
                    || ($plan->course_id && (int) $plan->course_id !== (int) $enrollment->course_id)
                    || ($plan->semester_id && (int) $plan->semester_id !== (int) $enrollment->semester_id)) {
                    throw ValidationException::withMessages(["items.{$index}.fee_structure_id" => 'Choose an active fee plan matching the student’s enrollment.']);
                }
                if ($student->feeAssignments()->whereHas('component', fn ($query) => $query
                    ->where('fee_structure_id', $plan->id)
                    ->where(fn ($year) => $year->where('academic_year_id', $yearId)
                        ->orWhere(fn ($legacy) => $legacy->whereNull('academic_year_id')
                            ->whereHas('structure', fn ($structure) => $structure->where('academic_year_id', $yearId)))))->exists()) {
                    throw ValidationException::withMessages(["items.{$index}.fee_structure_id" => 'This fee is already assigned for the academic year.']);
                }
                $plans[] = $plan;
            }

            $bill = FeeBill::create([
                'branch_id' => $student->branch_id, 'student_id' => $student->id,
                'academic_year_id' => $yearId, 'created_by' => $actor->id,
                'reference' => 'BILL-'.str()->upper(str()->random(24)),
                'request_key' => $data['request_key'],
                'total_amount' => number_format($totalCents / 100, 2, '.', ''),
            ]);
            $billItems = [];
            foreach ($data['items'] as $index => $item) {
                $billItems[] = FeeBillItem::create(['fee_bill_id' => $bill->id, 'fee_structure_id' => $plans[$index]->id, 'description' => $plans[$index]->name, 'amount' => $item['amount']]);
            }
            $billInstallments = [];
            foreach ($installments as $index => $row) {
                $billInstallments[] = FeeBillInstallment::create(['fee_bill_id' => $bill->id, 'installment_number' => $index + 1, 'amount' => $row['amount'], 'due_date' => $row['due_date']]);
            }
            $payment = null;
            if ($paidCents > 0) {
                $payment = Payment::create(['student_id' => $student->id, 'branch_id' => $student->branch_id, 'academic_year_id' => $yearId, 'collected_by' => $actor->id, 'transaction_reference' => 'TXN-'.str()->upper(str()->random(24)), 'amount' => $data['paid_amount'], 'payment_mode' => count($paymentModes) === 1 ? $paymentModes[0] : 'multiple', 'payment_reference' => $data['payment_reference'] ?? null, 'paid_at' => now()]);
                Receipt::create(['payment_id' => $payment->id, 'receipt_number' => 'RCP-'.str()->upper(str()->random(24))]);
                foreach ($tenderAmounts as $mode => $amount) {
                    $payment->paymentTenders()->create(['payment_mode' => $mode, 'amount' => number_format($amount / 100, 2, '.', '')]);
                }
            }

            foreach ($matrix as $scheduleIndex => $allocations) {
                $isInitialPayment = $paidCents > 0 && $scheduleIndex === 0;
                $installmentIndex = $scheduleIndex - ($paidCents > 0 ? 1 : 0);
                $installment = $isInitialPayment ? null : $billInstallments[$installmentIndex];
                foreach ($allocations as $itemIndex => $amountCents) {
                    $amount = number_format($amountCents / 100, 2, '.', '');
                    $component = FeeComponent::create(['fee_structure_id' => $plans[$itemIndex]->id, 'student_id' => $student->id, 'academic_year_id' => $yearId, 'name' => $isInitialPayment ? 'Initial payment' : 'Installment '.($installmentIndex + 1), 'amount' => $amount, 'due_date' => $isInitialPayment ? today()->toDateString() : $installment->due_date->toDateString(), 'installment_number' => $isInitialPayment ? null : $installmentIndex + 1]);
                    $assignment = StudentFeeAssignment::create(['student_id' => $student->id, 'fee_component_id' => $component->id, 'amount' => $amount, 'discount' => 0, 'late_fee' => 0, 'status' => $isInitialPayment ? 'paid' : 'open']);
                    FeeBillAssignmentLink::create(['fee_bill_item_id' => $billItems[$itemIndex]->id, 'fee_bill_installment_id' => $installment?->id, 'student_fee_assignment_id' => $assignment->id]);
                    if ($isInitialPayment) {
                        PaymentAllocation::create(['payment_id' => $payment->id, 'student_fee_assignment_id' => $assignment->id, 'amount' => $amount, 'allocation_type' => 'installment']);
                    }
                }
            }

            return ['bill' => $bill, 'payment' => $payment];
        });
    }
}
