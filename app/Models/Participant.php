<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Participant extends Model
{
    protected $hidden = ['edit_token_hash'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }

    public function canEdit(Bill $bill, string $token): bool
    {
        return $bill->exists && $this->bill_id === $bill->id && $bill->expires_at->isFuture()
            && hash_equals($this->edit_token_hash, hash('sha256', $token));
    }
}
