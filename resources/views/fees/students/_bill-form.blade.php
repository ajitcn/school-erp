<details class="fee-shared-schedule collect-bill-panel mb-3" @if ($assignments->isEmpty()) open @endif>
    <summary>Create a new fee bill · {{ $billing['enrollment']->academicYear?->name }}</summary>
    <form class="fee-shared-schedule-body" method="post" action="{{ route('students.fees.bills.store', $student) }}" data-fee-modal-form data-new-fee-bill>
        @csrf
        <input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="academic_year_id" value="{{ $billing['enrollment']->academic_year_id }}">
        <div class="alert alert-danger d-none" role="alert" data-modal-errors></div>
        <section class="collect-bill-section" aria-labelledby="collect-bill-fees">
        <h3 class="h6 mb-3" id="collect-bill-fees">Fee items</h3>
        @if ($packages->isNotEmpty())
            <div class="fee-modal-package-controls mb-3">
                <div class="fee-modal-package-select">
                    <label for="bill-package">Fee package (optional)</label>
                    <select class="form-control bt-select fee-modal-package-picker" id="bill-package" data-bill-package>
                        <option value="">Choose a package</option>
                        @foreach ($packages as $package)
                            <option value="{{ $package->id }}" data-plans="{{ $package->plans->pluck('id')->toJson() }}">{{ $package->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="button" class="btn btn-outline-primary fee-modal-package-add" data-bill-add-package>Add package fees</button>
            </div>
            <p class="small text-muted" data-bill-package-message aria-live="polite"></p>
        @endif
        <div data-bill-items></div>
        <button type="button" class="btn btn-sm btn-outline-primary" data-bill-add-item><i class="fa-solid fa-plus mr-1" aria-hidden="true"></i>Add fee item</button>
        </section>

        <dl class="collect-bill-totals" aria-live="polite">
            <div><dt>Bill total</dt><dd>₹<span data-bill-total>0.00</span></dd></div>
            <div><dt>Received today</dt><dd>₹<span data-bill-received-total>0.00</span></dd></div>
            <div><dt>Remaining balance</dt><dd>₹<span data-bill-balance>0.00</span></dd></div>
        </dl>

        <section class="collect-bill-section" aria-labelledby="collect-bill-payment">
        <h3 class="h6 mb-3" id="collect-bill-payment">Payment today</h3>
        <div class="form-row">
            <div class="form-group col-md-4">
                <label for="bill-received">Amount received today (₹)</label>
                <input class="form-control" id="bill-received" name="paid_amount" type="number" min="0" step="0.01" value="0.00" required>
            </div>
            <div class="form-group col-md-4">
                <label for="bill-methods">Payment methods</label>
                <select class="form-control bt-select" id="bill-methods" name="payment_modes[]" multiple>
                    @foreach (['cash' => 'Cash', 'upi' => 'UPI', 'card' => 'Card', 'bank_transfer' => 'Bank transfer', 'online' => 'Online'] as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-4">
                <label for="bill-reference">Payment reference (optional)</label>
                <input id="bill-reference" class="form-control" name="payment_reference" maxlength="100">
            </div>
        </div>
        <div class="form-row" data-bill-tenders></div>
        </section>

        <fieldset class="collect-bill-section" data-bill-schedule hidden disabled>
            <legend class="h6">Schedule the remaining balance</legend>
            <p class="small text-muted">Use one due date to pay later, or add dates to split the balance into installments.</p>
            <div data-bill-installments></div>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bill-add-installment>Add installment</button>
        </fieldset>
        <p class="small text-muted mt-2" data-bill-message aria-live="polite"></p>
        <div class="d-flex justify-content-end">
            <button type="submit" class="btn btn-primary" disabled>Save bill</button>
        </div>
    </form>
</details>

<template data-bill-item-template>
    <div class="form-row align-items-end mb-2" data-bill-item>
        <label class="col-12 col-sm-7 mb-2 mb-sm-0">Fee plan
            <select class="form-control bt-select student-fee-plan-picker" data-live-search="true" data-bill-plan required>
                <option value="">Choose a fee plan</option>
                @foreach ($plans as $plan)
                    <option value="{{ $plan->id }}" data-amount="{{ $plan->default_amount }}">{{ $plan->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="col mb-0">Amount (₹)
            <input class="form-control" type="number" min="0.01" step="0.01" data-bill-item-amount required>
        </label>
        <div class="col-auto"><button type="button" class="btn btn-outline-danger" data-bill-remove aria-label="Remove fee item">×</button></div>
    </div>
</template>

<template data-bill-installment-template>
    <div class="form-row align-items-end mb-2" data-bill-installment>
        <label class="col mb-0">Due date
            <input class="form-control js-datepicker" type="text" placeholder="DD/MM/YYYY" autocomplete="off" data-bill-date required>
        </label>
        <label class="col mb-0">Amount (₹)
            <input class="form-control" type="number" min="0.01" step="0.01" data-bill-installment-amount required>
        </label>
        <div class="col-auto"><button type="button" class="btn btn-outline-danger" data-bill-remove aria-label="Remove installment">×</button></div>
    </div>
</template>
