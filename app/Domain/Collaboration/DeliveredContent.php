<?php

namespace App\Domain\Collaboration;

use App\Domain\Trust\Blocks;
use App\Models\BrandProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Everything creators have handed in to a brand, in one place and as one file
 * (user decision 2026-12-31). Only what the brand sees in its bookings anyway.
 */
final class DeliveredContent
{
    /** The newest ones: more would make a file nobody can open on a phone. */
    public const MOST_PICTURES = 500;

    /** @return Builder<Collaboration> the bookings with something handed in, the newest first */
    public static function bookings(BrandProfile $brand, ?string $invitation = null): Builder
    {
        return Collaboration::query()->where('brand_profile_id', $brand->id)
            ->whereIn('status', [Status::Delivered->value, Status::Completed->value])
            ->whereHas('deliveryItems', fn ($q) => $q->whereNotNull('sent_at'))
            ->whereHas('influencer', fn ($q) => $q->whereNotIn('user_id', Blocks::around($brand->user_id)))
            ->when($invitation !== null, fn ($q) => $q->whereHas('offer', fn ($o) => $o->where('code', strtoupper((string) $invitation))))
            ->with(['offer', 'influencer.user', 'deliveryItems' => fn ($q) => $q->whereNotNull('sent_at')->orderBy('id')])
            ->orderByDesc('delivered_at')->orderByDesc('id');
    }

    /** @return Collection<int, array{url: string, creator: string, invitation: string, on: string}> */
    private static function links(Collaboration $c): Collection
    {
        return $c->deliveryItems->where('kind', 'link')->map(fn (DeliveryItem $i) => ['url' => (string) $i->url, 'creator' => $c->influencer->user->displayName(), 'invitation' => (string) $c->offer?->displayName(), 'on' => (string) $c->delivered_at?->format('d.m.Y')])->values();
    }

    /** One ZIP: a folder for each invitation with its pictures, and every link in one text. Whoever asks for it deletes it. */
    public static function zip(BrandProfile $brand, ?string $invitation = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'content');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $links = [];
        $pictures = 0;
        foreach (self::bookings($brand, $invitation)->lazy(100) as $c) {
            foreach (self::links($c) as $l) {
                $links[] = "{$l['on']}  {$l['creator']}  {$l['invitation']}\r\n{$l['url']}\r\n";
            }
            // The booking's code keeps two of the same name apart.
            $folder = Str::slug((string) $c->offer?->displayName()) ?: 'invitation';
            $name = $c->delivered_at?->format('Y-m-d').'-'.Str::slug($c->influencer->user->displayName()).'-'.$c->code;
            foreach ($c->deliveryItems->where('kind', 'picture')->values() as $n => $item) {
                if ($pictures >= self::MOST_PICTURES || ! Storage::disk('local')->exists((string) $item->path)) {
                    continue;
                }
                $file = "{$folder}/{$name}-".($n + 1).'.webp';
                $zip->addFile(Storage::disk('local')->path((string) $item->path), $file);
                $zip->setCompressionName($file, ZipArchive::CM_STORE);
                $pictures++;
            }
        }
        $zip->addFromString('links.txt', implode("\r\n", $links));
        $zip->close();

        return $path;
    }
}
