<?php

declare(strict_types=1);

/**
 * Reads a view this add-on ships, with line endings normalized.
 *
 * @param  string  $path  Path relative to the package root.
 * @return string The file's contents.
 */
function cardListView(string $path): string
{
    return str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3).'/'.$path));
}

/**
 * The lists that render a site card partial, with the partial and the count of lists each holds.
 *
 * @return array<string, array{0: string, 1: string, 2: int}>
 */
dataset('left aligned card lists', [
    'clinical resources block' => ['resources/views/page_builder/_uamsweb_block_fad_clinical_resources.antlers.html', 'partial:clinical_resources/card fad_facet="true" card_align="left" }}', 2],
    'expertise block' => ['resources/views/page_builder/_uamsweb_block_fad_expertise.antlers.html', 'partial:clinical_expertise/card card_align="left" }}', 2],
    'profile locations' => ['resources/views/people/provider/_profile.antlers.html', 'partial:clinical_locations/card card_align="left" }}', 1],
    'profile resources' => ['resources/views/people/provider/_profile.antlers.html', 'partial:clinical_resources/card card_align="left" }}', 1],
]);

it('passes card_align left to the card partial of each list', function (string $path, string $call, int $lists): void {
    expect(substr_count(cardListView($path), $call))->toBe($lists);
})->with('left aligned card lists');

it('no longer carries the card-list-left class in any view', function (): void {
    $found = [];
    $views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 3).'/resources/views', FilesystemIterator::SKIP_DOTS));

    foreach ($views as $file) {
        if ($file instanceof SplFileInfo && str_contains((string) file_get_contents($file->getPathname()), 'card-list-left')) {
            $found[] = $file->getFilename();
        }
    }

    expect($found)->toBe([]);
});
