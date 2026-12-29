<?php

namespace Tests\Feature;

use App\Actions\PublishBill;
use App\Actions\SaveClaim;
use App\Livewire\Claim;
use App\Livewire\ReceiptReview;
use App\Models\Bill;
use App\Models\ItemAllocation;
use App\Services\ReceiptReview as Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PatunganTest extends TestCase
{
    use RefreshDatabase;

    private string $host;

    private Bill $bill;

    private int $item;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::preventStrayRequests();
        $draft = Review::EMPTY_DRAFT;
        $draft['items'][0] = ['name' => 'Pizza', 'quantity' => '2', 'unit_price' => '25001', 'total_price' => ''];
        $this->host = app(PublishBill::class)->save(app(Review::class)->check($draft)['receipt'], null, 0);
        $this->bill = Bill::firstOrFail();
        $this->item = $this->bill->items()->first()->id;
        $this->token = $this->bill->public_token;
    }

    private function claim(string $name = 'Budi')
    {
        return Livewire::test(Claim::class, ['token' => $this->token])->set('name', $name);
    }

    public function test_publish_revalidates_and_separates_links(): void
    {
        $form = Livewire::test(ReceiptReview::class)->call('publish')->assertSee('Isi nama pesanan');
        $this->assertDatabaseCount('bills', 1);
        $form->set('draft.items.0.name', 'Teh')->set('draft.items.0.unit_price', '5000')->call('publish')->assertRedirect();
        $this->assertDatabaseCount('bills', 2);
        $this->assertFalse(session()->has('receipt'));
        $page = $this->get(route('manage', $this->host))->assertOk()->assertSee('Salin Link Pribadi');
        preg_match('~href="https://wa.me/\?text=([^"]+)"~', $page->getContent(), $matches);
        $this->assertSame('Yuk, pilih pesananmu di Patungan! '.route('claim', $this->token), rawurldecode($matches[1]));
        $this->get(route('claim', $this->token))->assertOk()->assertSee('Pizza')->assertDontSee($this->host)->assertDontSee('host_token_hash');
        $this->get(route('summary', $this->token))->assertOk()->assertDontSee($this->host)->assertSee('belum dipilih');
        $this->get(route('manage', $this->token))->assertNotFound();
        $this->get(route('claim', $this->host))->assertNotFound();
    }

    public function test_shared_claim_duplicate_names_slot_and_totals(): void
    {
        $this->claim()->set("selection.items.$this->item.shared", 1)
            ->set("selection.items.$this->item.exclusive", 1)
            ->assertSee('Rp37.502')->call('confirm')->assertRedirect(route('summary', $this->token));
        $this->get(route('summary', $this->token))->assertSee('1 tempat tersisa')->assertSee('Rp12.500')->assertDontSee('Patungan Selesai');
        $allocation = ItemAllocation::where('expected_sharers', 2)->firstOrFail();
        $this->claim()->set("selection.join.$allocation->id", true)->assertSee('Rp12.500')->call('confirm')->assertRedirect();
        $this->get(route('summary', $this->token))->assertSee('Patungan Selesai')->assertSee('Rp50.002')->assertSee('Budi · #2');
        $this->assertDatabaseCount('item_allocations', 2);
        $this->assertDatabaseCount('allocation_members', 3);
        $this->claim('Cici')->assertSee('Semua tempat peserta')->call('confirm')->assertNoRedirect();
        $this->assertDatabaseCount('participants', 2);
    }

    public function test_stale_claim_and_overbooking_roll_back(): void
    {
        $stale = $this->claim('Andi')->set("selection.items.$this->item.exclusive", 2);
        $this->claim()->set("selection.items.$this->item.exclusive", 2)->call('confirm')->assertRedirect();
        $stale->call('confirm')->assertSee('Patungan berubah');
        $this->claim('Cici')->set("selection.items.$this->item.exclusive", 1)->call('confirm')->assertNoRedirect();
        $this->assertDatabaseCount('participants', 1);
        $this->assertDatabaseCount('item_allocations', 1);
        $this->assertSame(2, $this->bill->fresh()->revision);
    }

    public function test_owner_edit_and_host_correction_keep_other_guests_out(): void
    {
        $this->claim()->set("selection.items.$this->item.exclusive", 1)->call('confirm')->assertRedirect();
        $person = $this->bill->participants()->firstOrFail();
        $cookie = Cookie::getQueuedCookies()[0];
        $this->get(route('correct', [$this->host, $person->id]))->assertOk()->assertSee('Ubah Pesanan');
        Livewire::test(Claim::class, ['token' => $this->host, 'participant' => $person->id])
            ->set('name', 'Budi baru')->call('confirm')->assertRedirect(route('manage', $this->host));
        $this->assertSame('Budi baru', $person->fresh()->name);
        $this->withCookie($cookie->getName(), $cookie->getValue())->get(route('summary', $this->token))->assertSee('Total Kamu');
        Livewire::withCookie($cookie->getName(), $cookie->getValue())->test(Claim::class, ['token' => $this->token])
            ->assertSet('personId', $person->id)->set("selection.items.$this->item.exclusive", 2)->call('confirm')->assertRedirect();
        $this->assertDatabaseCount('participants', 1);
        $this->assertSame(2, ItemAllocation::first()->quantity);
        $this->expectException(HttpException::class);
        request()->cookies->remove($cookie->getName());
        app(SaveClaim::class)->save($this->token, false, 4, $person->id, 'Penyusup', []);
    }

    public function test_lock_reset_and_receipt_edit(): void
    {
        $edit = Livewire::test(ReceiptReview::class, ['host' => $this->host]);
        $this->claim()->set("selection.items.$this->item.exclusive", 1)->call('confirm');
        $edit->set('draft.items.0.unit_price', '99')->call('publish')->assertSee('Patungan berubah');
        $this->assertSame(25001, $this->bill->items()->first()->unit_price);
        $this->get(route('edit-receipt', $this->host))->assertStatus(409);
        $this->post(route('reset', $this->host), ['revision' => 2])->assertSessionHas('warning');
        $this->assertDatabaseCount('participants', 1);
        $this->post(route('reset', $this->host), ['revision' => 2, 'confirm' => 1])->assertSessionHas('message');
        $this->assertNull($this->bill->fresh()->locked_at);
        $this->assertDatabaseCount('participants', 0);
        $this->assertDatabaseCount('item_allocations', 0);
        $this->assertDatabaseCount('allocation_members', 0);
        $this->get(route('edit-receipt', $this->host))->assertOk();
        Livewire::test(ReceiptReview::class, ['host' => $this->host])->set('draft.items.0.unit_price', '42')->call('publish')->assertRedirect();
        $this->assertSame(42, $this->bill->items()->first()->unit_price);
    }

    public function test_removal_releases_only_empty_groups(): void
    {
        $this->claim()->set("selection.items.$this->item.shared", 2)->call('confirm');
        $group = ItemAllocation::firstOrFail();
        $this->claim()->set("selection.join.$group->id", true)->call('confirm');
        foreach ($this->bill->participants as $i => $person) {
            $this->post(route('remove', [$this->host, $person->id]), ['confirm' => 1, 'revision' => 3 + $i])->assertSessionHas('message');
            $this->assertDatabaseCount('item_allocations', 1 - $i);
        }
        $this->assertNotNull($this->bill->fresh()->locked_at);
    }

    public function test_expired_links_and_stale_participant_rights(): void
    {
        $this->claim()->set("selection.items.$this->item.exclusive", 1)->call('confirm');
        $cookie = Cookie::getQueuedCookies()[0];
        $this->post(route('reset', $this->host), ['revision' => 2, 'confirm' => 1])->assertSessionHas('message');
        Livewire::withCookie($cookie->getName(), $cookie->getValue())->test(Claim::class, ['token' => $this->token])
            ->assertSet('personId', null);
        $this->travel(31)->days();
        $this->get(route('summary', $this->token))->assertStatus(410)->assertSee('kedaluwarsa');
        $this->get(route('manage', $this->host))->assertStatus(410);
        $this->get(route('claim', $this->token))->assertStatus(410);
    }

    public function test_empty_claim_and_failed_edit_leave_allocations_intact(): void
    {
        $this->claim()->call('confirm')->assertNoRedirect();
        $this->assertDatabaseCount('participants', 0);
        $this->claim()->set("selection.items.$this->item.exclusive", 1)->call('confirm');
        $person = $this->bill->participants()->firstOrFail();
        $edit = Livewire::test(Claim::class, ['token' => $this->host, 'participant' => $person->id]);
        $edit->set("selection.items.$this->item.exclusive", 3)->call('confirm')->assertNoRedirect();
        $this->assertDatabaseCount('allocation_members', 1);
        $this->assertSame(1, ItemAllocation::first()->quantity);
        $this->assertSame(2, $this->bill->fresh()->revision);
    }

    public function test_only_sharer_can_reassign_released_units_in_the_same_edit(): void
    {
        $this->claim()->set("selection.items.$this->item.shared", 2)->call('confirm');
        $group = ItemAllocation::firstOrFail();
        $cookie = Cookie::getQueuedCookies()[0];
        Livewire::withCookie($cookie->getName(), $cookie->getValue())
            ->test(Claim::class, ['token' => $this->token])
            ->set("selection.join.$group->id", false)
            ->assertSee('2 dari 2 tersedia')
            ->set("selection.items.$this->item.exclusive", 1)
            ->call('confirm')->assertRedirect();
        $this->assertDatabaseMissing('item_allocations', ['id' => $group->id]);
        $this->assertDatabaseHas('item_allocations', ['quantity' => 1, 'expected_sharers' => 1]);
    }

    public function test_partial_equal_discount_explains_pending_reduction(): void
    {
        $this->bill->forceFill(['discount' => 10000, 'discount_method' => 'equal'])->save();
        $this->claim()->set("selection.items.$this->item.exclusive", 2)->call('confirm');
        $this->get(route('summary', $this->token))->assertOk()
            ->assertSee('Sisa potongan')->assertSee('Rp5.000')->assertDontSee('Rp-5.000');
    }
}
