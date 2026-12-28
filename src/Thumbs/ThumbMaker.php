<?php

namespace TryHackX\ThumbSliders\Thumbs;

use Flarum\Settings\SettingsRepositoryInterface;
use Intervention\Image\ImageManager;
use Psr\Log\LoggerInterface;

class ThumbMaker
{
    public const LONG_SIDE = 450;
    private const MAX_PIXELS = 24_000_000;

    public function __construct(
        protected ThumbStore $store,
        protected ImageFetcher $fetcher,
        protected ImageManager $images,
        protected SettingsRepositoryInterface $settings,
        protected LoggerInterface $log
    ) {
    }

    public function make(Thumb $thumb): bool
    {
        $contents = $this->fetcher->read($thumb->url);

        if ($contents === null) {
            $this->store->fail($thumb);

            return false;
        }

        try {
            [$small, $width, $height] = $this->shrink($contents);
            $this->store->keep($thumb, $small, $width, $height);
        } catch (\Throwable $e) {
            $this->log->info("tryhackx-thumb-sliders: no thumbnail of $thumb->url: {$e->getMessage()}");
            $this->store->fail($thumb);

            return false;
        }

        return true;
    }

    /**
     * @return array{string, int, int}
     */
    protected function shrink(string $contents): array
    {
        $info = @getimagesizefromstring($contents);

        if ($info === false || $info[0] * $info[1] === 0 || $info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \RuntimeException('not an image, or too large');
        }

        if (min($info[0], $info[1]) < (int) $this->settings->get('tryhackx-thumb-sliders.min_img_size')) {
            throw new \RuntimeException('smaller than the smallest allowed image');
        }

        $image = (new ImageManager($this->images->driver()::class, autoOrientation: false, decodeAnimation: false))->read($contents);
        $image = $image->scaleDown(self::LONG_SIDE * 2, self::LONG_SIDE * 2)->orient();
        $image = $image->width() > $image->height() ? $image->scaleDown(height: self::LONG_SIDE) : $image->scaleDown(width: 300);

        return [(string) $image->toWebp(80), $image->width(), $image->height()];
    }
}
