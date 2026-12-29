<?php

namespace App\Livewire;

use App\Actions\SaveClaim;
use App\Models\Bill;
use App\Services\BillAccess;
use DomainException;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Claim extends Component
{
    #[Locked]
    public string $token;

    #[Locked]
    public bool $host;

    #[Locked]
    public ?int $personId = null;

    #[Locked]
    public int $revision;

    #[Locked]
    public string $notice = '';

    public string $name = '';

    public array $selection = [];

    public function mount(string $token, ?int $participant = null): void
    {
        $this->token = $token;
        $this->host = $participant !== null;
        $this->personId = $participant;
        $this->populate($this->bill());
    }

    private function bill(): Bill
    {
        return app(BillAccess::class)->snapshot($this->token, $this->host);
    }

    private function populate(Bill $bill): void
    {
        $person = $this->host ? $bill->participants->find($this->personId) ?? abort(404)
            : app(BillAccess::class)->owner(request(), $bill);
        $this->personId = $person?->id;
        $this->revision = $bill->revision;
        $this->name = $person?->name ?? $this->name;
        $this->selection = ['items' => [], 'join' => []];
        foreach ($bill->items as $item) {
            $exclusive = 0;
            foreach ($item->allocations as $allocation) {
                $mine = $person && $allocation->members->contains('participant_id', $person->id);
                if ($allocation->expected_sharers > 1) {
                    $this->selection['join'][$allocation->id] = $mine;
                } elseif ($mine) {
                    $exclusive += $allocation->quantity;
                }
            }
            $this->selection['items'][$item->id] = ['exclusive' => $exclusive, 'shared' => 0, 'sharers' => 2];
        }
    }

    public function updatingSelection(mixed $value, ?string $key): void
    {
        abort_unless($key && is_scalar(data_get($this->selection, $key)), 422);
        abort_unless(str_starts_with($key, 'join.') ? is_bool($value) : is_string($value) || is_int($value) || $value === null, 422);
    }

    public function updatedSelection(mixed $value, string $key): void
    {
        if ($value === null || $value === '') {
            data_set($this->selection, $key, 0);
        }
    }

    public function updated(): void
    {
        $this->notice = '';
    }

    public function confirm(SaveClaim $action): void
    {
        if (RateLimiter::increment('claims:'.request()->ip(), 60) > 60) {
            $this->notice = 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.';

            return;
        }
        try {
            $bill = $action->save($this->token, $this->host, $this->revision, $this->personId, $this->name, $this->selection);
        } catch (DomainException $error) {
            $this->notice = $error->getMessage();

            return;
        }
        $this->redirect($this->host ? route('manage', $this->token) : route('summary', $bill->public_token));
    }

    public function render()
    {
        $bill = $this->bill();
        if ($bill->revision !== $this->revision) {
            $this->populate($bill);
            $this->notice = 'Patungan berubah. Ketersediaan sudah diperbarui. Periksa pilihanmu lagi.';
        }
        $rows = $this->rows($bill);
        $preview = null;
        $problem = null;
        $action = app(SaveClaim::class);
        $person = $action->target($bill, $this->host, $this->personId);
        $selected = collect($this->selection['items'])->contains(fn ($row) => $row['exclusive'] || $row['shared'])
            || in_array(true, $this->selection['join'], true);
        $full = ! $person && $bill->participants->count() >= $bill->expected_participants;
        if ($selected) {
            try {
                $estimate = $action->preview($bill, $person, $this->selection);
                $preview = $estimate['participants'][$person?->id ?? PHP_INT_MAX];
                if (! $estimate['remaining_items'] && ! $estimate['open_slots'] && count($estimate['participants']) < $bill->expected_participants) {
                    $problem = 'Peserta lain belum mendapat bagian. Sisakan pesanan untuk peserta lain.';
                }
            } catch (DomainException $error) {
                $problem = $error->getMessage();
            }
        }

        return view('livewire.claim', compact('bill', 'rows', 'preview', 'problem', 'full'));
    }

    private function rows(Bill $bill): array
    {
        $rows = [];
        foreach ($bill->items as $item) {
            $remaining = $item->quantity;
            $groups = [];
            foreach ($item->allocations as $allocation) {
                $mine = $allocation->members->contains('participant_id', $this->personId);
                if ($allocation->expected_sharers > 1) {
                    $groups[] = [
                        'mine' => $mine,
                        'id' => $allocation->id, 'quantity' => $allocation->quantity,
                        'size' => $allocation->expected_sharers, 'open' => $allocation->expected_sharers - $allocation->members->count(),
                        'names' => $bill->participants->whereIn('id', $allocation->members->pluck('participant_id'))->pluck('name')->join(', '),
                    ];
                }
                $stillShared = $allocation->members->count() > 1 || ($this->selection['join'][$allocation->id] ?? false);
                if (! $mine || $stillShared) {
                    $remaining -= $allocation->quantity;
                }
            }
            $rows[] = compact('item', 'remaining', 'groups');
        }

        return $rows;
    }
}
