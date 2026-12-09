<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Connects a bill item and optional installment to its existing-ledger assignment. */
class FeeBillAssignmentLink extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(StudentFeeAssignment::class, 'student_fee_assignment_id');
    }

    public function installment(): BelongsTo
    {
        return $this->belongsTo(FeeBillInstallment::class, 'fee_bill_installment_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(FeeBillItem::class, 'fee_bill_item_id');
    }
}
