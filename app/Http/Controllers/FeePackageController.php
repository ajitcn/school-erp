<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\FeePackage;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Services\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Manages reusable fee packages within the active tenant and accessible campuses. */
class FeePackageController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (! Schema::hasTable('fee_packages') || ! Schema::hasTable('fee_package_items')) {
            return redirect()->route('fees.structures.index')->with('error', 'Fee packages require the latest database migration. Run php artisan migrate.');
        }
        $branches = $request->user()->accessibleBranchIds();
        $editing = null;
        if ($request->filled('edit')) {
            $editing = FeePackage::query()->with('plans')->findOrFail($request->integer('edit'));
            abort_unless($request->user()->canAccessBranch($editing->branch_id), 403);
        }

        return view('fees.packages.index', [
            'packages' => FeePackage::query()->with(['branch', 'academicYear', 'schoolClass', 'plans'])
                ->when($branches !== null, fn ($query) => $query->whereIn('branch_id', $branches))
                ->orderBy('name')->paginate(20),
            'branches' => Branch::query()->where('is_active', true)->when($branches !== null, fn ($q) => $q->whereIn('id', $branches))->orderBy('name')->get(),
            'years' => AcademicYear::query()->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))->orderBy('name')->get(),
            'classes' => SchoolClass::query()->where('is_active', true)->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))->orderBy('name')->get(),
            'plans' => FeeStructure::query()->where('is_active', true)->where('default_amount', '>', 0)->when($branches !== null, fn ($q) => $q->whereIn('branch_id', $branches))->orderBy('name')->get(),
            'editing' => $editing,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->savePackage($request);

        return redirect()->route('fees.packages.index')->with('success', 'Fee package created.');
    }

    public function update(Request $request, FeePackage $feePackage): RedirectResponse
    {
        abort_unless($request->user()->canAccessBranch($feePackage->branch_id), 403);
        $this->savePackage($request, $feePackage);

        return redirect()->route('fees.packages.index')->with('success', 'Fee package updated.');
    }

    public function toggle(Request $request, FeePackage $feePackage): RedirectResponse
    {
        abort_unless($request->user()->canAccessBranch($feePackage->branch_id), 403);
        $feePackage->update(['is_active' => ! $feePackage->is_active]);

        return back()->with('success', $feePackage->is_active ? 'Fee package activated.' : 'Fee package deactivated.');
    }

    /** Validate the whole package against the current campus and save it atomically. */
    private function savePackage(Request $request, ?FeePackage $package = null): void
    {
        $tenantId = app(TenantContext::class)->id();
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:150', Rule::unique('fee_packages')->where('tenant_id', $tenantId)->where('branch_id', $request->integer('branch_id'))->ignore($package?->id)],
            'academic_year_id' => ['nullable', 'integer'],
            'school_class_id' => ['nullable', 'integer'],
            'plans' => ['required', 'array', 'min:1', 'max:100'],
            'plans.*' => ['required', 'integer', 'distinct'],
        ]);
        $branch = Branch::query()->where('is_active', true)->findOrFail($data['branch_id']);
        abort_unless($request->user()->canAccessBranch($branch->id), 403);
        if (! empty($data['academic_year_id']) && ! AcademicYear::query()->where('branch_id', $branch->id)->whereKey($data['academic_year_id'])->exists()) {
            throw ValidationException::withMessages(['academic_year_id' => 'Choose an academic year from this campus.']);
        }
        if (! empty($data['school_class_id']) && ! SchoolClass::query()->where('branch_id', $branch->id)->where('is_active', true)
            ->when($data['academic_year_id'] ?? null, fn ($q, $id) => $q->where('academic_year_id', $id))
            ->whereKey($data['school_class_id'])->exists()) {
            throw ValidationException::withMessages(['school_class_id' => 'Choose an active class from this campus and academic year.']);
        }
        $plans = FeeStructure::query()->where('branch_id', $branch->id)->where('is_active', true)->where('default_amount', '>', 0)->whereIn('id', $data['plans'])->get();
        if ($plans->count() !== count($data['plans'])) {
            throw ValidationException::withMessages(['plans' => 'Choose active, priced fee plans from this campus.']);
        }
        foreach ($plans as $plan) {
            if ((! empty($data['academic_year_id']) && $plan->academic_year_id && (int) $plan->academic_year_id !== (int) $data['academic_year_id'])
                || (! empty($data['school_class_id']) && $plan->school_class_id && (int) $plan->school_class_id !== (int) $data['school_class_id'])) {
                throw ValidationException::withMessages(['plans' => 'A selected fee plan does not match the package year or class.']);
            }
        }
        DB::transaction(function () use ($package, $data, $branch): void {
            $package ??= new FeePackage();
            $package->fill(['branch_id' => $branch->id, 'name' => trim($data['name']), 'academic_year_id' => $data['academic_year_id'] ?? null, 'school_class_id' => $data['school_class_id'] ?? null]);
            $package->save();
            $package->plans()->sync($data['plans']);
        });
    }
}
