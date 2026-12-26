<?php

namespace TryHackX\ThumbSliders;

use s9e\TextFormatter\Utils;

class ImageExtractor
{
    public const HARD_LIMIT = 20;
    public const HIDDEN_TAGS = ['SPOILER', 'ISPOILER', 'HIDE', 'HIDDEN', 'LOGIN', 'REPLY', 'LIKE', 'NSFW'];

    public static function withoutHiddenTags(string $xml): string
    {
        foreach (self::HIDDEN_TAGS as $tag) {
            if (str_contains($xml, '<'.$tag)) {
                $xml = Utils::removeTag($xml, $tag);
            }
        }

        return $xml;
    }

    /**
     * @param (callable(string): bool)|null $allowed
     * @return array<int, string>
     */
    public static function extractFromXml(string $xml, int $maxImages = 10, int $minSize = 0, int $maxSize = PHP_INT_MAX, ?callable $allowed = null): array
    {
        $maxImages = max(1, min($maxImages, self::HARD_LIMIT));
        $images = [];

        preg_match_all('/<(IMG|UPL[A-Z-]*)\b([^>]*)>/i', $xml, $tags, PREG_SET_ORDER);
        foreach ($tags as [, $tag, $attributes]) {
            $upload = strcasecmp($tag, 'IMG') !== 0;
            $url = $upload
                ? self::attribute($attributes, 'thumbnail_url') ?: self::attribute($attributes, 'url')
                : self::attribute($attributes, 'src');
            if ($upload && ! preg_match('/\.(?:jpe?g|png|gif|webp|bmp|avif)(?:\?.*)?$/i', $url)) {
                continue;
            }
            self::add($images, $url, (int) self::attribute($attributes, 'width'), (int) self::attribute($attributes, 'height'), $minSize, $maxSize, $allowed);
            if (count($images) >= $maxImages) {
                break;
            }
        }

        return $images;
    }

    /**
     * @param (callable(string): bool)|null $allowed
     * @return array<int, string>
     */
    public static function extract(string $html, int $minSize, int $maxSize, int $maxImages, ?callable $allowed = null): array
    {
        if (! str_contains($html, '<img')) {
            return [];
        }
        $maxImages = max(1, min($maxImages, self::HARD_LIMIT));
        $images = [];

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR);
        foreach ($dom->getElementsByTagName('img') as $img) {
            $style = $img->getAttribute('style');
            $size = fn (string $side): int => (int) $img->getAttribute($side)
                ?: (preg_match('/(?:^|;)\s*'.$side.'\s*:\s*(\d+)\s*px/i', $style, $m) ? (int) $m[1] : 0);
            self::add($images, $img->getAttribute('src'), $size('width'), $size('height'), $minSize, $maxSize, $allowed);
            if (count($images) >= $maxImages) {
                break;
            }
        }

        return $images;
    }

    /**
     * @param array<int, string> $images
     * @param (callable(string): bool)|null $allowed
     */
    private static function add(array &$images, string $url, int $width, int $height, int $minSize, int $maxSize, ?callable $allowed): void
    {
        $url = str_replace('\\', '/', $url);
        if ($url === '' || stripos($url, 'data:') === 0 || in_array($url, $images, true) || self::isDecoration($url)) {
            return;
        }
        foreach ([$width, $height] as $side) {
            if ($side > 0 && ($side < $minSize || $side > $maxSize)) {
                return;
            }
        }
        if ($allowed && ! $allowed($url)) {
            return;
        }
        $images[] = $url;
    }

    private static function isDecoration(string $url): bool
    {
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        return str_ends_with($path, '.svg')
            || preg_match('~/(?:emojis?|smileys|smilies|avatars?|badges?|icons?|favicons?)/|/favicon[^/]*$~', $path) === 1;
    }

    private static function attribute(string $attributes, string $name): string
    {
        return preg_match('/(?:^|\s)'.$name.'="([^"]*)"/', $attributes, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : '';
    }
}
