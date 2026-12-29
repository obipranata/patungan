<?php

namespace Tests\Feature;

use App\Actions\PublishBill;
use App\Actions\SaveClaim;
use App\Services\BillAccess;
use App\Services\ReceiptReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReleaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function publish(int $lines = 1, int $participants = 2): array
    {
        $draft = ReceiptReview::EMPTY_DRAFT;
        $draft['expected_participants'] = (string) $participants;
        $draft['items'] = array_fill(0, $lines, [
            'name' => 'Paket <b>hemat</b>', 'quantity' => '1', 'unit_price' => '10001', 'total_price' => '',
        ]);
        $receipt = app(ReceiptReview::class)->check($draft)['receipt'];
        $host = app(PublishBill::class)->save($receipt, null, 0);

        return [$host, app(BillAccess::class)->find($host, true)];
    }

    public function test_guest_text_is_escaped_and_private_links_are_excluded_from_shared_content(): void
    {
        [$host, $bill] = $this->publish();
        $name = '<em>Andi</em>';
        app(SaveClaim::class)->save($bill->public_token, false, 1, null, $name, [
            'items' => [$bill->items->first()->id => ['shared' => 1, 'sharers' => 2]],
        ]);
        $person = $bill->participants()->firstOrFail();
        foreach (['claim', 'summary'] as $route) {
            $page = $this->get(route($route, $bill->public_token))->assertOk()
                ->assertHeader('Referrer-Policy', 'no-referrer')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertSee($name)->assertDontSee($name, false)
                ->assertSee('Paket <b>hemat</b>')->assertDontSee('<b>hemat</b>', false)
                ->assertDontSee($host)->assertDontSee($bill->host_token_hash)->assertDontSee($person->edit_token_hash);
            $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
        }
        $page = $this->get(route('manage', $host))->assertOk();
        $this->assertTrue($page->headers->hasCacheControlDirective('no-store'));
    }

    public function test_host_actions_require_a_matching_bill_and_csrf_protection(): void
    {
        [$host, $bill] = $this->publish();
        [, $other] = $this->publish();
        app(SaveClaim::class)->save($other->public_token, false, 1, null, 'Rina', [
            'items' => [$other->items->first()->id => ['exclusive' => 1]],
        ]);
        $participant = $other->participants()->firstOrFail();
        $this->post(route('remove', [$host, $participant->id]), ['revision' => 1, 'confirm' => 1])->assertNotFound();
        $this->post(route('reset', $bill->public_token), ['revision' => 1, 'confirm' => 1])->assertNotFound();
        $this->assertDatabaseHas('participants', ['id' => $participant->id]);

        // Exercise the real forgery check, which Laravel skips in the testing environment.
        $this->app['env'] = 'local';
        try {
            $this->post(route('reset', $host), ['revision' => 1, 'confirm' => 1])->assertStatus(419)->assertSee('Sesi berakhir');
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(1, $bill->fresh()->revision);
    }

    public function test_summary_loads_fifty_items_and_ten_participants_in_five_queries(): void
    {
        [, $bill] = $this->publish(50, 10);
        foreach ($bill->items->chunk(5) as $index => $items) {
            $selection = $items->mapWithKeys(fn ($item) => [$item->id => ['exclusive' => 1]])->all();
            app(SaveClaim::class)->save($bill->public_token, false, $index + 1, null, 'Peserta '.($index + 1), ['items' => $selection]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $page = $this->get(route('summary', $bill->public_token));
        DB::disableQueryLog();
        $page->assertOk()->assertSee('Patungan Selesai')->assertSee('Rp500.050')->assertSee('Peserta 10');
        $this->assertCount(5, DB::getQueryLog());
    }
}
