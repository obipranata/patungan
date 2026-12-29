import { expect, test } from '@playwright/test';

async function checkLayout(page, name, info) {
    await expect(page.locator('html')).toHaveAttribute('lang', 'id');
    const bounds = await page.evaluate(() => ({
        width: document.documentElement.scrollWidth,
        viewport: document.documentElement.clientWidth,
        small: [...document.querySelectorAll('button, .primary, input:not([type=hidden]):not([type=checkbox]), select')]
            .filter(el => el.getClientRects().length && el.getBoundingClientRect().height < 44)
            .map(el => el.outerHTML.slice(0, 90)),
    }));
    expect(bounds.width).toBeLessThanOrEqual(bounds.viewport);
    expect(bounds.small).toEqual([]);
    await page.screenshot({ path: info.outputPath(name + '.png'), mask: [page.locator('#private-link')] });
}

for (const width of [320, 390, 768]) {
    test('manual bill at ' + width + 'px', async ({ page, browser }, info) => {
        const viewport = { width, height: width === 320 ? 568 : 844 };
        await page.setViewportSize(viewport);
        const expired = await page.goto('/b/' + 'a'.repeat(64));
        expect(expired.status()).toBe(410);
        await expect(page.getByText(/sudah kedaluwarsa/)).toBeVisible();
        await checkLayout(page, 'expired', info);
        await page.goto('/');
        await checkLayout(page, 'home', info);
        await page.getByRole('link', { name: /Input Manual/ }).tap();
        await page.locator('[name="items.0.name"]').fill('Pizza');
        await page.locator('[name="items.0.quantity"]').fill('2');
        await page.locator('[name="items.0.unit_price"]').fill('25001');
        const prefixes = page.locator('.control .prefix');
        await expect(prefixes.first()).toBeVisible();
        for (const prefix of await prefixes.all()) {
            const aligned = await prefix.evaluate(el => {
                const label = el.getBoundingClientRect();
                const input = el.nextElementSibling.getBoundingClientRect();
                return label.height <= Math.ceil(parseFloat(getComputedStyle(el).lineHeight))
                    && label.right <= input.left && label.top >= input.top && label.bottom <= input.bottom;
            });
            expect(aligned).toBe(true);
        }
        await page.locator('[name="printed_total"]').fill('50001');
        await expect(page.getByText('Selisih Rp1')).toBeVisible();
        await page.locator('[name="printed_total"]').fill('50002');
        await expect(page.getByText('Selisih Rp1')).toHaveCount(0);
        await checkLayout(page, 'review', info);
        await page.getByRole('button', { name: 'Buat Patungan' }).tap();
        await expect(page.getByRole('heading', { name: 'Kelola Patungan' })).toBeVisible();
        const publicUrl = await page.locator('#public-link').inputValue();
        const privateUrl = await page.locator('#private-link').inputValue();
        expect(privateUrl).toBe(page.url());
        const whatsapp = new URL(await page.getByText('Bagikan via WhatsApp').getAttribute('href'));
        expect(whatsapp.searchParams.get('text')).toContain(publicUrl);
        expect(whatsapp.searchParams.get('text')).not.toContain(privateUrl);
        await checkLayout(page, 'manage', info);

        await page.goto(publicUrl);
        await page.getByLabel('Nama Kamu').fill('Andi');
        const quantity = page.getByRole('spinbutton', { name: /^Jumlah Pizza/ });
        await page.getByRole('button', { name: /^Tambah Jumlah Pizza/ }).tap();
        await expect(quantity).toHaveValue('1');
        await expect(page.locator('.actions strong')).toHaveText('Rp25.001');
        await page.getByRole('button', { name: /^Kurangi Jumlah Pizza/ }).tap();
        await expect(quantity).toHaveValue('0');
        await expect(page.getByRole('spinbutton')).toHaveCount(1);
        await page.getByRole('button', { name: /^Tambah Jumlah Pizza/ }).tap();
        await expect(page.locator('.actions strong')).toHaveText('Rp25.001');
        await expect(page.getByRole('button', { name: 'Konfirmasi Pesanan' })).toBeInViewport();
        await checkLayout(page, 'claim', info);
        await page.setViewportSize({ width, height: viewport.height - 220 });
        await page.getByLabel('Nama Kamu').focus();
        await expect(page.getByRole('button', { name: 'Konfirmasi Pesanan' })).toBeInViewport();
        await checkLayout(page, 'short-viewport', info);
        await page.setViewportSize(viewport);
        await page.getByRole('button', { name: 'Konfirmasi Pesanan' }).tap();
        await expect(page.getByText('Total Kamu')).toBeVisible();
        await expect(page.getByText(/Pizza belum dipilih/)).toBeVisible();

        const guest = await browser.newPage({ viewport, hasTouch: true, isMobile: true });
        try {
            await guest.goto(publicUrl);
            await guest.getByLabel('Nama Kamu').fill('Budi');
            await guest.getByRole('button', { name: /^Tambah Jumlah Pizza/ }).tap();
            await expect(guest.locator('.actions strong')).toHaveText('Rp25.001');
            await guest.getByRole('button', { name: 'Konfirmasi Pesanan' }).tap();
            await expect(guest.getByText('Patungan Selesai')).toBeVisible();
            await expect(guest.locator('#group')).toContainText('Rp50.002');
            await checkLayout(guest, 'summary', info);
            await guest.context().grantPermissions(['clipboard-read', 'clipboard-write']);
            await guest.getByRole('button', { name: 'Salin Ringkasan Patungan' }).tap();
            const copied = await guest.evaluate(() => navigator.clipboard.readText());
            expect(copied).toContain('Andi');
            expect(copied).toContain('Budi');
            expect(copied).not.toContain(privateUrl);
            await guest.getByRole('button', { name: 'Salin Rincian' }).first().tap();
            const individual = await guest.evaluate(() => navigator.clipboard.readText());
            expect(individual).toContain('Budi');
            expect(individual).not.toContain('Andi');
        } finally {
            await guest.close();
        }

        await page.goto(privateUrl);
        await page.getByRole('checkbox', { name: /memilih ulang/ }).check();
        await page.getByRole('button', { name: 'Atur Ulang Pesanan' }).tap();
        await expect(page.getByText('Ubah Struk')).toBeVisible();
        await page.goto(publicUrl);
        await expect(page.getByLabel('Nama Kamu')).toHaveValue('');
    });
}
