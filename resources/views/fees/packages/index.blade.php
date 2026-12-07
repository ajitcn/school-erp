@extends('layouts.app')

@section('content')
    <x-admin.page-header title="Fee packages" description="Group fee plans to add them to students more quickly.">
        <x-slot:actions>
            @if (auth()->user()->hasPermission('fees.plan.create'))
                <button class="btn btn-primary" type="button" data-toggle="collapse" data-target="#package-form" aria-controls="package-form" aria-expanded="{{ $editing || $errors->any() ? 'true' : 'false' }}">Create package</button>
            @endif
        </x-slot:actions>
    </x-admin.page-header>

    @if ($editing || auth()->user()->hasPermission('fees.plan.create'))
        <section id="package-form" class="collapse {{ $editing || $errors->any() ? 'show' : '' }} mb-4">
            <x-admin.card>
                <h2 class="h5">{{ $editing ? 'Edit package' : 'Create package' }}</h2>
                <p class="text-muted">Choose a campus and its fee plans. Year and class are optional.</p>
                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
                @endif
                <form method="post" action="{{ $editing ? route('fees.packages.update', $editing) : route('fees.packages.store') }}">
                    @csrf
                    @if ($editing) @method('PUT') @endif
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="package-name">Package name</label>
                            <input id="package-name" name="name" class="form-control" maxlength="150" value="{{ old('name', $editing?->name) }}" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="package-branch">Campus</label>
                            <select id="package-branch" name="branch_id" class="form-control" required>
                                <option value="">Choose campus</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected(old('branch_id', $editing?->branch_id ?? auth()->user()->currentBranchId()) == $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="package-year">Academic year (optional)</label>
                            <select id="package-year" name="academic_year_id" class="form-control" data-package-filter>
                                <option value="">Any academic year</option>
                                @foreach ($years as $year)<option value="{{ $year->id }}" data-branch="{{ $year->branch_id }}" @selected(old('academic_year_id', $editing?->academic_year_id) == $year->id)>{{ $year->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="package-class">Class (optional)</label>
                            <select id="package-class" name="school_class_id" class="form-control" data-package-filter>
                                <option value="">Any class</option>
                                @foreach ($classes as $class)<option value="{{ $class->id }}" data-branch="{{ $class->branch_id }}" data-year="{{ $class->academic_year_id }}" @selected(old('school_class_id', $editing?->school_class_id) == $class->id)>{{ $class->name }}</option>@endforeach
                            </select>
                        </div>
                        <div class="form-group col-12">
                            <label for="package-plans">Fee plans</label>
                            <select id="package-plans" name="plans[]" class="form-control bt-select fee-package-picker" data-live-search="true" title="Choose fee plans" multiple required data-package-filter aria-describedby="package-plans-help">
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->id }}" data-branch="{{ $plan->branch_id }}" data-year="{{ $plan->academic_year_id }}" data-class="{{ $plan->school_class_id }}" @selected(in_array($plan->id, old('plans', $editing?->plans->modelKeys() ?? [])))>{{ $plan->name }} · ₹{{ number_format($plan->default_amount, 2) }}</option>
                                @endforeach
                            </select>
                            <small id="package-plans-help" class="form-text text-muted" aria-live="polite">Choose a campus to see available fee plans.</small>
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit">{{ $editing ? 'Save changes' : 'Create package' }}</button>
                    @if ($editing)<a class="btn btn-outline-secondary" href="{{ route('fees.packages.index') }}">Cancel</a>@endif
                </form>
            </x-admin.card>
        </section>
    @endif

    <x-admin.card padding="false">
        <div class="card-header"><h2 class="h5 mb-0">Available packages</h2></div>
        <x-admin.table>
            <thead><tr><th>Package</th><th>Campus / group</th><th>Fee plans</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                @forelse ($packages as $package)
                    <tr>
                        <td><strong>{{ $package->name }}</strong></td>
                        <td>{{ $package->branch?->name }}<small class="d-block text-muted">{{ $package->academicYear?->name ?? 'Any year' }} · {{ $package->schoolClass?->name ?? 'Any class' }}</small></td>
                        <td>{{ $package->plans->pluck('name')->join(', ') }}</td>
                        <td>{{ $package->is_active ? 'Active' : 'Inactive' }}</td>
                        <td>
                            @if (auth()->user()->hasPermission('fees.plan.edit'))
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('fees.packages.index', ['edit' => $package->id]) }}">Edit</a>
                                <form class="d-inline" method="post" action="{{ route('fees.packages.toggle', $package) }}">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">{{ $package->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted">No fee packages yet.</td></tr>
                @endforelse
            </tbody>
        </x-admin.table>
        @if ($packages->hasPages())
            <div class="p-3"><x-admin.pagination :paginator="$packages" /></div>
        @endif
    </x-admin.card>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const branch = document.getElementById('package-branch');
            const year = document.getElementById('package-year');
            const schoolClass = document.getElementById('package-class');
            const plans = document.getElementById('package-plans');
            const help = document.getElementById('package-plans-help');
            if (!branch || !year || !schoolClass || !plans) return;
            function updateOptions() {
                const picker = window.jQuery ? jQuery(plans) : null;
                if (picker && picker.data('selectpicker')) {
                    picker.selectpicker('destroy');
                }
                [year, schoolClass, plans].forEach(function (select) {
                    Array.from(select.options).forEach(function (option) {
                        if (!option.value) return;
                        const allowed = option.dataset.branch === branch.value
                            && (select === year || !year.value || !option.dataset.year || option.dataset.year === year.value)
                            && (select !== plans || !schoolClass.value || !option.dataset.class || option.dataset.class === schoolClass.value);
                        option.disabled = !allowed;
                        option.hidden = !allowed;
                        if (!allowed) option.selected = false;
                    });
                });
                if (window.initBtSelect) window.initBtSelect(plans);
                const count = Array.from(plans.options).filter(option => !option.disabled).length;
                help.textContent = !branch.value
                    ? 'Choose a campus to see available fee plans.'
                    : count ? count + ' fee plan' + (count === 1 ? '' : 's') + ' available. Choose one or more.' : 'No active fee plans with an amount match this selection.';
            }
            branch.addEventListener('change', updateOptions);
            year.addEventListener('change', updateOptions);
            schoolClass.addEventListener('change', updateOptions);
            updateOptions();
        });
    </script>
@endsection
