<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        // Tes tidak butuh aset hasil build (public/mix-manifest.json tidak di-commit)
        $this->withoutMix();
    }

    /**
     * Ganti user di tengah tes: buang hash password user sebelumnya dari sesi. Tanpa ini
     * AuthenticateSession mengira password berubah lalu mengeluarkan user (401). Di aplikasi
     * nyata ganti user selalu lewat logout, yang membuang sesi lama.
     */
    public function actingAs($user, $guard = null)
    {
        if ($this->app->bound('session')) {
            foreach (array_keys($this->app['session']->all()) as $kunci) {
                if (str_starts_with($kunci, 'password_hash_')) {
                    $this->app['session']->forget($kunci);
                }
            }
        }
        return parent::actingAs($user, $guard);
    }
}
