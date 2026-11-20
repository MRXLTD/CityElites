<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who a notification is about (the other party whose name opens the title
 * and whose photo it shows), so lists always show their current name and
 * photo. subject_name is the name as written into the title when it was
 * sent; it is swapped for the current one when the row is shown.
 *
 * Backfill: v2 rows by their booking code (the other party); older rows by
 * the recipient's counterparties whose name (any of name, known as,
 * business, contact) opens the title, else the one member whose name does.
 * Rows it cannot place stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_notifications', function (Blueprint $t) {
            $t->foreignId('subject_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('subject_name')->nullable();
        });

        // Every member's names, by user id: [display name first, then the rest].
        $names = [];
        foreach (DB::table('users')->get(['id', 'name', 'username']) as $u) {
            $names[$u->id] = array_filter([$u->name, $u->username]);
        }
        foreach (DB::table('influencer_profiles')->get(['id', 'user_id', 'known_as']) as $p) {
            if ($p->known_as) {
                array_unshift($names[$p->user_id], $p->known_as);
            }
        }
        $brandUser = [];
        foreach (DB::table('brand_profiles')->get(['id', 'user_id', 'business_name', 'contact_name']) as $b) {
            $brandUser[$b->id] = $b->user_id;
            $names[$b->user_id] = array_values(array_filter([$b->business_name, $b->contact_name, ...($names[$b->user_id] ?? [])]));
        }
        $creatorUser = DB::table('influencer_profiles')->pluck('user_id', 'id')->all();

        // Each member's counterparties (legacy applications and v2 collaborations).
        $pairs = DB::table('applications')->join('campaigns', 'campaigns.id', '=', 'applications.campaign_id')
            ->get(['applications.influencer_profile_id as i', 'campaigns.brand_profile_id as b'])
            ->concat(DB::table('collaborations')->get(['influencer_profile_id as i', 'brand_profile_id as b']));
        $others = [];
        foreach ($pairs as $p) {
            $cu = $creatorUser[$p->i] ?? null;
            $bu = $brandUser[$p->b] ?? null;
            if ($cu && $bu) {
                $others[$cu][$bu] = true;
                $others[$bu][$cu] = true;
            }
        }
        $collabs = DB::table('collaborations')->get(['code', 'influencer_profile_id', 'brand_profile_id'])->keyBy('code');

        $prefix = function (string $title, int $user) use ($names): ?string {
            $hit = null;
            foreach ($names[$user] ?? [] as $n) {
                if ($n !== '' && str_starts_with($title, $n) && mb_strlen($n) > mb_strlen((string) $hit)) {
                    $hit = $n;
                }
            }

            return $hit;
        };

        foreach (DB::table('app_notifications')->orderBy('id')->get(['id', 'user_id', 'title', 'url']) as $n) {
            $subject = null;
            $name = null;
            if (preg_match('#/(?:bookings|requests|inbox)/(C[A-Z]{4})#', (string) $n->url, $m) && isset($collabs[$m[1]])) {
                $c = $collabs[$m[1]];
                $cu = $creatorUser[$c->influencer_profile_id] ?? null;
                $subject = $cu === (int) $n->user_id ? ($brandUser[$c->brand_profile_id] ?? null) : $cu;
                $name = $subject ? $prefix((string) $n->title, $subject) : null;
            } else {
                foreach (array_keys($others[$n->user_id] ?? []) as $candidate) {
                    $hit = $prefix((string) $n->title, $candidate);
                    if ($hit !== null && mb_strlen($hit) > mb_strlen((string) $name)) {
                        [$subject, $name] = [$candidate, $hit];
                    }
                }
                // Their applications may have been withdrawn since (those rows are deleted):
                // then any one member whose name opens the title, if only one does.
                if (! $subject) {
                    $best = [];
                    foreach (array_keys($names) as $candidate) {
                        if ((int) $candidate === (int) $n->user_id) {
                            continue;
                        }
                        $hit = $prefix((string) $n->title, $candidate);
                        if ($hit !== null) {
                            $best[mb_strlen($hit)][] = [$candidate, $hit];
                        }
                    }
                    krsort($best);
                    $top = reset($best) ?: [];
                    if (count($top) === 1) {
                        [$subject, $name] = $top[0];
                    }
                }
            }
            if ($subject) {
                DB::table('app_notifications')->where('id', $n->id)->update(['subject_user_id' => $subject, 'subject_name' => $name]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('app_notifications', function (Blueprint $t) {
            $t->dropConstrainedForeignId('subject_user_id');
            $t->dropColumn('subject_name');
        });
    }
};
