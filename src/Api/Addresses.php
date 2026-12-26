<?php

namespace TryHackX\ThumbSliders\Api;

use TryHackX\ThumbSliders\Thumbs\ThumbStore;

class Addresses
{
    public function __construct(protected ThumbStore $thumbs, protected SmallVersions $small)
    {
    }

    /**
     * @template K of array-key
     * @param array<K, array<int, string>> $lists
     * @return array<K, array{images: array<int, string>, checked: bool}>
     */
    public function of(array $lists): array
    {
        $all = array_values(array_unique(array_merge([], ...array_values($lists))));
        $own = $this->thumbs->of($all);
        $small = $this->small->of(array_values(array_filter($all, fn (string $url): bool => !array_key_exists($url, $own))));

        return array_map(function (array $urls) use ($own, $small): array {
            $images = [];
            $checked = true;

            foreach ($urls as $url) {
                if (array_key_exists($url, $own)) {
                    $images[] = $own[$url];
                } else {
                    $images[] = $small[$url] ?? $url;
                    $checked = false;
                }
            }

            $images = array_values(array_filter($images));

            return ['images' => $images, 'checked' => $checked && $images !== []];
        }, $lists);
    }
}
