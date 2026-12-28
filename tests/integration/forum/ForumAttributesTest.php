<?php

namespace TryHackX\ThumbSliders\Tests\integration\forum;

use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ForumAttributesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('tryhackx-thumb-sliders');
    }

    protected function forum(): array
    {
        return json_decode((string) $this->send($this->request('GET', '/api'))->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function defaults_keep_the_new_things_off(): void
    {
        $forum = array_filter($this->forum(), fn (string $key): bool => str_starts_with($key, 'thumbSliders') || str_starts_with($key, 'tryhackxAvatar'), ARRAY_FILTER_USE_KEY);

        $this->assertEquals([
            'thumbSlidersEnabled' => true,
            'thumbSlidersSliderWidth' => 150,
            'thumbSlidersPhoneWidth' => 56,
            'thumbSlidersRatio' => '2:3',
            'thumbSlidersAutoplaySpeed' => 1200,
            'thumbSlidersMotionDesktop' => 'pause',
            'thumbSlidersMotionMobile' => 'always',
            'thumbSlidersMinImageSize' => 50,
            'thumbSlidersTags' => [],
            'thumbSlidersBlurredTags' => [],
            'thumbSlidersPosterView' => 'off',
            'thumbSlidersPosterTags' => [],
            'thumbSlidersSearch' => false,
            'thumbSlidersFallbackMode' => 'none',
            'thumbSlidersFallbackImageUrl' => '',
            'thumbSlidersTagImages' => [],
            'tryhackxAvatarModeDesktop' => 'show',
            'tryhackxAvatarModeMobile' => 'show',
        ], $forum);
    }

    public static function values(): array
    {
        return [
            'width too small' => ['slider_width', '10', 'SliderWidth', 50],
            'width too large' => ['slider_width', '9999', 'SliderWidth', 400],
            'width emptied' => ['slider_width', '', 'SliderWidth', 150],
            'phone too large' => ['phone_width', '500', 'PhoneWidth', 120],
            'too fast' => ['autoplay_speed', '50', 'AutoplaySpeed', 1000],
            'too slow' => ['autoplay_speed', '99999', 'AutoplaySpeed', 10000],
            'negative size' => ['min_img_size', '-5', 'MinImageSize', 0],
            'unknown shape' => ['ratio', '9:9', 'Ratio', '2:3'],
            'unknown motion' => ['motion_desktop', 'fast', 'MotionDesktop', 'pause'],
            'phones have no mouse' => ['motion_mobile', 'hover', 'MotionMobile', 'always'],
            'unknown fallback' => ['fallback_mode', 'x', 'FallbackMode', 'none'],
            'tags' => ['tags_blurred', '["3",4,"x",4]', 'BlurredTags', [3, 4]],
            'broken tags' => ['tags_enabled', 'not json', 'Tags', []],
            'switched off' => ['enabled', '', 'Enabled', false],
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function odd_values_are_put_right(string $setting, string $value, string $attribute, mixed $expected): void
    {
        $this->setting("tryhackx-thumb-sliders.$setting", $value);

        $this->assertSame($expected, $this->forum()["thumbSliders$attribute"]);
    }

    #[Test]
    public function an_unknown_avatar_mode_shows_the_avatar(): void
    {
        $this->setting('tryhackx-avatars.mode_mobile', 'sideways');
        $this->setting('tryhackx-avatars.mode_desktop', 'hide');

        $this->assertSame(['hide', 'show'], [$this->forum()['tryhackxAvatarModeDesktop'], $this->forum()['tryhackxAvatarModeMobile']]);
    }
}
