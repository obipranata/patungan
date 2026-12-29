<?php

namespace App\Services;

use App\Models\Bill;
use DomainException;

class ReceiptReview
{
    public const ITEM = ['name' => '', 'quantity' => '1', 'unit_price' => '', 'total_price' => ''];

    public const EMPTY_DRAFT = [
        'merchant_name' => '', 'expected_participants' => '2',
        'items' => [self::ITEM],
        'tax' => '', 'tax_method' => 'proportional', 'tax_included' => false,
        'service_charge' => '', 'service_charge_type' => 'unknown',
        'service_charge_method' => 'proportional', 'service_charge_included' => false,
        'discount' => '', 'discount_method' => 'proportional', 'printed_total' => '',
    ];

    public function __construct(private BillCalculator $calculator) {}

    public function check(array $draft): array
    {
        $issues = [];
        $receipt = [];
        $merchant = trim($draft['merchant_name']);
        if (mb_strlen($merchant) > 255) {
            $issues['merchant_name'] = 'Gunakan maksimal 255 karakter.';
        }
        $receipt['merchant_name'] = $merchant === '' ? null : $merchant;
        $count = $this->number($draft['expected_participants']);
        if ($count < 2 || $count > 65535) {
            $issues['expected_participants'] = 'Masukkan 2 hingga 65.535 peserta.';
        }
        $receipt['expected_participants'] = $count;
        [$items, $lines] = $this->items($draft['items'], $issues);
        $this->charges($draft, $receipt, $issues);
        $receipt['items'] = $items;
        $subtotal = $grand = null;
        if ($items && count($items) === count($draft['items'])) {
            try {
                $subtotal = $this->subtotal($lines);
                $bill = (new Bill)->forceFill($receipt);
                $grand = $this->calculator->receiptTotals($bill, $subtotal)['grand_total'];
                if ($receipt['printed_total'] !== null && $receipt['printed_total'] !== $grand) {
                    $issues['printed_total'] = 'Total berbeda dari struk. Periksa pesanan, biaya, dan diskon.';
                }
            } catch (DomainException $exception) {
                $issues['charges'] = $exception->getMessage();
            }
        }

        return compact('issues', 'lines', 'subtotal', 'grand', 'receipt');
    }

    private function subtotal(array $lines): int
    {
        $sum = 0;
        foreach ($lines as $amount) {
            if ($amount > PHP_INT_MAX - $sum) {
                throw new DomainException('Jumlah tagihan terlalu besar.');
            }
            $sum += $amount;
        }

        return $sum;
    }

    private function items(array $rows, array &$issues): array
    {
        $items = $lines = [];
        if (! $rows) {
            $issues['items'] = 'Tambahkan minimal satu pesanan.';
        }

        foreach ($rows as $index => $row) {
            $prefix = "items.$index.";
            $name = trim($row['name']);
            if ($name === '' || mb_strlen($name) > 255) {
                $issues[$prefix.'name'] = 'Isi nama pesanan, maksimal 255 karakter.';
            }
            $quantity = $this->number($row['quantity']);
            $price = $this->number($row['unit_price']);
            if ($quantity < 1 || $quantity > 4294967295) {
                $issues[$prefix.'quantity'] = 'Masukkan jumlah bulat mulai dari 1 hingga 4.294.967.295.';
            }
            if ($price === null) {
                $issues[$prefix.'unit_price'] = 'Isi harga dalam rupiah tanpa tanda baca.';
            }
            if ($quantity < 1 || $price === null || $quantity > 4294967295) {
                continue;
            }
            if ($price > intdiv(PHP_INT_MAX, $quantity)) {
                $issues[$prefix.'unit_price'] = 'Nilai pesanan terlalu besar.';

                continue;
            }
            $total = $lines[$index] = $price * $quantity;
            if ($row['total_price'] !== '' && $this->number($row['total_price']) !== $total) {
                $issues[$prefix.'total_price'] = 'Jumlah × harga satuan harus sama dengan total baris. Perbaiki harga atau pisahkan pesanan.';
            }
            $items[] = ['name' => $name, 'quantity' => $quantity, 'unit_price' => $price, 'total_price' => $total];
        }

        return [$items, $lines];
    }

    private function charges(array $draft, array &$receipt, array &$issues): void
    {
        foreach (['tax', 'service_charge', 'discount', 'printed_total'] as $key) {
            $value = $this->number($draft[$key]);
            if ($draft[$key] !== '' && $value === null) {
                $issues[$key] = 'Masukkan rupiah dalam angka bulat tanpa tanda baca.';
            }
            $receipt[$key] = $value ?? ($key === 'printed_total' ? null : 0);
            if ($key === 'printed_total') {
                continue;
            }
            $method = $draft[$key.'_method'];
            if (! in_array($method, ['equal', 'proportional'], true)) {
                $issues[$key.'_method'] = 'Pilih cara pembagian.';
            }
            $receipt[$key.'_method'] = $method;
        }
        foreach (['tax', 'service_charge'] as $key) {
            $receipt[$key.'_included'] = $draft[$key.'_included'] && $receipt[$key] > 0;
        }
        $type = $draft['service_charge_type'];
        if (! in_array($type, ['unknown', 'flat', 'percentage'], true) || ($receipt['service_charge'] && $type === 'unknown')) {
            $issues['service_charge_type'] = 'Pilih jenis biaya layanan pada struk.';
        }
        $receipt['service_charge_type'] = $type;

    }

    private function number(string|int|null $input): ?int
    {
        if (! ctype_digit((string) $input)) {
            return null;
        }
        $digits = ltrim((string) $input, '0') ?: '0';

        return (string) (int) $digits === $digits ? (int) $digits : null;
    }
}
