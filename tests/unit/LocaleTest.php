<?php

namespace TryHackX\ThumbSliders\Tests\unit;

use Flarum\Testing\unit\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;

class LocaleTest extends TestCase
{
    protected static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @return array<string, string>
     */
    protected static function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];

        foreach ($tree as $key => $value) {
            $flat += is_array($value) ? self::flatten($value, "$prefix$key.") : ["$prefix$key" => (string) $value];
        }

        return $flat;
    }

    /**
     * @return array<string, string>
     */
    protected static function locale(string $code): array
    {
        return self::flatten(Yaml::parseFile(self::root()."/locale/$code.yml")) + self::flatten(Yaml::parseFile(self::root()."/locale/shared/$code.yml"));
    }

    public static function languages(): array
    {
        $codes = array_map(fn (string $path): string => basename($path, '.yml'), glob(self::root().'/locale/*.yml'));

        return array_combine($codes, array_map(fn (string $code): array => [$code], $codes));
    }

    #[Test]
    #[DataProvider('languages')]
    public function every_language_has_the_same_keys_and_variables(string $code): void
    {
        $en = self::locale('en');
        $other = self::locale($code);
        $variables = function (string $text): array {
            preg_match_all('/\{(\w+)/', $text, $found);
            $names = array_diff(array_unique($found[1]), ['one', 'few', 'many', 'other']);
            sort($names);

            return $names;
        };

        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($other))), "Missing in $code.yml");
        $this->assertSame([], array_values(array_diff(array_keys($other), array_keys($en))), "Unknown in $code.yml");

        foreach ($en as $key => $text) {
            $this->assertNotSame('', trim($other[$key]), $key);
            $this->assertSame($variables($text), $variables($other[$key]), $key);
        }
    }

    #[Test]
    public function every_key_used_in_the_code_exists(): void
    {
        $used = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root().'/js/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            $code = file_get_contents($file->getPathname());
            preg_match_all("/translator\\.trans\\(\\s*'([\\w.-]+[^.'])'\\s*[,)]/", $code, $found);
            array_push($used, ...$found[1]);

            if (preg_match("/translator\\.trans\\('([\\w.-]+)\\.' \\+ key/", $code, $prefix)) {
                preg_match_all("/\\bt\\('([\\w.]+)'(?!\\s*\\+)/", $code, $found);
                array_push($used, ...array_map(fn (string $key): string => "$prefix[1].$key", $found[1]));
            }
        }

        $panel = file_get_contents(self::root().'/js/src/admin/extend.js');
        preg_match_all("/setting\\('(\\w+)', '\\w+'/", $panel, $settings);
        preg_match_all("/select\\('(\\w+)', \\[([^\\]]+)\\]/", $panel, $selects, PREG_SET_ORDER);
        preg_match_all("/\\.(tab|section)\\(\\1\\('(\\w+)'/", $panel, $places, PREG_SET_ORDER);

        foreach (array_diff($settings[1], ['fallback_image']) as $name) {
            array_push($used, "tryhackx-thumb-sliders.admin.settings.{$name}_label", "tryhackx-thumb-sliders.admin.settings.{$name}_help");
        }
        foreach ($selects as [, $name, $values]) {
            foreach (preg_split('/[^\\w:]+/', $values, -1, PREG_SPLIT_NO_EMPTY) as $value) {
                $used[] = "tryhackx-thumb-sliders.admin.settings.{$name}_".str_replace(':', 'x', $value);
            }
        }
        foreach ($places as [, $kind, $id]) {
            $used[] = "tryhackx-thumb-sliders.admin.{$kind}s.$id";
        }
        foreach (['mode_show', 'mode_with_image', 'mode_always', 'mode_hide', 'device_desktop', 'device_mobile', 'help_desktop', 'help_mobile'] as $key) {
            $used[] = "tryhackx-avatars.admin.$key";
        }
        foreach (glob(self::root().'/src/{,*/,*/*/}*.php', GLOB_BRACE) as $path) {
            preg_match_all("/->error\\('(\\w+)'|'tryhackx-thumb-sliders\\.api\\.(\\w+)'/", file_get_contents($path), $found);
            array_push($used, ...array_map(fn (string $key): string => "tryhackx-thumb-sliders.api.$key", array_filter([...$found[1], ...$found[2]])));
        }

        $this->assertGreaterThan(100, count(array_unique($used)));
        $this->assertSame([], array_values(array_diff(array_unique($used), array_keys(self::locale('en')))), 'Used in the code, missing in en.yml');
    }
}
