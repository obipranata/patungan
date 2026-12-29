<?php

namespace Tests\Feature;

use App\Actions\PublishBill;
use App\Actions\SaveClaim;
use App\Models\Bill;
use App\Models\ItemAllocation;
use App\Services\ReceiptReview;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConcurrentClaimTest extends TestCase
{
    use DatabaseMigrations;

    private ?string $file = null;

    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') === 'sqlite') {
            $this->file = tempnam(sys_get_temp_dir(), 'patungan-test-');
            config(['database.connections.sqlite.database' => $this->file]);
            DB::purge();
        }
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if ($this->file) {
            unlink($this->file);
        }
    }

    public function test_two_guests_compete_for_last_unit_and_last_shared_slot(): void
    {
        $draft = ReceiptReview::EMPTY_DRAFT;
        $draft['expected_participants'] = '3';
        $draft['items'][0] = ['name' => 'Teh', 'quantity' => '2', 'unit_price' => '10000', 'total_price' => ''];
        app(PublishBill::class)->save(app(ReceiptReview::class)->check($draft)['receipt'], null, 0);
        $bill = Bill::firstOrFail();
        $item = $bill->items()->firstOrFail()->id;
        app(SaveClaim::class)->save($bill->public_token, false, 1, null, 'Andi', [
            'items' => [$item => ['shared' => 1, 'sharers' => 2]],
        ]);
        $group = ItemAllocation::firstOrFail()->id;
        $this->race($bill->public_token, 2, ['items' => [$item => ['exclusive' => 1]]]);
        $this->assertDatabaseCount('participants', 2);
        $this->assertEquals(2, ItemAllocation::sum('quantity'));
        $this->race($bill->public_token, 3, ['join' => [$group => true]]);
        $this->assertDatabaseCount('participants', 3);
        $this->assertDatabaseCount('allocation_members', 3);
        $this->assertSame(2, ItemAllocation::findOrFail($group)->members()->count());
    }

    private function race(string $token, int $revision, array $selection): void
    {
        $connection = config('database.connections.'.config('database.default'));
        $claim = static function () use ($connection, $token, $revision, $selection) {
            config(['database.default' => 'race', 'database.connections.race' => $connection]);
            try {
                app(SaveClaim::class)->save($token, false, $revision, null, 'Budi', $selection);

                return 'saved';
            } catch (DomainException $error) {
                return $error->getMessage();
            }
        };
        $results = Concurrency::driver('process')->run([$claim, $claim]);
        $this->assertEqualsCanonicalizing(['saved', 'Patungan berubah. Periksa ketersediaan terbaru dan coba lagi.'], $results);
    }
}
