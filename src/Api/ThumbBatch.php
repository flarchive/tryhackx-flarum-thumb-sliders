<?php

namespace TryHackX\ThumbSliders\Api;

use Flarum\Api\Context;
use Illuminate\Database\Eloquent\Collection;

class ThumbBatch
{
    public const RELATION = 'tryhackxThumbs';

    public function __construct(protected DiscussionThumbFields $fields, protected Addresses $addresses)
    {
    }

    public function __invoke(Context $context, mixed $discussions): mixed
    {
        if (! $discussions instanceof Collection || ! $this->fields->enabled()) {
            return $discussions;
        }

        $actor = $context->getActor();
        $discussions->loadMissing(['firstPost' => fn ($query) => $query->whereVisibleTo($actor)]);

        if ($this->fields->tagIds()) {
            $discussions->loadMissing('tags');
        }

        $found = $this->addresses->of($discussions->mapWithKeys(fn ($discussion) => [$discussion->id => $this->fields->extract($discussion)])->all());

        foreach ($discussions as $discussion) {
            $discussion->setRelation(self::RELATION, $found[$discussion->id]);
        }

        return $discussions;
    }
}
