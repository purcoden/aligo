<?php

namespace Tests\Unit\Fulfillment;

use App\Services\Fulfillment\Parsers\AccessParser;
use App\Services\Fulfillment\Parsers\AssistedParser;
use App\Services\Fulfillment\Parsers\CodeParser;
use App\Services\Fulfillment\Parsers\LinkParser;
use App\Services\Fulfillment\Parsers\TokenParser;
use App\Services\Fulfillment\ResultText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Parser hasil pesanan: strict dan default-deny. Yang tidak dikenali = null;
 * tidak ada jalur yang mengembalikan note mentah.
 */
class ParsersTest extends TestCase
{
    // ---- TOKEN ---------------------------------------------------------------

    public function test_token_parses_the_production_pln_sample(): void
    {
        $r = (new TokenParser())->parse('1234-5678-9012-3456-7890/BUDI CONTOH/R1/900VA/161,5kwh');

        $this->assertSame('1234-5678-9012-3456-7890', $r['token']);
        $this->assertSame('12345678901234567890', $r['digits']);
        $this->assertSame('BUDI CONTOH', $r['name']);
        $this->assertSame('R1', $r['tariff']);
        $this->assertSame('900 VA', $r['power']);
        $this->assertSame('161,5', $r['kwh']);
    }

    public function test_token_accepts_plain_20_digits_with_or_without_dashes(): void
    {
        $this->assertSame('1234-5678-9012-3456-7890', (new TokenParser())->parse('12345678901234567890')['token']);
        $this->assertSame('1234-5678-9012-3456-7890', (new TokenParser())->parse('  1234-5678-9012-3456-7890  ')['token']);
    }

    #[DataProvider('malformedTokens')]
    public function test_token_rejects_malformed_notes(?string $note): void
    {
        $this->assertNull((new TokenParser())->parse($note));
    }

    public static function malformedTokens(): array
    {
        return [
            'null'                => [null],
            'kosong'              => [''],
            'status provider'     => ['Sukses Terkirim - 2026-09-25 21:00:26 WIB'],
            'referensi provider'  => ['API4464720260917183132AOH'],
            'empat kelompok'      => ['1234-5678-9012-3456'],
            'enam kelompok'       => ['1234-5678-9012-3456-7890-1234'],
            'sisa teks'           => ['1234-5678-9012-3456-7890 terima kasih'],
            'terlalu panjang'     => [str_repeat('1', 400)],
        ];
    }

    public function test_token_drops_invalid_metadata_but_keeps_the_token(): void
    {
        $r = (new TokenParser())->parse('1234-5678-9012-3456-7890/<script>alert(1)</script>/R1/900VA/161,5kwh');

        $this->assertSame('1234-5678-9012-3456-7890', $r['token']);
        $this->assertArrayNotHasKey('name', $r);
        $this->assertStringNotContainsString('script', json_encode($r));
    }

    // ---- CODE ----------------------------------------------------------------

    #[DataProvider('validCodes')]
    public function test_code_accepts_known_safe_formats(string $note, array $expected): void
    {
        $r = (new CodeParser())->parse($note);

        $this->assertNotNull($r);
        $this->assertSame($expected, array_column($r['items'], 'code'));
    }

    public static function validCodes(): array
    {
        return [
            'grup strip'        => ['Kode: ABCDE-FGHIJ-KLMNO', ['ABCDE-FGHIJ-KLMNO']],
            'berlabel'          => ['Kode: 5AB1-CD23-EF45', ['5AB1-CD23-EF45']],
            'pin numerik'       => ['PIN=1234567890123456', ['1234567890123456']],
            'kode voucher'      => ['Kode Voucher: GH12JK34LM56', ['GH12JK34LM56']],
            'banyak baris'      => ["Kode: ABCD-1234-EFGH\nKode: WXYZ-5678-QRST", ['ABCD-1234-EFGH', 'WXYZ-5678-QRST']],
            'pemisah pipa'      => ['Kode: AB12CD34 | PIN: 998877', ['AB12CD34', '998877']],
        ];
    }

    #[DataProvider('unknownCodes')]
    public function test_code_rejects_everything_that_is_not_clearly_a_code(string $note): void
    {
        $this->assertNull((new CodeParser())->parse($note));
    }

