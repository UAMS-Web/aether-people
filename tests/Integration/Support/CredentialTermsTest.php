<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Statamic\Events\TermDeleted;
use Statamic\Events\TermSaved;
use Statamic\Facades\Blink;
use Statamic\Facades\Term;
use Statamic\Taxonomies\LocalizedTerm;
use UAMSWeb\Aether\People\ServiceProvider;
use UAMSWeb\Aether\People\Support\CredentialTerms;

covers(CredentialTerms::class, ServiceProvider::class);

/**
 * Each credential term is looked up once for a request, and read again once a term changes
 * (UAMS-Web/aether-people#573).
 *
 * @command vendor/bin/pest tests/Integration/Support/CredentialTermsTest.php
 */
it('looks a term up once, however often it is asked for', function (): void {
    $term = Mockery::mock(LocalizedTerm::class);
    Term::shouldReceive('find')->once()->with('credentials::md')->andReturn($term);

    expect(CredentialTerms::find('md'))->toBe($term)
        ->and(CredentialTerms::find('md'))->toBe($term);
});

it('remembers that a term is missing', function (): void {
    Term::shouldReceive('find')->once()->with('credentials::none')->andReturnNull();

    expect(CredentialTerms::find('none'))->toBeNull()
        ->and(CredentialTerms::find('none'))->toBeNull();
});

it('keeps one answer for each slug', function (): void {
    $term = Mockery::mock(LocalizedTerm::class);
    Term::shouldReceive('find')->with('credentials::md')->andReturn($term);
    Term::shouldReceive('find')->with('credentials::phd')->andReturnNull();

    expect(CredentialTerms::find('md'))->toBe($term)
        ->and(CredentialTerms::find('phd'))->toBeNull();
});

it('reads a term again after a term is saved or deleted', function (string $event): void {
    // Statamic's own queued listeners cannot take the term double
    Queue::fake();

    $before = Mockery::mock(LocalizedTerm::class);
    $after = Mockery::mock(LocalizedTerm::class);
    Term::shouldReceive('find')->twice()->with('credentials::md')->andReturn($before, $after);

    expect(CredentialTerms::find('md'))->toBe($before);

    event(new $event(Mockery::mock(Statamic\Taxonomies\Term::class)));

    expect(CredentialTerms::find('md'))->toBe($after);
})->with([TermSaved::class, TermDeleted::class]);

it('takes an integer slug, as YAML reads a numbered term', function (): void {
    $term = Mockery::mock(LocalizedTerm::class);
    Term::shouldReceive('find')->once()->with('credentials::7')->andReturn($term);

    expect(CredentialTerms::find(7))->toBe($term)
        ->and(CredentialTerms::find('7'))->toBe($term);
});

it('answers with no term for anything else the lookup returns', function (): void {
    Term::shouldReceive('find')->once()->with('credentials::odd')->andReturn(Mockery::mock(Statamic\Contracts\Taxonomies\Term::class));

    expect(CredentialTerms::find('odd'))->toBeNull();
});

it('says so when Blink gives no store', function (): void {
    Blink::shouldReceive('store')->andReturnNull();

    CredentialTerms::find('md');
})->throws(LogicException::class, 'Blink gave no store.');
