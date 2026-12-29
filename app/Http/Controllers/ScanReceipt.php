<?php

namespace App\Http\Controllers;

use App\Services\ReceiptExtractor;
use App\Services\ReceiptReview;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class ScanReceipt
{
    public function __invoke(Request $request, ReceiptExtractor $extractor): RedirectResponse
    {
        $file = $request->file('photo') ?? $request->file('image');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            $message = $file instanceof UploadedFile && $file->getError() === UPLOAD_ERR_INI_SIZE
                ? 'Foto melebihi batas unggahan server. Pilih foto yang lebih kecil.'
                : 'Pilih foto struk yang valid terlebih dahulu.';

            return redirect('/')->with('scan_error', $message);
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            return redirect('/')->with('scan_error', 'Ukuran foto maksimal 5 MB.');
        }
        if ($request->session()->has('receipt') && ! $request->boolean('replace')) {
            return redirect('/')->with('scan_error', 'Konfirmasi penggantian draf atau lanjutkan draf yang ada.');
        }
        try {
            $result = $extractor->extract($file, $request->ip());
        } catch (DomainException $error) {
            return redirect('/')->with('scan_error', $error->getMessage());
        }

        $draft = [
            'merchant_name' => (string) $result['merchant_name'],
            'items' => array_map(fn ($row) => array_map('strval', $row), $result['items']),
            'tax' => (string) $result['tax'],
            'service_charge' => (string) $result['service_charge'],
            'service_charge_type' => $result['service_charge_type'],
            'service_charge_method' => $result['service_charge_type'] === 'flat' ? 'equal' : 'proportional',
            'discount' => (string) $result['discount'],
            'printed_total' => (string) $result['grand_total'],
        ] + ReceiptReview::EMPTY_DRAFT;
        $request->session()->forget('reviewed_receipt');
        $request->session()->put('receipt', $draft);

        return redirect()->route('review')->with('scan', [
            'subtotal' => $result['subtotal'], 'currency' => $result['currency'],
        ]);
    }
}
