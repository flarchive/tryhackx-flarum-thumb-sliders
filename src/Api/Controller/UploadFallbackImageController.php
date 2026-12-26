<?php

namespace TryHackX\ThumbSliders\Api\Controller;

use Flarum\Http\RequestUtil;
use Intervention\Image\ImageManager;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\ThumbSliders\FallbackStorage;

class UploadFallbackImageController implements RequestHandlerInterface
{
    private const MAX_SIZE = 5 * 1024 * 1024;
    private const MAX_PIXELS = 16_000_000;
    private const SIDE = 900;
    private const MIMES = ['image/webp', 'image/jpeg', 'image/pjpeg', 'image/png', 'image/gif', 'image/bmp', 'image/x-ms-bmp', 'image/avif'];

    public function __construct(
        protected FallbackStorage $storage,
        protected ImageManager $images,
        protected TranslatorInterface $translator,
        protected LoggerInterface $log
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $file = $request->getUploadedFiles()['file'] ?? null;

        if (!$file instanceof UploadedFileInterface) {
            return $this->error('no_file', 400);
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $file->getSize() > self::MAX_SIZE) {
            return $this->error('too_large', 413, ['{max}' => $this->limit()]);
        }

        if ($file->getError() !== UPLOAD_ERR_OK) {
            return $this->error('upload_error', 400, ['{code}' => $file->getError()]);
        }

        $contents = (string) $file->getStream();

        if ($contents === '') {
            return $this->error('empty_file', 400);
        }

        $name = (string) $file->getClientFilename();
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: '';

        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), FallbackStorage::EXTENSIONS, true)) {
            return $this->error('unsupported_extension', 415);
        }

        if (!in_array($mime, self::MIMES, true)) {
            return $this->error('unsupported_type', 415, ['{mime}' => $mime]);
        }

        $info = @getimagesizefromstring($contents);

        if ($info === false) {
            return $this->error('invalid_image', 415);
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            return $this->error('too_many_pixels', 413, ['{max}' => intdiv(self::MAX_PIXELS, 1_000_000)]);
        }

        $animated = $mime === 'image/gif' || ($mime === 'image/webp' && $this->isAnimatedWebp($contents));

        try {
            $smaller = $animated ? $contents : $this->shrink($contents);
        } catch (\Throwable) {
            return $this->error('invalid_image', 415);
        }

        $filename = $this->name($name, $mime === 'image/gif' ? 'gif' : 'webp');

        try {
            $url = $this->storage->save($filename, $smaller);
        } catch (\Throwable $e) {
            $this->log->error('tryhackx-thumb-sliders: could not save fallback image', ['exception' => $e]);

            return $this->error('save_failed', 500);
        }

        return new JsonResponse(['filename' => $filename, 'url' => $url, 'size' => strlen($smaller)], 201);
    }

    protected function shrink(string $contents): string
    {
        // Turning the photo upright after it is made smaller takes a fraction of the memory.
        $images = new ImageManager($this->images->driver()::class, autoOrientation: false);

        return (string) $images->read($contents)->scaleDown(self::SIDE, self::SIDE)->orient()->toWebp(82);
    }

    protected function isAnimatedWebp(string $contents): bool
    {
        return substr($contents, 12, 4) === 'VP8X' && (ord($contents[20] ?? "\0") & 2) !== 0;
    }

    protected function name(string $original, string $extension): string
    {
        $slug = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($original, PATHINFO_FILENAME))), '-');

        return time().'-'.bin2hex(random_bytes(4)).'-'.substr($slug ?: 'image', 0, 60).'.'.$extension;
    }

    protected function limit(): string
    {
        $php = ini_parse_quantity((string) ini_get('upload_max_filesize'));

        return round(($php > 0 ? min($php, self::MAX_SIZE) : self::MAX_SIZE) / 1048576, 1).' MB';
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function error(string $key, int $status, array $parameters = []): JsonResponse
    {
        return new JsonResponse(['error' => $this->translator->trans("tryhackx-thumb-sliders.api.$key", $parameters)], $status);
    }
}
