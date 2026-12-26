<?php

namespace TryHackX\ThumbSliders\Api\Controller;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\ThumbSliders\Thumbs\Thumb;
use TryHackX\ThumbSliders\Thumbs\ThumbMaker;

class CheckDeadImagesController implements RequestHandlerInterface
{
    private const SECONDS = 15;

    public function __construct(protected ThumbMaker $maker)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $dead = Thumb::query()->where('state', Thumb::DEAD)->where('post_id', (int) ($request->getAttribute('routeParameters')['post'] ?? 0));
        $end = microtime(true) + self::SECONDS;

        foreach ((clone $dead)->orderBy('checked_at')->get() as $thumb) {
            if (microtime(true) < $end) {
                $this->maker->make($thumb);
            }
        }

        return new JsonResponse(['dead' => $dead->count()]);
    }
}
