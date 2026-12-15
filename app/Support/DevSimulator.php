<?php

namespace App\Support;

/**
 * Gerbang tunggal untuk mode simulator development.
 *
 * Pemisahan tegas production vs development:
 * - Di environment production (app()->isProduction()), seluruh simulator
 *   DIKUNCI MATI (selalu false) tanpa pengecualian.
 * - Di local/testing, simulator hanya aktif bila FAVOR_DEV_SIMULATOR=true
 *   dan layanan terkait diaktifkan di config/dev_simulator.php.
 */
final class DevSimulator
{
    public static function isActive(string $service): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        if (! (bool) config('dev_simulator.enabled', false)) {
            return false;
        }

        return (bool) config("dev_simulator.services.{$service}", false);
    }
}
