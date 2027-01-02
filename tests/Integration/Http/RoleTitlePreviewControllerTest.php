<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Statamic\Auth\File\User as FileStatamicUser;
use Statamic\Facades\User;
use Statamic\Fields\Field;
use UAMSWeb\Aether\People\Fieldtypes\RoleTitle;
use UAMSWeb\Aether\People\Http\Controllers\RoleTitlePreviewController;
use UAMSWeb\Aether\People\Support\RoleTitlePreviewRegistrar;
use UAMSWeb\Aether\People\Support\RoleTitleValue;

covers(RoleTitlePreviewController::class, RoleTitlePreviewRegistrar::class, RoleTitle::class);

/**
 * The title a collapsed Role/Title set shows in the entry editor (UAMS-Web/aether-people#550): the endpoint
 * composes the title with the code that composes the public one, so the two cannot drift.
 *
 * @command  vendor/bin/pest tests/Integration/Http/RoleTitlePreviewControllerTest.php
 */

/**
 * Sign in a super user.
 */
function roleTitlePreviewSignIn(): void
{
    $user = User::make();
    Assert::assertInstanceOf(FileStatamicUser::class, $user);

    $user->id((string) Str::uuid());
    $user->email('role-title-preview@example.test');
    $user->makeSuper();
    $user->save();

    test()->actingAs($user);
}

/**
 * The endpoint's URL.
 */
function roleTitlePreviewUrl(): string
{
    $url = cp_route('people-role-title.preview');
    Assert::assertIsString($url);

    return $url;
}

beforeEach(function (): void {
    isolateStacheAndBlueprintsIn('role-title-preview');

    test()->withoutMiddleware(PreventRequestForgery::class);
});

/**
 * @param  array<string, mixed>  $value
 */
function roleTitlePreviewExpect(array $value, string $expected): void
{
    roleTitlePreviewSignIn();

    test()->postJson(roleTitlePreviewUrl(), ['value' => $value])
        ->assertOk()
        ->assertExactJson(['title' => $expected]);

    // The words are the ones RoleTitleValue composes for the profile
    expect(RoleTitleValue::compose($value))->toBe($expected);
}

it('composes the title of each kind of structured value, as the public profile does', function (array $value, string $expected): void {
    /** @var array<string, mixed> $value */
    roleTitlePreviewExpect($value, $expected);
})->with([
    'faculty with modifier and honorific' => [[
        'mode' => 'structured',
        'configuration' => 'faculty',
        'title_options' => ['visiting' => true, 'distinguished' => false, 'adjunct' => false],
        'honorific' => 'emeritus',
        'scope_qualifier' => null,
        'hierarchical_modifier' => 'associate',
        'role' => 'professor',
    ], 'visiting associate professor emeritus'],
    'faculty professor' => [['mode' => 'structured', 'configuration' => 'faculty', 'role' => 'professor'], 'professor'],
    'academic leadership with a co prefix and a scope' => [[
        'mode' => 'structured',
        'configuration' => 'academic_leadership',
        'title_options' => ['co_prefix' => true],
        'role' => 'director',
        'scope' => ['scope_joiner' => 'for', 'scope_article' => 'the', 'scope_name' => 'Academic Affairs'],
    ], 'co-director for the Academic Affairs'],
    'institutional leadership with senior and a scope' => [[
        'mode' => 'structured',
        'configuration' => 'institutional_leadership',
        'title_options' => ['senior' => true],
        'role' => 'director',
        'scope' => ['scope_joiner' => 'of', 'scope_name' => 'College of Medicine'],
    ], 'senior director of College of Medicine'],
    'institutional leadership assistant dean' => [[
        'mode' => 'structured',
        'configuration' => 'institutional_leadership',
        'hierarchical_modifier' => 'assistant',
        'role' => 'dean',
    ], 'assistant dean'],
]);

it('answers with an empty title when nothing is chosen yet', function (): void {
    roleTitlePreviewSignIn();

    test()->postJson(roleTitlePreviewUrl(), ['value' => ['mode' => 'structured', 'configuration' => 'faculty']])
        ->assertOk()
        ->assertExactJson(['title' => '']);
});

it('composes nothing for a free-text title: the set shows its own words, as typed', function (): void {
    roleTitlePreviewSignIn();

    test()->postJson(roleTitlePreviewUrl(), ['value' => ['mode' => 'unstructured', 'value' => 'Chief of Staff']])
        ->assertOk()
        ->assertExactJson(['title' => '']);
});

it('refuses a request with no value, or a value that is not a list of subfields', function (array $payload): void {
    roleTitlePreviewSignIn();

    test()->postJson(roleTitlePreviewUrl(), $payload)->assertStatus(422);
})->with([
    'no value' => [[]],
    'a string' => [['value' => 'professor']],
]);

it('writes nothing: the value is read and answered', function (): void {
    roleTitlePreviewSignIn();

    $before = User::all()->count();

    test()->postJson(roleTitlePreviewUrl(), ['value' => ['mode' => 'structured', 'configuration' => 'faculty', 'role' => 'professor']])->assertOk();

    expect(User::all()->count())->toBe($before);
});

it('refuses a visitor who is not signed in to the Control Panel', function (): void {
    test()->postJson(roleTitlePreviewUrl(), ['value' => ['role' => 'professor']])->assertUnauthorized();
});

it('hands the fieldtype the endpoint, so a collapsed set can ask for its title', function (): void {
    $fieldtype = new RoleTitle;
    $fieldtype->setField(new Field('title', ['type' => 'role_title']));

    expect($fieldtype->preload()['preview_url'])->toBe(roleTitlePreviewUrl())
        ->and(RoleTitlePreviewRegistrar::url())->toBe(roleTitlePreviewUrl());
});
