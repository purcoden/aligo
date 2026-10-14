<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tes TIDAK boleh menghubungi provider nyata (Tripay, VIP Reseller, dst.):
        // permintaan HTTP tanpa Http::fake() di tes langsung gagal alih-alih keluar
        // ke jaringan, walaupun .env lokal berisi kunci sungguhan.
        Http::preventStrayRequests();
    }
}
