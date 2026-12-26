<?php

namespace App\Console\Commands;

use App\Domain\Collaboration\Collaboration;
use App\Domain\Collaboration\Reputation;
use App\Models\InfluencerProfile;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/** Works out again what time alone can change: a status asks for a recent booking, and forgets an old no-show. */
class RefreshStatuses extends Command
{
    protected $signature = 'statuses:refresh';

    protected $description = 'Work out every creator\'s status again, for the lists sorted by it.';

    public function handle(): int
    {
        $rated = Collaboration::query()->ratedBy('brand')->select('influencer_profile_id')->groupBy('influencer_profile_id')
            ->havingRaw('count(*) >= ?', [Reputation::RULES['insider']['rated']]);
        $changed = 0;
        InfluencerProfile::query()
            ->where(fn (Builder $q) => $q->where('status_rank', '>', 0)->orWhereNotNull('status_override')->orWhereIn('id', $rated))
            ->chunkById(200, function ($profiles) use (&$changed) {
                foreach ($profiles as $p) {
                    $before = (int) $p->status_rank;
                    Reputation::forCreator($p);
                    $changed += (int) ($before !== (int) $p->status_rank);
                }
            });
        $this->info("Statuses that changed: {$changed}.");

        return self::SUCCESS;
    }
}
