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
     * stray env override that would otherwise silently win. The suite can run
     * in parts side by side, each on a test DB of its own: influencer_testing_p1
     * to _p9 are the only other names allowed.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $database = config('database.connections.'.config('database.default').'.database');

        if (preg_match('/\Ainfluencer_testing(_p[1-9])?\z/', (string) $database) !== 1) {
            throw new RuntimeException("Refusing to run tests against database [{$database}] — expected influencer_testing. Run `php artisan config:clear` if config is cached.");
        }

        // Laravel ignores deprecations during tests. STRICT_DEPRECATIONS=1
        // turns each one into a failure (use it after a PHP upgrade).
        if (getenv('STRICT_DEPRECATIONS')) {
            $this->withoutDeprecationHandling();
        }
    }
}
