<?php

namespace Tests\Feature;

use App\Actions\PublishBill;
use App\Actions\SaveClaim;
use App\Models\Bill;
use App\Services\BillAccess;
use App\Services\ReceiptReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_expiry_blocks_reads_and_writes_before_pruning_only_expired_records(): void
    {
        $this->withoutVite();
        $this->freezeSecond();
        config(['patungan.retention_days' => 7]);
        $draft = ReceiptReview::EMPTY_DRAFT;
        $draft['items'][0]['name'] = 'Nasi goreng';
        $draft['items'][0]['unit_price'] = '33001';
        $receipt = app(ReceiptReview::class)->check($draft)['receipt'];
        $publish = app(PublishBill::class);
        $host = $publish->save($receipt, null, 0);
        $expired = app(BillAccess::class)->find($host, true);
        $this->assertTrue($expired->expires_at->equalTo(now()->addDays(7)));
        $this->travel(6)->days();
        $active = app(BillAccess::class)->find($publish->save($receipt, null, 0), true);

        foreach ([$expired, $active] as $bill) {
            app(SaveClaim::class)->save($bill->public_token, false, 1, null, 'Andi', [
                'items' => [$bill->items->first()->id => ['shared' => 1, 'sharers' => 2]],
            ]);
        }
        $this->travelTo($expired->expires_at->copy()->subSecond());
        $this->get(route('summary', $expired->public_token))->assertOk();
        $this->travelTo($expired->expires_at);
        $this->get(route('summary', $expired->public_token))->assertGone()->assertSee('kedaluwarsa');
        $this->post(route('reset', $host), ['revision' => 2, 'confirm' => 1])->assertGone();

        $this->artisan('model:prune', ['--model' => [Bill::class], '--pretend' => true])->assertSuccessful();
        $this->assertDatabaseCount('participants', 2);
        for ($i = 0; $i < 2; $i++) {
            $this->artisan('model:prune', ['--model' => [Bill::class]])->assertSuccessful();
            foreach (['bills', 'bill_items', 'participants', 'item_allocations', 'allocation_members'] as $table) {
                $this->assertDatabaseCount($table, 1);
            }
        }
        $this->get(route('manage', $host))->assertNotFound()->assertSee('kedaluwarsa');
        $this->get(route('summary', $active->public_token))->assertOk()->assertSee('Rp16.501');
    }
}
