<?php

namespace Tests\Feature;

use App\Http\Controllers\PaymentController;
use App\Models\Student;
use App\Models\StudentFeeAssignment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FeeBillService;
use App\Services\FeeInstallmentLedger;
use App\Services\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/** Verifies the combined bill and payment against the existing fee ledger. */
class FeeBillLedgerTest extends TestCase
{
    public function test_billing_schedules_only_the_balance_and_keeps_prior_dues(): void
    {
        $this->migrateBillingSchema();
        $tenant = Tenant::query()->firstOrFail();
        app(TenantContext::class)->set($tenant);
        $tenantFields = ['tenant_id' => $tenant->id];
        $branchId = DB::table('branches')->insertGetId($tenantFields + ['name' => 'Campus', 'code' => 'MAIN']);
        $academicYear = ['branch_id' => $branchId, 'start_date' => '2026-04-01', 'end_date' => '2027-03-31'];
        $yearId = DB::table('academic_years')->insertGetId($tenantFields + $academicYear + ['name' => 'Current']);
        $priorYearId = DB::table('academic_years')->insertGetId($tenantFields + $academicYear + ['name' => 'Prior']);
        $studentId = DB::table('students')->insertGetId($tenantFields + [
            'branch_id' => $branchId, 'student_id' => 'ST-01', 'admission_number' => 'ADM-01',
            'first_name' => 'Sam', 'last_name' => 'Patel', 'phone' => '+91 (98765) 43210',
        ]);
        $guardianId = DB::table('guardians')->insertGetId($tenantFields + [
            'branch_id' => $branchId, 'first_name' => 'Guardian', 'phone' => '90000-12345',
        ]);
        DB::table('guardian_student')->insert(['guardian_id' => $guardianId, 'student_id' => $studentId]);
        DB::table('student_enrollments')->insert($tenantFields + [
            'student_id' => $studentId, 'branch_id' => $branchId, 'academic_year_id' => $yearId,
        ]);
        $plans = $tenantFields + ['branch_id' => $branchId, 'default_amount' => 100];
        $tuitionId = DB::table('fee_structures')->insertGetId($plans + ['name' => 'Tuition']);
        $transportId = DB::table('fee_structures')->insertGetId($plans + ['name' => 'Transport']);
        $oldComponentId = DB::table('fee_components')->insertGetId($tenantFields + [
            'fee_structure_id' => $tuitionId, 'student_id' => $studentId, 'academic_year_id' => $priorYearId,
            'name' => 'Outstanding tuition', 'amount' => 25,
        ]);
        $oldAssignmentId = DB::table('student_fee_assignments')->insertGetId($tenantFields + [
            'student_id' => $studentId, 'fee_component_id' => $oldComponentId, 'amount' => 25,
        ]);
        $actor = Mockery::mock(User::class)->makePartial();
        $actor->shouldReceive('hasPermission')->with('fees.assign')->andReturnTrue();
        $actor->shouldReceive('hasPermission')->with('payments.collect')->andReturnTrue();
        $actor->shouldReceive('canAccessBranch')->with($branchId)->andReturnTrue();
        $student = Student::query()->findOrFail($studentId);
        $service = app(FeeBillService::class);
        $input = [
            'request_key' => 'f633d5d1-d63b-42a8-93f1-72b606a1fd17',
            'academic_year_id' => $yearId,
            'items' => [
                ['fee_structure_id' => $tuitionId, 'amount' => '100.00'],
                ['fee_structure_id' => $transportId, 'amount' => '100.00'],
            ],
            'paid_amount' => '50.00',
            'payment_modes' => ['cash', 'upi'],
            'method_amounts' => ['cash' => '20.00', 'upi' => '30.00'],
            'installments' => [
                ['amount' => '70.00', 'due_date' => '2027-01-10'],
                ['amount' => '80.00', 'due_date' => '2027-02-10'],
            ],
        ];

        $result = $service->create($actor, $student, $input);

        self::assertSame('200.00', $result['bill']->total_amount);
        self::assertSame('50.00', $result['payment']->amount);
        self::assertNotNull($result['payment']->receipt);
        self::assertSame(2, $result['payment']->paymentTenders()->count());
        self::assertEquals(50, $result['payment']->allocations()->sum('amount'));
        self::assertEquals([70, 80], DB::table('fee_bill_installments')->orderBy('installment_number')->pluck('amount')->all());
        self::assertEquals(175, $student->feeAssignments()->get()->sum(fn ($assignment) => $assignment->balanceDue()));
        $this->assertDatabaseHas('student_fee_assignments', ['id' => $oldAssignmentId, 'status' => 'open', 'amount' => 25]);

        try {
            $service->create($actor, $student, $input);
            self::fail('A repeated bill request must be rejected.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('request_key', $exception->errors());
        }

        $this->assertDatabaseCount('fee_bills', 1);
        $this->assertDatabaseCount('payments', 1);

        $result['payment']->load('allocations.studentFeeAssignment.billLink.item.bill.installments');
        $receiptDocument = view('payments._receipt-document', ['payment' => $result['payment'], 'tenant' => $tenant])->render();
        self::assertStringContainsString('Fifty rupees only', $receiptDocument);
        self::assertStringContainsString('Particulars', $receiptDocument);
        self::assertStringContainsString('UPI', $receiptDocument);
        self::assertStringContainsString('₹30.00', $receiptDocument);
        self::assertStringContainsString('Initial payment', $receiptDocument);

        $ledger = app(FeeInstallmentLedger::class);
        $page = $ledger->page(StudentFeeAssignment::query(), null);
        self::assertSame(2, $page['rows']->total());
        self::assertSame(2, $page['summary']['total']);
        self::assertSame(150.0, $page['amounts']['billed']);
        self::assertSame(0.0, $page['amounts']['collected']);
        self::assertSame(150.0, $page['amounts']['due'] + $page['amounts']['overdue']);
        $billRows = $page['rows']->getCollection()->where('bill_reference', $result['bill']->reference);
        self::assertCount(2, $billRows);
        self::assertEquals(70, $billRows->firstWhere('bill_installment_number', 1)->balance);
        self::assertEquals(80, $billRows->firstWhere('bill_installment_number', 2)->balance);
        self::assertSame(0, $ledger->page(StudentFeeAssignment::query(), 'paid')['rows']->total());

        $referenceSearch = $ledger->page(StudentFeeAssignment::query(), null, substr($result['bill']->reference, 5));
        self::assertSame(2, $referenceSearch['rows']->total());
        self::assertEquals(80, $referenceSearch['rows']->firstWhere('bill_installment_number', 2)->balance);
        foreach (['Sam Patel', 'ST-01', 'ADM-01', '9876543210', '9000012345'] as $search) {
            self::assertSame(2, $ledger->page(StudentFeeAssignment::query(), null, $search)['rows']->total(), $search);
        }
        self::assertSame(0, $ledger->page(StudentFeeAssignment::query(), null, 'unknown name')['rows']->total());
        DB::table('fee_components')->where('id', $oldComponentId)->update(['installment_number' => 1]);
        self::assertSame(3, $ledger->page(StudentFeeAssignment::query(), null)['rows']->total());

        $actor->shouldReceive('hasPermission')->with('payments.view')->andReturnTrue();
        $actor->shouldReceive('accessibleBranchIds')->andReturn(collect([$branchId]));
        $receiptFilters = [
            'branch_id' => $branchId,
            'academic_year_id' => $yearId,
            'to_date' => $result['payment']->paid_at->toDateString(),
            'q' => $result['payment']->receipt->receipt_number,
        ];
        foreach (['upi' => 1, 'multiple' => 1, 'card' => 0] as $method => $expectedCount) {
            $request = Request::create('/payments/receipts', 'GET', $receiptFilters + ['payment_mode' => $method]);
            $request->setUserResolver(fn () => $actor);
            $view = app(PaymentController::class)->receipts($request);
            self::assertSame($expectedCount, $view->getData()['payments']->total());
            $amounts = $view->getData()['amounts'];
            self::assertSame(50.0 * $expectedCount, (float) $amounts->total);
            self::assertSame(50.0 * $expectedCount, (float) $amounts->average);
            self::assertSame(50.0 * $expectedCount, (float) $amounts->today);
        }
    }

    /** Run the real billing migrations on a dedicated in-memory connection. */
    private function migrateBillingSchema(): void
    {
        config(['database.default' => 'billing_test', 'database.connections.billing_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);

        $prefixes = [
            '0001_01_01_000000', '2026_10_28_1642', '2026_10_28_1652', '2026_10_28_165302', '2026_10_28_180000', '2026_10_29_000000',
            '2026_11_01_000000', '2026_11_03_000000', '2026_11_04_000000', '2026_12_08_000000', '2026_12_08_000001',
        ];
        foreach (glob(database_path('migrations/*.php')) as $file) {
            if (str_starts_with(basename($file), '2026_11_01_000000')) {
                // The historical MySQL backfill has no rows to update on this test connection.
                Schema::table('fee_structures', fn (Blueprint $table) => $table->foreignId('academic_year_id')->nullable()->change());
                Schema::table('fee_components', function (Blueprint $table): void {
                    $table->foreignId('student_id')->nullable()->constrained()->cascadeOnDelete();
                    $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete();
                });
            } elseif (Str::startsWith(basename($file), $prefixes)) {
                (require $file)->up();
            }
        }
    }
}
