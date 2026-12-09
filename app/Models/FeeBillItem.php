<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One fee plan and its agreed amount within a bill. */
class FeeBillItem extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:2'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(FeeBill::class, 'fee_bill_id');
    }

    public function assignmentLinks(): HasMany
    {
        return $this->hasMany(FeeBillAssignmentLink::class);
    }
}
