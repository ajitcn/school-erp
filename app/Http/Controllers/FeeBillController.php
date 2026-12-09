<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\FeeBillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/** Accepts new fee bills while enforcing the existing fee and payment permissions. */
class FeeBillController extends Controller
{
    public function store(Request $request, Student $student, FeeBillService $service): JsonResponse
    {
        abort_unless(
            Schema::hasTable('fee_bills') && Schema::hasColumn('fee_bills', 'request_key')
                && Schema::hasTable('fee_bill_assignment_links'),
            503,
            'Apply the fee billing migrations before creating a bill.',
        );

        $result = $service->create($request->user(), $student, $request->all());
        $payment = $result['payment'];
        $payment?->load(['receipt', 'paymentTenders', 'allocations.studentFeeAssignment.component.structure']);

        return response()->json([
            'message' => $payment ? 'Bill and payment recorded.' : 'Bill recorded with an outstanding balance.',
            'bill_reference' => $result['bill']->reference,
            'receipt_url' => $payment ? route('payments.receipt', $payment) : null,
            'payment' => $payment ? [
                'amount' => $payment->amount,
                'paid_at' => $payment->paid_at?->format('d M Y, h:i A'),
                'payment_method' => $payment->paymentTenders->map(fn ($tender) => ucfirst(str_replace('_', ' ', $tender->payment_mode))
                    .' ₹'.number_format((float) $tender->amount, 2))->implode(', '),
                'payment_reference' => $payment->payment_reference,
                'transaction_reference' => $payment->transaction_reference,
                'receipt_number' => $payment->receipt?->receipt_number,
                'allocations' => $payment->allocations->map(fn ($allocation) => [
                    'fee_name' => $allocation->studentFeeAssignment?->component?->structure?->name ?? 'Student fee',
                    'installment_name' => $allocation->studentFeeAssignment?->component?->name,
                    'amount' => $allocation->amount,
                ]),
            ] : null,
        ], 201);
    }
}
