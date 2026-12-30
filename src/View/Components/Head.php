<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\View\Components;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Rovexo\CbxLaravel\View\PagePlaces;

/**
 * For a page of the application's own that shows a view of CBX, in the head: CBX's styles and scripts for the views the page shows.
 * It prints a mark that is filled when the page is complete (View\PagePlaces says why).
 */
class Head extends Component
{
    public function render(): HtmlString
    {
        return new HtmlString(PagePlaces::HEAD);
    }
}
