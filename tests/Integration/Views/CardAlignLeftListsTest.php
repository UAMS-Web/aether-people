<?php

declare(strict_types=1);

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
