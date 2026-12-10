<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Every string shown to buyers and organizers needs a Bangla translation.
 * Filament (platform staff) screens stay in English by design.
 */
class TranslationCoverageTest extends TestCase
{
    /** Staff-only messages raised outside app/Filament. */
    private const STAFF_ONLY = [
        'Admin: everything except staff',
        'Finance: orders, refunds, settlements and payouts',
        'Support: organizers, events, content and logs',
        'Super admin: everything, including staff',
        'You cannot remove your own super admin role.',
        'Enter an amount other than zero.',
        'Only refunds waiting to be sent manually can be marked refunded.',
    ];

    public function test_every_public_string_has_a_bangla_translation(): void
    {
        $bangla = json_decode(File::get(lang_path('bn.json')), true);

        $strings = [
            ...$this->stringsIn(resource_path('js'), '/\bt\(\s*([\'"`])((?:\\\\.|(?!\1).)+)\1/'),
            ...$this->stringsIn(resource_path('views'), '/(?:\b__|@lang)\(\s*([\'"])((?:\\\\.|(?!\1).)+)\1/', exclude: 'filament'),
            ...$this->stringsIn(app_path(), '/\b__\(\s*([\'"])((?:\\\\.|(?!\1).)+)\1/', exclude: 'Filament'),
        ];

        $this->assertGreaterThan(800, count($strings), 'The scan should find the app strings.');

        $missing = collect($strings)
            ->reject(fn (string $file, string $key) => array_key_exists($key, $bangla) || in_array($key, self::STAFF_ONLY, true) || str_contains($key, '${'))
            ->map(fn (string $file, string $key) => "{$key}  ({$file})")
            ->values()
            ->all();

        $this->assertSame([], $missing, 'Add these strings to lang/bn.json.');
    }

    /**
     * @return array<string, string> translation key => first file it appears in
     */
    private function stringsIn(string $directory, string $pattern, ?string $exclude = null): array
    {
        $strings = [];

        /** @var SplFileInfo $file */
        foreach (File::allFiles($directory) as $file) {
            if ($exclude !== null && str_contains($file->getRelativePath(), $exclude)) {
                continue;
            }

            preg_match_all($pattern, $file->getContents(), $matches);

            foreach ($matches[2] as $key) {
                $strings[stripslashes($key)] ??= $file->getRelativePathname();
            }
        }

        return $strings;
    }
}
