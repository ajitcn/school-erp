<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A scheduled portion of a bill, linked to the underlying fee assignments. */
class FeeBillInstallment extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    protected $casts = ['due_date' => 'date', 'amount' => 'decimal:2'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(FeeBill::class, 'fee_bill_id');
    }

    public function assignmentLinks(): HasMany
    {
        return $this->hasMany(FeeBillAssignmentLink::class);
    }
}
