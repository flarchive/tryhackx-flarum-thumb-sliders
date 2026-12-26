<?php

namespace TryHackX\ThumbSliders\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\ThumbSliders\FallbackStorage;

class DeleteFallbackImageController implements RequestHandlerInterface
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

        $filename = (string) ($request->getAttribute('routeParameters')['filename'] ?? '');

        if ($filename === '' || !FallbackStorage::isValidName($filename)) {
            return $this->error('invalid_filename', 400);
        }

        if (!$this->storage->disk()->exists(FallbackStorage::DIR."/$filename")) {
            return $this->error('not_found', 404);
        }

        try {
            $this->storage->delete($filename);
        } catch (\Throwable $e) {
            $this->log->error('tryhackx-thumb-sliders: could not delete fallback image', ['exception' => $e]);

            return $this->error('delete_failed', 500);
        }

        $this->storage->unchoose($filename);

        return new EmptyResponse(204);
    }

    protected function error(string $key, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $this->translator->trans("tryhackx-thumb-sliders.api.$key")], $status);
    }
}
