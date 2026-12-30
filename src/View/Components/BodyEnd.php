<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\View\Components;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Rovexo\CbxLaravel\View\PagePlaces;

/**
 * For a page of the application's own that shows a view of CBX, in before `</body>`: what CBX's views want at the end of the page.
 * It prints a mark that is filled when the page is complete (View\PagePlaces says why).
 */
class BodyEnd extends Component
{
    public function render(): HtmlString
    {
        return new HtmlString(PagePlaces::BODY_END);
    }
}
