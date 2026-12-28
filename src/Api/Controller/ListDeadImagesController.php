<?php

namespace TryHackX\ThumbSliders\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Http\RequestUtil;
use Flarum\Http\SlugManager;
use Flarum\Http\UrlGenerator;
use Flarum\Post\Post;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TryHackX\ThumbSliders\Thumbs\Thumb;

class ListDeadImagesController implements RequestHandlerInterface
{
    private const PAGE = 20;

    public function __construct(protected UrlGenerator $url, protected SlugManager $slugs)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $offset = max(0, (int) Arr::get($request->getQueryParams(), 'offset'));

        $groups = Thumb::query()
            ->selectRaw('post_id, count(*) as dead, min(failed_since) as since')
            ->where('state', Thumb::DEAD)
            ->whereIn('post_id', Post::query()->select('id'))
            ->groupBy('post_id')
            ->orderByDesc('post_id')
            ->offset($offset)
            ->limit(self::PAGE + 1)
            ->toBase()
            ->get();

        $posts = Post::query()->with('discussion')->findMany($groups->take(self::PAGE)->pluck('post_id'))->keyBy('id');

        return new JsonResponse([
            'data' => $groups->take(self::PAGE)->filter(fn ($group) => $posts[$group->post_id]->discussion ?? null)->map(fn ($group) => [
                'post' => (int) $group->post_id,
                'title' => $posts[$group->post_id]->discussion->title,
                'url' => $this->topic($posts[$group->post_id]->discussion),
                'dead' => (int) $group->dead,
                'since' => $group->since ? str_replace(' ', 'T', $group->since).'Z' : null,
            ])->values(),
            'more' => $groups->count() > self::PAGE,
        ]);
    }

    protected function topic(Discussion $discussion): string
    {
        return $this->url->to('forum')->route('discussion', ['id' => $this->slugs->forResource(Discussion::class)->toSlug($discussion)]);
    }
}
