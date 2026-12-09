<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A tenant-owned student bill; balances remain derived from fee assignments. */
class FeeBill extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    protected $casts = ['total_amount' => 'decimal:2'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeBillItem::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(FeeBillInstallment::class);
    }
}
