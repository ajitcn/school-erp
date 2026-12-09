<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use App\Services\FeeBillAllocationService;
use App\Services\FeeBillService;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/** Exercises bill validation without creating records in the application database. */
class FeeBillValidationTest extends TestCase
{
    public function test_schedule_must_cover_the_remaining_bill_balance(): void
    {
        $input = $this->validInput();
        $input['installments'][0]['amount'] = '79.99';

        try {
            $this->service()->create($this->authorizedUser(), new Student(['branch_id' => 1]), $input);
            self::fail('An incomplete installment schedule must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('installments', $exception->errors());
        }
    }

    public function test_split_payment_methods_must_equal_the_amount_received(): void
    {
        $input = $this->validInput();
        $input['payment_modes'] = ['cash', 'upi'];
        $input['method_amounts'] = ['cash' => '10.00', 'upi' => '9.99'];

        try {
            $this->service()->create($this->authorizedUser(), new Student(['branch_id' => 1]), $input);
            self::fail('A mismatched split payment must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('method_amounts', $exception->errors());
        }
    }

    private function service(): FeeBillService
    {
        return new FeeBillService(new FeeBillAllocationService());
    }

    private function authorizedUser(): User
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('hasPermission')->with('fees.assign')->andReturnTrue();
        $user->shouldReceive('hasPermission')->with('payments.collect')->andReturnTrue();
        $user->shouldReceive('canAccessBranch')->with(1)->andReturnTrue();

        return $user;
    }

    /** @return array<string, mixed> */
    private function validInput(): array
    {
        return [
            'request_key' => 'f633d5d1-d63b-42a8-93f1-72b606a1fd17',
            'academic_year_id' => 1,
            'items' => [['fee_structure_id' => 1, 'amount' => '100.00']],
            'paid_amount' => '20.00',
            'payment_mode' => 'cash',
            'installments' => [['amount' => '80.00', 'due_date' => '2027-01-10']],
        ];
    }
}
