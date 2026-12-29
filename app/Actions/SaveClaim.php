<?php

namespace App\Actions;

use App\Models\AllocationMember;
use App\Models\Bill;
use App\Models\ItemAllocation;
use App\Models\Participant;
use App\Services\BillAccess;
use App\Services\BillCalculator;
use DomainException;
use Illuminate\Support\Facades\DB;

class SaveClaim
{
    public function __construct(private BillAccess $access, private BillCalculator $calculator) {}

    public function target(Bill $bill, bool $host, ?int $id): ?Participant
    {
        if ($host) {
            return $bill->participants->find($id) ?? abort(404);
        }
        $owner = $this->access->owner(request(), $bill);
        abort_unless($owner?->id === $id, 403);

        return $owner;
    }

    public function save(string $token, bool $host, int $revision, ?int $id, string $name, array $selection): Bill
    {
        if (trim($name) === '' || mb_strlen($name) > 80) {
            throw new DomainException('Isi nama kamu, maksimal 80 karakter.');
        }

        [$bill, $secret] = DB::transaction(function () use ($token, $host, $revision, $id, $name, $selection) {
            $bill = $this->access->find($token, $host, $revision)->load('items.allocations.members', 'participants');
            $person = $this->target($bill, $host, $id);
            $secret = null;
            if (! $person) {
                $person = new Participant;
                $person->slot = $this->slot($bill->participants, $bill->expected_participants);
                $secret = $this->access->issueEditToken($person);
            }
            $person->name = trim($name);
            $bill->participants()->save($person);
            if ($id === null) {
                $bill->participants->push($person);
            }

            $this->apply($bill, $person, $selection, true);
            $this->calculator->calculate($bill);
            $bill->locked_at ??= now();
            $bill->revision++;
            $bill->save();

            return [$bill, $secret];
        }, 3);
        if ($secret) {
            $this->access->remember($bill, $secret);
        }

        return $bill;
    }

    public function preview(Bill $bill, ?Participant $person, array $selection): array
    {
        if (! $person) {
            $person = (new Participant)->forceFill([
                'id' => PHP_INT_MAX,
                'slot' => $this->slot($bill->participants, $bill->expected_participants),
            ]);
            $bill->participants->push($person);
        }
        $this->apply($bill, $person, $selection, false);

        return $this->calculator->calculate($bill);
    }

    private function apply(Bill $bill, Participant $person, array $selection, bool $write): void
    {
        $temporaryId = 0;
        foreach ($bill->items as $item) {
            $choices = $selection['items'][$item->id] ?? [];
            unset($selection['items'][$item->id]);
            $kept = [];
            $available = $item->quantity;
            foreach ($item->allocations as $allocation) {
                $member = $allocation->members->firstWhere('participant_id', $person->id);
                $join = $selection['join'][$allocation->id] ?? false;
                unset($selection['join'][$allocation->id]);
                if (! is_bool($join) || ($join && $allocation->expected_sharers === 1)) {
                    throw new DomainException('Pilihan berbagi tidak valid.');
                }
                if ($member && ! $join) {
                    if ($write) {
                        $member->delete();
                    }
                    $allocation->setRelation('members', $allocation->members->except($member->id));
                    if ($allocation->members->isEmpty()) {
                        if ($write) {
                            $allocation->delete();
                        }

                        continue;
                    }
                } elseif (! $member && $join) {
                    $this->join($allocation, $person, $write);
                }
                $kept[] = $allocation;
                $available -= $allocation->quantity;
            }
            foreach (['exclusive', 'shared'] as $kind) {
                $quantity = $this->integer($choices[$kind] ?? 0, $available);
                if (! $quantity) {
                    continue;
                }
                $size = $kind === 'exclusive' ? 1 : $this->integer($choices['sharers'] ?? 0, $bill->expected_participants);
                if ($kind === 'shared' && $size < 2) {
                    throw new DomainException('Pilih minimal dua orang untuk berbagi.');
                }
                $allocation = (new ItemAllocation)->forceFill(['quantity' => $quantity, 'expected_sharers' => $size]);
                if ($write) {
                    $item->allocations()->save($allocation);
                } else {
                    $allocation->id = --$temporaryId;
                }
                $allocation->setRelation('members', collect());
                $this->join($allocation, $person, $write);
                $kept[] = $allocation;
                $available -= $quantity;
            }
            $item->setRelation('allocations', collect($kept));
        }
        if (! empty($selection['items']) || ! empty($selection['join'])) {
            throw new DomainException('Pilihan pesanan sudah berubah. Muat ulang halaman.');
        }
    }

    private function join(ItemAllocation $allocation, Participant $person, bool $write): void
    {
        $member = new AllocationMember;
        $member->participant_id = $person->id;
        $member->slot = $this->slot($allocation->members, $allocation->expected_sharers);
        if ($write) {
            $allocation->members()->save($member);
        }
        $allocation->members->push($member);
    }

    private function slot($members, int $capacity): int
    {
        $taken = $members->pluck('slot')->flip();
        for ($slot = 1; $slot <= $capacity; $slot++) {
            if (! $taken->has($slot)) {
                return $slot;
            }
        }
        throw new DomainException('Semua tempat sudah terisi.');
    }

    private function integer(mixed $value, int $max): int
    {
        if ((! is_int($value) && ! is_string($value)) || ! ctype_digit((string) $value) || $value > $max) {
            throw new DomainException('Periksa jumlah pesanan dan jumlah orang yang berbagi.');
        }

        return (int) $value;
    }

    public function remove(string $host, int $revision, ?int $id): void
    {
        DB::transaction(function () use ($host, $revision, $id) {
            $bill = $this->access->find($host, true, $revision);
            if ($id === null) {
                $bill->participants()->delete();
                $bill->locked_at = null;
            } else {
                $bill->participants()->findOrFail($id)->delete();
            }
            ItemAllocation::whereIn('bill_item_id', $bill->items()->select('id'))->doesntHave('members')->delete();
            $this->calculator->calculate($bill->load('items.allocations.members', 'participants'));
            $bill->revision++;
            $bill->save();
        });
    }
}
