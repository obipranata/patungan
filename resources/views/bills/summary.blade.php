<x-page title="Ringkasan Patungan">
    @php
        $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
        $lines = [];
        foreach ($bill->items as $item) {
            foreach ($item->allocations as $allocation) {
                $lines[$allocation->id] = $allocation->quantity.' × '.$item->name.($allocation->expected_sharers > 1 ? ' ('.$allocation->expected_sharers.' orang)' : '');
            }
        }
    @endphp
    <main class="review bill">
        <a class="back" href="{{ route('claim',$bill->public_token) }}">← {{ $owner ? 'Ubah Pesanan Saya' : 'Pilih Pesanan' }}</a>
        <div id="group">
            <h1>Ringkasan Patungan</h1>
            <p>{{ $bill->merchant_name ?: 'Patungan' }}</p>
            <section class="summary">
                <h2>{{ $totals['complete'] ? 'Patungan Selesai' : 'Estimasi Total' }}</h2>
                <p>{{ $bill->participants->count() }} dari {{ $bill->expected_participants }} peserta</p>
                <div class="row">Total struk <b>{{ $rp($totals['grand_total']) }}</b></div>
                <div class="row">Sudah dibagi <b>{{ $rp($totals['allocated']) }}</b></div>
                @if($totals['unallocated'] < 0)
                    <div class="row">Sisa potongan <b>{{ $rp(-$totals['unallocated']) }}</b></div>
                    <p class="hint">Sebagian diskon belum terbagi. Periksa lagi pembagian pesanan dan diskon.</p>
                @else
                    <div class="row">Belum dibagi <b>{{ $rp($totals['unallocated']) }}</b></div>
                @endif
                @unless($totals['complete'])
                    <p class="hint">Total dapat berubah sampai semua peserta, pesanan, dan tempat berbagi terisi.</p>
                    @foreach($bill->items as $item)
                        @if(isset($totals['remaining_items'][$item->id]))
                            <p>{{ $totals['remaining_items'][$item->id] }} × {{ $item->name }} belum dipilih</p>
                        @endif
                    @endforeach
                    @foreach($totals['open_slots'] as $id=>$count)
                        <p>{{ $lines[$id] }} · {{ $count }} tempat tersisa</p>
                    @endforeach
                @endunless
            </section>
            @forelse($bill->participants->sortByDesc(fn($person) => $owner?->id === $person->id) as $person)
                @php($row = $totals['participants'][$person->id])
                <section class="summary">
                    @if($person->id === $owner?->id)<h2 data-omit>Total Kamu</h2>@endif
                    <div id="person-{{ $person->id }}">
                        <h2>{{ $person->name }} · #{{ $person->slot }}</h2>
                        @foreach($row['items'] as $id=>$amount)
                            <div class="row"><span>{{ $lines[$id] }}</span><b>{{ $rp($amount) }}</b></div>
                        @endforeach
                        @include('bills.amounts')
                        <div class="row amount">{{ $totals['complete'] ? 'Total' : 'Estimasi Total' }} <b>{{ $rp($row['total']) }}</b></div>
                    </div>
                    <button class="add" data-copy="person-{{ $person->id }}">Salin Rincian</button>
                </section>
            @empty
                <p>Belum ada pesanan yang dikonfirmasi.</p>
            @endforelse
        </div>
        <p class="hint">Berlaku hingga {{ $bill->expires_at->timezone('Asia/Jakarta')->translatedFormat('j F Y, H.i') }} WIB</p>
        <button class="primary" data-copy="group">Salin Ringkasan Patungan</button>
    </main>
</x-page>
