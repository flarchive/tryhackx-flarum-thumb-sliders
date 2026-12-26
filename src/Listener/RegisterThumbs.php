<?php

namespace TryHackX\ThumbSliders\Listener;

use Flarum\Discussion\Event\Deleted as DiscussionDeleted;
use Flarum\Post\Event\Deleted;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use TryHackX\ThumbSliders\Api\DiscussionThumbFields;
use TryHackX\ThumbSliders\Thumbs\ThumbStore;

/**
 * Writes down the images of new and edited topics. The scheduled command downloads them later,
 * so nobody waits for a foreign server while posting.
 */
class RegisterThumbs
{
    public function __construct(protected ThumbStore $store, protected DiscussionThumbFields $fields, protected LoggerInterface $log)
    {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen([Posted::class, Revised::class], $this->saved(...));
        $events->listen(Deleted::class, fn (Deleted $event) => $this->quietly(fn () => $this->store->doubt($event->post->id)));
        $events->listen(DiscussionDeleted::class, fn (DiscussionDeleted $event) => $this->quietly(
            fn () => $this->store->doubt((int) $event->discussion->first_post_id)
        ));
    }

    public function saved(Posted|Revised $event): void
    {
        if ((int) $event->post->number !== 1) {
            return;
        }

        $this->quietly(function () use ($event): void {
            $images = $this->fields->fromPost($event->post);

            $this->store->register($images, $event->post->id);
            $this->store->doubt($event->post->id, $images);
        });
    }

    protected function quietly(callable $work): void
    {
        if (!$this->store->enabled()) {
            return;
        }

        try {
            $work();
        } catch (\Throwable $e) {
            $this->log->warning('tryhackx-thumb-sliders: the images of a topic were not written down', ['exception' => $e]);
        }
    }
}
