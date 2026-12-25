<?php

namespace App\Console\Commands;

use App\Domain\Social\BrightDataFetcher;
use App\Domain\Social\FetchFailed;
use App\Domain\Social\FollowerSources;
use Illuminate\Console\Command;

/** Is Bright Data set up and answering? Looks handles up without saving (each found one is a billed record). */
class CheckSocialsBrightData extends Command
{
    protected $signature = 'socials:brightdata-check {lookups?* : platform:handle pairs, default instagram:natgeo x:nasa (not saved; each found one is billed)}';

    protected $description = 'Show which platforms use Bright Data and try a lookup through it';

    public function handle(FollowerSources $sources): int
    {
        if ((string) config('socials.brightdata.api_key') === '') {
            $this->error('No Bright Data key: set SOCIALS_BRIGHTDATA_API_KEY in .env (Admin → Settings).');

            return self::FAILURE;
        }
        foreach (FollowerSources::ALL as $platform) {
            $this->line(sprintf('%-10s %s', $platform, $sources->sourceName($platform) ?? 'off'));
        }

        foreach ((array) ($this->argument('lookups') ?: ['instagram:natgeo', 'x:nasa']) as $pair) {
            [$platform, $handle] = array_pad(explode(':', $pair, 2), 2, '');
            if (! BrightDataFetcher::handles($platform) || $handle === '') {
                $this->warn("{$pair}: not a Bright Data platform:handle");

                continue;
            }
            $started = microtime(true);
            try {
                $count = (new BrightDataFetcher($platform))->read(strtolower(ltrim($handle, '@')))->count();
                $this->info(sprintf('%s: %s followers (%.1fs)', $pair, number_format($count), microtime(true) - $started));
            } catch (FetchFailed $e) {
                $this->warn(sprintf('%s: %s — %s (%.1fs)', $pair, $e->kind, $e->getMessage(), microtime(true) - $started));
            }
        }

        return self::SUCCESS;
    }
}
