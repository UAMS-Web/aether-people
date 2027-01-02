<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Routing\Route;
use Statamic\Entries\Entry;
use Statamic\Facades\Site;
use Statamic\Http\Controllers\FrontendController;
use Statamic\Sites\Site as SiteInstance;
use Statamic\View\View;
use UAMSWeb\Aether\People\Lenses\LensDescriptor;
use UAMSWeb\Aether\People\Lenses\PeopleLensRegistry;
use UAMSWeb\Aether\People\Lenses\PublicPageAvailability;
use UAMSWeb\Aether\People\Support\CanonicalPeopleResolver;

/**
 * Renders a site-specific lens of one canonical `people` entry (UAMS-Web/uams-statamic-archive#1635 / UAMS-Web/uams-statamic-archive#1636).
 *
 * People are stored as a single entry on the canonical site with no per-site
 * localizations, so a lens route on another site (the clinical `/provider/{slug}`
 * on `health`, a department lens on a department site) cannot resolve the person
 * through Statamic's normal site-scoped pipeline. This controller resolves the
 * canonical entry cross-site, applies the lens gate, and renders the lens
 * template through the front-end View pipeline.
 *
 * It bypasses Statamic's DataResponse pipeline, so anything that is NOT a renderable gated lens
 * - an unknown lens, a slug with no canonical entry, a draft/restricted person, or a
 * person the gate rejects - is DELEGATED to the normal front end for the same URL.
 * A true non-provider URL then 404s exactly as it would without this route, while a
 * real page that happens to sit under the lens prefix still renders (no shadowing).
 */
final class PeopleLensController extends Controller
{
    public function __construct(
        private readonly CanonicalPeopleResolver $resolver,
        private readonly PeopleLensRegistry $registry,
    ) {}

    /**
     * Render the lens for `{slug}`, or fall through to the normal front end.
     *
     * The lens handle is carried on the matched route's `defaults` (set at
     * registration), NOT as a route parameter - Laravel fills non-class controller
     * arguments positionally from the route parameters, so a `string $lens` argument
     * would be transposed with `{slug}`. Reading it from the route keeps the binding
     * order-independent.
     *
     * @param  string  $slug  The canonical people slug from the route.
     */
    public function __invoke(Request $request, string $slug): mixed
    {
        $lens = $this->lensHandle($request);

        // The registry holds no lens under an empty handle, so this shortcut is an
        // equivalent of asking it
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $descriptor = $lens === '' ? null : $this->registry->get($lens);
        $person = $this->resolver->resolve($slug);

        if (! $descriptor instanceof LensDescriptor || ! $person instanceof Entry) {
            return app(FrontendController::class)->index($request);
        }

        // An editor's Live Preview of this very person is shown even where the public would get no page, with the
        // reason, so choosing a lens the person has no page for explains itself (UAMS-Web/aether-people#552). A
        // request without a valid preview token for this person is never a preview.
        if ($this->carriesToken($request) && $request->isLivePreviewOf($person)) {
            return $this->renderLens($descriptor, $person, $request, $this->previewNotice($descriptor, $person));
        }

        if ($this->isPubliclyRenderable($person) && $this->passesGate($descriptor, $person)) {
            return $this->renderLens($descriptor, $person, $request);
        }

        // Not a renderable gated lens - behave exactly like the Statamic catch-all
        // for the full URL: render a real page if one exists there, otherwise 404,
        // and never disclose a draft or restricted person.
        return app(FrontendController::class)->index($request);
    }

    /**
     * The lens handle carried on the matched route's `defaults`, or `''` when absent.
     */
    private function lensHandle(Request $request): string
    {
        $route = $request->route();
        // The `??` already reads a missing route as no lens, so the guard is an
        // equivalent of it
        // @pest-mutate-ignore: InstanceOfToTrue
        $handle = $route instanceof Route ? ($route->defaults['lens'] ?? null) : null;

        // No lens is registered under '' or any other unknown handle, so the empty
        // default is one of many equivalent values
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($handle) ? $handle : '';
    }

