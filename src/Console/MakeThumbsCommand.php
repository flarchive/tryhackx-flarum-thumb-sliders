<?php

namespace TryHackX\ThumbSliders\Console;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use TryHackX\ThumbSliders\Api\DiscussionThumbFields;
use TryHackX\ThumbSliders\ImageExtractor;
use TryHackX\ThumbSliders\Thumbs\Thumb;
use TryHackX\ThumbSliders\Thumbs\ThumbMaker;
use TryHackX\ThumbSliders\Thumbs\ThumbStore;

class MakeThumbsCommand extends Command
{
    private const BACKFILL = 'tryhackx-thumb-sliders.thumbs_backfill';
    private const DONE = '0';
    private const PAGE = 50;
    private const RETRY_HOURS = 12;
    private const DEAD_DAYS = 7;
    private const USED_DAYS = 30;
    private const SEARCHES = 5;

    protected $signature = 'thumb-sliders:make
        {--seconds=40 : Do not start another image after this time}
        {--all : Look at every topic again and try the dead images once more}
        {--clear : Delete every thumbnail made so far}';

    protected $description = 'Make small thumbnails of the images shown in the topic list';

    private float $end = 0;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected DiscussionThumbFields $fields,
        protected ThumbStore $store,
        protected ThumbMaker $maker
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if ($this->option('clear')) {
            Thumb::query()->eachById($this->store->forget(...));
            $this->settings->delete(self::BACKFILL);
            $this->info('Every thumbnail is deleted.');

            return self::SUCCESS;
        }

        if (!$this->store->enabled() || !$this->fields->enabled()) {
            $this->line('Own thumbnails are turned off.');

            return self::SUCCESS;
        }

        $this->end = microtime(true) + max(1, (int) $this->option('seconds'));

        if ($this->option('all')) {
            $this->settings->delete(self::BACKFILL);
            Thumb::query()->where('state', Thumb::DEAD)->update(['checked_at' => null]);
        }

        $gone = $this->forgetUnused();
        $made = $this->makeWaiting();

        while ($this->hasTime() && $this->registerOlder()) {
            $made += $this->makeWaiting();
        }

        $this->info("Made: $made, deleted: $gone, waiting: ".Thumb::query()->where('state', Thumb::WAITING)->count().'.');

        return self::SUCCESS;
    }

    private function hasTime(): bool
    {
        return microtime(true) < $this->end;
    }

    private function registerOlder(): bool
    {
        $before = $this->settings->get(self::BACKFILL);

        if ($before === self::DONE) {
            return false;
        }

        $page = Discussion::query()
            ->when($before, fn (Builder $query) => $query->where('id', '<', $before))
            ->with('firstPost')
            ->orderByDesc('id')
            ->limit(self::PAGE)
            ->get();

        foreach ($page as $discussion) {
            if ($discussion->first_post_id) {
                $this->store->register($this->fields->extract($discussion), $discussion->first_post_id);
            }
        }

        $this->settings->set(self::BACKFILL, $page->count() === self::PAGE ? (string) $page->last()->id : self::DONE);

        return true;
    }

    private function makeWaiting(): int
    {
        $made = 0;

        while ($this->hasTime()) {
            $thumbs = Thumb::query()
                ->where(fn (Builder $query) => $query
                    ->where('state', Thumb::WAITING)
                    ->where(fn (Builder $time) => $time->whereNull('checked_at')->orWhere('checked_at', '<', Carbon::now()->subHours(self::RETRY_HOURS))))
                ->orWhere(fn (Builder $query) => $query
                    ->where('state', Thumb::DEAD)
                    ->where(fn (Builder $time) => $time->whereNull('checked_at')->orWhere('checked_at', '<', Carbon::now()->subDays(self::DEAD_DAYS))))
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            if ($thumbs->isEmpty()) {
                break;
            }

            foreach ($thumbs as $thumb) {
                if ($this->hasTime()) {
                    $made += (int) $this->maker->make($thumb);
                }
            }
        }

        return $made;
    }

    private function forgetUnused(): int
    {
        $gone = 0;
        $searches = 0;

        $thumbs = Thumb::query()
            ->where('checked_at', '<', Carbon::now()->subDays(self::USED_DAYS))
            ->orderBy('checked_at')
            ->limit(self::PAGE)
            ->get();

        foreach ($thumbs as $thumb) {
            $post = $thumb->post_id ? Post::query()->find($thumb->post_id) : null;

            if ($post && $this->shows($post, $thumb)) {
                $this->store->used($thumb);
            } elseif ($searches++ < self::SEARCHES) {
                $post = $this->otherPost($thumb);

                if ($post) {
                    $thumb->post_id = $post->id;
                    $this->store->used($thumb);
                } else {
                    $this->store->forget($thumb);
                    $gone++;
                }
            }
        }

        return $gone;
    }

    private function shows(Post $post, Thumb $thumb): bool
    {
        return in_array($thumb->url, $this->fields->fromPost($post, ImageExtractor::HARD_LIMIT), true);
    }

    private function otherPost(Thumb $thumb): ?Post
    {
        $escape = fn (string $text): string => '%'.addcslashes($text, '%_\\').'%';

        return Post::query()
            ->where('number', 1)
            ->where(fn (Builder $query) => $query
                ->where('content', 'like', $escape($thumb->url))
                ->orWhere('content', 'like', $escape(htmlspecialchars($thumb->url, ENT_COMPAT))))
            ->limit(5)
            ->get()
            ->first(fn (Post $post): bool => $this->shows($post, $thumb));
    }
}
