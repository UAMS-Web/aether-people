<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\View\FileViewFinder;
use Statamic\Events\EntryDeleted;
use Statamic\Facades\Blueprint;
use Statamic\Facades\URL as StatamicUrl;
use Statamic\Facades\User;
use Statamic\Http\Controllers\CP\Collections\CollectionTreeController;
use Statamic\Policies\CollectionPolicy;
use Statamic\Policies\EntryPolicy;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Sites\Site as SiteInstance;
use Statamic\Sites\Sites;
use Statamic\Statamic;
use Statamic\StaticCaching\Middleware\Cache;
use UAMSWeb\Aether\PageBuilder\BlockRegistry;
use UAMSWeb\Aether\People\ComputedFields\Registration\DepartmentHubPeopleComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\OrganizationsReverseReferenceComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\OrganizationTitleComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\PeopleOnlyCollectionComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\PeopleReverseReferenceComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\ProvidersPeopleSharedCollectionComputedsRegistrar;
use UAMSWeb\Aether\People\ComputedFields\Registration\RecognitionListTaxonomyAugmentedRegistrar;
use UAMSWeb\Aether\People\Contracts\DepartmentHubRoster;
use UAMSWeb\Aether\People\Contracts\OrganizationDisplayName;
use UAMSWeb\Aether\People\Contracts\PublicationCitations;
use UAMSWeb\Aether\People\Contracts\PublishingReadiness;
use UAMSWeb\Aether\People\EditingScope\EditingScopeRegistry;
use UAMSWeb\Aether\People\EditingScope\PeopleEditingScopeRegistrar;
use UAMSWeb\Aether\People\Entries\PersonEntry;
use UAMSWeb\Aether\People\Http\Controllers\PeopleLensController;
use UAMSWeb\Aether\People\Http\Controllers\PersonContactCardController;
use UAMSWeb\Aether\People\Http\Controllers\ScopedCollectionTreeController;
use UAMSWeb\Aether\People\InformationRequests\ForgetInformationRequests;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\People\Merge\PeopleMergeRegistrar;
use UAMSWeb\Aether\People\Organizations\DepartmentHubPeopleRoster;
use UAMSWeb\Aether\People\Organizations\DepartmentHubResolver;
use UAMSWeb\Aether\People\Organizations\OrganizationPublicLabelService;
use UAMSWeb\Aether\People\Policies\ScopedCollectionPolicy;
use UAMSWeb\Aether\People\Policies\ScopedEntryPolicy;
use UAMSWeb\Aether\People\Rules\BoardCertificationTerm;
use UAMSWeb\Aether\People\Rules\CredentialTypeCertification;
use UAMSWeb\Aether\People\Rules\OtherCertificationTerm;
use UAMSWeb\Aether\People\Rules\ResidentAcademicUnitRule;
use UAMSWeb\Aether\People\Support\FieldOfStudyReviewRegistrar;
use UAMSWeb\Aether\People\Support\PeopleCollection;
use UAMSWeb\Aether\People\Support\PeopleEditingScope;
use UAMSWeb\Aether\People\Support\UnboundPublicationCitations;
use UAMSWeb\Aether\People\Support\UnboundPublishingReadiness;
use UAMSWeb\Aether\People\Workday\WorkdayToolingRegistrar;
use UAMSWeb\Aether\Publishing\ScheduledPublishingCollections;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubOrganizationLookup;
use UAMSWeb\Aether\Shared\Contracts\DepartmentHubPeopleLookup;
use UAMSWeb\Aether\Shared\Entries\EntryClassRegistry;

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
        $this->mergeConfigFrom(__DIR__.'/../config/researcher_profile.php', 'researcher_profile');
        $this->mergeConfigFrom(__DIR__.'/../config/role_title.php', 'role_title');
        $this->mergeConfigFrom(__DIR__.'/../config/department_hub.php', 'department_hub');

        // Have the scheduled-publishing job in `uams-web/aether-publishing` schedule `people` entries
        $this->app->make(ScheduledPublishingCollections::class)->register('people');

        // One registry for the whole request, so a lens another add-on registers is the one the routes read
        $this->app->singleton(PeopleLensRegistry::class);

        // Build `people` rows as this add-on's entry class, through the registry a host reads (UAMS-Web/uams-statamic#1653)
        $this->app->make(EntryClassRegistry::class)->register(PeopleCollection::handle(), PersonEntry::class);

        // `people` is the first scoped collection; the registry is shared by its own `#[Singleton]`, so a
        // collection another add-on registered earlier is kept (UAMS-Web/aether-people#285)
        $this->app->make(EditingScopeRegistry::class)->register(PeopleEditingScope::COLLECTION);

        // Limit the registered collections to the organizations of the user's groups (UAMS-Web/uams-statamic-archive#3182)
        $this->app->bind(EntryPolicy::class, ScopedEntryPolicy::class);

        // Limit a registered collection's tree view and refuse its reorder to a scoped user (UAMS-Web/aether-people#286)
        $this->app->bind(CollectionPolicy::class, ScopedCollectionPolicy::class);
        $this->app->bind(CollectionTreeController::class, ScopedCollectionTreeController::class);

        // Default the contract the add-on reads to a refusal that names it, so a host without a binding
        // boots; a host binding replaces it (UAMS-Web/aether-people#144)
        $this->app->bindIf(PublicationCitations::class, UnboundPublicationCitations::class);

        // Whether a person has everything publishing requires is the host's to answer (UAMS-Web/aether-people#486)
        $this->app->bindIf(PublishingReadiness::class, UnboundPublishingReadiness::class);

        // The add-on owns `organizations`, so it binds the two organization contracts itself (UAMS-Web/aether-people#183);
        // bindIf leaves a host binding in place while a host still carries its own
        $this->app->bindIf(DepartmentHubRoster::class, DepartmentHubPeopleRoster::class);
        $this->app->bindIf(OrganizationDisplayName::class, OrganizationPublicLabelService::class);

        // The shared department hub contracts the posts add-on reads without requiring this add-on (UAMS-Web/aether-people#213)
        $this->app->bindIf(DepartmentHubOrganizationLookup::class, DepartmentHubResolver::class);
        $this->app->bindIf(DepartmentHubPeopleLookup::class, DepartmentHubPeopleRoster::class);
    }

    /**
     * Boot the provider, and offer its page builder entries.
     */
    #[\Override]
    public function boot(): void
    {
        parent::boot();

        // Offer the people blocks and the people Bard set in the page builder, which reads its registry when a field loads
        $this->registerPageBuilderEntries();

        // Register the rule the person blueprint's resident department field names, reporting its failure on the field (UAMS-Web/aether-people#417)
        Validator::extend('resident_academic_unit', function (string $attribute, mixed $value, array $parameters, ValidatorContract $validator): bool {
            (new ResidentAcademicUnitRule)->validate($attribute, $value, function (string $message) use ($attribute, $validator): void {
                $validator->errors()->add($attribute, $message);
            });

            // Report success: a failure is already on the error bag, and a false return would add a second message
            return true;
        });

        // Register the certification term rules the `certifications` taxonomy blueprint names (UAMS-Web/aether-people#535); a host that registers the same handles itself replaces them with its own
        $this->extendTermRule('board_certification_term', BoardCertificationTerm::class);
        $this->extendTermRule('other_certification_term', OtherCertificationTerm::class);
        $this->extendTermRule('credential_type_certification', CredentialTypeCertification::class);
    }

    /**
     * Register a rule class under a validation handle, passing the handle's parameters to its constructor.
     *
     * The rule reports each failure on the field through the validator's error bag, and the closure
     * returns true so Laravel adds no second message.
     *
     * @param  string  $handle  The handle a blueprint's `validate` list names.
     * @param  class-string<ValidationRule>  $class  The rule class.
     */
    private function extendTermRule(string $handle, string $class): void
    {
        Validator::extend($handle, function (string $attribute, mixed $value, array $parameters, ValidatorContract $validator) use ($class): bool {
            // Build the rule from the handle's parameters, such as `credential_type_certification:credential_kind`
            $rule = new $class(...$parameters);

            // Give a validator-aware rule the validator it reads attribute names from
            if ($rule instanceof ValidatorAwareRule && $validator instanceof \Illuminate\Validation\Validator) {
                $rule->setValidator($validator);
            }

            $rule->validate($attribute, $value, function (string $message) use ($attribute, $validator): PotentiallyTranslatedString {
                $validator->errors()->add($attribute, $message);

                return new PotentiallyTranslatedString($message, app('translator'));
            });

            // Report success: a failure is already on the error bag
            return true;
        });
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
            'icon' => 'users',
            // The registry files an entry without a group under `interactive`, so dropping it
            // changes nothing.
            // @pest-mutate-ignore: RemoveArrayItem
            'group' => 'interactive',
        ]);

        // Register the Bard set
        $registry->registerSet('people', 'aether-people::uamsweb_set_people', [
            // The registry titles an entry without a display from its handle, and `people` becomes
            // `People`, so dropping it changes nothing.
            // @pest-mutate-ignore: RemoveArrayItem
            'display' => 'People',
            'icon' => 'users',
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

        // Serve the people templates and the people group page under their own
        // names, after the host's views: a host that still carries a copy keeps its copy
        View::addLocation(__DIR__.'/../resources/views');

        // Register public profile routes ahead of Statamic's catch-all
        Statamic::pushWebRoutes(function (): void {
            Route::get('people/contact-cards/{person}.vcf', PersonContactCardController::class)
                ->middleware('statamic.web')
                // Every download must recheck access after an edit or withdrawal.
                ->withoutMiddleware(Cache::class)
                ->name('aether-people.contact-card');

            $this->registerLensRoutes();
        });

        // Scope `people` editing to the editor's organizations; not part of the provider layer, so no flag turns it off
        $this->app->make(PeopleEditingScopeRegistrar::class)->register();

        // Hold the Workday-managed fields and serve the gender override review; also not part of the provider layer
        $this->app->make(WorkdayToolingRegistrar::class)->register();

        // Serve the duplicate people merge: its permission and reconciliation screen; also not part of the provider layer
        $this->app->make(PeopleMergeRegistrar::class)->register();

        // Serve the free-text field of study review page and its endpoint; the widget that links to it is found by Statamic
        $this->app->make(FieldOfStudyReviewRegistrar::class)->register();

        // Drop the requests sent to a person once their entry is deleted (UAMS-Web/aether-people#486)
        Event::listen(EntryDeleted::class, ForgetInformationRequests::class);

        // Label the recognition list series terms; moved in with the `recognition_lists` collection (UAMS-Web/aether-people#183)
        $this->app->make(RecognitionListTaxonomyAugmentedRegistrar::class)->register();

        // Compute the `organizations` title, reverse references and department people zone (UAMS-Web/aether-people#183)
        $this->app->make(OrganizationTitleComputedsRegistrar::class)->register();
        $this->app->make(OrganizationsReverseReferenceComputedsRegistrar::class)->register();

        // Compute `credited_content` on a person (UAMS-Web/aether-people#535); a computed is keyed by collection and field, so a site that still registers its own copy replaces it rather than doubling it
        $this->app->make(PeopleReverseReferenceComputedsRegistrar::class)->register();

        // Compute `certifications` activity validity and the `knows_about_*` lists on a person (UAMS-Web/aether-people#535); keyed like the one above
        $this->app->make(PeopleOnlyCollectionComputedsRegistrar::class)->register();
        $this->app->make(DepartmentHubPeopleComputedsRegistrar::class)->register();

        // Compute the person-name, separation and search values shared by the people entries
        $this->app->make(ProvidersPeopleSharedCollectionComputedsRegistrar::class)->register();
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
