<?php

namespace App\Services;

use InvalidArgumentException;

/** Distributes a bill's payment and installments across its fee items in paise. */
class FeeBillAllocationService
{
    /**
     * Allocate each payment or installment to fee items without losing a paise.
     *
     * @param  array<int, int>  $itemAmounts  Fee item amounts in paise, in allocation order.
     * @param  array<int, int>  $scheduleAmounts  Payment and installment amounts in paise.
     * @return array<int, array<int, int>>  Rows keyed by schedule index, then item index.
     */
    public function allocate(array $itemAmounts, array $scheduleAmounts): array
    {
        if ($itemAmounts === [] || $scheduleAmounts === [] || ! array_is_list($itemAmounts) || ! array_is_list($scheduleAmounts)) {
            throw new InvalidArgumentException('Items and schedule must be non-empty lists.');
        }

        foreach (array_merge($itemAmounts, $scheduleAmounts) as $amount) {
            if (! is_int($amount) || $amount < 1) {
                throw new InvalidArgumentException('Every amount must be a positive integer in paise.');
            }
        }

        if (array_sum($itemAmounts) !== array_sum($scheduleAmounts)) {
            throw new InvalidArgumentException('The schedule must equal the bill total.');
        }

        $remaining = $itemAmounts;
        $itemIndex = 0;
        $allocations = [];
        foreach ($scheduleAmounts as $scheduleIndex => $amount) {
            $allocations[$scheduleIndex] = [];
            while ($amount > 0) {
                $allocated = min($remaining[$itemIndex], $amount);
                $allocations[$scheduleIndex][$itemIndex] = $allocated;
                $remaining[$itemIndex] -= $allocated;
                $amount -= $allocated;
                if ($remaining[$itemIndex] === 0) {
                    $itemIndex++;
                }
            }
        }

        return $allocations;
    }
}
