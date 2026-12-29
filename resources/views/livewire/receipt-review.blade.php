@php
    $rp = fn ($n) => $n === null ? '—' : 'Rp'.number_format($n, 0, ',', '.');
    $issue = fn ($key) => ($submitted || data_get($draft, $key) !== '') ? ($issues[$key] ?? null) : null;
    $saved = !$host && session()->has('reviewed_receipt');
@endphp
<main class="review" x-data
      x-on:review-invalid.window="$nextTick(() => $el.querySelector('[aria-invalid=true],.problem')?.scrollIntoView({block:'center'}))"
      x-on:review-saved.window="$nextTick(() => $el.querySelector('[role=status]')?.scrollIntoView({block:'center'}))">
    <h1>Periksa Struk</h1>
    <p>Cocokkan pesanan dan biaya dengan strukmu.</p>
    @if(session('scan'))
        <aside class="success">
            Hasil pindai masih berupa draf. Periksa semua angka dan biaya yang sudah termasuk dalam harga.
            @if(session('scan.currency') === null)Pastikan struk dalam rupiah.@endif
            @if(session('scan.subtotal') !== null)Subtotal pada struk {{ $rp(session('scan.subtotal')) }}.@endif
        </aside>
    @endif
    <form wire:submit="publish" novalidate>
        <section>
            <x-entry field="merchant_name" label="Nama tempat (opsional)" placeholder="Contoh: Kopi Sore" maxlength="255" :issue="$issue('merchant_name')" />
            <x-entry field="expected_participants" label="Jumlah peserta" numeric :issue="$issue('expected_participants')" />
            <p class="hint">Hitung dirimu jika kamu ikut memesan.</p>
        </section>
        <section>
            <h2>Pesanan</h2>
            <p class="hint">Masukkan harga setelah diskon per item.</p>
            @forelse($draft['items'] as $i => $item)
                <fieldset wire:key="item-{{ $i }}">
                    <div class="row">
                        <h3>Pesanan {{ $loop->iteration }}</h3>
                        <button type="button" class="remove" aria-label="Hapus pesanan {{ $loop->iteration }}" wire:click="removeItem({{ $i }})">Hapus</button>
                    </div>
                    <x-entry field="items.{{ $i }}.name" label="Nama pesanan" maxlength="255" placeholder="Contoh: Es kopi susu" :issue="$issue('items.'.$i.'.name')" />
                    <div class="prices">
                        <x-entry field="items.{{ $i }}.quantity" label="Jumlah" numeric :issue="$issue('items.'.$i.'.quantity')" />
                        <x-entry field="items.{{ $i }}.unit_price" label="Harga satuan" money placeholder="0" :issue="$issue('items.'.$i.'.unit_price')" />
                    </div>
                    <div class="row amount"><span>Total pesanan</span><b>{{ $rp($lines[$i] ?? null) }}</b></div>
                    @if(isset($issues["items.$i.total_price"]))
                        <p class="problem" role="alert">Total pada struk berbeda ({{ $rp((int) $item['total_price']) }}). Perbaiki harga atau jumlah pesanan.</p>
                        <button type="button" class="add" wire:click="$set('draft.items.{{ $i }}.total_price', '')">Gunakan total hitungan</button>
                    @endif
                </fieldset>
            @empty
                <p class="problem">{{ $issues['items'] }}</p>
            @endforelse
            <button type="button" class="add" wire:click="addItem" wire:loading.attr="disabled">＋ Tambah Pesanan</button>
        </section>
        <section>
            <h2>Biaya dan diskon</h2>
            <p class="hint">Isi dalam rupiah. Kosongkan pajak atau biaya layanan jika sudah termasuk dalam harga pesanan.</p>
            @foreach(['tax' => 'Pajak', 'service_charge' => 'Biaya Layanan', 'discount' => 'Diskon tagihan'] as $key => $label)
                <fieldset wire:key="charge-{{ $key }}">
                    <x-entry :field="$key" :label="$label" money placeholder="0" :issue="$issue($key)" />
                    @if($key === 'discount')
                        <p class="hint">Jangan masukkan lagi diskon per item.</p>
                    @endif
                    @if($receipt[$key] > 0)
                        @if($key === 'service_charge')
                            <label class="field">Jenis biaya layanan
                                <select wire:model.live="draft.service_charge_type" @if(isset($issues['service_charge_type'])) aria-invalid="true" @endif>
                                    <option value="unknown">Pilih jenis biaya</option>
                                    <option value="flat">Nominal tetap</option>
                                    <option value="percentage">Persentase</option>
                                </select>
                                @if(isset($issues['service_charge_type']))<span class="problem">{{ $issues['service_charge_type'] }}</span>@endif
                            </label>
                        @endif
                        @if(!($draft[$key.'_included'] ?? false))
                            <label class="field">Pembagian {{ strtolower($label) }}
                                <select wire:model.live="draft.{{ $key }}_method">
                                    <option value="proportional">Berdasarkan Pesanan</option>
                                    <option value="equal">Dibagi Rata</option>
                                </select>
                            </label>
                        @endif
                    @endif
                </fieldset>
            @endforeach
            @if(isset($issues['charges']))<p class="problem" role="alert">{{ $issues['charges'] }}</p>@endif
        </section>
        <section class="summary">
            <h2>Ringkasan struk</h2>
            <div class="row">Subtotal <b>{{ $rp($subtotal) }}</b></div>
            <div class="row">Pajak <b>{{ $receipt['tax_included'] ? 'Sudah termasuk' : $rp($receipt['tax']) }}</b></div>
            <div class="row">Biaya Layanan <b>{{ $receipt['service_charge_included'] ? 'Sudah termasuk' : $rp($receipt['service_charge']) }}</b></div>
            <div class="row">Diskon <b>{{ $receipt['discount'] ? '−' : '' }}{{ $rp($receipt['discount']) }}</b></div>
            <div class="row amount">Total tagihan <b>{{ $rp($grand) }}</b></div>
            <x-entry field="printed_total" label="Total pada struk (opsional)" money placeholder="0" :issue="$issue('printed_total')" />
            @if($grand !== null && $receipt['printed_total'] !== null && $receipt['printed_total'] !== $grand)
                <p class="problem">Selisih {{ $rp(abs($receipt['printed_total'] - $grand)) }}</p>
            @endif
            @if($conflict)<p class="problem" role="alert">{{ $conflict }}</p>@endif
            @if(!$host)
                <p class="hint">Patungan berlaku {{ config('patungan.retention_days') }} hari. Struk terkunci setelah pesanan pertama dikonfirmasi.</p>
                <button class="add" type="button" wire:click="save" wire:loading.attr="disabled">Simpan Draf</button>
            @else
                <a class="manual" href="{{ route('manage',$host) }}">Batal</a>
            @endif
            @if($saved)
                <p class="success" role="status">Draf tersimpan di sesi ini. Total tagihan {{ $rp($grand) }}.</p>
            @endif
            @if($submitted && $issues)<p role="alert" class="problem">Perbaiki bagian yang ditandai sebelum menyimpan.</p>@endif
        </section>
        <div class="actions">
            <div><span>Total tagihan</span><strong aria-live="polite">{{ $rp($grand) }}</strong></div>
            <button class="primary" type="submit" wire:loading.attr="disabled">{{ $host ? 'Perbarui Patungan' : 'Buat Patungan' }}</button>
        </div>
    </form>
</main>
