<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Participant;
use App\Services\BillAccess;
use App\Services\BillCalculator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Tests\TestCase;

class BillAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_credentials_are_private_scoped_and_expire(): void
    {
        $access = new BillAccess;
        $bill = new Bill;
        $bill->expected_participants = 2;
        $bill->expires_at = now()->addDays(30);
        $host = $access->issueLinks($bill);
        $bill->save();
        $this->assertTrue($bill->canManage($host));
        $this->assertFalse($bill->canManage($bill->public_token));
        $this->assertArrayNotHasKey('host_token_hash', $bill->toArray());
        $other = $bill->replicate();
        $access->issueLinks($other);
        $other->save();
        $this->assertFalse($other->canManage($host));

        foreach ([1, 2] as $slot) {
            $participant = new Participant;
            $participant->name = 'Dewi';
            $participant->slot = $slot;
            $tokens[$slot] = $access->issueEditToken($participant);
            $bill->participants()->save($participant);
        }
        $this->assertArrayNotHasKey('edit_token_hash', $participant->toArray());
        $this->assertFalse($participant->canEdit($bill, $tokens[1]));
        $this->assertFalse($participant->canEdit($other, $tokens[2]));
        $this->assertTrue($participant->canEdit($bill, $tokens[2]));
        $access->remember($bill, $tokens[2]);
        $cookie = Cookie::getQueuedCookies()[0];
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $request = Request::create('/', 'GET', [], [$cookie->getName() => $cookie->getValue()]);
        $this->assertTrue($access->owner($request, $bill)->is($participant));
        $this->assertNull($access->owner($request, $other));
        $this->travel(31)->days();
        $this->assertFalse($bill->canManage($host));
        $this->assertNull($access->owner($request, $bill));
    }

    public function test_persisted_shared_item_and_unique_membership(): void
    {
        $bill = new Bill;
        $bill->expected_participants = 2;
        $bill->expires_at = now()->addDay();
        $access = new BillAccess;
        $access->issueLinks($bill);
        $bill->save();
        $person = new Participant;
        $person->name = 'Andi';
        $person->slot = 1;
        $access->issueEditToken($person);
        $bill->participants()->save($person);
        $item = $bill->items()->forceCreate(['name' => 'Teh', 'quantity' => 1, 'unit_price' => 25001]);
        $allocation = $item->allocations()->forceCreate(['expected_sharers' => 2, 'quantity' => 1]);
        $allocation->members()->forceCreate(['participant_id' => $person->id, 'slot' => 1]);
        $result = (new BillCalculator)->calculate($bill->fresh(['items.allocations.members', 'participants']));
        $this->assertSame(12501, $result['allocated']);
        $this->assertSame(12500, $result['unallocated']);
        $this->expectException(QueryException::class);
        $allocation->members()->forceCreate(['participant_id' => $person->id, 'slot' => 2]);
    }
}
