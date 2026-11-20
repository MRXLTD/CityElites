<?php

namespace App\Console\Commands;

use App\Domain\Social\FollowerSync;
use Illuminate\Console\Command;

class RefreshFollowerCounts extends Command
{
    protected $signature = 'socials:refresh {--limit=5000 : Most handles to check} {--platform= : Only this platform} {--route= : direct or proxied: only platforms that do (not) go through the proxy}';

    protected $description = 'Crawl follower counts from public profile pages, stalest first';

    public function handle(FollowerSync $sync): int
    {
        $route = $this->option('route');
        if ($route !== null && ! in_array($route, ['direct', 'proxied'], true)) {
            $this->error('--route must be direct or proxied');

            return self::INVALID;
        }
        $r = $sync->run((int) $this->option('limit'), $this->option('platform') ?: null, $route === null ? null : $route === 'proxied');
        $this->info(sprintf('checked: %d, updated: %d, not found: %d, failed: %d, over daily limit: %d', $r['checked'], $r['updated'], $r['not_found'], $r['failed'], $r['skipped']));
        foreach ($r['stopped'] as $platform => $why) {
            $this->warn("{$platform} stopped: {$why}");
        }

        return self::SUCCESS;
    }
}
