<?php

namespace Tests\Feature;

use App\Support\LeaderboardBoard;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsPaymentFixtures;
use Tests\TestCase;

/**
 * Leaderboard dummy: nama berganti tiap hari tapi stabil dalam sehari, selalu
 * tersensor, dan tidak menyentuh data customer / tabel transaksi.
 */
class LeaderboardBoardTest extends TestCase
{
    use BuildsPaymentFixtures;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function names(string $date): array
    {
        Carbon::setTestNow(Carbon::parse($date . ' 10:00:00'));

        return array_map(
            fn (array $p) => array_column($p['rows'], 'name'),
            array_column((new LeaderboardBoard())->periods(), null, 'key')
        );
    }

    public function test_names_are_stable_within_the_same_day(): void
    {
        $morning = $this->names('2026-10-03');
        Carbon::setTestNow(Carbon::parse('2026-10-03 23:59:00'));
        $night = array_map(fn ($p) => array_column($p['rows'], 'name'), array_column((new LeaderboardBoard())->periods(), null, 'key'));

        $this->assertSame($morning, $night);
    }

    public function test_names_change_when_the_day_changes(): void
    {
        $changed = 0;
        foreach (range(1, 10) as $d) {
            $a = $this->names('2026-10-' . sprintf('%02d', $d));
            $b = $this->names('2026-10-' . sprintf('%02d', $d + 1));
            $changed += ($a['today'] !== $b['today']) ? 1 : 0;
            // minggu/bulan juga ikut berganti nama harian
            $this->assertNotSame($a['month'], $b['month'], "tab bulan tidak berganti di hari $d");
        }

        $this->assertSame(10, $changed);
    }

    public function test_every_name_is_masked_unique_and_ten_rows_per_period(): void
    {
        foreach (['2026-10-03', '2026-12-31', '2027-02-28'] as $date) {
            foreach ($this->names($date) as $period => $names) {
                $this->assertCount(10, $names, "$period $date");
                $this->assertCount(10, array_unique($names), "$period $date duplikat");

                foreach ($names as $name) {
                    $this->assertMatchesRegularExpression('/^.{1,2}\*\*\*(.{2})?$/u', $name);
                }
            }
        }
    }

    public function test_amounts_stay_descending_and_independent_of_names(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-03 10:00:00'));
        foreach ((new LeaderboardBoard())->periods() as $period) {
            $amounts = array_column($period['rows'], 'amount');
            $sorted = $amounts;
            rsort($sorted);
            $this->assertSame($sorted, $amounts);
            $this->assertLessThanOrEqual(2_500_000, $amounts[0]);
        }
    }

    public function test_leaderboard_page_renders_masked_names_only(): void
    {
        $this->buildPaymentSchema();
        Carbon::setTestNow(Carbon::parse('2026-10-03 10:00:00'));
        $html = $this->get('/leaderboard')->assertOk()->getContent();

        $expected = (new LeaderboardBoard())->periods()[0]['rows'][0]['name'];
        $this->assertStringContainsString($expected, $html);
        $this->assertStringContainsString('***', $html);
    }

    public function test_casing_is_varied_and_preserved_by_masking(): void
    {
        $lower = $upper = $title = $mixed = 0;

        foreach (range(1, 20) as $d) {
            foreach ($this->names('2026-11-' . sprintf('%02d', $d)) as $names) {
                foreach ($names as $name) {
                    $visible = str_replace('***', '', $name);
                    $first = mb_substr($visible, 0, 1);

                    if ($visible === mb_strtolower($visible)) {
                        $lower++;
                    } elseif ($visible === mb_strtoupper($visible) && mb_strlen($visible) > 1) {
                        $upper++;
                    } elseif ($first === mb_strtolower($first) && mb_strlen($visible) > 1) {
                        $mixed++;
                    } else {
                        $title++;
                    }
                }
            }
        }

        $this->assertGreaterThan(0, $lower, 'tidak ada nama huruf kecil');
        $this->assertGreaterThan(0, $upper, 'tidak ada nama KAPITAL');
        $this->assertGreaterThan(0, $mixed, 'tidak ada casing campuran');
        $this->assertGreaterThan($lower, $title, 'Title Case harus tetap yang terbanyak');
    }
}
