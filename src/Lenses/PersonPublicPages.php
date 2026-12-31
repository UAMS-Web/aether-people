<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Lenses;

use Statamic\Entries\Entry;
use Statamic\Facades\Site as SiteFacade;
use Statamic\Sites\Site;

/**
 * The public pages of one person, for the Public pages field of the entry editor (UAMS-Web/aether-people#551).
 *
 * One row per page: the general profile first, then one per lens in {@see PeopleLensRegistry}, so a lens another
 * add-on registers later appears with no other change. A row carries either links (the person has the page) or the
 * reason they do not. The answer comes from {@see PublicPageAvailability}, the same test the lens route applies,
 * so a row cannot say "yes" where the page would answer 404. A lens active on no site has no page and no row.
 *
 * Not cheap: the org-derived lenses are active on every site and each gate reads that site's department, so this
 * is built on request and never while the entry editor opens.
 */
final readonly class PersonPublicPages
{
    public function __construct(
        private PeopleLensRegistry $registry,
        private PublicPageAvailability $availability,
    ) {}

    /**
     * The rows for a person, general profile first.
     *
     * @param  Entry  $person  A saved `people` entry
     * @return list<array{handle: string, name: string, links: list<array{site: string, url: string}>, reason: string|null}>
     */
    public function rows(Entry $person): array
    {
        $unavailable = $this->availability->unavailableReason($person);
        $rows = [$this->profileRow($person, $unavailable)];

        foreach ($this->registry->all() as $descriptor) {
            $sites = $this->activeSites($descriptor);

            // A lens that is active on no site has no page to describe
            if ($sites === []) {
                continue;
            }

            $rows[] = $unavailable === null
                ? $this->lensRow($descriptor, $person, $sites)
                : $this->row($descriptor->handle, $descriptor->displayName(), [], $unavailable);
        }

        return $rows;
    }

    /**
     * The general profile: the entry's own address.
     *
     * @param  string|null  $unavailable  Why the person has no public page, or null
     * @return array{handle: string, name: string, links: list<array{site: string, url: string}>, reason: string|null}
     */
    private function profileRow(Entry $person, ?string $unavailable): array
    {
        $name = (string) __('Profile page');
        $url = $person->absoluteUrl();

        if ($unavailable !== null) {
            return $this->row('profile', $name, [], $unavailable);
        }

        if (! \is_string($url) || $url === '') {
            return $this->row('profile', $name, [], (string) __('No address'));
        }

        return $this->row('profile', $name, [['site' => $this->siteName($person->site()), 'url' => $url]], null);
    }

    /**
     * A lens row for a person who may be rendered: one link per active site whose gate admits them.
     *
     * @param  list<Site>  $sites  The sites the lens is active on
     * @return array{handle: string, name: string, links: list<array{site: string, url: string}>, reason: string|null}
     */
    private function lensRow(LensDescriptor $descriptor, Entry $person, array $sites): array
    {
        $slug = $person->slug();
        $links = [];

        foreach ($sites as $site) {
            $base = $site->absoluteUrl();

            // Statamic's accessors are untyped: a person with no slug or a site with no address has no page
            if (! \is_string($slug) || ! \is_string($base) || ! $this->availability->passesGate($descriptor, $person, $site)) {
                continue;
            }

            $path = \str_replace('{slug}', \rawurlencode($slug), $descriptor->route);

            $links[] = [
                'site' => $this->siteName($site),
                'url' => \rtrim($base, '/').'/'.\ltrim($path, '/'),
            ];
        }

        return $this->row(
            $descriptor->handle,
            $descriptor->displayName(),
            $links,
            $links === [] ? (string) __('Not eligible') : null,
        );
    }

    /**
     * The sites a lens is active on, in the order the sites are defined.
     *
     * @return list<Site>
     */
    private function activeSites(LensDescriptor $descriptor): array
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
     * A site's name for the link, or its handle when the name is empty, from a site or a site handle.
     */
    private function siteName(mixed $site): string
    {
        $site = \is_string($site) ? SiteFacade::get($site) : $site;

        if (! $site instanceof Site) {
            return '';
        }

        $name = $site->name();
        $handle = $site->handle();

        return \is_string($name) && $name !== '' ? $name : (\is_string($handle) ? $handle : '');
    }

    /**
     * @param  list<array{site: string, url: string}>  $links
     * @return array{handle: string, name: string, links: list<array{site: string, url: string}>, reason: string|null}
     */
    private function row(string $handle, string $name, array $links, ?string $reason): array
    {
        return ['handle' => $handle, 'name' => $name, 'links' => $links, 'reason' => $reason];
    }
}
