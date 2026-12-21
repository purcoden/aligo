<?php

namespace App\Console\Commands;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Restrukturisasi katalog Digiflazz yang idempoten & aman untuk lokal maupun production:
 * - Menyatukan 1 kartu per operator (TELKOMSEL, INDOSAT, XL, AXIS, TRI, SMARTFREN, by.U)
 *   di katalog utama di bawah filter "Internet & Pulsa".
 * - Menonaktifkan 7 kategori "<Operator> Data" terpisah tanpa menghapus record database.
 * - Memisahkan isi produk di halaman detail operator melalui nominal_group:
 *   "Pulsa" (hanya provider_category = Pulsa) dan "Paket Data" (hanya provider_category = Data).
 * - Memisahkan nominal_group Mobile Legends (Membership vs Diamond) & PLN (Token Listrik Prabayar).
 */
class DigiflazzRestructureCatalogCommand extends Command
{
    protected $signature = 'digiflazz:restructure-catalog {--apply : Terapkan perubahan ke database (tanpa flag = dry-run)}';

    protected $description = 'Restrukturisasi idempoten 1 kartu per operator + tab Pulsa & Paket Data untuk lokal/production';

    private const OPERATORS = [
        'TELKOMSEL' => 'Telkomsel Data',
        'INDOSAT'   => 'Indosat Data',
        'XL'        => 'XL Data',
        'AXIS'      => 'Axis Data',
        'TRI'       => 'Three Data',
        'SMARTFREN' => 'Smartfren Data',
        'by.U'      => 'by.U Data',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $mode = $apply ? 'APPLY' : 'DRY-RUN';

        $mergedToOperator = 0;
        $deactivatedDataCats = 0;
        $setPulsaGroup = 0;
        $setDataGroup = 0;
        $mlMembership = 0;
        $mlDiamond = 0;
        $plnGroup = 0;

        $work = function () use (
            $apply,
            &$mergedToOperator,
            &$deactivatedDataCats,
            &$setPulsaGroup,
            &$setDataGroup,
            &$mlMembership,
            &$mlDiamond,
            &$plnGroup
        ): void {
            foreach (self::OPERATORS as $operatorName => $legacyDataCatName) {
                $opCat = ServiceCategory::where('kind', VipService::KIND_PREPAID)
                    ->where('name', $operatorName)
                    ->first();

                if ($opCat) {
                    // Pindahkan seluruh SKU Data operator ini ke kategori operator induk
                    $qMove = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                        ->where('provider_category', 'Data')
                        ->whereRaw('LOWER(category) = ?', [strtolower($operatorName)])
                        ->where('service_category_id', '!=', $opCat->id);

                    $cnt = $qMove->count();
                    $mergedToOperator += $cnt;
                    if ($apply && $cnt > 0) {
                        $qMove->update(['service_category_id' => $opCat->id]);
                    }
                }

                // Nonaktifkan kategori "<Operator> Data" terpisah tanpa menghapus record
                $qLegacy = ServiceCategory::where('kind', VipService::KIND_PREPAID)
                    ->whereRaw('LOWER(name) = ?', [strtolower($legacyDataCatName)])
                    ->where('is_active', true);

                $legCnt = $qLegacy->count();
                $deactivatedDataCats += $legCnt;
                if ($apply && $legCnt > 0) {
                    $qLegacy->update(['is_active' => false]);
                }
            }

            // Set nominal_group = 'Pulsa' untuk SKU provider_category = 'Pulsa'
            $qPulsa = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('provider_category', 'Pulsa')
                ->where(fn ($q) => $q->whereNull('nominal_group')->orWhere('nominal_group', '!=', 'Pulsa'));
            $setPulsaGroup = $qPulsa->count();
            if ($apply && $setPulsaGroup > 0) {
                $qPulsa->update(['nominal_group' => 'Pulsa']);
            }

            // Set nominal_group = 'Paket Data' untuk SKU provider_category = 'Data'
            $qData = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('provider_category', 'Data')
                ->where(fn ($q) => $q->whereNull('nominal_group')->orWhere('nominal_group', '!=', 'Paket Data'));
            $setDataGroup = $qData->count();
            if ($apply && $setDataGroup > 0) {
                $qData->update(['nominal_group' => 'Paket Data']);
            }

            // Mobile Legends: Membership vs Diamond
            $qMlMem = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('category', 'MOBILE LEGENDS')
                ->where(fn ($q) => $q->where('name', 'like', '%Weekly Diamond Pass%')->orWhere('name', 'like', '%Twilight Pass%'))
                ->where(fn ($q) => $q->whereNull('nominal_group')->orWhere('nominal_group', '!=', 'Membership'));
            $mlMembership = $qMlMem->count();
            if ($apply && $mlMembership > 0) {
                $qMlMem->update(['nominal_group' => 'Membership']);
            }

            $qMlDm = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('category', 'MOBILE LEGENDS')
                ->where('name', 'not like', '%Weekly Diamond Pass%')
                ->where('name', 'not like', '%Twilight Pass%')
                ->where(fn ($q) => $q->whereNull('nominal_group')->orWhere('nominal_group', '!=', 'Diamond'));
            $mlDiamond = $qMlDm->count();
            if ($apply && $mlDiamond > 0) {
                $qMlDm->update(['nominal_group' => 'Diamond']);
            }

            // PLN: Token Listrik Prabayar
            $qPln = VipService::where('provider', VipService::PROVIDER_DIGIFLAZZ)
                ->where('provider_category', 'PLN')
                ->where(fn ($q) => $q->whereNull('nominal_group')->orWhere('nominal_group', '!=', 'Token Listrik Prabayar'));
            $plnGroup = $qPln->count();
            if ($apply && $plnGroup > 0) {
                $qPln->update(['nominal_group' => 'Token Listrik Prabayar']);
            }
        };

        $apply ? DB::transaction($work) : $work();

        $this->info("{$mode} | Restrukturisasi Katalog Internet & Pulsa (1 Kartu/Operator + Tab Pulsa/Paket Data):");
        $this->line("- SKU Data disatukan ke kartu operator induk : {$mergedToOperator}");
        $this->line("- Kategori '<Operator> Data' dinonaktifkan   : {$deactivatedDataCats}");
        $this->line("- SKU ditandai nominal_group = 'Pulsa'       : {$setPulsaGroup}");
        $this->line("- SKU ditandai nominal_group = 'Paket Data'  : {$setDataGroup}");
        $this->line("- Mobile Legends Membership / Diamond        : {$mlMembership} / {$mlDiamond}");
        $this->line("- PLN Token Listrik Prabayar                 : {$plnGroup}");

        return self::SUCCESS;
    }
}