    public static function unknownCodes(): array
    {
        return [
            'status ML'          => ['Sukses Terkirim - 2026-09-25 21:00:26 WIB'],
            'success'            => ['Success'],
            'referensi API'      => ['API4464720260917183132AOH'],
            'kalimat'            => ['Pesanan berhasil diproses, terima kasih'],
            'huruf saja'         => ['abcdefgh'],
            'label tak dikenal'  => ['Cara: ABCD-1234'],
            'kode + kalimat'     => ["ABCD-1234-EFGH\nSilakan redeem di situs resmi"],
            'status berlabel'    => ['Kode: SUCCESS'],
            'polos tanpa label'  => ['ABCD-1234-EFGH'],
            'polos angka'        => ['20260925210026'],
            'kata strip'         => ['Sukses-Terkirim'],
            'label + kata'       => ['Kode: Sukses-Terkirim'],
            'kosong'             => [''],
            'terlalu panjang'    => [str_repeat('A1-', 500)],
            'terlalu banyak'     => [implode("\n", array_map(fn ($i) => 'CODE-' . str_pad((string) $i, 6, '0'), range(1, 25)))],
        ];
    }

    // ---- ACCESS --------------------------------------------------------------

    public function test_access_parses_labelled_credentials(): void
    {
        $r = (new AccessParser())->parse('AKUN=user@mail.com | PASSWORD=Rahasia123 | KETENTUAN=https://example.com/aturan');

        $this->assertSame('user@mail.com', $r['account']);
        $this->assertSame('Rahasia123', $r['password']);
        // Default-deny: tanpa allowlist host, URL dari provider tidak menjadi tautan.
        $this->assertNull($r['notes'][0]['url']);
        $withAllow = (new AccessParser())->parse('AKUN=a@b.co | KETENTUAN=https://example.com/aturan', ['example.com']);
        $this->assertSame('https://example.com/aturan', $withAllow['notes'][0]['url']);
        $this->assertSame('Ketentuan', $r['notes'][0]['label']);
    }

    public function test_access_splits_email_colon_password_in_a_single_value(): void
    {
        $r = (new AccessParser())->parse('AKUN=user@mail.com:Rahasia123 | KETENTUAN=Jangan ubah password');

        $this->assertSame('user@mail.com', $r['account']);
        $this->assertSame('Rahasia123', $r['password']);
        $this->assertSame('Jangan ubah password', $r['notes'][0]['text']);
    }

    public function test_access_drops_unknown_keys_so_they_can_never_be_displayed(): void
    {
        $r = (new AccessParser())->parse("AKUN=a@b.co\nSECRET=hunter2\nADMIN_TOKEN=abc123");

        $this->assertNotNull($r);
        $this->assertStringNotContainsString('hunter2', json_encode($r));
        $this->assertStringNotContainsString('abc123', json_encode($r));
    }

    #[DataProvider('malformedAccess')]
    public function test_access_rejects_malformed_notes(?string $note): void
    {
        $this->assertNull((new AccessParser())->parse($note));
    }

    public static function malformedAccess(): array
    {
        return [
            'tanpa akun'        => ['PASSWORD=abc123'],
            'tanpa kunci'       => ['user@mail.com Rahasia123'],
            'akun bersepasi'    => ['AKUN=nama lengkap dengan spasi'],
            'status'            => ['Sukses Terkirim - 2026-09-25 21:00:26 WIB'],
            'kosong'            => [''],
            'null'              => [null],
        ];
    }

    public function test_access_strips_markup_and_never_produces_a_link_from_unsafe_urls(): void
    {
        $r = (new AccessParser())->parse('AKUN=<b>x</b>user@mail.com | LINK LOGIN=http://insecure.example.com | KETENTUAN=javascript:alert(1)');

        $this->assertNotNull($r);
        $this->assertStringNotContainsString('<', $r['account']);
        $this->assertNull($r['login_url'], 'http:// tidak boleh menjadi link login');
        $this->assertNull($r['notes'][0]['url'], 'javascript: tidak boleh menjadi link');
    }

    // ---- LINK ----------------------------------------------------------------

    public function test_link_extracts_https_url_and_team_name_from_the_canva_sample(): void
    {
        $r = (new LinkParser())->parse('Tim Contoh - Silakan Join Canva Team. Link Team: https://www.canva.com/brand/join?token=abc&referrer=team-invite', ['canva.com']);

        $this->assertSame('https://www.canva.com/brand/join?token=abc&referrer=team-invite', $r['url']);
        $this->assertSame('www.canva.com', $r['host']);
        $this->assertSame('Contoh', $r['label']);
    }

