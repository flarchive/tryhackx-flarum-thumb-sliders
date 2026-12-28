<?php

namespace TryHackX\ThumbSliders\Tests\unit;

use Flarum\Testing\unit\TestCase;
use PHPUnit\Framework\Attributes\Test;

class SharedFilesTest extends TestCase
{
    #[Test]
    public function files_shared_with_topic_rating_are_not_edited_here(): void
    {
        $root = dirname(__DIR__, 2);
        $lines = file("$root/shared.lock", FILE_IGNORE_NEW_LINES);

        $this->assertNotEmpty($lines);

        foreach ($lines as $line) {
            [$sum, $path] = explode('  ', $line);
            $this->assertSame($sum, hash('sha256', str_replace("\r\n", "\n", file_get_contents("$root/$path"))), "$path differs from the shared copy");
        }
    }
}
