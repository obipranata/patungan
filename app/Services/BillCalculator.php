<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Bill;
use DomainException;

class BillCalculator
{
    public function calculate(Bill $bill): array
    {
        $count = $bill->expected_participants;
        if ($count < 2 || $bill->items->isEmpty()) {
            throw new DomainException('Tambahkan pesanan dan minimal dua peserta.');
        }

        [$people, $subtotal, $remaining, $open] = $this->allocateItems($bill);
        $grand = $this->applyCharges($bill, $people, $subtotal);

        return $this->summary($bill, $people, $subtotal, $grand, $remaining, $open);
    }

    private function allocateItems(Bill $bill): array
    {
        $count = $bill->expected_participants;
        $people = $slots = $remaining = $open = [];
        foreach ($bill->participants as $person) {
            $this->checkSlot($person->slot, $count, $slots);
            $people[$person->id] = ['items' => [], 'subtotal' => 0];
        }
        ksort($people);
        $subtotal = 0;
        foreach ($bill->items as $item) {
            if ($item->quantity < 1 || $item->unit_price < 0 || $item->unit_price > intdiv(PHP_INT_MAX - $subtotal, $item->quantity)) {
                throw new DomainException('Jumlah atau harga pesanan tidak valid.');
            }
            $subtotal += $item->quantity * $item->unit_price;
            $left = $item->quantity;
            foreach ($item->allocations as $allocation) {
                $size = $allocation->expected_sharers;
                $left -= $allocation->quantity;
                if ($allocation->quantity < 1 || $left < 0 || $size < 1 || $size > $count) {
                    throw new DomainException('Pembagian pesanan tidak valid.');
                }
                $occupied = $joined = [];
                foreach ($allocation->members as $member) {
                    $id = $member->participant_id;
                    if (! isset($people[$id]) || isset($joined[$id])) {
                        throw new DomainException('Peserta tidak valid atau sudah bergabung.');
                    }
                    $joined[$id] = true;
                    $this->checkSlot($member->slot, $size, $occupied);
                    $share = $this->equal($item->unit_price * $allocation->quantity, $size, $member->slot);
                    $people[$id]['items'][$allocation->id] = $share;
                    $people[$id]['subtotal'] += $share;
                }
                if (count($occupied) < $size) {
                    $open[$allocation->id] = $size - count($occupied);
                }
            }
            if ($left > 0) {
                $remaining[$item->id] = $left;
            }
        }

        return [$people, $subtotal, $remaining, $open];
    }

    public function receiptTotals(Bill $bill, int $subtotal): array
    {
        $amounts = [
            'tax' => $bill->tax_included ? 0 : $bill->tax,
            'service_charge' => $bill->service_charge_included ? 0 : $bill->service_charge,
            'discount' => $bill->discount,
        ];
        $grand = $subtotal;
        foreach ($amounts as $key => $amount) {
            $method = $bill->{$key.'_method'};
            if ($amount < 0 || ($key === 'discount' ? $amount > $grand : $amount > PHP_INT_MAX - $grand)) {
                throw new DomainException('Biaya atau diskon tidak valid.');
            }
            $grand += $key === 'discount' ? -$amount : $amount;
            if ($subtotal === 0 && $amount > 0 && $method === 'proportional') {
                throw new DomainException('Gunakan Dibagi Rata jika subtotal nol.');
            }
        }

        return ['charges' => $amounts, 'grand_total' => $grand];
    }

    private function applyCharges(Bill $bill, array &$people, int $subtotal): int
    {
        $count = $bill->expected_participants;
        $totals = $this->receiptTotals($bill, $subtotal);
        $grand = $totals['grand_total'];
        if ($bill->printed_total !== null && $bill->printed_total !== $grand) {
            throw new DomainException('Total pesanan belum sesuai dengan total pada struk.');
        }

        $weights = array_map(fn ($row) => $row['subtotal'], $people);
        $weights['unallocated'] = $subtotal - array_sum($weights);
        foreach ($totals['charges'] as $key => $amount) {
            $method = $bill->{$key.'_method'};
            $shares = match ($method) {
                'proportional' => $this->proportional($amount, $weights, $subtotal),
                'equal' => null,
                default => throw new DomainException('Pilih cara pembagian.'),
            };
            foreach ($bill->participants as $person) {
                $people[$person->id][$key] = $shares[$person->id] ?? $this->equal($amount, $count, $person->slot);
            }
        }

        return $grand;
    }

    private function summary(Bill $bill, array $people, int $subtotal, int $grand, array $remaining, array $open): array
    {
        $count = $bill->expected_participants;
        $allocated = 0;
        foreach ($people as $id => $row) {
            $total = $row['subtotal'] + $row['tax'] + $row['service_charge'] - $row['discount'];
            if ($total < 0 || ! $row['items']) {
                throw new DomainException('Periksa pesanan dan diskon peserta.');
            }
            $people[$id]['total'] = $total;
            $allocated += $total;
        }
        $complete = count($people) === $count && ! $remaining && ! $open;
        if ($complete && $allocated !== $grand) {
            throw new DomainException('Total pembagian tidak sesuai.');
        }

        return [
            'subtotal' => $subtotal, 'grand_total' => $grand, 'participants' => $people,
            'allocated' => $allocated, 'unallocated' => $grand - $allocated,
            'remaining_items' => $remaining, 'open_slots' => $open, 'complete' => $complete,
        ];
    }

    private function checkSlot(int $slot, int $count, array &$occupied): void
    {
        if ($slot < 1 || $slot > $count || isset($occupied[$slot])) {
            throw new DomainException('Tempat peserta tidak tersedia.');
        }
        $occupied[$slot] = true;
    }

    private function equal(int $amount, int $count, int $slot): int
    {
        return intdiv($amount, $count) + (int) ($slot <= $amount % $count);
    }

    private function proportional(int $amount, array $weights, int $subtotal): array
    {
        if ($amount === 0) {
            return array_fill_keys(array_keys($weights), 0);
        }

        // Products can exceed 64 bits even when every rupiah amount fits.
        $shares = $remainders = [];
        foreach ($weights as $id => $weight) {
            $product = bcmul((string) $amount, (string) $weight, 0);
            $shares[$id] = (int) bcdiv($product, (string) $subtotal, 0);
            $remainders[$id] = (int) bcmod($product, (string) $subtotal, 0);
        }
        // Stable sorting preserves ascending participant IDs, with unallocated last.
        arsort($remainders, SORT_REGULAR);
        $extra = $amount - array_sum($shares);
        foreach (array_slice(array_keys($remainders), 0, $extra) as $id) {
            $shares[$id]++;
        }

        return $shares;
    }
}
