<?php

namespace TryHackX\ThumbSliders\Api;

use Flarum\Extension\ExtensionManager;
use FoF\Upload\File;
use FoF\Upload\Repositories\FileRepository;
use Illuminate\Contracts\Container\Container;
use Psr\Log\LoggerInterface;

class SmallVersions
{
    public function __construct(
        protected ExtensionManager $extensions,
        protected Container $container,
        protected LoggerInterface $log
    ) {
    }

    /**
     * @param array<int, string> $urls
     * @return array<string, string> original URL => URL of the thumbnail made by fof/upload
     */
    public function of(array $urls): array
    {
        if (! $urls || ! $this->extensions->isEnabled('fof-upload')) {
            return [];
        }

        try {
            $files = $this->container->make(FileRepository::class);

            return File::query()->whereIn('url', $urls)->whereNotNull('thumbnail_path')->get()
                ->mapWithKeys(fn (File $file) => [$file->url => $files->getThumbnailUrlForFile($file)])
                ->filter()
                ->all();
        } catch (\Throwable $e) {
            $this->log->warning('tryhackx-thumb-sliders: small versions unavailable', ['exception' => $e]);

            return [];
        }
    }
}
