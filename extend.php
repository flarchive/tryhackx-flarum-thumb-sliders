<?php

namespace TryHackX\ThumbSliders;

use Flarum\Api\Endpoint;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Extend;
use Illuminate\Console\Scheduling\Event;
use TryHackX\ThumbSliders\Api\Controller\CheckDeadImagesController;
use TryHackX\ThumbSliders\Api\Controller\DeleteFallbackImageController;
use TryHackX\ThumbSliders\Api\Controller\ListDeadImagesController;
use TryHackX\ThumbSliders\Api\Controller\ListFallbackImagesController;
use TryHackX\ThumbSliders\Api\Controller\UploadFallbackImageController;
use TryHackX\ThumbSliders\Api\DiscussionThumbFields;
use TryHackX\ThumbSliders\Api\ThumbBatch;
use TryHackX\ThumbSliders\Console\MakeThumbsCommand;
use TryHackX\ThumbSliders\Listener\RegisterThumbs;

$oneOf = fn (array $values, string $default) => fn ($value): string => in_array($value, $values, true) ? $value : $default;

$between = fn (int $min, int $max, int $default) => fn ($value): int => (int) $value > 0 ? max($min, min($max, (int) $value)) : $default;

$tags = fn ($value): array => array_values(array_unique(array_filter(array_map('intval', (array) json_decode((string) $value, true)))));

$avatars = $oneOf(['show', 'with_image', 'always', 'hide'], 'show');

$motion = $oneOf(['always', 'pause', 'hover', 'never'], 'pause');

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less')
        ->content(SocialPreview::class, -100),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),
    new Extend\Locales(__DIR__.'/locale/shared'),

    (new Extend\ApiResource(DiscussionResource::class))
        ->fields(DiscussionThumbFields::class)
        ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint) => $endpoint->after(ThumbBatch::class)),

    (new Extend\Event())
        ->subscribe(RegisterThumbs::class),

    (new Extend\Settings())
        ->default('tryhackx-thumb-sliders.enabled', true)
        ->default('tryhackx-thumb-sliders.slider_width', 150)
        ->default('tryhackx-thumb-sliders.phone_width', 56)
        ->default('tryhackx-thumb-sliders.ratio', '2:3')
        ->default('tryhackx-thumb-sliders.max_images', 5)
        ->default('tryhackx-thumb-sliders.autoplay_speed', 1200)
        ->default('tryhackx-thumb-sliders.motion_desktop', 'pause')
        ->default('tryhackx-thumb-sliders.motion_mobile', 'always')
        ->default('tryhackx-thumb-sliders.min_img_size', 50)
        ->default('tryhackx-thumb-sliders.max_img_size', 5000)
        ->default('tryhackx-thumb-sliders.image_sources', 'all')
        ->default('tryhackx-thumb-sliders.image_domains', '')
        ->default('tryhackx-thumb-sliders.own_thumbs', false)
        ->default('tryhackx-thumb-sliders.tags_enabled', '[]')
        ->default('tryhackx-thumb-sliders.tags_blurred', '[]')
        ->default('tryhackx-thumb-sliders.poster_view', 'off')
        ->default('tryhackx-thumb-sliders.poster_tags', '[]')
        ->default('tryhackx-thumb-sliders.search_thumb', false)
        ->default('tryhackx-thumb-sliders.social_preview', false)
        ->default('tryhackx-thumb-sliders.fallback_mode', 'none')
        ->default('tryhackx-thumb-sliders.fallback_image', '')
        ->default('tryhackx-thumb-sliders.fallback_tags', '{}')
        ->serializeToForum('thumbSlidersEnabled', 'tryhackx-thumb-sliders.enabled', 'boolval')
        ->serializeToForum('thumbSlidersSliderWidth', 'tryhackx-thumb-sliders.slider_width', $between(50, 400, 150))
        ->serializeToForum('thumbSlidersPhoneWidth', 'tryhackx-thumb-sliders.phone_width', $between(40, 120, 56))
        ->serializeToForum('thumbSlidersRatio', 'tryhackx-thumb-sliders.ratio', $oneOf(['2:3', '1:1', '16:9'], '2:3'))
        ->serializeToForum('thumbSlidersAutoplaySpeed', 'tryhackx-thumb-sliders.autoplay_speed', $between(1000, 10000, 1200))
        ->serializeToForum('thumbSlidersMotionDesktop', 'tryhackx-thumb-sliders.motion_desktop', $motion)
        ->serializeToForum('thumbSlidersMotionMobile', 'tryhackx-thumb-sliders.motion_mobile', $oneOf(['always', 'never'], 'always'))
        ->serializeToForum('thumbSlidersMinImageSize', 'tryhackx-thumb-sliders.min_img_size', fn ($value) => is_numeric($value) ? max(0, (int) $value) : 50)
        ->serializeToForum('thumbSlidersTags', 'tryhackx-thumb-sliders.tags_enabled', $tags)
        ->serializeToForum('thumbSlidersBlurredTags', 'tryhackx-thumb-sliders.tags_blurred', $tags)
        ->serializeToForum('thumbSlidersPosterView', 'tryhackx-thumb-sliders.poster_view', $oneOf(['off', 'choice', 'default'], 'off'))
        ->serializeToForum('thumbSlidersPosterTags', 'tryhackx-thumb-sliders.poster_tags', $tags)
        ->serializeToForum('thumbSlidersSearch', 'tryhackx-thumb-sliders.search_thumb', 'boolval')
        ->serializeToForum('thumbSlidersFallbackMode', 'tryhackx-thumb-sliders.fallback_mode', $oneOf(['none', 'default', 'custom', 'tag'], 'none'))
        ->serializeToForum('thumbSlidersFallbackImageUrl', 'tryhackx-thumb-sliders.fallback_image', fn () => resolve(FallbackStorage::class)->activeUrl())
        ->serializeToForum('thumbSlidersTagImages', 'tryhackx-thumb-sliders.fallback_tags', fn () => (object) resolve(FallbackStorage::class)->tagUrls())
        ->serializeToForum('tryhackxAvatarModeDesktop', 'tryhackx-avatars.mode_desktop', $avatars)
        ->serializeToForum('tryhackxAvatarModeMobile', 'tryhackx-avatars.mode_mobile', $avatars),

    (new Extend\Console())
        ->command(MakeThumbsCommand::class)
        ->schedule(MakeThumbsCommand::class, fn (Event $event) => $event->everyMinute()->withoutOverlapping(10)),

    (new Extend\Routes('api'))
        ->post('/thumb-sliders/uploads', 'thumb-sliders.upload', UploadFallbackImageController::class)
        ->get('/thumb-sliders/uploads', 'thumb-sliders.list', ListFallbackImagesController::class)
        ->delete('/thumb-sliders/uploads/{filename}', 'thumb-sliders.delete', DeleteFallbackImageController::class)
        ->get('/thumb-sliders/dead', 'thumb-sliders.dead', ListDeadImagesController::class)
        ->post('/thumb-sliders/dead/{post:[0-9]+}', 'thumb-sliders.check', CheckDeadImagesController::class),
];
