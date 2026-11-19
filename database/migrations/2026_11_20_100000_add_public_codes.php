<?php

use App\Http\Middleware\RetireLegacyUi;
use App\Support\PublicCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public codes replace numeric IDs in URLs (App\Support\PublicCode):
 * users (B brand, M creator, A admin), offers (E), collaborations (C).
 * Backfills every existing row, then rewrites stored notification links
 * from /bookings/123 to /bookings/CXXXX (and legacy links to their place
 * in the new app).
 */
return new class extends Migration
{
    private const TABLES = ['users', 'offers', 'collaborations'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->string('code', 5)->nullable());

            $used = [];
            $rows = DB::table($table)->select(array_filter(['id', $table === 'users' ? 'account_type' : null]))->orderBy('id')->get();
            foreach ($rows as $row) {
                $prefix = match ($table) {
                    'users' => match ($row->account_type) {
                        'brand' => 'B', 'admin' => 'A', default => 'M'
                    },
                    'offers' => 'E',
                    'collaborations' => 'C',
                };
                do {
                    $code = $prefix;
                    for ($i = 0; $i < 4; $i++) {
                        $code .= PublicCode::ALPHABET[random_int(0, strlen(PublicCode::ALPHABET) - 1)];
                    }
                } while (isset($used[$code]));
                $used[$code] = true;
                DB::table($table)->where('id', $row->id)->update(['code' => $code]);
            }

            Schema::table($table, function (Blueprint $t) {
                $t->string('code', 5)->nullable(false)->change();
                $t->unique('code');
            });
        }

        $this->rewriteNotificationLinks();
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropUnique(['code']);
                $t->dropColumn('code');
            });
        }
    }

    private function rewriteNotificationLinks(): void
    {
        if (! Schema::hasTable('app_notifications')) {
            return;
        }
        $collab = DB::table('collaborations')->pluck('code', 'id');
        $offer = DB::table('offers')->pluck('code', 'id');

        DB::table('app_notifications')->whereNotNull('url')->orderBy('id')->each(function ($n) use ($collab, $offer) {
            $url = $this->rewrite((string) $n->url, $collab->all(), $offer->all());
            if ($url !== $n->url) {
                DB::table('app_notifications')->where('id', $n->id)->update(['url' => $url]);
            }
        });
    }

    /** @param array<int,string> $collab @param array<int,string> $offer */
    private function rewrite(string $url, array $collab, array $offer): string
    {
        $path = (string) preg_replace('#^https?://[^/]+#', '', $url);
        $path = (string) preg_replace('#^/app(?=/)#', '', $path); // the SPA's old /app/ prefix

        if (preg_match('#^/(bookings|requests|inbox)/(\d+)(/pass)?$#', $path, $m)) {
            return isset($collab[(int) $m[2]]) ? "/{$m[1]}/{$collab[(int) $m[2]]}".($m[3] ?? '') : "/{$m[1]}";
        }
        if (preg_match('#^/(explore|invitations)/(\d+)$#', $path, $m)) {
            return isset($offer[(int) $m[2]]) ? "/{$m[1]}/{$offer[(int) $m[2]]}" : "/{$m[1]}";
        }

        // Legacy screens: send to their place in the new app.
        return RetireLegacyUi::destinationFor($path) ?? $url;
    }
};
