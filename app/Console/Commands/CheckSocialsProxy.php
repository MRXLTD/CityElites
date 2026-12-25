<?php

namespace App\Console\Commands;

use App\Domain\Social\FetchFailed;
use App\Domain\Social\FollowerSources;
use App\Domain\Social\PageClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/** Is the crawler's residential proxy set up and working? Changes nothing. */
class CheckSocialsProxy extends Command
{
    protected $signature = 'socials:proxy-check {lookups?* : platform:handle pairs to look up through the crawler, e.g. instagram:natgeo x:nasa (not saved)}';

    protected $description = 'Show the follower crawler\'s proxy exit IPs and optionally try a lookup';

    public function handle(FollowerSources $sources): int
    {
        if (PageClient::proxyUrl() === null) {
            $this->error('No proxy configured: set SOCIALS_WEBSHARE_USERNAME and SOCIALS_WEBSHARE_PASSWORD (or SOCIALS_PROXY_URL).');

            return self::FAILURE;
        }
        $this->line('Proxied platforms: '.implode(', ', (array) config('socials.proxy.platforms')));

        foreach (['rotating' => PageClient::proxyUrl(), 'rotating again' => PageClient::proxyUrl(), 'sticky session' => PageClient::proxyUrl('4242')] as $label => $url) {
            try {
                $response = Http::timeout(20)->withOptions(['proxy' => $url])->get('https://ipv4.webshare.io/');
                // 407 = wrong username/password (or a session number the plan doesn't have).
                $answer = $response->successful() ? trim($response->body()) : 'HTTP '.$response->status();
                $this->line(sprintf('%-15s exit IP: %s', $label, $answer));
            } catch (\Throwable $e) {
                $this->error(sprintf('%-15s failed: %s', $label, $this->redact($e->getMessage())));
            }
        }

        foreach ((array) $this->argument('lookups') as $pair) {
            [$platform, $handle] = array_pad(explode(':', $pair, 2), 2, '');
            $fetcher = $sources->for($platform);
            if (! $fetcher || $handle === '') {
                $this->warn("{$pair}: not a crawled platform:handle");

                continue;
            }
            $started = microtime(true);
            try {
                $count = $fetcher->read($handle)->count();
                $this->info(sprintf('%s: %s followers (%.1fs)', $pair, number_format($count), microtime(true) - $started));
            } catch (FetchFailed $e) {
                $this->warn(sprintf('%s: %s — %s (%.1fs)', $pair, $e->kind, $e->getMessage(), microtime(true) - $started));
            }
        }

        return self::SUCCESS;
    }

    private function redact(string $message): string
    {
        return preg_replace('#//[^@/\s]+@#', '//***@', $message);
    }
}
