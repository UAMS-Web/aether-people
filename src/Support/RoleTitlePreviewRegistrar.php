<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Facades\Route;
use Statamic\Statamic;
use UAMSWeb\Aether\People\Http\Controllers\RoleTitlePreviewController;

/**
 * Registers the Control Panel route that composes a title for a collapsed Role/Title set
 * (UAMS-Web/aether-people#550).
 *
 * Called from the service provider's `bootAddon()`.
 */
class RoleTitlePreviewRegistrar
{
    /**
     * The route name, without the Control Panel prefix.
     */
    private const string ROUTE = 'people-role-title.preview';

    /**
     * Register the compose endpoint.
     */
    public function register(): void
    {
        Statamic::pushCpRoutes(function (): void {
            Route::post('people/role-title/preview', RoleTitlePreviewController::class)->name(self::ROUTE);
        });
    }

    /**
     * The endpoint's Control Panel URL, which the fieldtype's meta hands to the publish form.
     */
    public static function url(): string
    {
        $url = cp_route(self::ROUTE);

        // cp_route() returns a string, so the fallback only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($url) ? $url : '';
    }
}
