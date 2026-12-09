<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $payment->receipt?->receipt_number ?? $payment->transaction_reference }}</title>
    <link rel="stylesheet" href="{{ asset('css/fee-receipt.css?v=1') }}">
    <style>
        :root {
            color-scheme: light;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            color: #1f2937;
            background: #f2f5f9;
        }

        * { box-sizing: border-box; }
        body { margin: 0; padding: 36px 16px; }
        .page { max-width: 820px; margin: 0 auto; }
        .toolbar { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 16px; }
        .button { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; padding: 9px 14px; border: 1px solid #cbd5e1; border-radius: 9px; background: #fff; color: #334155; cursor: pointer; font: inherit; font-size: 13px; font-weight: 600; text-decoration: none; }
        .button-primary { border-color: #2563eb; background: #2563eb; color: #fff; }
        .management { margin-top: 20px; padding: 24px; border: 1px solid #e3e9f1; border-radius: 16px; background: #fff; }
        .management h2 { margin: 0; font-size: 17px; }
        .management-intro { margin: 6px 0 20px; color: #64748b; font-size: 13px; }
        .action-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
        .action-card { padding: 16px; border: 1px solid #e3e9f1; border-radius: 12px; }
        .action-card label { display: block; margin-bottom: 7px; font-size: 12px; font-weight: 600; }
        .action-card input, .action-card textarea { width: 100%; margin-bottom: 9px; padding: 9px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; font-size: 13px; }
        .action-card textarea { resize: vertical; }
        .action-card .button { width: 100%; }
        .button-warning { border-color: #d97706; color: #b45309; }
        .button-danger { border-color: #dc2626; color: #b91c1c; }

        @media (max-width: 600px) {
            body { padding: 16px 10px; }
            .action-grid { grid-template-columns: 1fr; }
        }

        @media print {
            :root { background: #fff; }
            body { padding: 0; }
            .page { max-width: none; }
            .d-print-none { display: none !important; }
        }
    </style>
</head>
<body>
    <main class="page">
        <nav class="toolbar d-print-none" aria-label="Receipt actions">
            @if (auth()->user()->hasPermission('payments.collect'))
                <a class="button" href="{{ route('payments.history', $payment) }}">Adjustment history</a>
            @endif
            <a class="button" href="{{ url()->previous() }}">Back</a>
            <button class="button button-primary" type="button" onclick="window.print()">Print receipt</button>
        </nav>

        @if (session('success'))
            <div class="management d-print-none" role="status">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="management d-print-none" role="alert">
                <strong>We couldn’t submit the request.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('payments._receipt-document', ['showStudentPhoto' => $payment->student && auth()->user()->canAccessBranch($payment->student->branch_id) && auth()->user()->hasPermission('students.view')])

        @if ($payment->status === 'completed' && auth()->user()->hasPermission('payments.collect'))
            <section class="management d-print-none" aria-labelledby="correction-title">
                <h2 id="correction-title">Payment adjustments</h2>
                <p class="management-intro">Submitting a request leaves the recorded payment unchanged. An authorized reviewer approves or rejects it; approved changes update the ledger. See each request, decision, and ledger entry in <a href="{{ route('payments.history', $payment) }}">adjustment history</a>.</p>
                <div class="action-grid">
                    <form class="action-card" method="post" action="{{ route('payments.corrections.store', $payment) }}">
                        @csrf
                        <label for="corrected_amount">Correct amount</label>
                        <input id="corrected_amount" name="amount" type="number" min="0.01" step="0.01" value="{{ $payment->amount }}" required>
                        <textarea name="reason" rows="3" placeholder="Reason for correction" required></textarea>
                        <button class="button" type="submit">Request correction</button>
                    </form>
                    <form class="action-card" method="post" action="{{ route('payments.refunds.store', $payment) }}">
                        @csrf
                        <label for="refund_amount">Refund amount</label>
                        <input id="refund_amount" name="amount" type="number" min="0.01" step="0.01" max="{{ $payment->amount }}" required>
                        <textarea name="reason" rows="3" placeholder="Reason for refund" required></textarea>
                        <button class="button button-warning" type="submit">Request refund</button>
                    </form>
                    @if ($payment->receipt?->status === 'issued')
                        <form class="action-card" method="post" action="{{ route('payments.receipt-cancellations.store', $payment) }}">
                            @csrf
                            <label for="cancel_reason">Cancel receipt</label>
                            <textarea id="cancel_reason" name="reason" rows="5" placeholder="Reason for cancellation" required></textarea>
                            <button class="button button-danger" type="submit">Request cancellation</button>
                        </form>
                    @endif
                </div>
            </section>
        @endif
    </main>
</body>
</html>
