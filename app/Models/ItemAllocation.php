<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemAllocation extends Model
{
    public function billItem(): BelongsTo
    {
        return $this->belongsTo(BillItem::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(AllocationMember::class);
    }
}
