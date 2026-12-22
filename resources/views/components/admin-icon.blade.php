@props([
    'name',
    'size' => 18,
])
@php
    static $cache = [];
    $safeName = preg_replace('/[^a-z0-9\-]/', '', strtolower((string) $name));
    if (! isset($cache[$safeName])) {
        $path = public_path("assets/svg/admin-icons/{$safeName}.svg");
        $cache[$safeName] = is_file($path) ? trim((string) file_get_contents($path)) : '';
    }
    $svg = $cache[$safeName];
    $classes = trim('aligo-admin-svg ' . ($attributes->get('class') ?? ''));
    if ($svg !== '') {
        $svg = preg_replace(
            '/<svg\b/',
            '<svg class="' . e($classes) . '" width="' . (int) $size . '" height="' . (int) $size . '"',
            $svg,
            1
        );
    }
@endphp
{!! $svg !!}
