# Patungan

Patungan splits restaurant receipts in integer rupiah. Choose **Input Manual** on the home page to review a receipt at `/periksa`. Enter amounts as whole rupiah without separators. **Simpan Draf** checks the amounts and saves a reviewed copy in the current session. The host can resume it with **Lanjutkan Draf**. With a Gemini key, **Foto Struk** and **Pilih Foto** open the same editor after scanning.

See [Penyimpanan data Patungan](docs/penyimpanan-data.md) for receipt storage, privacy and retention details in Bahasa Indonesia.

## Publish and split a receipt

1. Select **Buat Patungan** after reviewing the receipt. Save the private management link. Anyone with this link can change claims.
2. Use **Salin Link** or **Bagikan via WhatsApp** to send the public URL. Include yourself in the participant count only if you claim an order.
3. Open the participant link. Enter your name and choose quantities using the minus and plus buttons. Use **Konfirmasi Pesanan** to save.
4. Return in the same browser to edit your claim. A secure cookie identifies each guest per bill. For local testing, use HTTPS or localhost and separate browser profiles for different guests.
5. Use the private link to correct or remove claims. The first claim locks the receipt. **Atur Ulang Pesanan** clears all claims and unlocks editing after confirmation.

Links expire after `BILL_RETENTION_DAYS` days, 30 by default. Summary totals remain estimates until all participants, items and shared slots are accounted for.

## Local setup

Use PHP 8.3 or newer with BCMath, GD with JPEG, PNG and WebP support, PDO MySQL and the Laravel extensions, Composer, Node.js 22.22 or newer, npm and MySQL 8.

1. Run `composer install` and `npm ci`.
2. Copy `.env.example` to `.env` if the file does not exist. Run `php artisan key:generate` on first setup.
3. Create an empty MySQL database named `patungan`. Set the database credentials in `.env`.
4. Run `php artisan migrate`, then `npm run build` and `php artisan serve`.

For manual entry without a running database, set `SESSION_DRIVER=file` and `CACHE_STORE=file` in the local environment. Use HTTPS for private cookies. Exclude private link paths and cookies from access logs.

## Optional receipt scanning

Set `GEMINI_API_KEY` in the server environment only. Use a Google AI Studio project with billing disabled. Confirm [model availability and pricing](https://ai.google.dev/gemini-api/docs/pricing) and check your [active rate limits](https://ai.google.dev/gemini-api/docs/rate-limits) before deploying. The app cannot determine the billing tier of a key. Leave the key empty to use manual entry alone.

| Environment variable | Default | Purpose |
| --- | --- | --- |
| GEMINI_MODEL | gemini-3.1-flash-lite | Model for receipt extraction |
| GEMINI_TIMEOUT | 25 | Maximum seconds per provider request |
| SCAN_IP_PER_MINUTE | 5 | Upload attempts per client IP per minute after basic upload checks |
| SCAN_GLOBAL_PER_MINUTE | 10 | Provider calls per minute across clients |
| SCAN_CACHE_SECONDS | 600 | Lifetime of a validated result for the same model and image hash |

Use a shared cache for multiple application servers. Keep credentials, request bodies, receipt images and model payloads out of logs. PHP removes temporary uploads at request shutdown. The app sends a re-encoded JPEG and caches only structured fields. Free-tier processing may use submitted data to improve Google services. Test real extraction only with approved, redacted receipts.

Allow 5 MB uploads by setting PHP `upload_max_filesize=5M` and `post_max_size=8M` or higher. Check the web server request limit too. Images over 25 megapixels are rejected before decoding to bound memory use. Enable PHP EXIF for JPEG orientation correction. For local development with a lower PHP default, run this command from the project root.

```sh
(cd public && php -d upload_max_filesize=5M -d post_max_size=8M -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php)
```

## Expiry and production setup

Each bill gets an expiry time at publication. The default is 30 days. Set `BILL_RETENTION_DAYS` before publishing to change it. Editing a bill leaves its expiry unchanged. The interface displays Western Indonesian Time (WIB).

Laravel checks expiry on access and schedules `model:prune` for the top of every hour. Deleting a bill also deletes its items, guests, allocations and memberships. Configure the host to run the scheduler once per minute. Replace the example directory with the deployed path.

```cron
* * * * * cd /var/www/patungan && php artisan schedule:run >> /dev/null 2>&1
```

Check `php artisan schedule:list` for the hourly entry. Preview affected rows with `php artisan model:prune --model='App\Models\Bill' --pretend`. If the scheduler stops, links still expire. Records remain in the database until the next successful cleanup.

For production, set `APP_ENV=production`, `APP_DEBUG=false`, the HTTPS `APP_URL` and `SESSION_SECURE_COOKIE=true`. Serve only the `public` directory. Keep session encryption enabled and use a persistent app key. Run the migrations and build assets before caching configuration, routes and views. Rebuild configuration after changing environment values.

## Verification

Run `php artisan test` with PDO SQLite. The concurrency test runs two PHP processes against a temporary SQLite file. Other database tests use in-memory SQLite by default. Run `vendor/bin/pint --test` to check formatting.

For MySQL, create a separate empty database named `patungan_test`. Set the test connection credentials in the shell and run `DB_CONNECTION=mysql DB_DATABASE=patungan_test vendor/bin/phpunit`. The tests rebuild tables. Never point them at a database containing data you need.

For mobile checks, run `npx playwright install chromium` once, stop any Vite development server and run `npm run test:mobile`. The suite builds assets and starts PHP on 127.0.0.1 port 8731 with a temporary SQLite database, a disposable app key and Gemini disabled. Screenshots and videos in `test-results/` use synthetic receipts and test links only. Check real device keyboards and camera behavior separately.

See the [release checklist](work/pstack/plans/release-checks.md) for coverage and outstanding verification.
