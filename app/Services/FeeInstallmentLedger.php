<?php

namespace App\Services;

use App\Models\PaymentAllocation;
use App\Models\StudentFeeAssignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Rolls up bill installments from the payment ledger while preserving standalone legacy charges. */
class FeeInstallmentLedger
{
    /** @return array{rows: \Illuminate\Pagination\LengthAwarePaginator, summary: array<string, int>, amounts: array<string, float>} */
    public function page(Builder $assignments, ?string $status, string $search = ''): array
    {
        $payments = PaymentAllocation::query()->select('student_fee_assignment_id')
            ->selectRaw('SUM(amount) AS paid')
            ->groupBy('student_fee_assignment_id');
        $net = 'student_fee_assignments.amount - student_fee_assignments.discount + student_fee_assignments.late_fee';
        $due = "CASE WHEN ($net) > 0 THEN ($net) ELSE 0 END";
        $paid = 'COALESCE(ledger_payments.paid, 0)';
        $balance = "CASE WHEN ($due) > $paid THEN ($due) - $paid ELSE 0 END";
        $assignments->join('fee_components AS ledger_components', 'ledger_components.id', '=', 'student_fee_assignments.fee_component_id')
            ->leftJoinSub($payments, 'ledger_payments', 'ledger_payments.student_fee_assignment_id', '=', 'student_fee_assignments.id');

        $hasBills = Schema::hasTable('fee_bill_assignment_links');
        if ($hasBills) {
            $assignments->leftJoin('fee_bill_assignment_links AS ledger_links', function ($join): void {
                $join->on('ledger_links.student_fee_assignment_id', '=', 'student_fee_assignments.id')
                    ->on('ledger_links.tenant_id', '=', 'student_fee_assignments.tenant_id');
            })->leftJoin('fee_bill_items AS ledger_items', 'ledger_items.id', '=', 'ledger_links.fee_bill_item_id')
                ->leftJoin('fee_bill_installments AS ledger_installments', 'ledger_installments.id', '=', 'ledger_links.fee_bill_installment_id')
                ->leftJoin('fee_bills AS ledger_bills', 'ledger_bills.id', '=', 'ledger_items.fee_bill_id');

            $assignments->where(function (Builder $query): void {
                $query->whereNotNull('ledger_installments.id')
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('ledger_links.id')
                        ->where('ledger_components.installment_number', '>', 0));
            });

            $legacyKey = 'CASE WHEN ledger_bills.id IS NULL THEN student_fee_assignments.id ELSE NULL END';
            $dueDate = 'COALESCE(ledger_installments.due_date, ledger_components.due_date)';
            $assignments->groupByRaw("ledger_bills.id, ledger_installments.id, $legacyKey")
                ->selectRaw('MAX(ledger_bills.reference) AS bill_reference, MAX(ledger_installments.id) AS bill_installment_id')
                ->selectRaw('MAX(ledger_installments.installment_number) AS bill_installment_number');
        } else {
            $dueDate = 'ledger_components.due_date';
            $assignments->where('ledger_components.installment_number', '>', 0)
                ->groupBy('student_fee_assignments.id')
                ->selectRaw('NULL AS bill_reference, NULL AS bill_installment_id, NULL AS bill_installment_number');
        }

        if ($search !== '') {
            $this->filterBySearch($assignments, $search, $hasBills);
        }

        $assignments->selectRaw('MIN(student_fee_assignments.id) AS assignment_id')
            ->selectRaw("MIN($dueDate) AS due_date, ROUND(SUM($due), 2) AS amount, ROUND(SUM($balance), 2) AS balance")
            ->selectRaw("ROUND(SUM(($due) - ($balance)), 2) AS paid");

        $statuses = DB::query()->fromSub($assignments->toBase(), 'ledger_amounts')
            ->select('ledger_amounts.*')
            ->selectRaw(
                "CASE WHEN balance <= 0 THEN 'paid' WHEN due_date < ? THEN 'overdue' WHEN paid > 0 THEN 'partial' ELSE 'open' END AS payment_status",
                [today()->toDateString()],
            );
        $ledger = DB::query()->fromSub($statuses, 'ledger');
        $statusTotals = (clone $ledger)->select('payment_status')
            ->selectRaw('COUNT(*) AS row_count, SUM(amount) AS billed, SUM(paid) AS collected, SUM(balance) AS outstanding')
            ->groupBy('payment_status')->get()->keyBy('payment_status');
        $rows = $ledger->when($status, fn ($query) => $query->where('payment_status', $status))
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')->orderBy('assignment_id')->paginate(25)->withQueryString();

        $representatives = StudentFeeAssignment::query()->whereKey($rows->pluck('assignment_id')->all())
            ->with(['student.branch', 'component.structure.academicYear', 'component.academicYear'])->get()->keyBy('id');
        $rows->through(function (object $row) use ($representatives): object {
            $row->assignment = $representatives->get($row->assignment_id);

            return $row;
        });

        return [
            'rows' => $rows,
            'summary' => [
                'total' => (int) $statusTotals->sum('row_count'),
                'due' => (int) ($statusTotals->get('open')->row_count ?? 0),
                'partial' => (int) ($statusTotals->get('partial')->row_count ?? 0),
                'paid' => (int) ($statusTotals->get('paid')->row_count ?? 0),
                'overdue' => (int) ($statusTotals->get('overdue')->row_count ?? 0),
            ],
            'amounts' => [
                'billed' => (float) $statusTotals->sum('billed'),
                'due' => (float) ($statusTotals->get('open')->outstanding ?? 0),
                'partial' => (float) ($statusTotals->get('partial')->outstanding ?? 0),
                'collected' => (float) $statusTotals->sum('collected'),
                'overdue' => (float) ($statusTotals->get('overdue')->outstanding ?? 0),
            ],
        ];
    }

    /** Match fields shared by every allocation in a bill installment so its totals stay complete. */
    private function filterBySearch(Builder $assignments, string $search, bool $hasBills): void
    {
        $pattern = '%'.$search.'%';
        $nameParts = preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [$search];
        $phoneDigits = preg_match('/^[+\d\s().-]+$/D', $search) ? preg_replace('/\D/', '', $search) : '';
        $normalizedPhone = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', ''), '.', '')";

        $assignments->where(function (Builder $matches) use ($hasBills, $pattern, $nameParts, $phoneDigits, $normalizedPhone): void {
            $matches->whereHas('student', function (Builder $student) use ($pattern, $nameParts, $phoneDigits, $normalizedPhone): void {
                $student->where(function (Builder $fields) use ($pattern, $nameParts, $phoneDigits, $normalizedPhone): void {
                    $fields->whereLike('student_id', $pattern)
                        ->orWhereLike('admission_number', $pattern)
                        ->orWhereLike('email', $pattern)
                        ->orWhere(function (Builder $name) use ($nameParts): void {
                            foreach ($nameParts as $part) {
                                $name->where(fn (Builder $field) => $field->whereLike('first_name', '%'.$part.'%')
                                    ->orWhereLike('last_name', '%'.$part.'%'));
                            }
                        });

                    if (strlen($phoneDigits) >= 3) {
                        $phonePattern = '%'.$phoneDigits.'%';
                        $fields->orWhereRaw($normalizedPhone.' LIKE ?', [$phonePattern])
                            ->orWhereHas('guardians', fn (Builder $guardian) => $guardian
                                ->whereRaw($normalizedPhone.' LIKE ?', [$phonePattern]));
                    }
                });
            });

            if ($hasBills) {
                $matches->orWhereLike('ledger_bills.reference', $pattern);
            }
        });
    }
}
