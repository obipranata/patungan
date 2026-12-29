<?php

namespace Tests\Feature;

use App\Livewire\ReceiptReview;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function coffee()
    {
        return Livewire::test(ReceiptReview::class)
            ->set('draft.items.0.name', 'Americano')
            ->set('draft.items.0.quantity', '2')
            ->set('draft.items.0.unit_price', '25000');
    }

    public function test_manual_home_and_editor(): void
    {
        $this->get('/')->assertSee('Input Manual');
        $this->get('/periksa')->assertOk()->assertSee('Periksa Struk')->assertSee('Jumlah peserta')
            ->assertDontSee('name="items.0.total_price"', false)->assertDontSee('Gunakan total hitungan');
    }

    public function test_mismatched_line_and_printed_total_block_save_until_fixed(): void
    {
        $form = $this->coffee()->set('draft.items.0.total_price', '51000')
            ->set('draft.printed_total', '52000')->call('save')
            ->assertSee('Perbaiki harga')->assertSee('Selisih Rp2.000');
        $this->assertFalse(session()->has('reviewed_receipt'));
        $form->set('draft.items.0.total_price', '50000')->call('save');
        $this->assertFalse(session()->has('reviewed_receipt'));
        $form->set('draft.printed_total', '50000')->call('save')->assertSee('Draf tersimpan');
        $this->assertSame(50000, session('reviewed_receipt.items.0.total_price'));
        $this->assertSame(0, session('reviewed_receipt.tax'));
        Livewire::test(ReceiptReview::class)->assertSet('draft.items.0.name', 'Americano');
        $form->set('draft.items.0.quantity', '3');
        $this->assertFalse(session()->has('reviewed_receipt'));
    }

    public function test_charges_and_included_tax(): void
    {
        $this->coffee()->set('draft.tax', '5000')->set('draft.tax_included', true)
            ->set('draft.service_charge', '3000')->assertDontSee('type="checkbox"', false)
            ->call('save')->assertSee('Pilih jenis biaya layanan')
            ->set('draft.service_charge_type', 'flat')->assertSet('draft.service_charge_method', 'equal')
            ->set('draft.service_charge_type', 'percentage')->assertSet('draft.service_charge_method', 'proportional')
            ->set('draft.service_charge_method', 'equal')->set('draft.discount', '1000')
            ->set('draft.printed_total', '52000')->call('save')->assertSee('Draf tersimpan');
        $this->assertSame('equal', session('reviewed_receipt.service_charge_method'));
        $this->assertSame('proportional', session('reviewed_receipt.discount_method'));
        $this->assertTrue(session('reviewed_receipt.tax_included'));
    }

    public function test_invalid_fields_and_empty_receipt(): void
    {
        $this->coffee()->set('draft.items.0.quantity', '0')->set('draft.items.0.unit_price', '-1')
            ->set('draft.expected_participants', '1')->set('draft.discount', '1.5')
            ->call('save')->assertSee('Masukkan jumlah bulat')->assertSee('Isi harga')
            ->assertSee('Masukkan 2')->assertSee('Masukkan rupiah')->call('removeItem', 0)
            ->call('save')->assertSee('Tambahkan minimal satu pesanan')->call('addItem')->assertSee('Nama pesanan');
        $this->assertFalse(session()->has('reviewed_receipt'));
    }

    public function test_multiple_lines_and_excess_discount(): void
    {
        $this->coffee()->call('addItem')->set('draft.items.1.name', 'Teh')
            ->set('draft.items.1.unit_price', '5000')->assertSee('Rp55.000')
            ->set('draft.discount', '56000')->call('save')->assertSee('Biaya atau diskon tidak valid')
            ->set('draft.discount', '0')->call('removeItem', 0)->call('save')->assertSee('Rp5.000');
        $this->assertSame('Teh', session('reviewed_receipt.items.0.name'));
    }

    public function test_zero_subtotal_requires_equal_split_and_service_can_be_included(): void
    {
        $this->coffee()->set('draft.items.0.unit_price', '0')
            ->set('draft.tax', '500')->call('save')->assertSee('Gunakan Dibagi Rata')
            ->set('draft.tax_method', 'equal')->set('draft.service_charge', '100')
            ->set('draft.service_charge_type', 'percentage')->set('draft.service_charge_included', true)
            ->set('draft.printed_total', '500')->call('save')->assertSee('Draf tersimpan');
        $this->assertTrue(session('reviewed_receipt.service_charge_included'));
    }

    public function test_oversized_totals_cannot_be_saved(): void
    {
        $this->coffee()->set('draft.items.0.unit_price', (string) PHP_INT_MAX)
            ->call('save')->assertSee('Nilai pesanan terlalu besar')
            ->set('draft.items.0.quantity', '1')->call('addItem')
            ->set('draft.items.1.name', 'Teh')->set('draft.items.1.unit_price', '1')
            ->call('save')->assertSee('Jumlah tagihan terlalu besar');
        $this->assertFalse(session()->has('reviewed_receipt'));
    }
}
