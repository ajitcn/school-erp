<?php

namespace Tests\Unit;

use App\Services\FeeBillAllocationService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class FeeBillAllocationServiceTest extends TestCase
{
    public function test_payment_and_installments_preserve_every_item_balance(): void
    {
        $result = (new FeeBillAllocationService())->allocate([50001, 49999], [20000, 40000, 40000]);

        self::assertSame([
            [0 => 20000],
            [0 => 30001, 1 => 9999],
            [1 => 40000],
        ], $result);
    }

    public function test_mismatched_schedule_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FeeBillAllocationService())->allocate([10000], [9999]);
    }
}
