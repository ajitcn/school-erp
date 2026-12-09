@extends('layouts.app')

@section('content')
    <x-admin.page-header title="Paid receipts" />

    <div class="admin-card fee-assignment-filter-card">
        <form method="get" action="{{ route('payments.receipts.index') }}" class="form-row align-items-end js-filter-form" aria-label="Receipt filters">
            @if ($search !== '')
                <input type="hidden" name="q" value="{{ $search }}">
            @endif
            <div class="form-group col-md-6 col-xl-4">
                <label for="receipt-branch">Branch</label>
                <select id="receipt-branch" name="branch_id" class="form-control">
                    <option value="">All accessible branches</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>{{ $branch->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-6 col-xl-4">
                <label for="receipt-year">Academic year</label>
                <select id="receipt-year" name="academic_year_id" class="form-control">
                    <option value="">All academic years</option>
                    @foreach ($years as $year)
                        <option value="{{ $year->id }}" @selected(($filters['academic_year_id'] ?? null) == $year->id)>
                            {{ $year->name }}{{ $year->branch ? ' · '.$year->branch->name : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-6 col-xl-4">
                <label for="receipt-method">Payment method</label>
                <select id="receipt-method" name="payment_mode" class="form-control">
                    <option value="">All payment methods</option>
                    @foreach ($methods as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['payment_mode'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @foreach (['from_date' => 'Paid from', 'to_date' => 'Paid to'] as $field => $label)
                <div class="form-group col-md-6 col-xl-4">
                    <label for="receipt-{{ $field }}">{{ $label }}</label>
                    <input id="receipt-{{ $field }}" name="{{ $field }}" type="text" class="form-control js-datepicker"
                        value="{{ $filters[$field] ?? '' }}" placeholder="DD/MM/YYYY" autocomplete="off">
                </div>
            @endforeach
            <div class="form-group col-md-6 col-xl-4 fee-assignment-filter-actions">
                <button class="btn btn-primary" type="submit">Apply filters</button>
                <a class="btn btn-outline-secondary" href="{{ route('payments.receipts.index', $search === '' ? [] : ['q' => $search]) }}">Clear filters</a>
            </div>
        </form>
    </div>

    <section class="dashboard-metrics payment-dashboard-metrics receipt-amounts" aria-label="Receipt amounts">
        <x-admin.stat-card label="Total receipted" :value="'₹'.number_format((float) $amounts->total, 2)" tone="primary" icon="fa-wallet" />
        <x-admin.stat-card label="Receipted today" :value="'₹'.number_format((float) $amounts->today, 2)" tone="success" icon="fa-calendar-check" />
        <x-admin.stat-card label="Average receipt" :value="'₹'.number_format((float) $amounts->average, 2)" tone="purple" icon="fa-receipt" />
    </section>

    <section class="admin-card fee-assignment-ledger" aria-labelledby="receipt-ledger-title">
        <div class="fee-assignment-ledger-heading receipt-ledger-heading">
            <div>
                <h2 id="receipt-ledger-title" class="h5 mb-1">Receipt history</h2>
                <p>{{ number_format($payments->total()) }} {{ Str::plural('receipt', $payments->total()) }}</p>
            </div>
            <form method="get" action="{{ route('payments.receipts.index') }}" role="search" aria-label="Search receipts" class="receipt-search-form">
                @foreach (\Illuminate\Support\Arr::except($filters, ['q']) as $field => $value)
                    @if (filled($value))
                        <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                    @endif
                @endforeach
                <label for="receipt-search" class="sr-only">Search receipts or students</label>
                <div class="receipt-search-controls">
                    <input id="receipt-search" type="search" name="q" value="{{ $search }}" class="form-control"
                        placeholder="Receipt, student, or mobile" maxlength="120">
                        <button class="btn btn-primary receipt-search-button" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Search</span></button>
                        @if ($search !== '')
                            <a class="btn btn-outline-secondary" href="{{ route('payments.receipts.index', \Illuminate\Support\Arr::except($filters, ['q'])) }}">Clear</a>
                        @endif
                </div>
            </form>
        </div>
        <x-admin.table class="fee-assignment-table receipt-history-table">
            <thead>
                <tr>
                    <th scope="col">Receipt</th>
                    <th scope="col">Student</th>
                    <th scope="col">Paid on</th>
                    <th scope="col">Method</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th scope="col" class="text-right">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td>
                            <span class="fee-ledger-primary text-break">{{ $payment->receipt?->receipt_number }}</span>
                            <span class="fee-ledger-meta">{{ $payment->branch?->name ?? '—' }}@if ($payment->academicYear) · {{ $payment->academicYear->name }}@endif</span>
                        </td>
                        <td>
                            <span class="fee-ledger-primary">{{ $payment->student?->first_name }} {{ $payment->student?->last_name }}</span>
                            <span class="fee-ledger-meta">{{ $payment->student?->student_id }}</span>
                        </td>
                        <td class="text-nowrap">{{ $payment->paid_at?->format('d M Y, h:i A') }}</td>
                        <td>
                            @if ($payment->payment_mode === 'multiple' && $payment->paymentTenders->isNotEmpty())
                                {{ $payment->paymentTenders->map(fn ($tender) => $methods[$tender->payment_mode] ?? ucfirst($tender->payment_mode))->unique()->implode(' · ') }}
                            @else
                                {{ $methods[$payment->payment_mode] ?? ucfirst(str_replace('_', ' ', $payment->payment_mode)) }}
                            @endif
                        </td>
                        <td class="fee-ledger-balance text-right text-nowrap">₹{{ number_format((float) $payment->amount, 2) }}</td>
                        <td class="text-right text-nowrap">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('payments.receipt', $payment) }}">View receipt</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-admin.empty-state title="No receipts found"
                                :description="array_filter($filters) ? 'Try a different search or clear your filters.' : 'Issued receipts appear here after a payment is recorded.'" />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </x-admin.table>
        @if ($payments->hasPages())
            <div class="fee-assignment-pagination">
                <x-admin.pagination :paginator="$payments" />
            </div>
        @endif
    </section>
@endsection
