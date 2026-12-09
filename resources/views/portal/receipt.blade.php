@extends('layouts.portal')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/fee-receipt.css?v=1') }}">
@endpush

@section('content')
    <x-admin.page-header
        title="Payment receipt"
        description="Payment record for {{ $student->first_name }} {{ $student->last_name }} · {{ $student->student_id }}"
    >
        <x-slot:actions>
            <button class="btn btn-primary" type="button" onclick="window.print()">
                <i class="fa-solid fa-print mr-1" aria-hidden="true"></i>Print receipt
            </button>
        </x-slot:actions>
    </x-admin.page-header>

    @include('payments._receipt-document')
@endsection
