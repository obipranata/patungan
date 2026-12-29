<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_guest_home_is_indonesian_and_referrers_are_disabled(): void
    {
        $this->withoutVite()->get('/')
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('lang="id"', false)
            ->assertSee('© '.now('Asia/Jakarta')->year.' Obi Pranata')
            ->assertSee('Foto struk, bagikan link, pilih pesanan.');
    }
}
