@extends('layouts.app')

@section('content')
    <x-admin.page-header
        title="Fee Installments List"
        description="Track scheduled installments, amounts paid, and remaining balances."
    >
        <x-slot:actions>
            <a class="btn btn-outline-primary" href="{{ route('fees.structures.index') }}">
                <i class="fa-solid fa-layer-group mr-1" aria-hidden="true"></i>
                Fee plans
            </a>
        </x-slot:actions>
    </x-admin.page-header>

    <div class="admin-card fee-assignment-filter-card">
        <form method="get" action="{{ route('fees.assignments.index') }}" class="form-row align-items-end js-filter-form" aria-label="Fee installment filters">
            @if (filled($filters['q'] ?? null))
                <input type="hidden" name="q" value="{{ $filters['q'] }}">
            @endif
            @if (! auth()->user()->currentBranchId())
                <div class="form-group col-md-6 col-xl-3">
                    <label for="assignment-branch">Branch</label>
                    <select id="assignment-branch" name="branch_id" class="form-control">
                        <option value="">All accessible branches</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(($filters['branch_id'] ?? null) == $branch->id)>
                                {{ $branch->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div class="form-group col-md-6 col-xl-3">
                <label for="assignment-year">Academic year</label>
                <select id="assignment-year" name="academic_year_id" class="form-control">
                    <option value="">All academic years</option>
                    @foreach ($years as $year)
                        <option value="{{ $year->id }}" @selected(($filters['academic_year_id'] ?? null) == $year->id)>
                            {{ $year->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group col-md-6 col-xl-3">
                <label for="assignment-status">Payment status</label>
                <select id="assignment-status" name="status" class="form-control">
                    <option value="">All statuses</option>
                    @foreach (['open' => 'Due', 'partial' => 'Part paid', 'paid' => 'Paid', 'overdue' => 'Overdue'] as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group col-md-6 col-xl-3">
                <label for="assignment-due-from">Due from</label>
                <input
                    class="form-control js-datepicker"
                    type="text"
                    id="assignment-due-from"
                    name="due_from"
                    value="{{ isset($filters['due_from']) ? \Carbon\Carbon::parse($filters['due_from'])->format('d/m/Y') : '' }}"
                    placeholder="DD/MM/YYYY"
                    autocomplete="off"
                >
            </div>

            <div class="form-group col-md-6 col-xl-3">
                <label for="assignment-due-to">Due to</label>
                <input
                    class="form-control js-datepicker"
                    type="text"
                    id="assignment-due-to"
                    name="due_to"
                    value="{{ isset($filters['due_to']) ? \Carbon\Carbon::parse($filters['due_to'])->format('d/m/Y') : '' }}"
                    placeholder="DD/MM/YYYY"
                    autocomplete="off"
                >
            </div>

            <div class="form-group col-md-6 col-xl-3 fee-assignment-filter-actions">
                <button class="btn btn-primary" type="submit">
                    <i class="fa-solid fa-filter mr-1" aria-hidden="true"></i>
                    Apply filters
                </button>
                <a class="btn btn-outline-secondary" href="{{ route('fees.assignments.index', \Illuminate\Support\Arr::only($filters, ['q'])) }}">Clear filters</a>
            </div>
        </form>
    </div>

    <section class="fee-assignment-summary installment-summary" aria-label="Installment counts">
        <x-admin.stat-card label="Installments" :value="number_format($summary['total'])" tone="primary" icon="fa-list-check" />
        <x-admin.stat-card label="Due" :value="number_format($summary['due'])" tone="warning" icon="fa-hourglass-half" />
        <x-admin.stat-card label="Part paid" :value="number_format($summary['partial'])" tone="info" icon="fa-coins" />
        <x-admin.stat-card label="Paid" :value="number_format($summary['paid'])" tone="success" icon="fa-circle-check" />
        <x-admin.stat-card label="Overdue" :value="number_format($summary['overdue'])" tone="danger" icon="fa-triangle-exclamation" />
    </section>

    <section class="fee-assignment-summary installment-summary installment-amounts" aria-label="Installment amounts">
        <x-admin.stat-card label="Total billed" :value="'₹'.number_format($amounts['billed'], 2)" tone="primary" icon="fa-file-invoice" />
        <x-admin.stat-card label="Unpaid due" :value="'₹'.number_format($amounts['due'], 2)" tone="warning" icon="fa-hourglass-half" />
        <x-admin.stat-card label="Part-paid balance" :value="'₹'.number_format($amounts['partial'], 2)" tone="info" icon="fa-coins" />
        <x-admin.stat-card label="Total collected" :value="'₹'.number_format($amounts['collected'], 2)" tone="success" icon="fa-circle-check" />
        <x-admin.stat-card label="Overdue balance" :value="'₹'.number_format($amounts['overdue'], 2)" tone="danger" icon="fa-triangle-exclamation" />
    </section>

    <section class="admin-card fee-assignment-ledger" aria-labelledby="fee-assignment-ledger-title">
        <div class="fee-assignment-ledger-heading installment-ledger-heading">
            <div>
                <h3 id="fee-assignment-ledger-title">Installment ledger</h3>
                <p>Showing {{ $installments->firstItem() ?? 0 }}–{{ $installments->lastItem() ?? 0 }} of {{ number_format($installments->total()) }} entries</p>
            </div>
        <form method="get" action="{{ route('fees.assignments.index') }}" class="receipt-search-form installment-search-form" role="search" aria-label="Search fee installments">
            @foreach (\Illuminate\Support\Arr::except($filters, ['q', 'student_id']) as $field => $value)
                @if (filled($value))
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endif
            @endforeach
            <label for="assignment-search" class="sr-only">Search by bill, student, or mobile</label>
            <div class="receipt-search-controls">
                <input type="search" id="assignment-search" name="q" class="form-control" value="{{ $filters['q'] ?? '' }}"
                    placeholder="Bill reference, student name, ID, or mobile" maxlength="120" autocomplete="off">
                    <button type="submit" class="btn btn-primary receipt-search-button"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><span>Search</span></button>
                    @if (filled($filters['q'] ?? null))
                        <a class="btn btn-outline-secondary" href="{{ route('fees.assignments.index', \Illuminate\Support\Arr::except($filters, ['q', 'student_id'])) }}">Clear search</a>
                    @endif
            </div>
        </form>
        </div>

        <x-admin.table class="fee-assignment-table installment-ledger-table">
            <thead>
                <tr>
                    <th scope="col">Student</th>
                    <th scope="col">Bill / academic year</th>
                    <th scope="col">Installment</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th scope="col" class="text-right">Paid</th>
                    <th scope="col" class="text-right">Balance</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($installments as $installment)
                    @php
                        $assignment = $installment->assignment;
                        $balance = (float) $installment->balance;
                        $paid = (float) $installment->paid;
                        $dueDate = $installment->due_date ? \Carbon\Carbon::parse($installment->due_date) : null;
                        $academicYearId = $assignment->component?->academic_year_id
                            ?? $assignment->component?->structure?->academic_year_id;
                        $yearName = $assignment->component?->academicYear?->name ?? $assignment->component?->structure?->academicYear?->name;
                        [$statusLabel, $statusTone] = match ($installment->payment_status) {
                            'paid' => ['Paid', 'success'],
                            'partial' => ['Part paid', 'warning'],
                            'overdue' => ['Overdue', 'danger'],
                            default => ['Due', 'slate'],
                        };
                    @endphp
                    <tr>
                        <td>
                            <a class="fee-ledger-student" href="{{ route('students.show', $assignment->student) }}">
                                {{ $assignment->student?->first_name }} {{ $assignment->student?->last_name }}
                            </a>
                            <span class="fee-ledger-meta">
                                {{ $assignment->student?->student_id }} · {{ $assignment->student?->branch?->name }}
                            </span>
                        </td>
                        <td>
                            <span class="fee-ledger-primary text-break">{{ $installment->bill_reference ?? $assignment->component?->structure?->name ?? 'Fee plan' }}</span>
                            <span class="fee-ledger-meta">
                                {{ $yearName ?? '—' }}
                                @if (! $installment->bill_reference) · Legacy fee @endif
                            </span>
                        </td>
                        <td>
                            <span class="fee-ledger-primary">
                                Installment {{ $installment->bill_installment_number ?? $assignment->component?->installment_number }}
                            </span>
                            @if (! $installment->bill_reference)
                                <span class="fee-ledger-meta">{{ $assignment->component?->name }}</span>
                            @endif
                            <span class="fee-ledger-meta">Due {{ $dueDate?->format('d M Y') ?? 'date not set' }}</span>
                        </td>
                        <td class="text-right text-nowrap">₹{{ number_format($installment->amount, 2) }}</td>
                        <td class="text-right text-nowrap">₹{{ number_format($paid, 2) }}</td>
                        <td class="fee-ledger-balance text-right">₹{{ number_format($balance, 2) }}</td>
                        <td>
                            <x-admin.badge :tone="$statusTone">{{ $statusLabel }}</x-admin.badge>
                        </td>
                        <td class="fee-ledger-actions text-right">
                            @if (($balance > 0 && auth()->user()->hasPermission('payments.collect')) || ! $installment->bill_reference)
                            <x-admin.dropdown label="Actions" :portal="true">
                            @if ($balance > 0 && $installment->bill_installment_id && auth()->user()->hasPermission('payments.collect'))
                                <button type="button" class="dropdown-item" data-open-fee-modal="{{ route('students.fees.collect-modal', ['student' => $assignment->student_id, 'due_year' => $academicYearId, 'due_branch' => $assignment->component?->structure?->branch_id, 'bill_installment' => $installment->bill_installment_id]) }}"><i class="fa-solid fa-wallet" aria-hidden="true"></i><span>Collect</span></button>
                            @elseif ($balance > 0 && ! $installment->bill_reference && auth()->user()->hasPermission('payments.collect'))
                                <a
                                    class="dropdown-item"
                                    href="{{ route('payments.create', ['student_id' => $assignment->student_id, 'academic_year_id' => $academicYearId, 'student_fee_assignment_id' => $assignment->id]) }}"
                                >
                                    <i class="fa-solid fa-wallet" aria-hidden="true"></i><span>Collect</span>
                                </a>
                            @endif
                            @if (! $installment->bill_reference)
                                <a class="dropdown-item" href="{{ route('students.fees.create', $assignment->student) }}"><i class="fa-solid fa-gear" aria-hidden="true"></i><span>Manage</span></a>
                                <button class="dropdown-item" type="button" data-toggle="modal" data-target="#adjust-installment-{{ $assignment->id }}"><i class="fa-solid fa-sliders" aria-hidden="true"></i><span>Adjust</span></button>
                            @endif
                            </x-admin.dropdown>
                            @else
                                <span class="fee-ledger-settled">Settled</span>
                            @endif
                            @if (! $installment->bill_reference)
                            <div class="modal fade" id="adjust-installment-{{ $assignment->id }}" tabindex="-1" role="dialog" aria-labelledby="adjust-title-{{ $assignment->id }}" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered" role="document">
                                    <form class="modal-content text-left" method="post" action="{{ route('fees.assignments.update', $assignment) }}">
                                    @csrf
                                    @method('put')
                                    <div class="modal-header"><h2 class="modal-title h5" id="adjust-title-{{ $assignment->id }}">Adjust installment</h2><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>
                                    <div class="modal-body">
                                    <label for="discount-{{ $assignment->id }}">Discount</label>
                                    <input
                                        id="discount-{{ $assignment->id }}"
                                        class="form-control form-control-sm"
                                        name="discount"
                                        type="number"
                                        min="0"
                                        max="{{ $assignment->amount }}"
                                        step="0.01"
                                        value="{{ $assignment->discount }}"
                                    >
                                    <label for="late-fee-{{ $assignment->id }}">Late fee</label>
                                    <input
                                        id="late-fee-{{ $assignment->id }}"
                                        class="form-control form-control-sm"
                                        name="late_fee"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value="{{ $assignment->late_fee }}"
                                    >
                                    </div>
                                    <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save adjustment</button></div>
                                    </form>
                                </div>
                            </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <span class="empty-state-mark"><i class="fa-solid fa-receipt" aria-hidden="true"></i></span>
                                <h3>No installments found</h3>
                                @if (collect($filters)->filter()->isNotEmpty())
                                    <p>Try a different search or clear your filters.</p>
                                @else
                                    <p>Installments appear here after they are scheduled in Collect Fee.</p>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </x-admin.table>

        @if ($installments->hasPages())
            <div class="fee-assignment-pagination"><x-admin.pagination :paginator="$installments" /></div>
        @endif
    </section>
    @include('students.partials.fee-modals')
@endsection
