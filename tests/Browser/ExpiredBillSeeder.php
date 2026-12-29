<?php

namespace Tests\Browser;

use App\Models\Bill;
use Illuminate\Database\Seeder;

class ExpiredBillSeeder extends Seeder
{
    public function run(): void
    {
        Bill::forceCreate([
            'public_token' => str_repeat('a', 64),
            'host_token_hash' => hash('sha256', random_bytes(32)),
            'expected_participants' => 2,
            'expires_at' => now()->subDay(),
        ]);
    }
}
