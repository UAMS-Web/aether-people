<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use LogicException;
use Spatie\Blink\Blink as Store;
use Statamic\Facades\Blink;
use Statamic\Facades\Site;
use Statamic\Facades\Term;
use Statamic\Sites\Site as CurrentSite;
use Statamic\Taxonomies\LocalizedTerm;

/**
 * Looks each `credentials` term up once for a request. A page that names many people asks for the same
 * few terms for every name, and each lookup is a Stache query (UAMS-Web/aether-people#573).
 */
class CredentialTerms
{
    /** The name of the Blink store that holds the terms looked up in this request. */
    private const string STORE = 'aether-people-credential-terms';

    /**
     * Find a credential term in the current site, remembering the answer, a missing term included.
     *
     * @param  int|string  $slug  The term's slug.
     * @return LocalizedTerm|null The term, or null when there is none.
     */
    public static function find(int|string $slug): ?LocalizedTerm
    {
        // A term is localized to the current site, so the answer is kept by site as well
        $site = Site::current();
        $handle = $site instanceof CurrentSite ? $site->handle() : null;
        $term = self::store()->once(
            (\is_string($handle) ? $handle : '').'::'.$slug,
            fn (): mixed => Term::find('credentials::'.$slug),
        );

        return $term instanceof LocalizedTerm ? $term : null;
    }

    /**
     * Forget every remembered term, so a saved or deleted term is read again.
     */
    public static function forget(): void
    {
        self::store()->flush();
    }

    /**
     * The request's store of looked-up terms.
     *
     * @return Store The named Blink store.
     */
    private static function store(): Store
    {
        $store = Blink::store(self::STORE);

        if (! $store instanceof Store) {
            throw new LogicException('Blink gave no store.');
        }

        return $store;
    }
}
