<?php

namespace TryHackX\ThumbSliders;

use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Filesystem\Factory;

class ImageSources
{
    /** @var array<int, string>|null */
    private ?array $hosts = null;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected UrlGenerator $url,
        protected Factory $filesystem
    ) {
    }

    public function allows(string $url): bool
    {
        if ($this->mode() === 'all') {
            return true;
        }
        $parts = parse_url($url);
        if ($parts === false) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');
        if ($host === '') {
            return ! isset($parts['scheme']);
        }
        foreach ($this->hosts ??= $this->hosts() as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                return true;
            }
        }

        return false;
    }

    public function signature(): string
    {
        return $this->mode().'|'.($this->mode() === 'list' ? $this->settings->get('tryhackx-thumb-sliders.image_domains') : '');
    }

    protected function mode(): string
    {
        $mode = $this->settings->get('tryhackx-thumb-sliders.image_sources');

        return in_array($mode, ['local', 'list'], true) ? $mode : 'all';
    }

    /**
     * @return array<int, string>
     */
    protected function hosts(): array
    {
        $entries = [$this->url->to('forum')->base(), $this->filesystem->disk('flarum-assets')->url('x')];
        if ($this->mode() === 'list') {
            $entries = array_merge($entries, preg_split('/[\s,;]+/', (string) $this->settings->get('tryhackx-thumb-sliders.image_domains')) ?: []);
        }
        $hosts = array_map(function (string $entry): string {
            $host = str_contains($entry, '//') ? parse_url($entry, PHP_URL_HOST) : explode('/', $entry)[0];

            return trim(preg_replace('/^\*\./', '', strtolower((string) $host)), '.');
        }, $entries);

        return array_values(array_unique(array_filter($hosts)));
    }
}
