<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bill extends Model
{
    use MassPrunable;

    protected $hidden = ['host_token_hash'];

    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'locked_at' => 'datetime', 'tax_included' => 'boolean', 'service_charge_included' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    public function canManage(string $token): bool
    {
        return $this->expires_at->isFuture() && hash_equals($this->host_token_hash, hash('sha256', $token));
    }
}
