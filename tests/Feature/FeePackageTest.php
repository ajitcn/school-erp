<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\FeeStructure;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class FeePackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_create_a_package_of_campus_fee_plans(): void
    {
        [$owner, $tenant, $branch] = $this->campus('A');
        $plan = FeeStructure::create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => 'Tuition', 'default_amount' => 500, 'is_active' => true]);

        $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])->post(route('fees.packages.store'), [
            'branch_id' => $branch->id,
            'name' => 'Annual package',
            'plans' => [$plan->id],
        ])->assertRedirect(route('fees.packages.index'));

        $this->assertDatabaseHas('fee_packages', ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => 'Annual package']);
        $this->assertDatabaseHas('fee_package_items', ['fee_structure_id' => $plan->id]);
    }

    public function test_package_rejects_a_plan_from_another_tenant(): void
    {
        [$owner, $tenant, $branch] = $this->campus('A');
        [, $otherTenant, $otherBranch] = $this->campus('B');
        $otherPlan = FeeStructure::create(['tenant_id' => $otherTenant->id, 'branch_id' => $otherBranch->id, 'name' => 'Other fee', 'default_amount' => 500, 'is_active' => true]);
        app(TenantContext::class)->clear();

        $this->actingAs($owner)->withSession(['tenant_id' => $tenant->id])->post(route('fees.packages.store'), [
            'branch_id' => $branch->id,
            'name' => 'Invalid package',
            'plans' => [$otherPlan->id],
        ])->assertSessionHasErrors('plans');

        $this->assertDatabaseMissing('fee_packages', ['tenant_id' => $tenant->id, 'name' => 'Invalid package']);
    }

    private function campus(string $suffix): array
    {
        $user = User::factory()->create(['is_active' => true]);
        $tenant = Tenant::create(['institution_name' => 'School '.$suffix, 'institution_type' => 'school', 'email' => 'school'.$suffix.'@example.test', 'status' => 'trial', 'registration_status' => 'approved', 'trial_ends_at' => now()->addDays(10)]);
        $tenant->users()->attach($user->id, ['role' => 'owner', 'is_active' => true, 'joined_at' => now()]);
        app(TenantContext::class)->set($tenant);
        $branch = Branch::create(['tenant_id' => $tenant->id, 'name' => 'Campus '.$suffix, 'code' => $suffix, 'is_active' => true]);

        return [$user, $tenant, $branch];
    }
}
