<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Blueprint;
use Statamic\Facades\URL as StatamicUrl;
use Statamic\Facades\User;
use Statamic\Policies\EntryPolicy;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Sites\Site as SiteInstance;
use Statamic\Sites\Sites;
use Statamic\Statamic;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\People\ComputedFields\Registration\DepartmentHubPeopleComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\OrganizationsReverseReferenceComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\OrganizationTitleComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\ProvidersPeopleSharedCollectionComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\RecognitionListTaxonomyAugmentedRegistrar;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\People\Contracts\LocationRegions;
use UAMSWeb\Aether\People\Contracts\OrganizationDisplayName;
use UAMSWeb\Aether\People\Contracts\PublicationCitations;
use UAMSWeb\Aether\People\EditingScope\PeopleEditingScopeRegistrar;
use UAMSWeb\Aether\People\Http\Controllers\Api\V1\FindADoc\ProviderIndexController;
use UAMSWeb\Aether\People\Http\Controllers\Api\V1\FindADoc\ProviderShowController;
use UAMSWeb\Aether\People\Http\Controllers\PeopleLensController;
use UAMSWeb\Aether\People\Jobs\RefreshProviderEligibilityForDatedLocations;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\People\Merge\PeopleMergeRegistrar;
use UAMSWeb\Aether\People\Organizations\DepartmentHubPeopleRoster;
use UAMSWeb\Aether\People\Organizations\OrganizationPublicLabelService;
use UAMSWeb\Aether\People\Policies\ScopedEntryPolicy;
use UAMSWeb\Aether\People\Support\Features;
use UAMSWeb\Aether\People\Support\UnboundLocationRegions;
use UAMSWeb\Aether\People\Support\UnboundPublicationCitations;
use UAMSWeb\Aether\People\Workday\WorkdayToolingRegistrar;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The collections whose blueprints this add-on serves, each from its own
     * directory under `resources/collection-blueprints/`.
     *
     * The person-only fieldsets need no registration: Statamic serves the add-on's
     * `resources/fieldsets/` as `aether-people::<handle>`.
     *
     * @var list<string>
     */
    // PCOV attributes no coverage to a constant's initializer, so Pest selects no test for its
    // mutants and reports them uncovered. Removing any entry, applied by hand, fails that
    // collection's case of "serves each collection blueprint under the collection's own namespace".
    // @pest-mutate-ignore: RemoveArrayItem
    public const array COLLECTION_BLUEPRINT_DIRECTORIES = ['people', 'people_groups', 'recognition_lists', 'organizations'];

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * Assigned in the constructor rather than as a property default: coverage
     * drivers do not report a property default as an executable line, so
     * mutation testing could not reach it there.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    protected $vite;

    /**
     * Create the provider and set the Vite build.
     *
     * @param  Application  $app
     */
    public function __construct($app)
    {
        parent::__construct($app);

        // Point Statamic at the Control Panel entry points and the committed build
        $this->vite = [
            'input' => [
                'resources/js/cp.js',
                'resources/css/cp.css',
            ],
            'publicDirectory' => 'resources/dist',
        ];
    }

    /**
     * Merge the `people` config while providers register, so a host provider that reads
     * `people.collection` during its own registration finds it (UAMS-Web/uams-statamic#281).
     */
    #[\Override]
    public function register(): void
    {
        // Merge the add-on's defaults under the key the code reads
        $this->mergeConfigFrom(__DIR__.'/../config/people.php', 'people');
        $this->mergeConfigFrom(__DIR__.'/../config/people_lenses.php', 'people_lenses');
        $this->mergeConfigFrom(__DIR__.'/../config/clinical_provider_profile.php', 'clinical_provider_profile');
        $this->mergeConfigFrom(__DIR__.'/../config/researcher_profile.php', 'researcher_profile');
        $this->mergeConfigFrom(__DIR__.'/../config/find_a_doc_api.php', 'find_a_doc_api');
        $this->mergeConfigFrom(__DIR__.'/../config/role_title.php', 'role_title');
        $this->mergeConfigFrom(__DIR__.'/../config/department_hub.php', 'department_hub');

        // One registry for the whole request, so a lens another add-on registers is the one the routes read
        $this->app->singleton(PeopleLensRegistry::class);

        // Limit `people` entries to the organizations of the user's groups (UAMS-Web/uams-statamic-archive#3182)
        $this->app->bind(EntryPolicy::class, ScopedEntryPolicy::class);

        // Default the contracts the provider layer builds at boot to refusals that name them, so a host
        // without bindings boots; a host binding replaces either one (UAMS-Web/aether-people#144)
        $this->app->bindIf(LocationRegions::class, UnboundLocationRegions::class);
        $this->app->bindIf(PublicationCitations::class, UnboundPublicationCitations::class);

        // The add-on owns `organizations`, so it binds the two organization contracts itself (UAMS-Web/aether-people#183);
        // bindIf leaves a host binding in place while a host still carries its own
        $this->app->bindIf(DepartmentHubRoster::class, DepartmentHubPeopleRoster::class);
        $this->app->bindIf(OrganizationDisplayName::class, OrganizationPublicLabelService::class);
    }

    /**
     * Boot the provider, and register the Find-a-Doc API routes ahead of the host's own routes.
     */
    #[\Override]
    public function boot(): void
    {
        parent::boot();

        // The API routes go in now so they match before a host route does, unless the host turned the provider layer off
        if (Features::providerLayer()) {
            $this->registerFindADocApiRoutes();
        }

        // Offer the people blocks and the people Bard set in the page builder, which reads its registry when a field loads
        $this->registerPageBuilderEntries();
    }

    /**
     * Register the people blocks and the `people` Bard set with the page builder (UAMS-Web/aether-people#183).
     *
     * Each takes the display, icon and group it had in the host's own `page_builder` and `article_with_sets`
     * fieldsets, so the picker offers the same entries. The `uamsweb_block_bio` block is the page builder's own.
     */
    private function registerPageBuilderEntries(): void
    {
        // Read the registry the page builder binds
        $registry = $this->app->make(BlockRegistry::class);

        // Register the people block
        $registry->registerBlock('uamsweb_block_people', 'aether-people::uamsweb_block_people', [
            'display' => 'People',
            'instructions' => 'List of people',
            'icon' => 'user-multiple',
            // The registry files an entry without a group under `interactive`, so dropping it
            // changes nothing.
            // @pest-mutate-ignore: RemoveArrayItem
            'group' => 'interactive',
        ]);

        // Register the Find-a-Doc providers block
        $registry->registerBlock('uamsweb_block_fad_providers', 'aether-people::uamsweb_block_fad_providers', [
            'display' => 'Providers',
            'instructions' => 'Filtered list of providers',
            'icon' => 'user-avatar',
            'group' => 'uams_health',
            'order' => 40,
        ]);

        // Register the Bard set
        $registry->registerSet('people', 'aether-people::uamsweb_set_people', [
            // The registry titles an entry without a display from its handle, and `people` becomes
            // `People`, so dropping it changes nothing.
            // @pest-mutate-ignore: RemoveArrayItem
            'display' => 'People',
            'icon' => 'user-multiple',
            // The registry files an entry without a group under `interactive`, so dropping it
            // changes nothing.
            // @pest-mutate-ignore: RemoveArrayItem
            'group' => 'interactive',
        ]);
    }

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Let a host copy the `role_title` definition into its own `config/` to override it
        $this->publishes([__DIR__.'/../config/role_title.php' => config_path('role_title.php')], 'aether-people-role-title-config');

        // Serve the people blueprints as the collections' own, with their handles unchanged
        foreach (self::COLLECTION_BLUEPRINT_DIRECTORIES as $collection) {
            Blueprint::addNamespace("collections.{$collection}", self::collectionBlueprintPath($collection));
        }

        // Render the person_name field on a public form
        $this->addStatamicViewsAfterHostOverrides(__DIR__.'/../resources/field-views');

        // Render the people search card, after a host's override of it
        $this->addStatamicViewsAfterHostOverrides(__DIR__.'/../resources/search-views', 'aether-search');

        // Serve the people templates, the Find-a-Doc blocks and the people group page under their own
        // names, after the host's views: a host that still carries a copy keeps its copy
        View::addLocation(__DIR__.'/../resources/views');

        // Route each lens ahead of Statamic's catch-all
        Statamic::pushWebRoutes(fn () => $this->registerLensRoutes());

        // Scope `people` editing to the editor's organizations; not part of the provider layer, so no flag turns it off
        $this->app->make(PeopleEditingScopeRegistrar::class)->register();

        // Hold the Workday-managed fields and serve the gender override review; also not part of the provider layer
        $this->app->make(WorkdayToolingRegistrar::class)->register();

        // Serve the duplicate people merge: its permission and reconciliation screen; also not part of the provider layer
        $this->app->make(PeopleMergeRegistrar::class)->register();

        // Label the recognition list series terms; moved in with the `recognition_lists` collection (UAMS-Web/aether-people#183)
        $this->app->make(RecognitionListTaxonomyAugmentedRegistrar::class)->register();

        // Compute the `organizations` title, reverse references and department people zone (UAMS-Web/aether-people#183)
        $this->app->make(OrganizationTitleComputedsRegistrar::class)->register();
        $this->app->make(OrganizationsReverseReferenceComputedsRegistrar::class)->register();
        $this->app->make(DepartmentHubPeopleComputedsRegistrar::class)->register();

        // Register the clinical provider layer, unless the host turned it off
        if (Features::providerLayer()) {
            $this->registerProviderLayer();
        }
    }

    /**
     * Re-index provider eligibility for the people linked to practice locations whose date has passed.
     *
     * A scheduled location counts toward eligibility only from its date, and nothing is saved when that
     * date arrives, so this job is what re-indexes it. The cadence is
     * `clinical_provider_profile.location_date_refresh.cron`, read in the display timezone.
     *
     * @param  Schedule  $schedule  The application's scheduler.
     */
    #[\Override]
    protected function schedule(Schedule $schedule): void
    {
        if (! Features::providerLayer() || config('clinical_provider_profile.location_date_refresh.enabled') !== true) {
            return;
        }

        $schedule->job(new RefreshProviderEligibilityForDatedLocations)
            ->cron(config()->string('clinical_provider_profile.location_date_refresh.cron'))
            ->timezone(Statamic::displayTimezone());
    }

    /**
     * Register the add-on's listeners, unless the host turned the provider layer off.
     *
     * Statamic finds every class under `src/Listeners` and subscribes it to the events its
     * `handle()` method type-hints: the listener that strips the computed fields' virtual values
     * before an entry is saved, and the one that re-indexes linked people's eligibility when a
     * practice location is saved or deleted. Both belong to the provider layer, so with it off
     * nothing is subscribed.
     */
    #[\Override]
    public function bootEvents(): static
    {
        // Subscribe nothing with the layer off
        if (Features::providerLayer()) {
            parent::bootEvents();
        }

        return $this;
    }

    /**
     * Register the clinical provider layer's computed values. Its listeners are subscribed by
     * {@see self::bootEvents()}, and its Find-a-Doc read API routes by {@see self::boot()}.
     */
    private function registerProviderLayer(): void
    {
        // Register the providers and people shared computeds
        $this->app->make(ProvidersPeopleSharedCollectionComputedsRegistrar::class)->register();
    }

    /**
     * Serve the Find-a-Doc read API under `/api/v1/find-a-doc`, as the host's API routes do.
     *
     * Registered from {@see self::boot()}, which runs while the providers boot, and not from
     * `bootAddon()`, which Statamic runs once the application has booted. A host loads its own
     * `routes/web.php` in between, and Laravel takes the first route that matches, so a greedy
     * front-end route of the host's would otherwise take the index path
     * (UAMS-Web/aether-people#116). The show route has the same place, and the same order among the API's own.
     */
    private function registerFindADocApiRoutes(): void
    {
        $rateLimit = config('find_a_doc_api.rate_limit_per_minute', 60);
        $perMinute = \is_int($rateLimit) ? $rateLimit : 60;

        Route::middleware(['api', \sprintf('throttle:%d,1', $perMinute)])
            ->prefix('api/v1/find-a-doc')
            ->group(function (): void {
                Route::get('providers', ProviderIndexController::class);
                Route::get('providers/{provider}', ProviderShowController::class);
            });
    }

    /**
     * Register one route per active site for each configured lens.
     *
     * A lens renders one canonical `people` entry, which lives only on the canonical
     * site, at its own URL on each site it is active on: the clinical `/provider/{slug}`
     * on `health`, the org-derived lenses on their hub sites. The routes sit under
     * each site's own URL prefix and ahead of Statamic's catch-all, so a lens URL
     * reaches {@see PeopleLensController}; a URL under the same prefix that is not a
     * lens falls through to the front end without shadowing a real page. The registry
     * is the single source of the lens set (UAMS-Web/uams-statamic-archive#1635 and
     * UAMS-Web/uams-statamic-archive#1636).
     */
    private function registerLensRoutes(): void
    {
        $sites = $this->app->make(Sites::class)->all();

        // A site list that is not iterable leaves nothing to route
        if (! \is_iterable($sites)) {
            return;
        }

        foreach ($this->app->make(PeopleLensRegistry::class)->all() as $lens) {
            // Collect each active site's own URL prefix, once
            $prefixes = [];

            foreach ($sites as $site) {
                // Statamic's site accessors are untyped, so a malformed site is skipped
                if (! $site instanceof SiteInstance || ! \is_string($site->handle()) || ! \is_string($site->url())) {
                    continue;
                }

                $prefix = StatamicUrl::makeRelative($site->url());

                // A prefix always begins with a slash, so no two distinct ones compare loosely equal and the
                // strict comparison changes nothing.
                // @pest-mutate-ignore: TrueToFalse
                if ($lens->activeOnSite($site->handle()) && ! \in_array($prefix, $prefixes, true)) {
                    $prefixes[] = $prefix;
                }
            }

            foreach ($prefixes as $prefix) {
                Route::prefix($prefix)->group(function () use ($lens): void {
                    Route::get($lens->route, PeopleLensController::class)
                        ->defaults('lens', $lens->handle)
                        ->middleware('statamic.web');
                });
            }
        }
    }

    /**
     * The directory holding a collection's blueprints in this add-on.
     *
     * A collection's blueprints are read from here in place of the host's
     * `resources/blueprints/collections/<collection>/`, which Statamic then no
     * longer reads. Saving one in the Control Panel writes an override to the
     * host's `resources/blueprints/vendor/collections/<collection>/`, which wins
     * (UAMS-Web/uams-statamic#281).
     *
     * Listing them needs the `statamic/cms` patch UAMS-Web/patches-statamic-cms#6
     * adds: on 6.40.0 unpatched, a collection listing its blueprints from an added
     * namespace fails with "Undefined array key 0".
     *
     * @param  string  $collection  The collection handle.
     */
    public static function collectionBlueprintPath(string $collection): string
    {
        return \dirname(__DIR__)."/resources/collection-blueprints/{$collection}";
    }

    /**
     * Add a path to the `statamic` view namespace, after a host's overrides of it.
     *
     * Statamic renders a public form field with the first of
     * `statamic::forms.fields.<handle>` and its fallbacks that exists. Laravel
     * lists a host's own `resources/views/vendor/statamic` ahead of Statamic's
     * views, which is how a host overrides a package view. The add-on's views go
     * between the two, so they supply the view and a host's copy still wins.
     * The same helper is in `uams-web/aether-form-settings`, where the path
     * resolution was fixed first (UAMS-Web/aether-form-settings#37).
     *
     * @param  string  $path  The add-on's view directory.
     * @param  string  $namespace  The view namespace to add it to.
     */
    private function addStatamicViewsAfterHostOverrides(string $path, string $namespace = 'statamic'): void
    {
        // Read the namespace's current paths
        $finder = View::getFinder();
        // Laravel's view factory always holds a FileViewFinder, so the guard is for PHPStan and the
        // other branch cannot be reached from a test.
        // @pest-mutate-ignore: InstanceOfToTrue
        $hints = $finder instanceof FileViewFinder ? $finder->getHints()[$namespace] ?? [] : [];

        // The override directories Laravel looks for under each of the host's view paths, resolved as the
        // finder resolves a hint: a recent Laravel stores a hint through realpath(), so a view path that goes
        // through a symlink or a `..` segment would otherwise never match its own hint
        $viewPaths = config('view.paths');
        $overrides = array_map(
            // A view path that is not a string names no directory, so any text in its place matches no hint.
            // @pest-mutate-ignore: EmptyStringToNotEmpty
            static fn (mixed $viewPath): string => self::resolveViewPath((\is_string($viewPath) ? $viewPath : '')."/vendor/{$namespace}"),
            \is_array($viewPaths) ? $viewPaths : [],
        );

        // Keep the host's overrides first, then the add-on's views, then the rest
        $first = [];
        $rest = [];
        foreach ($hints as $hint) {
            // Resolve the hint too, for a Laravel release that stores hints as given
            $resolved = \is_string($hint) ? self::resolveViewPath($hint) : $hint;

            // Hints and overrides are both directory paths, which compare the same loosely or strictly.
            // @pest-mutate-ignore: TrueToFalse
            if (\in_array($resolved, $overrides, true)) {
                $first[] = $hint;
            } else {
                $rest[] = $hint;
            }
        }

        View::replaceNamespace($namespace, [...$first, $path, ...$rest]);
    }

    /**
     * Resolve a view directory the way Laravel's view finder resolves a namespace hint.
     *
     * @param  string  $path  The directory as configured.
     * @return string The directory with its symlinks resolved, or as given when it does not exist.
     */
    private static function resolveViewPath(string $path): string
    {
        return realpath($path) ?: $path;
    }
}
