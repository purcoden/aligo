<?php

namespace Tests\Unit;

use App\Services\Vipayment\VipaymentRejectedException;
use App\Support\SafeMessage;
use DomainException;
use League\Flysystem\UnableToWriteFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SafeMessageCustomerTest extends TestCase
{
    private const FALLBACK = 'Pesanan belum dapat diproses. Silakan coba lagi beberapa saat lagi.';

    public function test_bahasa_indonesia_aturan_bisnis_diteruskan(): void
    {
        $msg = 'Jumlah pesanan minimal 100.';

        $this->assertSame($msg, SafeMessage::forCustomer(new RuntimeException($msg), self::FALLBACK));
        $this->assertSame($msg, SafeMessage::forCustomer(new DomainException($msg), self::FALLBACK));
    }

    public function test_penolakan_provider_tidak_pernah_diteruskan(): void
    {
        $e = new VipaymentRejectedException('Saldo tidak mencukupi untuk transaksi ini.');

        $this->assertSame(self::FALLBACK, SafeMessage::forCustomer($e, self::FALLBACK));
    }

    public function test_istilah_internal_diganti_fallback(): void
    {
        foreach ([
            'Kredensial Tripay (TRIPAY_API_KEY) belum diisi di .env.',
            'Saldo provider tidak mencukupi untuk pesanan ini.',
            'Tripay transaction/detail: gagal',
            'Unable to write file at location: proofs/x.jpg.',
        ] as $raw) {
            $this->assertSame(self::FALLBACK, SafeMessage::forCustomer(new RuntimeException($raw), self::FALLBACK), $raw);
        }
    }

    public function test_pengecualian_library_tidak_bocor(): void
    {
        $e = UnableToWriteFile::atLocation('proofs/x.jpg', 'Access denied bucket aligo-private');

        $this->assertSame(self::FALLBACK, SafeMessage::forCustomer($e, self::FALLBACK));
        $this->assertSame(self::FALLBACK, SafeMessage::forCustomer(new \PDOException('SQLSTATE[HY000]'), self::FALLBACK));
    }

    public function test_gangguan_koneksi_dipetakan_ke_pesan_gangguan(): void
    {
        foreach ([
            'Gagal menghubungi Tripay: cURL error 28: Operation timed out',
            'Tripay membalas HTTP 502 dengan format bukan JSON.',
            'Koneksi ke VIP Reseller gagal: Connection refused',
        ] as $raw) {
            $this->assertSame(SafeMessage::OUTAGE, SafeMessage::forCustomer(new RuntimeException($raw), self::FALLBACK), $raw);
        }
    }

    public function test_layanan_nonaktif_tidak_menyebut_kode_atau_provider(): void
    {
        foreach ([
            'Layanan ML14-S14 sedang dinonaktifkan.',
            'Layanan ML14-S14 sedang kosong di sisi provider.',
        ] as $raw) {
            $this->assertSame(SafeMessage::UNAVAILABLE, SafeMessage::forCustomer(new RuntimeException($raw), self::FALLBACK));
        }
    }
}
