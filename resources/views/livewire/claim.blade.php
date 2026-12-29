@php($rp = fn ($value) => 'Rp'.number_format($value, 0, ',', '.'))
<main class="review bill">
    <a class="back" href="{{ $host ? route('manage',$token) : route('summary',$token) }}">{{ $host ? '← Kelola Patungan' : 'Ringkasan Patungan →' }}</a>
    <h1>{{ $host ? 'Ubah Pesanan' : 'Pilih Pesanan' }}</h1>
    <p>{{ $bill->merchant_name ?: 'Patungan' }} · {{ $bill->expected_participants }} peserta</p>
    <p class="hint">Berlaku hingga {{ $bill->expires_at->timezone('Asia/Jakarta')->translatedFormat('j F Y, H.i') }} WIB</p>
    @if($full)
        <p class="success">Semua tempat peserta sudah terisi. Hubungi pembuat patungan untuk mengubah pesanan.</p>
    @else
    <form wire:submit="confirm" novalidate>
        <section>
            <label class="field">{{ $host ? 'Nama peserta' : 'Nama Kamu' }}
                <span class="control"><input type="text" wire:model="name" maxlength="80" placeholder="Contoh: Andi" autocomplete="given-name"></span>
            </label>
        </section>
        @foreach($rows as ['item'=>$item,'remaining'=>$remaining,'groups'=>$groups])
            <section wire:key="line-{{ $item->id }}">
                <div class="row"><h2>{{ $item->name }}</h2><b>{{ $rp($item->unit_price) }}</b></div>
                <p class="hint">{{ $remaining }} dari {{ $item->quantity }} tersedia untuk dipilih</p>
                @foreach($groups as $group)
                    @php($joined = $selection['join'][$group['id']])
                    <label class="group-choice" wire:key="group-{{ $group['id'] }}">
                        <input type="checkbox" wire:model.live="selection.join.{{ $group['id'] }}" @disabled(!$group['open'] && !$group['mine'])>
                        <span><b>{{ $group['quantity'] }} porsi untuk {{ $group['size'] }} orang</b><br>
                        {{ $group['names'] }} · {{ $group['open'] }} tempat tersisa<br>
                        {{ $joined ? 'Ikut berbagi' : ($group['open'] ? 'Gabung pesanan' : 'Sudah penuh') }}</span>
                    </label>
                @endforeach
                @if($remaining)
                    <x-quantity field="selection.items.{{ $item->id }}.exclusive" label="Jumlah {{ $item->name }}"
                        :max="$remaining" />
                @endif
            </section>
        @endforeach
        <section class="summary">
            <h2>Rincian estimasi</h2>
            @if($preview)
                @include('bills.amounts', ['row'=>$preview])
            @else
                <p>Pilih minimal satu pesanan.</p>
            @endif
        </section>
        <div class="claim-footer">
            @if($notice || $problem)<p role="alert" class="problem">{{ $notice ?: $problem }}</p>@endif
            <div class="actions">
                <div><span>Estimasi Total</span><strong aria-live="polite">{{ $rp($preview['total'] ?? 0) }}</strong></div>
                <button type="submit" class="primary" wire:loading.attr="disabled" @disabled(!$preview)>{{ $personId ? 'Simpan Perubahan' : 'Konfirmasi Pesanan' }}</button>
            </div>
        </div>
    </form>
    @endif
</main>
