<?php

namespace App\Actions;

use App\Models\Bill;
use App\Services\BillAccess;
use App\Services\BillCalculator;
use App\Services\ReceiptReview;
use DomainException;
use Illuminate\Support\Facades\DB;

class PublishBill
{
    public function __construct(private BillAccess $access, private BillCalculator $calculator) {}

    public function save(array $receipt, ?string $host, int $revision): string
    {
        return DB::transaction(function () use ($receipt, $host, $revision) {
            if ($host === null) {
                $bill = new Bill;
                $host = $this->access->issueLinks($bill);
                $bill->expires_at = now()->addDays(config('patungan.retention_days'));
            } else {
                $bill = $this->access->find($host, true, $revision);
                if ($bill->locked_at) {
                    throw new DomainException('Struk terkunci. Atur ulang pesanan dahulu.');
                }
                $bill->items()->delete();
                $bill->revision++;
            }
            $items = $receipt['items'];
            unset($receipt['items']);
            $bill->forceFill($receipt)->save();
            foreach ($items as $item) {
                unset($item['total_price']);
                $bill->items()->forceCreate($item);
            }
            $this->calculator->calculate($bill->load('items.allocations.members', 'participants'));

            return $host;
        });
    }

    public function draft(Bill $bill): array
    {
        $draft = ReceiptReview::EMPTY_DRAFT;
        foreach ($draft as $key => $default) {
            if ($key !== 'items') {
                $draft[$key] = is_bool($default) ? $bill->$key : (string) $bill->$key;
            }
        }
        $draft['items'] = $bill->items->map(fn ($item) => [
            'name' => $item->name, 'quantity' => (string) $item->quantity,
            'unit_price' => (string) $item->unit_price, 'total_price' => '',
        ])->all();

        return $draft;
    }
}
