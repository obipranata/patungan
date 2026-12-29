<?php

namespace App\Livewire;

use App\Actions\PublishBill;
use App\Services\BillAccess;
use App\Services\ReceiptReview as Review;
use DomainException;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ReceiptReview extends Component
{
    #[Locked]
    public ?string $host = null;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public ?string $conflict = null;

    public array $draft = Review::EMPTY_DRAFT;

    public bool $submitted = false;

    public function mount(?string $host = null): void
    {
        $this->host = $host;
        if ($host === null) {
            $this->draft = session('receipt', Review::EMPTY_DRAFT);

            return;
        }
        $bill = app(BillAccess::class)->find($host, true);
        abort_if($bill->locked_at, 409);
        $this->revision = $bill->revision;
        $this->draft = app(PublishBill::class)->draft($bill);
    }

    public function dehydrate(): void
    {
        if ($this->host === null) {
            session()->put('receipt', $this->draft);
        }
    }

    private function invalidate(): void
    {
        if ($this->host === null) {
            session()->forget('reviewed_receipt');
        }
    }

    public function updatingDraft(mixed $value, ?string $key): void
    {
        abort_unless($key && is_scalar(data_get($this->draft, $key)), 422);
        abort_unless(is_bool(data_get($this->draft, $key)) ? is_bool($value) : is_string($value) || is_int($value), 422);
    }

    public function updatedDraft(mixed $value, string $key): void
    {
        if (is_int($value)) {
            data_set($this->draft, $key, (string) $value);
        }
        if (in_array($key, ['tax', 'service_charge'], true) && ($value === '' || $value === '0')) {
            $this->draft[$key.'_included'] = false;
        }
        if ($key === 'service_charge_type') {
            $this->draft['service_charge_method'] = $value === 'flat' ? 'equal' : 'proportional';
        }
        $this->invalidate();
    }

    public function addItem(): void
    {
        $this->draft['items'][] = Review::ITEM;
        $this->invalidate();
    }

    public function removeItem(int $index): void
    {
        unset($this->draft['items'][$index]);
        $this->invalidate();
    }

    public function save(Review $review): void
    {
        $this->submitted = true;
        $result = $review->check($this->draft);
        if ($result['issues']) {
            $this->invalidate();
            $this->dispatch('review-invalid');

            return;
        }

        abort_if($this->host !== null, 403);
        session()->put('reviewed_receipt', $result['receipt']);
        $this->dispatch('review-saved');
    }

    public function publish(Review $review, PublishBill $publish): void
    {
        $this->submitted = true;
        $result = $review->check($this->draft);
        if ($result['issues']) {
            $this->dispatch('review-invalid');

            return;
        }
        if (RateLimiter::increment('publish:'.request()->ip(), 60) > 15) {
            $this->conflict = 'Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.';

            return;
        }
        try {
            $host = $publish->save($result['receipt'], $this->host, $this->revision);
        } catch (DomainException $exception) {
            $this->conflict = $exception->getMessage();

            return;
        }
        if ($this->host === null) {
            session()->forget(['receipt', 'reviewed_receipt']);
            $this->host = $host;
        }
        $this->redirectRoute('manage', ['host' => $host]);
    }

    public function render()
    {
        return view('livewire.receipt-review', app(Review::class)->check($this->draft));
    }
}
