<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Lenses;

use Illuminate\Support\Facades\Log;

/**
 * The people lens registry (UAMS-Web/uams-statamic-archive#1636): reads `config('people_lenses.lenses')` into
 * validated {@see LensDescriptor} objects.
 *
 * The registry is the single source the render mechanism and the route
 * registration both consult, so the clinical lens and every org-derived lens are
 * expressed as configuration with no special-cased branch. Malformed descriptors
 * are skipped rather than fatally breaking every lens route. A lens with a wrong `gate` or `sites` is
 * left out with a logged warning, because keeping it would show more people or more sites than intended
 * (UAMS-Web/aether-people#490).
 */
final class PeopleLensRegistry
{
    /**
     * Lenses another add-on registered, keyed by handle (UAMS-Web/aether-people#180).
     *
     * @var array<string, mixed>
     */
    private array $registered = [];

    /**
     * Register a lens by handle, for an add-on to call while it boots.
     *
     * The descriptor takes the same keys as a `people_lenses.lenses` row and is validated the same way when the
     * lenses are read. A `people_lenses.lenses` entry for the same handle replaces the registration as a whole,
     * and `false` there disables the lens, so a host keeps the last word. The registration lives in memory, not
     * in config, so it does not depend on the config cache. Registering a handle again replaces the earlier
     * registration.
     *
     * @param  array<string, mixed>  $descriptor  The `template`, `gate`, `route` and `sites` of the lens, and an optional `label`.
     *
     * @throws \InvalidArgumentException When the handle is empty.
     */
    public function register(string $handle, array $descriptor): void
    {
        if ($handle === '') {
            throw new \InvalidArgumentException('A lens needs a non-empty handle to register.');
        }

        $this->registered[$handle] = $descriptor;
    }

    /**
     * All lenses, keyed by handle: the registered ones, with each configured entry replacing the registration
     * of the same handle.
     *
     * @return array<string, LensDescriptor>
     */
    public function all(): array
    {
        $configured = \config('people_lenses.lenses', []);

        if (! \is_array($configured)) {
            $configured = [];
        }

        $lenses = [];

        foreach (\array_replace($this->registered, $configured) as $handle => $descriptor) {
            $built = $this->build((string) $handle, $descriptor);

            if ($built instanceof LensDescriptor) {
                // PHP turns a numeric string key into an integer key whether or not it is cast, so the cast
                // changes nothing in the result.
                // @pest-mutate-ignore: RemoveStringCast
                $lenses[(string) $handle] = $built;
            }
        }

        return $lenses;
    }

    /**
     * A single lens by handle, or null when it is unknown or malformed.
     */
    public function get(string $handle): ?LensDescriptor
    {
        return $this->all()[$handle] ?? null;
    }

    /**
     * The lenses active on a given site, keyed by handle.
     *
     * @return array<string, LensDescriptor>
     */
    public function activeOnSite(string $site): array
    {
        return \array_filter(
            $this->all(),
            static fn (LensDescriptor $descriptor): bool => $descriptor->activeOnSite($site),
        );
    }

    /**
     * Build a descriptor from a config row, or null when required keys are missing.
     *
     * @param  mixed  $descriptor  The raw config value for a lens handle.
     */
    private function build(string $handle, mixed $descriptor): ?LensDescriptor
    {
        if ($handle === '' || ! \is_array($descriptor)) {
            return null;
        }

        $template = $descriptor['template'] ?? null;
        $route = $descriptor['route'] ?? null;

        // A lens without a template and a slug-bearing route cannot render or route.
        if (! \is_string($template) || $template === '' || ! \is_string($route) || $route === '') {
            return null;
        }

        // An absent or null gate means no gate. Any other value must name a LensGate implementation: keeping
        // a lens with a wrong one would show it to every published person.
        $gate = $descriptor['gate'] ?? null;

        if ($gate !== null && (! \is_string($gate) || ! \is_a($gate, LensGate::class, true))) {
            return $this->leaveOut($handle, 'gate', $gate);
        }

        // An ABSENT `sites` key defaults to every site. A value that is not an array, null included, would
        // activate the lens on every site by mistake, so the lens is left out. Only an EXPLICIT array is
        // taken literally - including an empty one, which registers the lens but activates it on no site
        // (opt-in: a site adds its handle to `sites` to turn the lens on there). This is
        // how the ungated general lens (UAMS-Web/uams-statamic-archive#1667) ships dormant until a site opts in,
        // instead of the ungated base profile rendering on all ~255 sites at once.
        if (! \array_key_exists('sites', $descriptor)) {
            $sites = ['*'];
        } elseif (! \is_array($descriptor['sites'])) {
            return $this->leaveOut($handle, 'sites', $descriptor['sites']);
        } else {
            // Normalize the explicit sites list to a clean list of non-empty strings.
            $sites = \array_values(\array_filter(
                $descriptor['sites'],
                static fn ($site): bool => \is_string($site) && $site !== '',
            ));
        }

        // A label that is not a non-empty string is no label, so the name is made from the handle
        $label = $descriptor['label'] ?? null;
        $label = \is_string($label) && \trim($label) !== '' ? \trim($label) : null;

        /** @var class-string<LensGate>|null $gate */
        /** @var list<string> $sites */
        return new LensDescriptor(
            handle: $handle,
            template: $template,
            gate: $gate,
            route: $route,
            sites: $sites,
            label: $label,
        );
    }

    /**
     * Leave a lens out and log why, naming the lens, the setting and the value.
     *
     * @param  string  $handle  The lens handle.
     * @param  string  $setting  The wrong setting, `gate` or `sites`.
     * @param  mixed  $value  The value found there.
     */
    private function leaveOut(string $handle, string $setting, mixed $value): null
    {
        Log::warning("A people lens was left out: its {$setting} setting is wrong.", [
            'lens' => $handle,
            'setting' => $setting,
            'value' => \is_string($value) ? $value : \get_debug_type($value),
        ]);

        return null;
    }
}
