@php
    $message = match ($exception->getStatusCode()) {
        403 => 'Kamu tidak punya akses untuk mengubah pesanan ini.',
        409 => 'Struk terkunci karena peserta sudah memilih pesanan.',
        410 => 'Patungan ini sudah kedaluwarsa.',
        419 => 'Sesi berakhir. Muat ulang halaman dan coba lagi.',
        422 => 'Data tidak valid. Periksa kembali isianmu.',
        429 => 'Terlalu banyak percobaan. Coba lagi sebentar.',
        404 => 'Link tidak ditemukan atau patungan sudah kedaluwarsa.',
        default => 'Permintaan tidak dapat diproses. Periksa kembali isianmu.',
    };
@endphp
<x-page title="Patungan">
    <main><h1>{{ $message }}</h1><a class="manual" href="/">Kembali ke Beranda</a></main>
</x-page>
