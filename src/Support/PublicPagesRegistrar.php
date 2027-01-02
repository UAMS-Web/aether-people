<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Facades\Route;
use Statamic\Statamic;
use UAMSWeb\Aether\People\Http\Controllers\PublicPagesController;

/**
 * Registers the Control Panel route behind the Public pages field of the entry editor
 * (UAMS-Web/aether-people#551).
 *
 * Called from the service provider's `bootAddon()`.
 */
class PublicPagesRegistrar
{
    /**
     * The route name, without the Control Panel prefix.
     */
    private const string ROUTE = 'people-public-pages';

    /**
     * Register the rows endpoint.
     */
    public function register(): void
    {
        Statamic::pushCpRoutes(function (): void {
            Route::get('people/{person}/public-pages', PublicPagesController::class)->name(self::ROUTE);
        });
    }

    /**
     * The Control Panel URL of the rows for one entry, which the field's meta hands to the publish form.
     */
    public static function url(string $entryId): string
    {
        $url = cp_route(self::ROUTE, ['person' => $entryId]);

        // cp_route() returns a string, so the fallback only narrows the type.
        // owner: @joshdaugherty, review: 2027-01-30
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return \is_string($url) ? $url : '';
    }
}
