<x-page title="Bagi tagihan">
    <main class="home">
        <div class="hero-art" aria-hidden="true">
            <svg viewBox="0 0 330 220" fill="none" class="mx-auto w-full max-w-[370px]">
                <ellipse cx="164" cy="112" rx="139" ry="91" fill="#dbefde"/>
                <g transform="rotate(-9 164 112)">
                    <path d="M101 28H241V192L231 185L221 192L211 185L201 192L191 185L181 192L171 185L161 192L151 185L141 192L131 185L121 192L111 185L101 192Z" fill="#a7cdbb"/>
                    <path d="M94 20H234V184L224 177L214 184L204 177L194 184L184 177L174 184L164 177L154 184L144 177L134 184L124 177L114 184L104 177L94 184Z" fill="white" stroke="#094d40" stroke-width="2"/>
                    <path d="M148 42H180M112 81H157M112 98H144M112 115H169M193 81H216M193 98H216M193 115H216M112 151H143M184 151H216" stroke="#155947" stroke-width="6" stroke-linecap="round"/>
                    <path d="M109 61H219M109 133H219" stroke="#8bafa4" stroke-width="2" stroke-dasharray="5 4"/>
                </g>
                <g transform="rotate(9 239 151)">
                    <circle cx="239" cy="151" r="39" fill="#d4fc88" stroke="#094d40" stroke-width="2"/>
                    <path d="M221 151l13 12 23-26" stroke="#094d40" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
                </g>
                <path d="M57 55Q59 75 78 76Q60 78 57 97Q55 79 36 76Q55 74 57 55M266 17Q268 31 281 32Q268 34 266 47Q264 34 251 32Q264 30 266 17" fill="#008568"/>
                <path d="M74 147l-19 8m26 5-11 16" stroke="#00634c" stroke-width="4" stroke-linecap="round"/>
            </svg>
        </div>
        <h1>Bagi tagihan,<br>tanpa ribet.</h1>
        <p>Foto struk, bagikan link, pilih pesanan.</p>
        @if(session('scan_error'))
            <p class="problem scan-error" role="alert">{{ session('scan_error') }}</p>
        @endif
        @if(filled(config('services.gemini.key')))
            <form class="scan" id="scan" method="POST" enctype="multipart/form-data" action="{{ route('scan', absolute: false) }}">
                @csrf
                <div class="choices">
                    <label class="primary">Foto Struk
                        <input type="file" class="sr-only" name="photo" accept="image/jpeg,image/png,image/webp" capture="environment">
                    </label>
                    <label class="add">Pilih Foto
                        <input type="file" class="sr-only" name="image" accept="image/jpeg,image/png,image/webp">
                    </label>
                </div>
                <p class="hint" id="filename">JPEG, PNG, atau WebP · Maksimal 5 MB</p>
                @if(session()->has('receipt'))
                    <label class="included"><input type="checkbox" name="replace" value="1"> Ganti draf saya jika pemindaian berhasil.</label>
                @endif
                <button type="submit" class="primary">Pindai Struk</button>
                <p role="status" hidden>Sedang membaca struk…</p>
            </form>
        @else
            <p class="hint">Pemindaian foto belum tersedia. Masukkan pesanan secara manual.</p>
        @endif
        <a class="{{ filled(config('services.gemini.key')) ? 'manual' : 'primary' }}" href="{{ route('review', absolute: false) }}">{{ session()->has('receipt') ? 'Lanjutkan Draf' : 'Input Manual' }} <span aria-hidden="true">→</span></a>
    </main>
</x-page>
