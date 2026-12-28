<?php

namespace TryHackX\ThumbSliders\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\ConsoleTestCase;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\User\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\ThumbSliders\Thumbs\ImageFetcher;
use TryHackX\ThumbSliders\Thumbs\Thumb;
use TryHackX\ThumbSliders\Thumbs\ThumbStore;

class OwnThumbsTest extends ConsoleTestCase
{
    use RetrievesAuthorizedUsers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-bbcode', 'tryhackx-thumb-sliders');
        $this->setting('tryhackx-thumb-sliders.own_thumbs', '1');
        $this->setting('tryhackx-thumb-sliders.image_sources', 'local');
        $this->prepareDatabase([User::class => [$this->normalUser()]]);
        $this->clean();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $this->clean();

        parent::tearDown();
    }

    protected function clean(): void
    {
        foreach ([...glob($this->assets('files/*')) ?: [], ...glob($this->assets(ThumbStore::DIR.'/*/*')) ?: []] as $file) {
            unlink($file);
        }
    }

    protected function assets(string $path): string
    {
        return $this->tmpDir()."/public/assets/$path";
    }

    protected function picture(string $name, int $width = 1200, int $height = 1800): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 200, 60, 60));
        @mkdir($this->assets('files'), 0777, true);
        imagejpeg($image, $this->assets("files/$name"));

        return "http://localhost/assets/files/$name";
    }

    protected function topic(string ...$images): Discussion
    {
        $response = $this->send($this->request('POST', '/api/discussions', [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'discussions', 'attributes' => [
                'title' => 'A topic with images',
                'content' => 'Text '.implode(' ', array_map(fn (string $url): string => "[img]{$url}[/img]", $images)),
            ]]],
        ]));

        $this->assertEquals(201, $response->getStatusCode(), (string) $response->getBody());

        return Discussion::query()->findOrFail(json_decode((string) $response->getBody(), true)['data']['id']);
    }

    protected function edit(Discussion $topic, string $content): void
    {
        $response = $this->send($this->request('PATCH', "/api/posts/$topic->first_post_id", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'posts', 'id' => (string) $topic->first_post_id, 'attributes' => ['content' => $content]]],
        ]));

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
    }

    protected function attributes(Discussion $topic): array
    {
        $rows = json_decode((string) $this->send($this->request('GET', '/api/discussions'))->getBody(), true)['data'];

        return array_column(array_column($rows, 'attributes', 'id'), null)[array_search((string) $topic->id, array_column($rows, 'id'), true)];
    }

    protected function make(string ...$options): string
    {
        return $this->runCommand(['command' => 'thumb-sliders:make', ...array_fill_keys($options, true)]);
    }

    #[Test]
    public function a_new_topic_gets_small_copies(): void
    {
        $topic = $this->topic($this->picture('a.jpg'), $this->picture('wide.jpg', 1600, 800));

        $this->assertSame([Thumb::WAITING, Thumb::WAITING], Thumb::query()->pluck('state')->all());
        $this->assertFalse($this->attributes($topic)['thumbsChecked']);

        $this->make();

        $attributes = $this->attributes($topic);
        $this->assertTrue($attributes['thumbsChecked']);
        $this->assertCount(2, $attributes['thumbImages']);

        foreach ($attributes['thumbImages'] as $url) {
            $this->assertStringStartsWith('http://localhost/assets/'.ThumbStore::DIR.'/', $url);
        }

        $this->assertSame([[300, 450], [900, 450]], Thumb::query()->orderBy('id')->get()->map(fn (Thumb $thumb) => [$thumb->width, $thumb->height])->all());
        $this->assertSame([300, 450], array_slice(getimagesize($this->assets(Thumb::query()->first()->path)), 0, 2));
    }

    #[Test]
    public function older_topics_are_done_step_by_step(): void
    {
        $url = $this->picture('old.jpg');
        $this->prepareDatabase([
            Discussion::class => array_map(fn (int $id) => ['id' => $id, 'title' => "Old $id", 'user_id' => 2, 'first_post_id' => $id, 'comment_count' => 1, 'created_at' => Carbon::now()], range(1, 60)),
            Post::class => array_map(fn (int $id) => ['id' => $id, 'discussion_id' => $id, 'number' => 1, 'user_id' => 2, 'type' => 'comment', 'content' => "<r><IMG src=\"$url\"/></r>", 'created_at' => Carbon::now()], range(1, 60)),
        ]);
        $this->app();

        $this->assertStringContainsString('Made: 1', $this->make());
        $this->assertSame(1, Thumb::query()->count());
        $this->assertStringContainsString('Made: 0', $this->make());
    }

    #[Test]
    public function a_copy_goes_away_with_the_last_topic_that_shows_the_image(): void
    {
        $shared = $this->picture('shared.jpg');
        $only = $this->picture('only.jpg');
        $topic = $this->topic($shared, $only);
        $this->topic($shared);
        $this->make();
        $path = Thumb::query()->firstWhere('url', $only)->path;
        $this->assertFileExists($this->assets($path));

        $this->edit($topic, 'No images any more');
        $this->make();

        $this->assertSame([$shared], Thumb::query()->pluck('url')->all());
        $this->assertFileDoesNotExist($this->assets($path));
    }

    #[Test]
    public function an_image_is_dead_after_three_failures_on_different_days(): void
    {
        $topic = $this->topic($alive = $this->picture('alive.jpg'), 'http://localhost/assets/files/gone.jpg');
        $state = fn (): int => Thumb::query()->where('url', 'like', '%gone.jpg')->value('state');
        $start = Carbon::now();

        foreach ([0, 13, 26] as $hours) {
            Carbon::setTestNow($start->copy()->addHours($hours));
            $this->make();
            $this->assertSame(Thumb::WAITING, $state());
        }

        $this->assertCount(2, $this->attributes($topic)['thumbImages']);

        Carbon::setTestNow($start->copy()->addHours(50));
        $this->make();

        $this->assertSame(Thumb::DEAD, $state());
        $this->assertCount(1, $this->attributes($topic)['thumbImages']);
        $this->assertTrue($this->attributes($topic)['thumbsChecked']);

        $list = $this->send($this->request('GET', '/api/thumb-sliders/dead', ['authenticatedAs' => 1]));
        $rows = json_decode((string) $list->getBody(), true)['data'];
        $this->assertSame(['A topic with images', 1], [$rows[0]['title'], $rows[0]['dead']]);
        $this->assertEquals(403, $this->send($this->request('GET', '/api/thumb-sliders/dead', ['authenticatedAs' => 2]))->getStatusCode());
        $this->assertEquals(403, $this->send($this->request('POST', "/api/thumb-sliders/dead/$topic->first_post_id", ['authenticatedAs' => 2]))->getStatusCode());

        $this->picture('gone.jpg');
        $check = $this->send($this->request('POST', "/api/thumb-sliders/dead/$topic->first_post_id", ['authenticatedAs' => 1]));
        $this->assertSame(['dead' => 0], json_decode((string) $check->getBody(), true));
        $this->assertCount(2, $this->attributes($topic)['thumbImages']);
    }

    #[Test]
    public function a_lost_file_is_made_again_and_clear_deletes_everything(): void
    {
        $this->topic($this->picture('a.jpg'));
        $this->make();
        $path = $this->assets(Thumb::query()->first()->path);
        unlink($path);

        Thumb::query()->update(['checked_at' => Carbon::now()->subDays(31)]);
        $this->make();
        $this->assertFileExists($path);

        $this->make('--clear');
        $this->assertFileDoesNotExist($path);
        $this->assertSame(0, Thumb::query()->count());
    }

    #[Test]
    public function nothing_happens_while_it_is_off(): void
    {
        $this->setting('tryhackx-thumb-sliders.own_thumbs', '0');
        $url = $this->picture('a.jpg');
        $topic = $this->topic($url);
        $this->make();

        $this->assertSame(0, Thumb::query()->count());
        $this->assertSame([$url], $this->attributes($topic)['thumbImages']);
        $this->assertFalse($this->attributes($topic)['thumbsChecked']);
    }

    #[Test]
    public function the_server_never_asks_its_own_network(): void
    {
        $this->setting('tryhackx-thumb-sliders.image_sources', 'all');
        $answers = new MockHandler([
            new Response(302, ['Location' => 'http://169.254.169.254/latest/meta-data']),
            new Response(302, ['Location' => 'http://[::1]/x.png']),
            new Response(200, [], 'image'),
        ]);
        $container = $this->app()->getContainer();
        $container->when(ImageFetcher::class)->needs(Client::class)->give(fn () => new Client(['handler' => HandlerStack::create($answers)]));
        $fetcher = $container->make(ImageFetcher::class);

        foreach (['http://127.0.0.1/a.png', 'http://10.0.0.5/a.png', 'http://192.168.1.1/a.png', 'http://[::1]/a.png', 'http://93.184.215.14:3306/a.png', 'file:///etc/passwd', 'ftp://93.184.215.14/a.png'] as $url) {
            $this->assertNull($fetcher->read($url), $url);
        }

        $this->assertCount(3, $answers);
        $this->assertNull($fetcher->read('http://93.184.215.14/redirect-to-metadata.png'));
        $this->assertNull($fetcher->read('http://93.184.215.14/redirect-to-itself.png'));
        $this->assertSame('image', $fetcher->read('http://93.184.215.14/a.png'));
    }
}
