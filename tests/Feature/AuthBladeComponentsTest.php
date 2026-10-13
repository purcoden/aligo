<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Komponen Breeze yang dipakai view auth/*.blade.php harus ada dan bisa dirender. */
class AuthBladeComponentsTest extends TestCase
{
    public function test_every_component_used_by_the_auth_views_renders(): void
    {
        $html = Blade::render(
            '<x-application-logo class="logo-x" />'
            . '<x-auth-session-status class="st-x" :status="\'Terkirim\'" />'
            . '<x-auth-session-status :status="null" />'
            . '<x-input-label for="email" :value="\'Email\'" />'
            . '<x-text-input id="email" name="email" class="ti-x" disabled />'
            . '<x-input-error :messages="[\'Salah\']" class="ie-x" />'
            . '<x-primary-button>Kirim</x-primary-button>'
        );

        foreach (['logo-x', 'st-x', 'Terkirim', 'for="email"', 'ti-x', 'disabled', 'Salah', 'type="submit"', 'Kirim'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_guest_layout_component_resolves(): void
    {
        $this->assertSame('layouts.guest', (new \App\View\Components\GuestLayout)->render()->name());
    }
}
