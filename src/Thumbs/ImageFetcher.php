<?php

namespace TryHackX\ThumbSliders\Thumbs;

use Flarum\Http\UrlGenerator;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Contracts\Filesystem\Factory;
use TryHackX\ThumbSliders\ImageSources;

class ImageFetcher
{
    private const MAX_BYTES = 20 * 1024 * 1024;
    private const REDIRECTS = 3;

    public function __construct(
        protected Factory $disks,
        protected UrlGenerator $url,
        protected Client $http,
        protected ImageSources $sources
    ) {
    }

    /**
     * The bytes of an image, read from the forum's own disk when it is there, or null when it cannot be had.
     */
    public function read(string $url): ?string
    {
        if (!$this->sources->allows($url)) {
            return null;
        }

        return $this->fromDisk($url) ?? $this->fromWeb($url);
    }

    protected function fromDisk(string $url): ?string
    {
        $disk = $this->disks->disk('flarum-assets');
        $base = rtrim($disk->url(''), '/').'/';
        $full = str_starts_with($url, '/') && !str_starts_with($url, '//') ? $this->origin().$url : $url;
        $path = str_starts_with($full, $base) ? rawurldecode((string) preg_replace('/[?#].*$/', '', substr($full, strlen($base)))) : '';

        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0")) {
            return null;
        }

        try {
            return $disk->exists($path) ? $disk->get($path) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function fromWeb(string $url): ?string
    {
        $uri = new Uri(str_starts_with($url, '//') ? "https:$url" : $url);

        for ($step = 0; $step <= self::REDIRECTS; $step++) {
            $address = in_array($uri->getScheme(), ['http', 'https'], true) ? $this->publicAddress($uri->getHost()) : null;
            $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);

            if ($address === null || !in_array($port, [80, 443], true)) {
                return null;
            }

            try {
                $response = $this->http->get((string) $uri, [
                    'timeout' => 10,
                    'connect_timeout' => 5,
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'stream' => true,
                    'headers' => ['Accept' => 'image/*', 'User-Agent' => 'Mozilla/5.0 (compatible; FlarumThumbSliders)'],
                    'curl' => [CURLOPT_RESOLVE => ["{$uri->getHost()}:$port:$address"], CURLOPT_PROXY => ''],
                ]);
            } catch (\Throwable) {
                return null;
            }

            if ($response->getStatusCode() >= 300 && $response->getStatusCode() < 400 && $response->hasHeader('Location')) {
                $uri = UriResolver::resolve($uri, new Uri($response->getHeaderLine('Location')));

                continue;
            }

            return $response->getStatusCode() === 200 ? $this->body($response->getBody()) : null;
        }

        return null;
    }

    protected function body(\Psr\Http\Message\StreamInterface $stream): ?string
    {
        $contents = '';

        try {
            while (!$stream->eof()) {
                $contents .= $stream->read(65536);

                if (strlen($contents) > self::MAX_BYTES) {
                    return null;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return $contents === '' ? null : $contents;
    }

    /**
     * An address of the host outside private and reserved networks, so the server never asks its own neighbours.
     */
    protected function publicAddress(string $host): ?string
    {
        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP)
            ? [$host]
            : array_merge(array_column(@dns_get_record($host, DNS_A) ?: [], 'ip'), array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6'));

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                return str_contains($address, ':') ? "[$address]" : $address;
            }
        }

        return null;
    }

    protected function origin(): string
    {
        return (string) preg_replace('~^(https?://[^/]+).*$~', '$1', $this->url->to('forum')->base());
    }
}
