<?php

namespace TryHackX\ThumbSliders\Thumbs;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory;

class ThumbStore
{
    public const DIR = 'extensions/tryhackx-thumb-sliders/thumbs';

    public function __construct(protected SettingsRepositoryInterface $settings, protected Factory $disks)
    {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('tryhackx-thumb-sliders.own_thumbs');
    }

    /**
     * @param array<int, string> $urls
     *
     * @return array<string, string|null> original address => address of the small file, null for a dead image; unknown ones are left out
     */
    public function of(array $urls): array
    {
        if (!$urls || !$this->enabled()) {
            return [];
        }

        $found = [];

        foreach (Thumb::query()->whereIn('url_hash', array_map(Thumb::hash(...), $urls))->get() as $thumb) {
            if ($thumb->state === Thumb::READY && $thumb->path !== null) {
                $found[$thumb->url] = $this->disk()->url($thumb->path);
            } elseif ($thumb->state === Thumb::DEAD) {
                $found[$thumb->url] = null;
            }
        }

        return $found;
    }

    /**
     * @param array<int, string> $urls
     */
    public function register(array $urls, int $postId): void
    {
        foreach ($urls as $url) {
            $thumb = Thumb::query()->firstOrCreate(['url_hash' => Thumb::hash($url)], ['url' => $url, 'post_id' => $postId, 'created_at' => Carbon::now()]);

            if ($thumb->post_id !== $postId) {
                $thumb->update(['post_id' => $postId]);
            }
        }
    }

    /**
     * Images that a post no longer shows are checked again within a minute and removed when no topic uses them.
     *
     * @param array<int, string> $except
     */
    public function doubt(int $postId, array $except = []): void
    {
        Thumb::query()
            ->where('post_id', $postId)
            ->whereNotIn('url_hash', array_map(Thumb::hash(...), $except))
            ->update(['checked_at' => Carbon::createFromTimestamp(0)]);
    }

    public function keep(Thumb $thumb, string $contents, int $width, int $height): void
    {
        $path = self::DIR.'/'.substr($thumb->url_hash, 0, 2)."/$thumb->url_hash.webp";

        if ($this->disk()->put($path, $contents) === false) {
            throw new \RuntimeException("Could not save $path");
        }

        $thumb->update([
            'state' => Thumb::READY, 'path' => $path, 'width' => $width, 'height' => $height,
            'tries' => 0, 'failed_since' => null, 'checked_at' => Carbon::now(),
        ]);
    }

    public function fail(Thumb $thumb, int $daysUntilDead = 2): void
    {
        $since = $thumb->failed_since ?? Carbon::now();
        $tries = min(200, $thumb->tries + 1);
        $dead = $tries >= 3 && $since->diffInDays(Carbon::now()) >= $daysUntilDead;

        $thumb->update(['tries' => $tries, 'failed_since' => $since, 'checked_at' => Carbon::now(), 'state' => $dead ? Thumb::DEAD : $thumb->state]);
    }

    public function used(Thumb $thumb): void
    {
        $lost = $thumb->state === Thumb::READY && ($thumb->path === null || !$this->disk()->exists($thumb->path));

        $thumb->update($lost ? ['state' => Thumb::WAITING, 'tries' => 0, 'checked_at' => null] : ['checked_at' => Carbon::now()]);
    }

    public function forget(Thumb $thumb): void
    {
        if ($thumb->path !== null) {
            $this->disk()->delete($thumb->path);
        }

        $thumb->delete();
    }

    public function disk(): Cloud
    {
        return $this->disks->disk('flarum-assets');
    }
}