    /**
     * Whether the person may be rendered publicly - published, and neither Editors
     * Only nor password-protected, and a person whose visibility level gives them a profile page. Mirrors the front-end publish + visibility gate (UAMS-Web/uams-statamic-archive#223)
     * this custom route would otherwise bypass. The test is {@see PublicPageAvailability}'s, shared with the Public pages field.
     */
    public function isPubliclyRenderable(Entry $person): bool
    {
        return (new PublicPageAvailability)->isPubliclyRenderable($person);
    }

    /**
     * Whether the lens gate (if any) admits the person on the current site. An
     * ungated lens (no gate class) always passes.
     */
    private function passesGate(LensDescriptor $descriptor, Entry $person): bool
    {
        /** @var SiteInstance $site */
        $site = Site::current();

        return (new PublicPageAvailability)->passesGate($descriptor, $person, $site);
    }

    /**
     * Render the lens template through the front-end View pipeline (layout +
     * cascade + augmentation of the resolved person), the way a normal front-end
     * response is built.
     *
     * The lens is self-canonical (each lens is its own page, never a duplicate of
     * `/people/{slug}`), so the request URL is passed as `permalink` for the
     * `<head>` in place of the person entry's own permalink.
     *
     * The person goes on the route as `data`, where Statamic puts the entry of a page it
     * renders itself and where `uams-web/aether-schema` looks for the entry to describe. This
     * happens only here, so the page that answers a refused lens never describes the person.
     */
    private function renderLens(LensDescriptor $descriptor, Entry $person, Request $request, ?string $notice = null): Response
    {
        $lensUrl = $request->url();

        // The entry the page shows, for whatever reads it from the route
        $route = $request->route();
        // A lens is only found through its route, so there always is one here; the guard narrows the type
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: InstanceOfToTrue
        if ($route instanceof Route) {
            $route->setParameter('data', $person);
        }

        /** @var View $view */
        $view = app(View::class);
        $view->template($descriptor->template);
        $view->layout(config('statamic.system.layout', 'layout'));
        $view->cascadeContent($person);
        // Override the cascaded person permalink (`/people/{slug}`) with the lens URL so
        // the lens is self-canonical - the `<head>` canonical + og:url resolve to THIS
        // page, not the base people route. `View::gatherData()` merges `with()` data over
        // the cascade, and the layout head reads that merged cascade, so this wins.
        $view->with([
            'permalink' => $lensUrl,
            // Which lens is showing, for the template and the layout
            'people_lens' => $descriptor->handle,
        ]);

        $html = $view->render();

        // Without this header the response is still prepared as HTML in UTF-8; only the
        // letter case of the charset name changes, which clients ignore
        // @pest-mutate-ignore: RemoveArrayItem
        return response($notice === null ? $html : $this->withNotice($html, $notice), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    /**
     * Whether the request names a token at all, which is all that has to be true before asking Statamic whether the
     * token is a preview of this person.
     */
    private function carriesToken(Request $request): bool
    {
        return $request->filled('token') || $request->headers->has('X-Statamic-Token');
    }

    /**
     * Why a previewed person has no public page through the lens, or null when they have one.
     */
    private function previewNotice(LensDescriptor $descriptor, Entry $person): ?string
    {
        $availability = new PublicPageAvailability;
        $reason = $availability->unavailableReason($person);

        if ($reason === null && ! $this->passesGate($descriptor, $person)) {
            // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
            // owner: @joshdaugherty, review: 2027-01-30
            // @pest-mutate-ignore: RemoveStringCast
            $reason = (string) __('Not eligible');
        }

        // `__()` gives a string for a string key, so this cast only narrows the type for static analysis.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: RemoveStringCast
        return $reason === null ? null : (string) __('Preview only. The public does not see this page: :reason.', ['reason' => $reason]);
    }

    /**
     * Put the notice at the top of the page body, as a banner the Control Panel's preview frame shows.
     */
    private function withNotice(string $html, string $notice): string
    {
        $banner = '<div role="status" style="padding:.75rem 1rem;background:#fef3c7;color:#451a03;border-bottom:1px solid #f59e0b;font:600 14px/1.4 system-ui,sans-serif">'
            .e($notice).'</div>';

        $placed = preg_replace('/<body\b[^>]*>/i', '$0'.$banner, $html, 1, $count);

        return $count === 1 && \is_string($placed) ? $placed : $banner.$html;
    }
}
