<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;

/**
 * The department the lens header prints beside a job title: the name of the organization's Schema Object
 * when it has one, else the organization's own name (UAMS-Web/aether-people#504).
 *
 * @command vendor/bin/pest tests/Integration/Views/IdentityHeaderDepartmentTest.php
 */
it('prints the name of the Schema Object, else of the organization', function (array $department, string $expected): void {
    $html = View::file(dirname(__DIR__, 3).'/resources/views/people/components/_identity_header.antlers.html', [
        'title' => 'Leonard McCoy',
        'lens' => 'academic',
        'job_title' => [['title' => 'Chair', 'department' => $department]],
    ])->render();

    // The last two words are joined with a non-breaking space
    $text = str_replace(["\u{00A0}", '&nbsp;'], ' ', $html);

    expect($text)->toContain('Chair')
        ->and($text)->toMatch('/<span class="department-name[^>]*>'.preg_quote($expected, '/').'<\/span>/');
})->with([
    'a Schema Object' => [['name' => null, 'schema_object' => ['name' => 'Starfleet Medical']], 'Starfleet Medical'],
    'a name of its own' => [['name' => 'Department of Surgery', 'schema_object' => null], 'Department of Surgery'],
]);
