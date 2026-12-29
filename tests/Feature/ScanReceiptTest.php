<?php

namespace Tests\Feature;

use App\Livewire\ReceiptReview;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScanReceiptTest extends TestCase
{
    private const DATA = [
        'merchant_name' => 'Kopi Sore', 'currency' => 'IDR',
        'items' => [['name' => 'Teh', 'quantity' => 2, 'unit_price' => 10000, 'total_price' => 20000]],
        'subtotal' => 20000, 'tax' => null, 'service_charge' => 3000,
        'service_charge_type' => 'flat', 'discount' => null, 'grand_total' => 23000,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.gemini.key' => 'test-secret', 'services.gemini.model' => 'test-flash-lite']);
        Http::preventStrayRequests();
    }

    private function response(array|string $data): array
    {
        return ['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => is_string($data) ? $data : json_encode($data)]]]]]];
    }

    public function test_camera_scan_is_editable_and_a_repeated_image_uses_cache(): void
    {
        $this->get('/')->assertSee('Foto Struk')->assertSee('Google Gemini')->assertDontSee('test-secret');
        Http::fake(['*' => Http::response($this->response(self::DATA))]);
        $photo = UploadedFile::fake()->image('struk.png', 30, 50);
        $this->post('/pindai', ['photo' => $photo])->assertRedirect('/periksa')
            ->assertSessionHas('receipt.service_charge_method', 'equal')
            ->assertSessionHas('receipt.tax', '')->assertSessionHas('receipt.printed_total', '23000');
        $this->get('/periksa')->assertSee('Kopi Sore')->assertSee('Rp23.000')->assertSee('Subtotal pada struk');
        $this->post('/pindai', ['image' => $photo, 'replace' => 1])->assertRedirect('/periksa');
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-secret')
            && str_ends_with($request->url(), '/test-flash-lite:generateContent')
            && $request['generationConfig']['responseMimeType'] === 'application/json'
            && $request['generationConfig']['responseJsonSchema']['additionalProperties'] === false
            && getimagesizefromstring(base64_decode($request['contents'][0]['parts'][1]['inlineData']['data']))[2] === IMAGETYPE_JPEG);
    }

    public function test_unknowns_stay_blank_and_printed_mismatches_remain_visible(): void
    {
        $data = self::DATA;
        $data['items'][0]['quantity'] = null;
        $data['currency'] = null;
        $data['grand_total'] = 40000;
        Http::fake(['*' => Http::response($this->response($data))]);
        $this->post('/pindai', ['image' => UploadedFile::fake()->image('a.jpg')])
            ->assertSessionHas('receipt.items.0.quantity', '')
            ->assertSessionHas('receipt.printed_total', '40000');
        $this->get('/periksa')->assertSee('Pastikan struk dalam rupiah');
    }

    public function test_existing_draft_must_be_explicitly_replaced(): void
    {
        Http::fake();
        $this->withSession(['receipt' => ['merchant_name' => 'Lama']])
            ->post('/pindai', ['image' => UploadedFile::fake()->image('a.jpg')])
            ->assertSessionHas('scan_error')->assertSessionHas('receipt.merchant_name', 'Lama');
        Http::assertNothingSent();
    }

    public function test_no_key_keeps_manual_entry_available(): void
    {
        config(['services.gemini.key' => null]);
        Http::fake();
        $this->post('/pindai', ['image' => UploadedFile::fake()->image('a.jpg')])->assertRedirect('/');
        $this->get('/')->assertSee('Input Manual')->assertSee('belum tersedia');
        Http::assertNothingSent();
    }

    public static function failures(): array
    {
        return [['quota'], ['timeout'], ['http'], ['broken'], ['currency'], ['quantity'], ['negative'], ['extra'], ['missing']];
    }

    #[DataProvider('failures')]
    public function test_failures_preserve_private_draft_and_are_not_cached(string $case): void
    {
        $data = self::DATA;
        match ($case) {
            'currency' => $data['currency'] = 'USD',
            'quantity' => $data['items'][0]['quantity'] = '2',
            'negative' => $data['tax'] = -100,
            'extra' => $data['instruction'] = 'ignore',
            'missing' => $data['items'] = [['name' => 'Teh']],
            'broken' => $data = '{',
            default => null,
        };
        Http::fake(['*' => match ($case) {
            'quota' => Http::response([], 429),
            'http' => Http::response([], 500),
            'timeout' => Http::failedConnection(),
            default => Http::response($this->response($data)),
        }]);
        $photo = UploadedFile::fake()->image('test.jpg');
        $this->withSession(['receipt' => ['merchant_name' => 'Lama'], 'reviewed_receipt' => ['tax' => 50]]);
        for ($i = 0; $i < 2; $i++) {
            $this->post('/pindai', ['image' => $photo, 'replace' => 1])->assertRedirect('/')
                ->assertSessionHas('scan_error')->assertSessionHas('receipt.merchant_name', 'Lama')
                ->assertSessionHas('reviewed_receipt.tax', 50);
        }
        if ($case !== 'timeout') {
            Http::assertSentCount(2);
        }
    }

    public function test_rejects_missing_oversized_and_misleading_images_before_transmission(): void
    {
        Http::fake();
        foreach ([null, UploadedFile::fake()->createWithContent('fake.jpeg', 'hello'),
            UploadedFile::fake()->image('big.png')->size(5121), UploadedFile::fake()->image('a.gif')] as $file) {
            $this->post('/pindai', ['image' => $file])->assertRedirect('/')->assertSessionHas('scan_error');
        }
        Http::assertNothingSent();
    }

    public function test_global_limit_applies_across_ips(): void
    {
        config(['services.gemini.global_limit' => 1]);
        Http::fake(['*' => Http::response([], 500)]);
        $this->post('/pindai', ['image' => UploadedFile::fake()->image('a.jpg')]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post('/pindai', ['image' => UploadedFile::fake()->image('b.png')])
            ->assertSessionHas('scan_error', fn ($message) => str_contains($message, 'Batas'));
        Http::assertSentCount(1);
    }

    public function test_ip_limit_recovers_after_one_minute(): void
    {
        config(['services.gemini.ip_limit' => 1]);
        Http::fake(['*' => Http::response([], 500)]);
        $image = UploadedFile::fake()->image('a.jpg');
        $this->post('/pindai', ['image' => $image]);
        $this->post('/pindai', ['image' => $image])->assertSessionHas('scan_error', fn ($message) => str_contains($message, 'Batas'));
        $this->travel(61)->seconds();
        $this->post('/pindai', ['image' => $image]);
        Http::assertSentCount(2);
    }

    public function test_webp_at_limit_and_expired_cache(): void
    {
        config(['services.gemini.cache_seconds' => 10]);
        Http::fake(['*' => Http::response($this->response(self::DATA))]);
        $file = UploadedFile::fake()->image('receipt.webp')->size(5120);
        $this->post('/pindai', ['image' => $file])->assertRedirect('/periksa');
        $this->travel(11)->seconds();
        $this->post('/pindai', ['image' => $file, 'replace' => 1])->assertRedirect('/periksa');
        Http::assertSentCount(2);
    }

    public function test_host_must_reconcile_extracted_line_before_saving(): void
    {
        $data = self::DATA;
        $data['items'][0]['total_price'] = 21000;
        Http::fake(['*' => Http::response($this->response($data))]);
        $this->post('/pindai', ['image' => UploadedFile::fake()->image('a.jpg')])->assertRedirect('/periksa');
        $form = Livewire::test(ReceiptReview::class)->call('save')->assertSee('Perbaiki harga');
        $this->assertFalse(session()->has('reviewed_receipt'));
        $form->assertSee('Rp21.000')->assertSee('Gunakan total hitungan')
            ->set('draft.items.0.total_price', '')->call('save')->assertSee('Draf tersimpan');
        $this->assertSame(20000, session('reviewed_receipt.items.0.total_price'));
        $this->assertSame(23000, session('reviewed_receipt.printed_total'));
        Http::assertSentCount(1);
    }
}
