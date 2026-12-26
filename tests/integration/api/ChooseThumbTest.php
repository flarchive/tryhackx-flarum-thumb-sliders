<?php

namespace TryHackX\ThumbSliders\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class ChooseThumbTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'tryhackx-thumb-sliders');
        $images = implode('', array_map(fn (int $i): string => "<IMG src=\"https://example.com/$i.jpg\"/>", range(1, 8)));

        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1]],
            Tag::class => [['id' => 1, 'name' => 'Films', 'slug' => 'films', 'position' => 0], ['id' => 2, 'name' => 'Help', 'slug' => 'help', 'position' => 1]],
            Discussion::class => [
                ['id' => 1, 'title' => 'A film', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 1, 'created_at' => Carbon::now()],
                ['id' => 2, 'title' => 'A question', 'user_id' => 2, 'first_post_id' => 2, 'comment_count' => 1, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => "<r>$images</r>", 'created_at' => Carbon::now()],
                ['id' => 2, 'discussion_id' => 2, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<r><IMG src="https://example.com/q.jpg"/></r>', 'created_at' => Carbon::now()],
            ],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1], ['discussion_id' => 2, 'tag_id' => 2]],
        ]);
    }

    protected function choose(?string $value, int $actorId = 2): int
    {
        return $this->send($this->request('PATCH', '/api/discussions/1', [
            'authenticatedAs' => $actorId,
            'json' => ['data' => ['type' => 'discussions', 'id' => '1', 'attributes' => ['thumbChoice' => $value]]],
        ]))->getStatusCode();
    }

    /**
     * @return array<int, array<int, string>>
     */
    protected function images(): array
    {
        $rows = json_decode((string) $this->send($this->request('GET', '/api/discussions'))->getBody(), true)['data'];

        return array_map(fn (array $row) => $row['attributes']['thumbImages'], array_column($rows, null, 'id'));
    }

    protected function topic(int $actorId): array
    {
        return json_decode((string) $this->send($this->request('GET', '/api/discussions/1', ['authenticatedAs' => $actorId]))->getBody(), true)['data']['attributes'];
    }

    #[Test]
    public function the_author_puts_any_image_of_the_post_first(): void
    {
        $this->assertSame('https://example.com/1.jpg', $this->images()[1][0]);
        $this->assertCount(8, $this->topic(2)['thumbChoices']);

        $this->assertSame(200, $this->choose('https://example.com/7.jpg'));

        $this->assertSame(['7', '1', '2', '3', '4'], array_map(fn (string $url) => basename($url, '.jpg'), $this->images()[1]));
        $this->assertSame('https://example.com/7.jpg', $this->topic(2)['thumbChoice']);
    }

    #[Test]
    public function a_topic_can_go_without_a_thumbnail_and_back(): void
    {
        $this->assertSame(200, $this->choose('none'));
        $this->assertSame([], $this->images()[1]);

        $this->assertSame(200, $this->choose(null));
        $this->assertCount(5, $this->images()[1]);
    }

    #[Test]
    public function only_images_of_the_post_and_only_by_people_who_may_rename_the_topic(): void
    {
        $this->assertSame(422, $this->choose('https://evil.example/x.jpg'));
        $this->assertSame(403, $this->choose('none', 3));
        $this->assertArrayNotHasKey('thumbChoices', $this->topic(3));
        $this->assertSame(200, $this->choose('none', 1));
    }

    #[Test]
    public function the_choice_ends_when_the_image_leaves_the_post(): void
    {
        $this->app();
        Discussion::query()->whereKey(1)->update(['thumb_image' => sha1('https://example.com/removed.jpg')]);

        $this->assertSame('https://example.com/1.jpg', $this->images()[1][0]);
        $this->assertNull($this->topic(2)['thumbChoice']);
    }

    #[Test]
    public function thumbnails_can_be_limited_to_chosen_tags(): void
    {
        $this->setting('tryhackx-thumb-sliders.tags_enabled', '[1]');

        $this->assertCount(5, $this->images()[1]);
        $this->assertSame([], $this->images()[2]);
    }
}
