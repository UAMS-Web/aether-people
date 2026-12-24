<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Support;

use Illuminate\Support\Facades\Route;
use Statamic\Statamic;
use UAMSWeb\Aether\People\Http\Controllers\FieldOfStudyReviewController;

/**
 * Registers the Control Panel routes of the free-text field of study review (UAMS-Web/aether-people#423).
 *
 * Called from the service provider's `bootAddon()`. The entry point is the `FieldOfStudyReviews` widget under
 * `src/Widgets`, which Statamic finds on its own, so no nav item is registered.
 */
class FieldOfStudyReviewRegistrar
{
    /**
     * Register the list page and the review endpoint.
     */
    public function register(): void
    {
        Statamic::pushCpRoutes(function (): void {
            Route::prefix('people/field-of-study-reviews')->name('people-field-of-study-reviews.')->group(function (): void {
                Route::get('/', [FieldOfStudyReviewController::class, 'index'])->name('index');
                Route::post('/', [FieldOfStudyReviewController::class, 'review'])->name('review');
            });
        });
    }
}
