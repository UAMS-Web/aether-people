<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route;

if (! function_exists('resolveRequestOnRoute')) {
    /**
     * Make the current request one that matched a named route, so code that reads `request()->route()`
     * sees it outside an HTTP test.
     *
     * @param  string|null  $name  The route's name, or null for a request that matched no named route.
     */
    function resolveRequestOnRoute(?string $name): void
    {
        $route = new Route('GET', '/cp/resolved-in-a-test', static fn (): null => null);

        if ($name !== null) {
            $route->name($name);
        }

        $request = Request::create('/cp/resolved-in-a-test');
        $request->setRouteResolver(static fn (): Route => $route);

        app()->instance('request', $request);
    }
}
