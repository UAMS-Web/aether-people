<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Facades\Collection;

/**
 * The department that the lens header and the general profile print beside a job title: the name of the organization's Schema Object
 * when it has one, else the organization's own name (UAMS-Web/aether-people#504).
 *
 * @command vendor/bin/pest tests/Integration/Views/IdentityHeaderDepartmentTest.php
 */
beforeEach(function (): void {
    // Serve the host's partials, with layout stand-ins that print the profile they wrap
    app('view')->addLocation(dirname(__DIR__, 2).'/Fixtures/HostPartials');
    app('view')->prependLocation(dirname(__DIR__, 2).'/Fixtures/HostPartialsRendering');

    // Make the collection the general profile reads
    Collection::make('people')->save();
});

it('prints the name of the Schema Object, else of the organization', function (string $template, array $department, string $expected): void {
    $html = View::file(dirname(__DIR__, 3)."/resources/views/people/{$template}.antlers.html", [
        'title' => 'Leonard McCoy',
        'lens' => 'academic',
        'job_title' => [['title' => 'Chair', 'department' => $department]],
    ])->render();

    // The last two words are joined with a non-breaking space
    $text = str_replace(["\u{00A0}", '&nbsp;'], ' ', $html);

    expect($text)->toContain('Chair')
        ->and($text)->toMatch('/<span class="department-name[^>]*>'.preg_quote($expected, '/').'<\/span>/');
})->with([
    'lens header' => ['components/_identity_header'],
    'general profile' => ['show'],
])->with([
    'a Schema Object' => [['name' => null, 'schema_object' => ['name' => 'Starfleet Medical']], 'Starfleet Medical'],
    'a name of its own' => [['name' => 'Department of Surgery', 'schema_object' => null], 'Department of Surgery'],
]);
