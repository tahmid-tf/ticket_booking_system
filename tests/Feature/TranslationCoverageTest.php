<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Every string shown to buyers, organizers and platform staff needs a Bangla
 * translation. The admin panel's labels that Filament builds by itself are
 * covered in Admin\AdminTranslationTest.
 */
class TranslationCoverageTest extends TestCase
{
    public function test_every_public_string_has_a_bangla_translation(): void
    {
        $bangla = json_decode(File::get(lang_path('bn.json')), true);

        $strings = [
            ...$this->stringsIn(resource_path('js'), '/\bt\(\s*([\'"`])((?:\\\\.|(?!\1).)+)\1/'),
            ...$this->stringsIn(resource_path('views'), '/(?:\b__|@lang)\(\s*([\'"])((?:\\\\.|(?!\1).)+)\1/'),
            ...$this->stringsIn(app_path(), '/\b__\(\s*([\'"])((?:\\\\.|(?!\1).)+)\1/'),
        ];

        $this->assertGreaterThan(800, count($strings), 'The scan should find the app strings.');

        $missing = collect($strings)
            ->reject(fn (string $file, string $key) => array_key_exists($key, $bangla) || str_contains($key, '${'))
            ->map(fn (string $file, string $key) => "{$key}  ({$file})")
            ->values()
            ->all();

        $this->assertSame([], $missing, 'Add these strings to lang/bn.json.');
    }

    /**
     * @return array<string, string> translation key => first file it appears in
     */
    private function stringsIn(string $directory, string $pattern): array
    {
        $strings = [];

        /** @var SplFileInfo $file */
        foreach (File::allFiles($directory) as $file) {
            preg_match_all($pattern, $file->getContents(), $matches);

            foreach ($matches[2] as $key) {
                $strings[stripslashes($key)] ??= $file->getRelativePathname();
            }
        }

        return $strings;
    }
}
