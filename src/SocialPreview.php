<?php

namespace TryHackX\ThumbSliders;

use Flarum\Extension\ExtensionManager;
use Flarum\Frontend\Document;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;

class SocialPreview
{
    public function __construct(protected SettingsRepositoryInterface $settings, protected ExtensionManager $extensions, protected UrlGenerator $url)
    {
    }

    public function __invoke(Document $document): void
    {
        $topic = data_get($document->payload, 'apiDocument.data');

        if (!$this->settings->get('tryhackx-thumb-sliders.social_preview') || $this->extensions->isEnabled('fof-seo')) {
            return;
        }

        if (data_get($topic, 'type') !== 'discussions') {
            return;
        }

        $image = data_get($topic, 'attributes.thumbImages.0');
        $tags = [
            'og:type' => 'article',
            'og:site_name' => $this->settings->get('forum_title'),
            'og:title' => data_get($topic, 'attributes.title'),
            'og:description' => $document->meta['description'] ?? null,
            'og:url' => $document->canonicalUrl,
            'og:image' => $image ? $this->absolute($image) : null,
        ];

        foreach (array_filter($tags) as $name => $value) {
            $document->head[$name] = '<meta property="'.$name.'" content="'.e($value).'">';
        }

        $document->head['twitter:card'] = '<meta name="twitter:card" content="'.($image ? 'summary_large_image' : 'summary').'">';
    }

    protected function absolute(string $url): string
    {
        $origin = (string) preg_replace('~^(https?://[^/]+).*$~', '$1', $this->url->to('forum')->base());

        return match (true) {
            str_starts_with($url, '//') => "https:$url",
            str_starts_with($url, '/') => $origin.$url,
            default => $url,
        };
    }
}