    #[DataProvider('unsafeLinks')]
    public function test_link_rejects_unsafe_or_malformed_urls(string $note, array $allow = []): void
    {
        $this->assertNull((new LinkParser())->parse($note, $allow));
    }

    public static function unsafeLinks(): array
    {
        return [
            'http biasa'        => ['Join: http://www.canva.com/join/abc'],
            'javascript'        => ['Join: javascript:alert(1)'],
            'userinfo'          => ['Join: https://user:pass@www.canva.com/join'],
            'ip'                => ['Join: https://127.0.0.1/join'],
            'localhost'         => ['Join: https://localhost/join'],
            'host tak diizinkan' => ['Join: https://evil.example.com/canva.com', ['canva.com']],
            'mirip domain'      => ['Join: https://notcanva.com/join', ['canva.com']],
            'rusak'             => ['Join: https://'],
            'tanpa url'         => ['Tim Contoh - selamat bergabung'],
            'kosong'            => [''],
        ];
    }

    // ---- ASSISTED ------------------------------------------------------------

    public function test_assisted_extracts_only_requested_safe_fields(): void
    {
        $r = (new AssistedParser())->parse(
            'user123 | Link Login Chat Admin | CARA LOGIN= https://www.netflix.com/login',
            ['username', 'login_url'],
            ['netflix.com']
        );

        $this->assertSame(['login_url' => 'https://www.netflix.com/login', 'username' => 'user123'], $r);
        $this->assertStringNotContainsString('Chat Admin', json_encode($r));
    }

    public function test_assisted_login_url_needs_an_allowed_host(): void
    {
        $note = 'user123 | CARA LOGIN= https://evil.example.com/login';

        $this->assertArrayNotHasKey('login_url', (new AssistedParser())->parse($note, ['login_url'], ['netflix.com']));
        $this->assertArrayNotHasKey('login_url', (new AssistedParser())->parse($note, ['login_url']));
    }

    public function test_link_without_allow_list_or_with_foreign_host_is_denied(): void
    {
        $note = 'Join: https://www.canva.com/join/abc';

        $this->assertNull((new LinkParser())->parse($note, []));
        $this->assertNull((new LinkParser())->parse($note, ['spotify.com']));
        $this->assertNull((new LinkParser())->parse('Join: https://notcanva.com/x', ['canva.com']));
    }

    public function test_every_link_mapping_declares_a_host_allow_list(): void
    {
        $app = require __DIR__ . '/../../../config/fulfillment_results.php';

        $this->assertIsArray($app['categories'] ?? null);
        $this->assertIsArray($app['sku_rules'] ?? null);

        foreach ($app['categories'] as $id => $e) {
            if ($e['type'] === 'LINK') {
                $this->assertNotEmpty($e['host_allow'] ?? [], "kategori {$id}");
            }
        }

        foreach ($app['sku_rules'] as $r) {
            if ($r['type'] === 'LINK') {
                $this->assertNotEmpty($r['host_allow'] ?? [], "rule {$r['id']}");
            }
        }
    }

    public function test_assisted_without_extract_or_valid_data_returns_nothing(): void
    {
        $this->assertSame([], (new AssistedParser())->parse('user123 | https://x.example.com', []));
        $this->assertSame([], (new AssistedParser())->parse('Link Login Chat Admin', ['username', 'login_url']));
    }

    // ---- ResultText ----------------------------------------------------------

    public function test_result_text_removes_markup_control_and_bidi_characters(): void
    {
        $dirty = "<script>alert(1)</script>Halo\x00\u{202E}Dunia\u{200B}";

        $this->assertSame('alert(1)HaloDunia', ResultText::clean($dirty));
        $this->assertSame(5, mb_strlen(ResultText::clean('abcdefghij', 5)));
    }

    public function test_safe_url_only_accepts_https_without_credentials(): void
    {
        $this->assertSame('https://example.com/a', ResultText::safeUrl('https://example.com/a'));
        $this->assertSame('https://example.com/a', ResultText::safeUrl('https://example.com/a).'));
        $this->assertNull(ResultText::safeUrl('http://example.com/a'));
        $this->assertNull(ResultText::safeUrl('ftp://example.com/a'));
        $this->assertNull(ResultText::safeUrl('https://example.com:8443/a'));
        $this->assertNull(ResultText::safeUrl('https://example.com/a b'));
        $this->assertNull(ResultText::safeUrl('https://exa"mple.com/a'));
        $this->assertNull(ResultText::safeUrl('//example.com/a'));
    }
}
