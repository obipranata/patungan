<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillItem extends Model
{
    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(ItemAllocation::class);
    }
}
