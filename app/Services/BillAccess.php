<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Participant;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

class BillAccess
{
    public function snapshot(string $token, bool $host = false): Bill
    {
        return DB::transaction(fn () => $this->find($token, $host)->load('participants', 'items.allocations.members'));
    }

    public function find(string $token, bool $host = false, ?int $revision = null): Bill
    {
        $query = $host
            ? Bill::where('host_token_hash', hash('sha256', $token))
            : Bill::where('public_token', $token);
        if ($revision !== null) {
            $query->lockForUpdate();
        }
        $bill = $query->firstOrFail();
        abort_unless($bill->expires_at->isFuture(), 410);
        if ($revision !== null && $bill->revision !== $revision) {
            throw new DomainException('Patungan berubah. Periksa ketersediaan terbaru dan coba lagi.');
        }

        return $bill;
    }

    public function issueLinks(Bill $bill): string
    {
        $bill->public_token = bin2hex(random_bytes(32));
        $host = bin2hex(random_bytes(32));
        $bill->host_token_hash = hash('sha256', $host);

        return $host;
    }

    public function issueEditToken(Participant $participant): string
    {
        $token = bin2hex(random_bytes(32));
        $participant->edit_token_hash = hash('sha256', $token);

        return $token;
    }

    public function remember(Bill $bill, string $token): void
    {
        Cookie::queue('patungan_'.$bill->id, $token, (int) now()->diffInMinutes($bill->expires_at), '/', null, true, true, false, 'lax');
    }

    public function owner(Request $request, Bill $bill): ?Participant
    {
        $token = $request->cookie('patungan_'.$bill->id);
        if (! is_string($token) || ! $bill->expires_at->isFuture()) {
            return null;
        }

        if ($bill->relationLoaded('participants')) {
            return $bill->participants->first(fn (Participant $person) => $person->canEdit($bill, $token));
        }

        return $bill->participants()->where('edit_token_hash', hash('sha256', $token))->first();
    }
}
