<?php

namespace Tests\Unit;

use App\Models\AllocationMember;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\ItemAllocation;
use App\Models\Participant;
use App\Services\BillCalculator;
use DomainException;
use PHPUnit\Framework\TestCase;

class BillCalculatorTest extends TestCase
{
    private function bill(array $prices, array $charges = []): Bill
    {
        $bill = (new Bill)->forceFill($charges + [
            'expected_participants' => count($prices),
            'tax' => 0, 'tax_method' => 'proportional',
            'service_charge' => 0, 'service_charge_method' => 'equal',
            'discount' => 0, 'discount_method' => 'proportional',
        ]);
        $items = $people = [];
        foreach ($prices as $index => $price) {
            $id = $index + 1;
            $people[] = (new Participant)->forceFill(['id' => $id, 'slot' => $id]);
            $member = (new AllocationMember)->forceFill(['participant_id' => $id, 'slot' => 1]);
            $allocation = (new ItemAllocation)->forceFill(['id' => $id, 'quantity' => 1, 'expected_sharers' => 1])
                ->setRelation('members', collect([$member]));
            $items[] = (new BillItem)->forceFill(['id' => $id, 'quantity' => 1, 'unit_price' => $price])
                ->setRelation('allocations', collect([$allocation]));
        }

        return $bill->setRelation('items', collect($items))->setRelation('participants', collect($people));
    }

    public function test_prd_example(): void
    {
        $result = (new BillCalculator)->calculate($this->bill([100000, 60000, 40000], ['tax' => 20000, 'service_charge' => 15000]));
        $this->assertSame([115000, 71000, 49000], array_column($result['participants'], 'total'));
        $this->assertSame(235000, $result['grand_total']);
        $this->assertTrue($result['complete']);
    }

    public function test_empty_shared_slot_keeps_its_cost_and_charges(): void
    {
        $bill = $this->bill([101, 20], ['service_charge' => 5, 'tax' => 12]);
        $allocation = $bill->items[0]->allocations[0];
        $allocation->expected_sharers = 2;
        $result = (new BillCalculator)->calculate($bill);
        $this->assertSame([1 => 1], $result['open_slots']);
        $this->assertSame(55, $result['unallocated']);
        $this->assertFalse($result['complete']);
        $allocation->members->push((new AllocationMember)->forceFill(['participant_id' => 2, 'slot' => 2]));
        $result = (new BillCalculator)->calculate($bill);
        $this->assertSame([59, 79], array_column($result['participants'], 'total'));
        $this->assertTrue($result['complete']);
    }

    public function test_partial_bill_reserves_equal_and_proportional_remainders(): void
    {
        $bill = $this->bill([100, 100, 100], ['service_charge' => 5, 'tax' => 2]);
        $bill->participants->pop();
        $bill->items[2]->allocations->pop();
        $result = (new BillCalculator)->calculate($bill);
        $this->assertSame(101, $result['unallocated']);
        $this->assertSame([3 => 1], $result['remaining_items']);
        $this->assertFalse($result['complete']);
    }

    public function test_stable_ties_and_included_tax(): void
    {
        $bill = $this->bill([10, 10], ['tax' => 2, 'tax_included' => true, 'discount' => 1]);
        $bill->setRelation('participants', $bill->participants->reverse());
        $this->assertSame([9, 10], array_column((new BillCalculator)->calculate($bill)['participants'], 'total'));
    }

    public function test_large_proportional_service_uses_exact_arithmetic(): void
    {
        $bill = $this->bill([60000000000, 40000000000], ['service_charge' => 10000000000, 'service_charge_method' => 'proportional']);
        $this->assertSame([66000000000, 44000000000], array_column((new BillCalculator)->calculate($bill)['participants'], 'total'));
    }

    public function test_zero_subtotal_requires_equal_charges(): void
    {
        $bill = $this->bill([0, 0], ['service_charge' => 3]);
        $this->assertSame([2, 1], array_column((new BillCalculator)->calculate($bill)['participants'], 'total'));
        $bill->tax = 1;
        $this->expectException(DomainException::class);
        (new BillCalculator)->calculate($bill);
    }

    public function test_rejects_negative_participant_total(): void
    {
        $this->expectException(DomainException::class);
        (new BillCalculator)->calculate($this->bill([1, 99], ['discount' => 20, 'discount_method' => 'equal']));
    }
}
