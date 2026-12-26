<?php

namespace TryHackX\ThumbSliders;

use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory;

final class FallbackStorage
{
    public const DIR = 'extensions/tryhackx-thumb-sliders/fallback';

    // No SVG: it can carry scripts.
    public const EXTENSIONS = ['webp', 'jpg', 'jpeg', 'png', 'gif', 'bmp', 'avif'];

    private const CACHE_SECONDS = 3600;

    public function __construct(private Factory $disks, private SettingsRepositoryInterface $settings, private Cache $cache)
    {
    }

    public static function isValidName(string $name): bool
    {
        return preg_match('/^[a-zA-Z0-9._-]+$/D', $name) === 1
            && !str_contains($name, '..')
            && $name[0] !== '.'
            && in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }

    public function disk(): Cloud
    {
        return $this->disks->disk('flarum-assets');
    }

    public function save(string $name, string $contents): string
    {
        if ($this->disk()->put(self::DIR."/$name", $contents) === false) {
            throw new \RuntimeException('The disk did not save the file.');
        }

        $this->cache->forget($this->cacheKey($name));

        return $this->disk()->url(self::DIR."/$name");
    }

    public function delete(string $name): void
    {
        if ($this->disk()->delete(self::DIR."/$name") === false) {
            throw new \RuntimeException('The disk did not delete the file.');
        }

        $this->cache->forget($this->cacheKey($name));
    }

    public function activeUrl(): string
    {
        return $this->settings->get('tryhackx-thumb-sliders.fallback_mode') === 'custom'
            ? $this->url((string) $this->settings->get('tryhackx-thumb-sliders.fallback_image'))
            : '';
    }

    /**
     * @return array<int, string> tag id => address of the image shown in its topics
     */
    public function tagUrls(): array
    {
        return $this->settings->get('tryhackx-thumb-sliders.fallback_mode') === 'none'
            ? []
            : array_filter(array_map($this->url(...), $this->tagNames()));
    }

    public function unchoose(string $name): void
    {
        if ($this->settings->get('tryhackx-thumb-sliders.fallback_image') === $name) {
            $this->settings->set('tryhackx-thumb-sliders.fallback_image', '');
        }

        $left = array_filter($this->tagNames(), fn (string $other): bool => $other !== $name);

        if ($left !== $this->tagNames()) {
            $this->settings->set('tryhackx-thumb-sliders.fallback_tags', json_encode((object) $left));
        }
    }

    /**
     * @return array<int, string>
     */
    private function tagNames(): array
    {
        return array_filter((array) json_decode((string) $this->settings->get('tryhackx-thumb-sliders.fallback_tags'), true), 'is_string');
    }

    private function url(string $name): string
    {
        if (!self::isValidName($name)) {
            return '';
        }

        try {
            return $this->cache->remember(
                $this->cacheKey($name),
                self::CACHE_SECONDS,
                fn (): string => $this->disk()->exists(self::DIR."/$name") ? $this->disk()->url(self::DIR."/$name") : ''
            );
        } catch (\Throwable) {
            return '';
        }
    }

    private function cacheKey(string $name): string
    {
        return "tryhackx-ts:fallback:$name";
    }
}
