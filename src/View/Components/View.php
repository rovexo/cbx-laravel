<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\View\Components;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Rovexo\CbxLaravel\Http\CbxController;

/**
 * A view of CBX in a page of the application's own:
 *
 *     <x-cbx::view name="productlist" :values="['list_id' => 3]" />
 *
 * The page needs `<x-cbx::head />` in its head and `<x-cbx::body-end />` before `</body>` for the view's styles
 * and scripts, wherever in the template the view stands. It speaks the application's locale where the store
 * has that language (Platform\LaravelLanguages).
 */
class View extends Component
{
    /**
     * @param string               $name   The view: productlist, cart, configuratorpage, ...
     * @param array<string, mixed> $values Request values for this view only: ['list_id' => 3]. A value the view has a
     *                                     setter for is given to it, as the view's controller would (CbxController::embed())
     */
    public function __construct(public string $name, public array $values = [])
    {
    }

    public function render(): HtmlString
    {
        // Never a redirect and never the end of the request: what the view answered instead of HTML is not shown
        return new HtmlString($this->getController()->embed($this->name, $this->values)->getBody());
    }

    protected function getController(): CbxController
    {
        return app(CbxController::class);
    }
}
