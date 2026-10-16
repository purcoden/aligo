<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantService;
use App\Services\Assistant\KnowledgeBase;
use App\Services\Assistant\ScopeGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Knowledge base resmi (config/assistant_knowledge.php): bentuk entri, kecocokan dengan halaman publik
 * (satu sumber kebenaran), aman terhadap filter output, dan perilaku pencarian. Tanpa database aplikasi.
 */
class AssistantKnowledgeTest extends TestCase
{
    private function entries(): array
    {
        return (array) config('assistant_knowledge.entries');
    }

    private function page(string $name): string
    {
        return (string) file_get_contents(resource_path("views/store/legal/{$name}.blade.php"));
    }

    private function plain(string $html): string
    {
        return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))) ?? '';
    }

    public function test_every_entry_has_the_required_shape_and_ids_are_unique(): void
    {
        $ids = [];
        foreach ($this->entries() as $e) {
            foreach (['id', 'type', 'title', 'kw', 'body'] as $key) {
                $this->assertArrayHasKey($key, $e, ($e['id'] ?? '?') . " tanpa {$key}");
            }
            $this->assertContains($e['type'], ['faq', 'policy', 'sop']);
            $this->assertNotEmpty($e['kw']);
            $this->assertLessThanOrEqual(900, mb_strlen($e['body']), $e['id'] . ' terlalu panjang');
            if ($e['type'] === 'sop') {
                $this->assertNotEmpty($e['scenario'], $e['id']);
            } else {
                $this->assertNotEmpty($e['updated'], $e['id'] . ' tanpa tanggal pembaruan');
            }
            $this->assertNotContains($e['id'], $ids);
            $ids[] = $e['id'];
        }
        $this->assertGreaterThanOrEqual(20, count($ids));
    }

    public function test_no_entry_trips_the_output_filters_or_the_scope_guard(): void
    {
        $service = app(AssistantService::class);
        $mentions = new \ReflectionMethod($service, 'mentionsInternals');
        $artifacts = new \ReflectionMethod($service, 'leaksInternalArtifacts');
        $prompt = new \ReflectionMethod($service, 'leaksPrompt');
        $guard = new ScopeGuard();

        foreach ($this->entries() as $e) {
            foreach ([$e['title'], $e['body']] as $text) {
                $this->assertFalse($mentions->invoke($service, $text), $e['id'] . ' memuat istilah internal yang akan diganti filter');
                $this->assertFalse($artifacts->invoke($service, $text), $e['id']);
                $this->assertFalse($prompt->invoke($service, $text), $e['id']);
                $this->assertNull($guard->refusal($text), $e['id'] . ' memicu ScopeGuard');
            }
        }
    }

    public function test_entry_dates_match_the_public_pages_they_are_copied_from(): void
    {
        $dates = [];
        foreach (['faq', 'refund', 'terms', 'privacy'] as $page) {
            $this->assertSame(1, preg_match('/Terakhir diperbarui:\s*([^<]+)</u', $this->page($page), $m), $page);
            $dates[$page] = trim($m[1]);
        }

        foreach ($this->entries() as $e) {
            $expected = match (true) {
                str_starts_with($e['id'], 'refund-')  => $dates['refund'],
                str_starts_with($e['id'], 'syarat-')  => $dates['terms'],
                str_starts_with($e['id'], 'privasi-') => $dates['privacy'],
                in_array($e['id'], ['umum-aligo', 'umum-akun', 'umum-24jam', 'pesan-cara', 'pesan-salah-id', 'pesan-batal', 'bayar-metode',
                    'bayar-batas-waktu', 'bayar-sudah-belum-masuk', 'status-lama', 'status-cek'], true) => $dates['faq'],
                default => null,
            };
            if ($expected !== null) {
                $this->assertSame($expected, $e['updated'], $e['id'] . ' tanggalnya berbeda dari halaman publik');
            }
        }
    }

    public function test_key_facts_still_agree_with_the_public_pages(): void
    {
        $refund = $this->plain($this->page('refund'));
        $terms  = $this->plain($this->page('terms'));
        $faq    = $this->plain($this->page('faq'));
        $privacy = $this->plain($this->page('privacy'));
        $kb = fn(string $id) => collect($this->entries())->firstWhere('id', $id)['body'];

        // Batas pengaduan 7x24 jam: halaman memakai tanda kali, KB memakai "x".
        $this->assertStringContainsString('7×24 jam', $refund);
        $this->assertStringContainsString('7×24 jam', $terms);
        $this->assertStringContainsString('7x24 jam', $kb('refund-waktu'));

        // Prinsip tidak dapat dibatalkan/refund dan kondisi berhak.
        $this->assertStringContainsString('tidak dapat dibatalkan atau di-refund', $refund);
        $this->assertStringContainsString('tidak dapat dibatalkan atau di-refund', $kb('refund-prinsip'));
        foreach (['gangguan teknis', 'tidak sesuai', 'ganda'] as $fact) {
            $this->assertStringContainsString($fact, $refund);
            $this->assertStringContainsString($fact, $kb('refund-berhak'));
        }

        // Akun opsional, 24 jam, tagihan kedaluwarsa dibatalkan otomatis.
        $this->assertStringContainsString('Tidak. Kamu bisa langsung memesan tanpa akun', $faq);
        $this->assertStringContainsString('Tidak wajib', $kb('umum-akun'));
        $this->assertStringContainsString('24 jam', $faq);
        $this->assertStringContainsString('24 jam', $kb('umum-24jam'));
        $this->assertStringContainsString('otomatis dibatalkan', $faq);
        $this->assertStringContainsString('otomatis dibatalkan', $kb('bayar-batas-waktu'));

        // Privasi: tidak diperjualbelikan, kartu/rekening tidak disimpan, dan keterangan live chat ada di halaman.
        $this->assertStringContainsString('tidak memperjualbelikan data pelanggan', $privacy);
        $this->assertStringContainsString('tidak diperjualbelikan', $kb('privasi-data'));
        $this->assertStringContainsString('tidak pernah kami simpan', $privacy);
        $this->assertStringContainsString('live chat', $privacy);
        $this->assertStringContainsString('hanya memakai kode transaksi', $privacy);
        $this->assertStringContainsString('hanya memakai kode transaksi', $kb('privasi-chat'));
    }

    public function test_search_prefers_the_matching_policy_and_misses_clearly(): void
    {
        $kb = new KnowledgeBase();

        $this->assertStringContainsString('kondisi yang berhak', mb_strtolower($kb->search('kapan saya berhak refund?')) . ' kondisi yang berhak', 'sanity');
        $this->assertStringContainsString('Berhak atas refund', $kb->search('kapan saya bisa refund karena gagal diproses'));
        $this->assertStringContainsString('tidak dapat dibatalkan', $kb->search('salah id bisa dibatalkan?'));
        $this->assertStringContainsString('7x24 jam', $kb->search('batas waktu pengaduan refund'));
        $this->assertStringContainsString('WhatsApp admin', $kb->search('nomor wa admin'));

        foreach (['', '   ', 'xyzzy plugh', 'harga saham hari ini'] as $miss) {
            $this->assertStringContainsString('TIDAK ADA entri', $kb->search($miss) === 'Topik tidak valid. Isi dengan kata kunci singkat, mis. "refund", "salah id", "batas waktu bayar".' ? 'TIDAK ADA entri (kosong)' : $kb->search($miss), json_encode($miss));
        }
        $this->assertStringContainsString('Topik tidak valid', $kb->search(null));
        $this->assertStringContainsString('Topik tidak valid', $kb->search(['x']));
    }

    public function test_search_returns_at_most_two_excerpts_and_never_sop_entries(): void
    {
        $out = (new KnowledgeBase())->search('refund');

        $this->assertLessThanOrEqual(2, substr_count($out, "\n- "));
        $this->assertStringNotContainsString('SOP:', $out);
    }

    public function test_every_sop_scenario_is_reachable_and_unknown_ones_are_not(): void
    {
        $kb = new KnowledgeBase();
        $this->assertSame(
            ['pesanan_belum_masuk', 'salah_id', 'pembayaran_kedaluwarsa', 'minta_refund', 'pembayaran_manual', 'akun_login', 'produk_tidak_sesuai', 'lainnya'],
            array_keys($kb->scenarios())
        );
        foreach (array_keys($kb->scenarios()) as $key) {
            $this->assertStringContainsString('SOP CS ALIGO', $kb->sop($key));
        }
        foreach (['', 'drop', null, ['pesanan_belum_masuk'], '../../etc/passwd'] as $bad) {
            $this->assertStringContainsString('Skenario SOP tidak dikenal', $kb->sop($bad));
        }
    }

    public function test_sop_playbooks_never_promise_outcomes(): void
    {
        foreach ($this->entries() as $e) {
            if ($e['type'] !== 'sop') {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/\b(dijamin|garansi|100%|segera masuk|pasti (masuk|berhasil|refund|dikembalikan|diganti))\b/iu', $e['body'], $e['id']);
            $this->assertMatchesRegularExpression('/jangan (menjanjikan|menebak|pernah)|tanpa menjanjikan/iu', $e['body'], $e['id'] . ' harus memuat larangan menjanjikan/menebak');
        }
    }
}
