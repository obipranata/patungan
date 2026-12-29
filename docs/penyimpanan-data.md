# Penyimpanan data Patungan

**Patungan tidak menyimpan foto struk secara permanen.** PHP menyimpan unggahan di berkas sementara selama permintaan berlangsung. Setelah pemindaian, pengguna dapat membuka kembali draf atau rincian tagihan, tetapi tidak dapat mengunduh foto asli dari Patungan.

## Lokasi dan masa simpan

Tabel ini menggunakan konfigurasi lokal proyek. Semua jalur relatif dihitung dari direktori utama Patungan.

| Data | Lokasi lokal | Masa berlaku |
| --- | --- | --- |
| Foto struk asli | Direktori sementara PHP, biasanya `/tmp` di Linux | PHP menghapus berkas saat permintaan selesai |
| Hasil pemindaian yang valid | `storage/framework/cache/data/` | 10 menit sejak hasil disimpan |
| Draf struk dan hasil pemeriksaan | `storage/framework/sessions/` | Hingga diterbitkan atau sesi berakhir setelah 120 menit tanpa aktivitas |
| Tagihan dan pilihan peserta | Basis data MySQL `patungan` | 30 hari sejak tagihan diterbitkan |
| Kunci untuk mengubah pesanan sendiri | Cookie `patungan_{id}` di peramban peserta | Hingga tagihan kedaluwarsa atau cookie dihapus |

Masa berlaku menentukan kapan aplikasi berhenti menggunakan data. Berkas cache dan sesi yang kedaluwarsa dapat tetap berada di disk hingga dibersihkan. Tagihan memiliki jadwal penghapusan tersendiri.

## Alur pemindaian foto

1. Pengguna memilih **Foto Struk** atau **Pilih Foto**, lalu menekan **Pindai Struk**. Server memeriksa ukuran dan isi gambar. Format yang didukung adalah JPEG, PNG, dan WebP dengan ukuran maksimal 5 MB dan resolusi maksimal 25 megapiksel.
2. Patungan mencari hasil pemindaian berdasarkan nama model dan hash SHA-256 berkas asli. Jika hasil masih berlaku, Patungan menggunakannya tanpa mengirim ulang foto.
3. Jika belum ada hasil, Patungan membuat salinan JPEG di memori dan mengirimkannya ke Google Gemini. Proses ini menghilangkan metadata asli. Aplikasi tidak menyalin foto ke `storage/app/public/` atau MySQL.
4. Patungan memeriksa hasil Gemini dan menyimpan data terstruktur yang valid dalam cache. Data ini dapat mencakup nama tempat, pesanan, harga, pajak, biaya layanan, dan diskon.
5. Pengguna memeriksa draf di **Periksa Struk**. Jika pemindaian gagal, draf sebelumnya tetap tersedia.

Penghapusan berkas sementara di server Patungan tidak mengatur masa simpan data di Google. Ketentuan layanan Gemini berlaku untuk gambar yang dikirim. Tutupi informasi pribadi sebelum memindai atau gunakan **Input Manual** agar foto tidak dikirim ke Gemini.

## Data setelah tagihan diterbitkan

Saat pengguna menekan **Buat Patungan**, aplikasi menyimpan data di lima tabel dan menghapus draf dari sesi.

| Tabel | Isi |
| --- | --- |
| `bills` | Nama tempat, biaya, diskon, jumlah peserta, token publik, hash token pengelola, dan waktu kedaluwarsa |
| `bill_items` | Nama pesanan, jumlah, dan harga satuan |
| `participants` | Nama peserta, nomor urut, dan hash token untuk mengubah pesanan |
| `item_allocations` | Jumlah pesanan yang dipilih dan jumlah orang yang berbagi |
| `allocation_members` | Peserta dan posisi masing-masing dalam pembagian pesanan |

Siapa pun yang memiliki link publik dapat melihat rincian tagihan. Simpan link pribadi pengelola di tempat aman. Jika peserta menghapus cookie atau berpindah peramban, pengelola masih dapat memperbaiki pesanannya melalui link pribadi.

**Atur Ulang Pesanan** menghapus peserta beserta pilihan mereka. Struk tetap tersedia dan tanggal kedaluwarsanya tetap sama.

## Konfigurasi

Periksa nilai berikut di `.env` pada server yang digunakan. Nilai lokal dapat berbeda dari [.env.example](../.env.example).

| Variabel | Nilai lokal atau bawaan | Fungsi |
| --- | --- | --- |
| `SESSION_DRIVER` | `file` | Menyimpan sesi dalam berkas lokal |
| `SESSION_LIFETIME` | `120` | Batas waktu tanpa aktivitas dalam menit |
| `SESSION_ENCRYPT` | `true` | Mengenkripsi isi sesi |
| `CACHE_STORE` | `file` | Menyimpan hasil pemindaian dalam cache berkas |
| `SCAN_CACHE_SECONDS` | `600` | Masa berlaku hasil pemindaian dalam detik |
| `BILL_RETENTION_DAYS` | `30` | Masa berlaku tagihan baru dalam hari, minimal satu hari |

Berkas `.env.example` menggunakan `database` untuk sesi dan cache. Dengan konfigurasi tersebut, Laravel menggunakan tabel `sessions` dan `cache`. Perubahan `BILL_RETENTION_DAYS` hanya berlaku untuk tagihan yang diterbitkan setelah perubahan.

Untuk melihat direktori sementara PHP CLI, jalankan perintah berikut dari terminal.

```sh
php -r 'echo ini_get("upload_tmp_dir") ?: sys_get_temp_dir(), PHP_EOL;'
```

PHP-FPM atau server web dapat menggunakan konfigurasi berbeda. Periksa `upload_tmp_dir` pada proses PHP yang menangani unggahan untuk memastikan lokasi di server.

## Penghapusan tagihan kedaluwarsa

Patungan menolak akses melalui link publik dan pribadi sejak waktu kedaluwarsa. Laravel menjadwalkan penghapusan setiap awal jam. Penghapusan tagihan juga menghapus seluruh data terkait di empat tabel lainnya.

Jalankan kedua perintah berikut dari direktori utama proyek untuk melihat jadwal dan jumlah tagihan yang akan dihapus. Opsi `--pretend` menjaga data tetap utuh.

```sh
php artisan schedule:list
php artisan model:prune --model='App\Models\Bill' --pretend
```

Jika penjadwal tidak berjalan, akses tetap berakhir tepat waktu, tetapi data masih berada di basis data. Ikuti [panduan konfigurasi penjadwal](../README.md#expiry-and-production-setup) agar server menjalankan penjadwal Laravel setiap menit.

## Referensi kode

- [Penerimaan unggahan dan pembuatan draf](../app/Http/Controllers/ScanReceipt.php)
- [Pemrosesan gambar dan cache Gemini](../app/Services/ReceiptExtractor.php)
- [Penyimpanan draf dalam sesi](../app/Livewire/ReceiptReview.php)
- [Penerbitan tagihan](../app/Actions/PublishBill.php)
- [Pemeriksaan akses dan cookie peserta](../app/Services/BillAccess.php)
- [Kriteria penghapusan tagihan](../app/Models/Bill.php) dan [jadwal pembersihan](../routes/console.php)
