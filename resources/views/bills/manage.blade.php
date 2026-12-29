<x-page title="Kelola Patungan">
    @php($public = route('claim',$bill->public_token))
    <main class="review bill">
        <h1>Kelola Patungan</h1>
        <p>{{ $bill->merchant_name ?: 'Patungan' }} · Berlaku hingga {{ $bill->expires_at->timezone('Asia/Jakarta')->translatedFormat('j F Y, H.i') }} WIB</p>
        @if(session('warning'))<p class="problem" role="alert">{{ session('warning') }}</p>@endif
        @if(session('message'))<p class="success" role="status">{{ session('message') }}</p>@endif
        <section>
            <h2>Bagikan Link</h2>
            <p>Kirim link ini ke peserta agar mereka bisa memilih pesanan.</p>
            <input class="link-text" id="public-link" aria-label="Link peserta" readonly value="{{ $public }}">
            <button class="add" data-copy="public-link">Salin Link</button>
            <a class="primary" href="https://wa.me/?text={{ rawurlencode('Yuk, pilih pesananmu di Patungan! '.$public) }}" rel="noreferrer noopener" target="_blank">Bagikan via WhatsApp</a>
            <a class="manual" href="{{ $public }}">Pilih Pesanan Saya →</a>
        </section>
        <section class="private">
            <h2>Link pribadi pengelola</h2>
            <p>Simpan link ini untuk mengelola patungan. Jangan bagikan. Jika hilang, kamu bisa kehilangan akses.</p>
            <button class="add" data-copy="private-link">Salin Link Pribadi</button>
            <input class="link-text" id="private-link" aria-label="Link pribadi pengelola" readonly value="{{ route('manage',$host) }}">
        </section>
        <section>
            <h2>Peserta · {{ $bill->participants->count() }}/{{ $bill->expected_participants }}</h2>
            <a class="manual" href="{{ route('summary',$bill->public_token) }}">Ringkasan Patungan →</a>
            @forelse($bill->participants as $person)
                <fieldset>
                    <div class="row"><b>{{ $person->name }} · #{{ $person->slot }}</b><b>Rp{{ number_format($totals['participants'][$person->id]['total'],0,',','.') }}</b></div>
                    <a class="manual" href="{{ route('correct',[$host,$person->id]) }}">Ubah Pesanan</a>
                    <details><summary>Hapus peserta</summary>
                        <form method="post" action="{{ route('remove',[$host,$person->id]) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $bill->revision }}">
                            <label class="included"><input type="checkbox" name="confirm" value="1"> Hapus peserta ini beserta pesanannya.</label>
                            <button class="remove">Hapus Peserta</button>
                        </form>
                    </details>
                </fieldset>
            @empty
                <p>Belum ada peserta yang memilih pesanan.</p>
            @endforelse
        </section>
        <section>
            @if($bill->locked_at)
                <h2>Struk terkunci</h2>
                <p>Untuk mengubah struk atau jumlah peserta, hapus semua pilihan terlebih dahulu.</p>
                <form method="post" action="{{ route('reset',$host) }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $bill->revision }}">
                    <label class="included"><input type="checkbox" name="confirm" value="1"> Saya mengerti semua peserta harus memilih ulang.</label>
                    <button class="remove">Atur Ulang Pesanan</button>
                </form>
            @else
                <a class="primary" href="{{ route('edit-receipt',$host) }}">Ubah Struk</a>
            @endif
        </section>
    </main>
</x-page>
