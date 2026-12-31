<?php

namespace App\Console\Commands;

use App\Domain\Words\Collector;
use Illuminate\Console\Command;

/** Reads every text out of the code for Admin → Texts. After a text has changed: this, and `npm run texts:build` in clients. */
class CollectWords extends Command
{
    protected $signature = 'words:collect';

    protected $description = 'List every text of the server and the iPhone app in resources/words';

    public function handle(): int
    {
        foreach (['server' => Collector::server(), 'iphone' => Collector::phone()] as $list => $texts) {
            file_put_contents(resource_path("words/$list.json"), Collector::json($texts));
            $this->info(count($texts)." texts in $list.json");
        }

        return self::SUCCESS;
    }
}
