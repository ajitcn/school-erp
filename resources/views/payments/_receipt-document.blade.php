@php
    $student = $payment->student;
    $enrollment = $student?->enrollments->first();
    $branch = $payment->branch;
    $institutionName = $tenant?->institution_name ?? $branch?->name ?? 'Institution';
    $address = $tenant?->address ?: $branch?->address;
    $phone = $tenant?->phone ?: $branch?->phone;
    $group = collect([$enrollment?->schoolClass?->name, $enrollment?->section?->name, $enrollment?->course?->name, $enrollment?->semester?->name])->filter()->implode(' · ');
    $terms = $payment->allocations->map(function ($allocation) {
        $assignment = $allocation->studentFeeAssignment;
        $number = $assignment?->component?->installment_number;
        if ($number) {
            return 'Installment '.$number;
        }
        $billLink = $assignment?->relationLoaded('billLink') ? $assignment->billLink : null;
        if ($billLink && $billLink->item?->bill?->installments->isNotEmpty()) {
            return 'Initial payment';
        }

        return 'Full payment';
    })->unique()->values()->implode(', ');
    $terms = $terms !== '' ? $terms : 'Payment';
    $cancelled = $payment->receipt?->status === 'cancelled';
    $methodName = fn ($method) => $method === 'upi' ? 'UPI' : ucfirst(str_replace('_', ' ', $method));
@endphp

<article class="fee-receipt-document" aria-labelledby="receipt-title">
    <header class="fee-receipt-letterhead">
        @if ($tenant?->logo)
            <img src="{{ asset('storage/'.$tenant->logo) }}" alt="{{ $institutionName }} logo" class="fee-receipt-logo">
        @endif
        <p class="fee-receipt-institution">{{ $institutionName }}</p>
        @if ($address)
            <p class="fee-receipt-address">{{ $address }}</p>
        @endif
        @if ($phone)
            <p>Phone {{ $phone }}</p>
        @endif
    </header>

    <h1 id="receipt-title" class="fee-receipt-title">Fee receipt @if ($payment->academicYear) [AY {{ $payment->academicYear->name }}] @endif</h1>
    <div class="fee-receipt-details">
        <div class="fee-receipt-student">
            @if (($showStudentPhoto ?? false) && $student?->photo_path)
                <img class="fee-receipt-photo" src="{{ route('students.photo', $student) }}" alt="Student photo">
            @endif
            <dl>
                <div><dt>Student</dt><dd>{{ $student?->first_name }} {{ $student?->last_name }}</dd></div>
                @if ($student?->student_id)
                    <div><dt>Student ID</dt><dd>{{ $student->student_id }}</dd></div>
                @endif
                @if ($group !== '')
                    <div><dt>Class / course</dt><dd>{{ $group }}</dd></div>
                @endif
                @if (filled($enrollment?->roll_number))
                    <div><dt>Roll no.</dt><dd>{{ $enrollment->roll_number }}</dd></div>
                @endif
                @if ($branch)
                    <div><dt>Branch</dt><dd>{{ $branch->name }}</dd></div>
                @endif
            </dl>
        </div>
        <dl class="fee-receipt-metadata">
            <div><dt>Receipt no.</dt><dd>{{ $payment->receipt?->receipt_number ?? $payment->transaction_reference }}</dd></div>
            <div><dt>Date</dt><dd>{{ $payment->paid_at?->format('d M Y') ?? '—' }}</dd></div>
            <div><dt>Term(s)</dt><dd>{{ $terms }}</dd></div>
            <div><dt>Status</dt><dd>{{ $cancelled ? 'Cancelled' : ucfirst($payment->status) }}</dd></div>
        </dl>
    </div>

    <table class="fee-receipt-table" aria-label="Fee particulars">
        <thead>
            <tr><th scope="col">Sr. No.</th><th scope="col">Particulars</th><th scope="col" class="fee-receipt-money">Amount</th></tr>
        </thead>
        <tbody>
            @forelse ($payment->allocations as $allocation)
                @php($component = $allocation->studentFeeAssignment?->component)
                <tr>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $component?->structure?->name ?? $component?->name ?? 'Student fee' }}
                        @if ($component?->installment_number || ($component?->academicYear && $component->academic_year_id !== $payment->academic_year_id))
                            <small>{{ $component->installment_number ? 'Installment '.$component->installment_number : '' }} {{ $component->academicYear?->name }}</small>
                        @endif
                    </td>
                    <td class="fee-receipt-money">₹{{ number_format((float) $allocation->amount, 2) }}</td>
                </tr>
            @empty
                <tr><td>1</td><td>Payment received</td><td class="fee-receipt-money">₹{{ number_format((float) $payment->amount, 2) }}</td></tr>
            @endforelse
        </tbody>
        <tbody class="fee-receipt-total">
            <tr><th scope="row" colspan="2">Total paid</th><td class="fee-receipt-money">₹{{ number_format((float) $payment->amount, 2) }}</td></tr>
            <tr><td colspan="3"><strong>In words</strong> {{ app(\App\Services\ReceiptAmountInWords::class)->format($payment->amount) }}</td></tr>
        </tbody>
    </table>

    <section class="fee-receipt-payment" aria-labelledby="receipt-payment-title">
        <h2 id="receipt-payment-title">Payment details</h2>
        <table class="fee-receipt-table">
            <thead><tr><th scope="col">Mode</th><th scope="col" class="fee-receipt-money">Amount</th></tr></thead>
            <tbody>
                @forelse ($payment->paymentTenders as $tender)
                    <tr><td>{{ $methodName($tender->payment_mode) }}</td><td class="fee-receipt-money">₹{{ number_format((float) $tender->amount, 2) }}</td></tr>
                @empty
                    <tr><td>{{ $methodName($payment->payment_mode) }}</td><td class="fee-receipt-money">₹{{ number_format((float) $payment->amount, 2) }}</td></tr>
                @endforelse
            </tbody>
        </table>
        <dl class="fee-receipt-references">
            <div><dt>Transaction reference</dt><dd>{{ $payment->transaction_reference }}</dd></div>
            @if ($payment->payment_reference)
                <div><dt>Payment reference</dt><dd>{{ $payment->payment_reference }}</dd></div>
            @endif
        </dl>
    </section>

    <p class="fee-receipt-note">
        @if ($cancelled)
            <strong>This receipt has been cancelled and is no longer valid as proof of payment.</strong>
        @else
            This system-generated fee receipt does not require a seal or signature.
        @endif
    </p>
</article>
