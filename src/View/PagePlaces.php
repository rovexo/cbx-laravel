<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\View;

use Illuminate\Support\Facades\View;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage;
use Rovexo\CbxLaravel\Runner;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two places of an application's own page where CBX's styles and scripts go: `<x-cbx::head />` in the
 * head, `<x-cbx::body-end />` before `</body>`. A view of CBX says what it needs while it is made, and a
 * template is written from top to bottom: the head would be printed before the view has spoken. So the two
 * tags print a mark, and the mark is filled when the page is complete (Http\Middleware\FinishCbxResponse).
 *
 * On a page that showed no view of CBX the marks stay, as the HTML comments they are.
 */
class PagePlaces
{
    public const HEAD = '<!--cbx:head-->';

    public const BODY_END = '<!--cbx:body-end-->';

    public function __construct(protected Runner $runner)
    {
    }

    /**
     * Fills the marks of a page that CBX had a part in. The page's title, description and canonical address
     * stay the application's: only styles and scripts are added (the part `cbx::parts.assets`).
     */
    public function fill(Response $response): Response
    {
        if (!$this->runner->isInRequest()) {
            return $response;
        }

        $content = $response->getContent();

        if (!\is_string($content) || (!\str_contains($content, self::HEAD) && !\str_contains($content, self::BODY_END))) {
            return $response;
        }

        $page = Cbx::get(StandalonePage::class);

        $response->setContent(\str_replace(
            [self::HEAD, self::BODY_END],
            [View::make('cbx::parts.assets', ['page' => $page])->render(), View::make('cbx::parts.body-end', ['page' => $page])->render()],
            $content,
        ));

        return $response;
    }
}
