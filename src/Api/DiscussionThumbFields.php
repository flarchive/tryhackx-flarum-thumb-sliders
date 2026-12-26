<?php

namespace TryHackX\ThumbSliders\Api;

use Flarum\Api\Context;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\PostResource;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Formatter\Formatter;
use Flarum\Foundation\ValidationException;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Arr;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\ThumbSliders\ImageExtractor;
use TryHackX\ThumbSliders\ImageSources;
use TryHackX\ThumbSliders\Thumbs\Thumb;
use TryHackX\ThumbSliders\Thumbs\ThumbStore;

class DiscussionThumbFields
{
    public const NONE = 'none';

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected ExtensionManager $extensions,
        protected Formatter $formatter,
        protected LoggerInterface $log,
        protected CacheRepository $cache,
        protected TranslatorInterface $translator,
        protected Addresses $addresses,
        protected ImageSources $sources,
        protected ThumbStore $store
    ) {
    }

    public function __invoke(): array
    {
        $visible = fn (Discussion $discussion, Context $context): bool => $context->listing(DiscussionResource::class)
            || $context->showing(DiscussionResource::class)
            || $context->creating(DiscussionResource::class)
            || $context->updating(DiscussionResource::class)
            || $context->updating(PostResource::class);

        $chooser = fn (Discussion $discussion, Context $context): bool => $this->enabled()
            && ($context->showing(DiscussionResource::class) || $context->updating(DiscussionResource::class))
            && $context->getActor()->can('rename', $discussion);

        return [
            Schema\Arr::make('thumbImages')
                ->visible($visible)
                ->get(fn (Discussion $discussion, Context $context) => $this->thumbs($discussion, $context->getActor())['images']),
            Schema\Boolean::make('thumbsChecked')
                ->visible($visible)
                ->get(fn (Discussion $discussion, Context $context) => $this->thumbs($discussion, $context->getActor())['checked']),
            Schema\Arr::make('thumbChoices')
                ->visible($chooser)
                ->get($this->choices(...)),
            Schema\Str::make('thumbChoice')
                ->nullable()
                ->visible($chooser)
                ->writable($chooser)
                ->get($this->choice(...))
                ->set($this->choose(...)),
        ];
    }

    /**
     * @return array{images: array<int, string>, checked: bool}
     */
    protected function thumbs(Discussion $discussion, User $actor): array
    {
        if (! $discussion->relationLoaded(ThumbBatch::RELATION)) {
            $discussion->setRelation(ThumbBatch::RELATION, $this->imagesFor($discussion, $actor));
        }

        return $discussion->getRelation(ThumbBatch::RELATION);
    }

    /**
     * @return array{images: array<int, string>, checked: bool}
     */
    public function imagesFor(Discussion $discussion, User $actor): array
    {
        $none = ['images' => [], 'checked' => false];
        if (! $this->enabled()) {
            return $none;
        }
        $post = $discussion->firstPost;
        if (! $post || (($post->hidden_at !== null || $post->is_private) && ! $this->postVisibleTo($post, $actor))) {
            return $none;
        }

        return $this->addresses->of([$this->extract($discussion)])[0];
    }

    /**
     * The images of a topic in the order of the list: the one its author chose, then the rest of the first post.
     *
     * @return array<int, string>
     */
    public function extract(Discussion $discussion): array
    {
        $post = $discussion->firstPost;
        $choice = $discussion->thumb_image;

        if (! $post || $choice === self::NONE || ! $this->tagsAllow($discussion)) {
            return [];
        }
        if (! $choice) {
            return $this->fromPost($post);
        }

        $all = $this->fromPost($post, ImageExtractor::HARD_LIMIT);
        $chosen = array_filter($all, fn (string $url): bool => Thumb::hash($url) === $choice);

        return array_slice(array_values(array_unique([...$chosen, ...$all])), 0, $this->numberSetting('max_images', 5));
    }

    /**
     * @return array<int, string>
     */
    public function fromPost(Post $post, ?int $maxImages = null): array
    {
        if ($post->type !== 'comment') {
            return [];
        }

        $maxImages ??= $this->numberSetting('max_images', 5);

        try {
            $xml = ImageExtractor::withoutHiddenTags((string) $post->getRawOriginal('content'));
            $minSize = $this->numberSetting('min_img_size', 50, true);
            $maxSize = $this->numberSetting('max_img_size', 5000);

            $images = ImageExtractor::extractFromXml($xml, $maxImages, $minSize, $maxSize, $this->sources->allows(...));
            if ($images || $xml === '' || str_starts_with(ltrim($xml), '<t')) {
                return $images;
            }

            $signature = md5($xml.'|'.$minSize.'|'.$maxSize.'|'.$maxImages.'|'.$this->sources->signature());
            $key = 'tryhackx-ts:img:'.$post->id;
            $cached = $this->cache->get($key);
            if (! is_array($cached) || ($cached['signature'] ?? null) !== $signature) {
                $html = $this->formatter->render($xml, $post);
                $cached = ['signature' => $signature, 'images' => ImageExtractor::extract($html, $minSize, $maxSize, $maxImages, $this->sources->allows(...))];
                $this->cache->put($key, $cached, 86400);
            }

            return $cached['images'];
        } catch (\Throwable $e) {
            $this->log->warning('tryhackx-thumb-sliders: no images could be read from a post', ['postId' => $post->id, 'exception' => $e]);

            return [];
        }
    }

    public function enabled(): bool
    {
        return ! in_array($this->settings->get('tryhackx-thumb-sliders.enabled', true), [false, '', '0', 0, 'false'], true);
    }

    /**
     * @return array<int, int>
     */
    public function tagIds(): array
    {
        return $this->extensions->isEnabled('flarum-tags')
            ? array_map('intval', (array) json_decode((string) $this->settings->get('tryhackx-thumb-sliders.tags_enabled'), true))
            : [];
    }

    protected function tagsAllow(Discussion $discussion): bool
    {
        $tags = $this->tagIds();

        return ! $tags || $discussion->tags->pluck('id')->intersect($tags)->isNotEmpty();
    }

    /**
     * @return array<int, string>
     */
    protected function choices(Discussion $discussion): array
    {
        return $discussion->firstPost ? $this->fromPost($discussion->firstPost, ImageExtractor::HARD_LIMIT) : [];
    }

    protected function choice(Discussion $discussion): ?string
    {
        if (! $discussion->thumb_image || $discussion->thumb_image === self::NONE) {
            return $discussion->thumb_image;
        }

        return Arr::first($this->choices($discussion), fn (string $url): bool => Thumb::hash($url) === $discussion->thumb_image);
    }

    protected function choose(Discussion $discussion, ?string $value): void
    {
        if ($value === null || $value === '' || $value === self::NONE) {
            $discussion->thumb_image = $value ?: null;

            return;
        }
        if (! in_array($value, $this->choices($discussion), true)) {
            throw new ValidationException(['thumbChoice' => $this->translator->trans('tryhackx-thumb-sliders.api.not_in_post')]);
        }

        $discussion->thumb_image = Thumb::hash($value);

        if ($this->store->enabled()) {
            $this->store->register([$value], $discussion->first_post_id);
        }
    }

    protected function numberSetting(string $key, int $default, bool $zeroAllowed = false): int
    {
        $raw = $this->settings->get('tryhackx-thumb-sliders.'.$key);
        $value = is_numeric($raw) ? max(0, (int) $raw) : $default;

        return $value === 0 && ! $zeroAllowed ? $default : $value;
    }

    protected function postVisibleTo(Post $post, User $actor): bool
    {
        return Post::query()->whereVisibleTo($actor)->whereKey($post->getKey())->exists();
    }
}
