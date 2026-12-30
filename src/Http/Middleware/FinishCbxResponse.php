<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\View\PagePlaces;
use Symfony\Component\HttpFoundation\Response;

/**
 * For a page of the application's own that shows a view of CBX (CbxController::embed(), a Blade component):
 * stores CBX's session, adds its cookies to the page and fills the places for its styles and scripts
 * (`<x-cbx::head />`, `<x-cbx::body-end />`: View\PagePlaces). Costs nothing on a request that did not start CBX.
 *
 * The package appends it to the group `web`, inside Laravel's cookie encryption, which then leaves the
 * cookies of CBX as they are.
 */
class FinishCbxResponse
{
    public function __construct(protected Runner $runner, protected PagePlaces $places)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        return $this->runner->finishResponse($this->places->fill($next($request)));
    }
}
