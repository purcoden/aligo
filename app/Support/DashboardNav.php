<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Merakit menu dashboard pelanggan dari config('dashboard') — satu sumber
 * untuk sidebar, drawer, bottom bar, dan dropdown akun navbar publik, supaya
 * tidak ada lagi tautan yang menunjuk halaman yang tidak ada.
 */
class DashboardNav
{
    /**
     * @return array<int, array{label: string, items: array<int, array<string, mixed>>}>
     */
    public static function groups(?Request $request = null): array
    {
        $request ??= request();

        $groups = [];

        foreach (config('dashboard.groups', []) as $group) {
            $items = [];

            foreach ($group['items'] as $item) {
                if (empty($item['enabled'])) {
                    continue;
                }

                $resolved = self::resolve($item, $request);

                if ($resolved !== null) {
                    $items[] = $resolved;
                }
            }

            if ($items !== []) {
                $groups[] = ['label' => $group['label'], 'items' => $items];
            }
        }

        return $groups;
    }

    /** @return array<int, array<string, mixed>> */
    public static function items(?Request $request = null): array
    {
        $out = [];

        foreach (self::groups($request) as $group) {
            foreach ($group['items'] as $item) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /** Item bottom bar, urut sesuai config('dashboard.bottom'). */
    public static function bottom(?Request $request = null): array
    {
        $byKey = [];

        foreach (self::items($request) as $item) {
            $byKey[$item['key']] = $item;
        }

        $out = [];

        foreach (config('dashboard.bottom', []) as $key) {
            if (isset($byKey[$key])) {
                $out[] = $byKey[$key];
            }
        }

        return $out;
    }

    /** Item untuk dropdown akun navbar publik (hanya yang punya label 'account'). */
    public static function accountMenu(): array
    {
        $out = [];

        foreach (self::items() as $item) {
            if (! empty($item['account_label'])) {
                $out[] = ['href' => $item['href'], 'label' => $item['account_label'], 'icon' => $item['icon']];
            }
        }

        return $out;
    }

    public static function activeLabel(?Request $request = null): ?string
    {
        foreach (self::items($request) as $item) {
            if ($item['active']) {
                return $item['label'];
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private static function resolve(array $item, Request $request): ?array
    {
        if (! empty($item['route'])) {
            $href = route($item['route'], [], false);
        } elseif (! empty($item['config'])) {
            $href = config($item['config']);

            if (blank($href)) {
                return null;
            }
        } else {
            return null;
        }

        $match = $item['match'] ?? null;

        return [
            'key'           => $item['key'],
            'label'         => $item['label'],
            'short'         => $item['short'] ?? $item['label'],
            'account_label' => $item['account'] ?? null,
            'icon'          => $item['icon'],
            'href'          => $href,
            'external'      => ! empty($item['external']),
            'main'          => ! empty($item['main']),
            'active'        => $match !== null && $request->routeIs($match),
        ];
    }
}
