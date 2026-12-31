<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Lenses;

use Statamic\Facades\Site as SiteFacade;
use Statamic\Sites\Site;

/**
 * Where a lens lives: the sites it is active on and its address on one of them (UAMS-Web/aether-people#551 and
 * UAMS-Web/aether-people#552).
 *
 * The Public pages field links to these addresses and the Live Preview targets open them, so both read one answer.
 */
final readonly class LensSites
{
    /**
     * The sites a lens is active on, in the order the sites are defined.
     *
     * @return list<Site>
     */
    public function active(LensDescriptor $descriptor): array
    {
        $all = SiteFacade::all();
        $sites = [];

        // A site list that is not iterable has no sites to describe
        foreach (\is_iterable($all) ? $all : [] as $site) {
            $handle = $site instanceof Site ? $site->handle() : null;

            if ($site instanceof Site && \is_string($handle) && $descriptor->activeOnSite($handle)) {
                $sites[] = $site;
            }
        }

        return $sites;
    }

    /**
     * The full address of a person's page through a lens on a site, or null when the site or the slug gives none.
     */
    public function address(LensDescriptor $descriptor, Site $site, mixed $slug): ?string
    {
        $base = $site->absoluteUrl();

        // Statamic's accessors are untyped: a person with no slug or a site with no address has no page
        if (! \is_string($slug) || $slug === '' || ! \is_string($base)) {
            return null;
        }

        $path = \str_replace('{slug}', \rawurlencode($slug), $descriptor->route);

        return \rtrim($base, '/').'/'.\ltrim($path, '/');
    }
}
