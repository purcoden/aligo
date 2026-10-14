<?php

namespace Tests\Unit;

use App\Support\ProductNarrative;
use PHPUnit\Framework\TestCase;

class ProductNarrativeTest extends TestCase
{
    public function test_game_mentions_target_count_and_lowest_price(): void
    {
        $n = ProductNarrative::build([
            'name' => 'Mobile Legends ID',
            'kindLabel' => 'Game',
            'idLabel' => 'User ID',
            'zoneLabel' => 'Zone ID',
            'categories' => [['items' => [['price' => 3000], ['price' => 15000], ['price' => 1000, 'soldOut' => true]]]],
        ]);

        $this->assertSame('Top Up Mobile Legends ID Otomatis, Pilih dari 2 Nominal', $n['heading']);
        $this->assertStringContainsString('user id dan zone id', $n['paragraphs'][0]);
        $this->assertStringContainsString('mulai Rp3.000', $n['paragraphs'][0]);
    }

    public function test_voucher_without_target_skips_id_tip(): void
    {
        $n = ProductNarrative::build([
            'name' => 'Steam Wallet',
            'kindLabel' => 'Voucher',
            'noTarget' => true,
            'categories' => [['items' => [['price' => 12000]]]],
        ]);

        $this->assertSame('Beli Steam Wallet Otomatis dan Cepat', $n['heading']);
        $this->assertCount(3, $n['tips']);
    }

    public function test_handles_empty_catalog(): void
    {
        $n = ProductNarrative::build(['name' => 'Roblox', 'kindLabel' => 'Game']);

        $this->assertStringNotContainsString('Rp', $n['paragraphs'][0]);
    }
}
