<?php

namespace TryHackX\ThumbSliders\Tests\integration\forum;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

class SocialPreviewTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('tryhackx-thumb-sliders');
        $this->prepareDatabase([
            User::class => [$this->normalUser()],
            Discussion::class => [
                ['id' => 1, 'title' => 'A "quoted" <title>', 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 1, 'created_at' => Carbon::now()],
                ['id' => 2, 'title' => 'Words only', 'user_id' => 2, 'first_post_id' => 2, 'comment_count' => 1, 'created_at' => Carbon::now()],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<r><SPOILER><IMG src="https://example.com/secret.jpg"/></SPOILER><IMG src="/assets/files/poster.jpg"/></r>', 'created_at' => Carbon::now()],
                ['id' => 2, 'discussion_id' => 2, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => '<t>Words</t>', 'created_at' => Carbon::now()],
            ],
        ]);
    }

    protected function head(string $path): string
    {
        $html = (string) $this->send($this->request('GET', $path))->getBody();

        return substr($html, 0, (int) strpos($html, '</head>'));
    }

    #[Test]
    public function a_topic_carries_its_title_and_thumbnail(): void
    {
        $this->setting('tryhackx-thumb-sliders.social_preview', '1');
        $head = $this->head('/d/1');

        $this->assertStringContainsString('<meta property="og:image" content="http://localhost/assets/files/poster.jpg">', $head);
        $this->assertStringContainsString('<meta property="og:title" content="A &quot;quoted&quot; &lt;title&gt;">', $head);
        $this->assertStringContainsString('content="summary_large_image"', $head);
        $this->assertStringNotContainsString('secret.jpg', $head);

        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $this->head('/d/2'));
        $this->assertStringNotContainsString('og:title', $this->head('/'));
    }

    #[Test]
    public function it_is_off_until_turned_on(): void
    {
        $this->assertStringNotContainsString('og:image', $this->head('/d/1'));
    }
}
