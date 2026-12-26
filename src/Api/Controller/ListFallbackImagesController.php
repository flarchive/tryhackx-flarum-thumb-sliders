<?php

namespace TryHackX\ThumbSliders\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\ThumbSliders\FallbackStorage;

class ListFallbackImagesController implements RequestHandlerInterface
{
    public function __construct(
        protected FallbackStorage $storage,
        protected TranslatorInterface $translator,
        protected LoggerInterface $log
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $disk = $this->storage->disk();
        $items = [];

        try {
            foreach ($disk->exists(FallbackStorage::DIR) ? $disk->files(FallbackStorage::DIR) : [] as $path) {
                if (FallbackStorage::isValidName(basename($path))) {
                    $items[] = ['filename' => basename($path), 'url' => $disk->url($path), 'size' => $disk->size($path), 'modified' => $disk->lastModified($path)];
                }
            }
        } catch (\Throwable $e) {
            $this->log->error('tryhackx-thumb-sliders: could not list fallback images', ['exception' => $e]);

            return new JsonResponse(['error' => $this->translator->trans('tryhackx-thumb-sliders.api.list_failed')], 500);
        }

        usort($items, fn (array $a, array $b): int => $b['modified'] <=> $a['modified']);

        return new JsonResponse(['data' => $items]);
    }
}
