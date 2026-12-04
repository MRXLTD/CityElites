<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Hard stop before any test touches the database unless it's the
     * dedicated test DB — RefreshDatabase drops every table, and the live
     * `influencer` DB shares this host/role. phpunit.xml forces
     * DB_DATABASE=influencer_testing; this catches a cached config or a
     * stray env override that would otherwise silently win.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $database = config('database.connections.'.config('database.default').'.database');

        if ($database !== 'influencer_testing') {
            throw new RuntimeException("Refusing to run tests against database [{$database}] — expected influencer_testing. Run `php artisan config:clear` if config is cached.");
        }

        // Laravel ignores deprecations during tests. STRICT_DEPRECATIONS=1
        // turns each one into a failure (use it after a PHP upgrade).
        if (getenv('STRICT_DEPRECATIONS')) {
            $this->withoutDeprecationHandling();
        }
    }
}
