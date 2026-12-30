<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use Closure;
use Illuminate\Http\Request as LaravelRequest;
use Illuminate\Support\Str;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxCore\Framework\Http\PageAddresses;
use Rovexo\CbxCore\Framework\Http\Request as CbxRequest;
use Rovexo\CbxCore\Framework\Http\Response as CbxResponse;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Mvc\View as CbxView;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\Support\CbxFiles;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The one controller behind the addresses of CBX: it says in CBX's words what an address means, lets CBX
 * answer and hands the answer to Laravel.
 */
class CbxController
{
    public function __construct(protected Runner $runner)
    {
    }

    /**
     * A page of the shop: /shop?view=cart. Without a view it is the store's main list of products.
     */
    public function page(): Response
    {
        $address = $this->getAddressWithLanguageInPath();

        if ($address !== '') {
            return redirect()->to($address, 301);
        }

        if ($this->isListWithoutItsId()) {
            // The store's main list is the shop's first page: one address for it, in the page's language
            return redirect()->to(request()->getBaseUrl() . ShopPage::getAddress(AddressLanguage::getTagOfPath()), 301);
        }

        if (isset($_GET['view']) || isset($_GET['controller'])) {
            $address = $this->getReadableAddress();

            return ($address !== '') ? $this->runner->finishResponse(redirect()->to($address, 301)) : $this->answer([]);
        }

        // The view first: the request is made once, and which list it is can only be asked with CBX started
        $request = $this->runner->beginRequest(['option' => 'com_configbox', 'view' => 'productlist']);
        $listId = $this->getMainListId();

        if ($listId > 0) {
            $request->set('list_id', $listId, CbxRequest::FROM_QUERY);
        }

        return $this->answer(['view' => 'productlist']);
    }

    /**
     * Whether the request asks for "the product list" without saying which: view=productlist, or the name the
     * view had before (view=productlisting, in old links and bookmarks), and no list_id. A content management
     * system answers such a link with the page of its menu; here the store's main list is that page.
     */
    protected function isListWithoutItsId(): bool
    {
        $request = request();
        $view = $request->query('view');

        return \is_string($view) && \in_array(\strtolower($view), ['productlist', 'productlisting'], true)
            && $request->isMethodSafe()
            && !$request->ajax()
            && $request->query('controller') === null
            && $request->query('task') === null
            && Value::int($request->query('list_id') ?? $request->query('listing_id') ?? 0) <= 0;
    }

    /**
     * A page of the shop by its words: /shop/belt-conveyor/dimensions, /de/shop/kasse/zahlung/9. CBX reads the
     * path in the language of the address. A path that is not the page's own in that language (a word the
     * product had before, the English word under German) is sent on to the page's address when the request reads;
     * a request that writes is answered where it is, a redirect would lose what it carries.
     */
    public function pageByPath(string $path): Response
    {
        $address = $this->getAddressWithLanguageInPath($path);

        if ($address !== '') {
            return redirect()->to($address, 301);
        }

        $cbxRequest = $this->runner->beginRequest(['option' => 'com_configbox']);
        $languageTag = (string) Cbx::get(Languages::class)->getLanguageTag();
        $read = Cbx::get(PageAddresses::class)->read($path, $languageTag);

        if ($read === null || $read->parameters === []) {
            return $this->refuse(404, $cbxRequest);
        }

        $request = request();

        if ($read->movedTo !== null && $request->isMethodSafe()) {
            return $this->runner->finishResponse(redirect()->to($request->getBaseUrl() . ShopPage::getAddress($languageTag, $read->movedTo, $this->getQueryToKeep()), 301));
        }

        foreach ($read->parameters as $name => $value) {
            $cbxRequest->set($name, $value, CbxRequest::FROM_QUERY);
        }

        // For the application's layout: which page this is (Http\ShopPage)
        $request->attributes->set(ShopPage::ATTRIBUTE, $read->parameters);

        $response = $this->answer([]);

        // The record of this address is not shown any more
        if ($read->isGone && $response->getStatusCode() === 200) {
            $response->setStatusCode(410);
        }

        return $response;
    }

    /**
     * Where a page is that was asked by its plain address (/shop?view=cart), when the shop's addresses are made
     * of words: /shop/cart. Links of the application's own menus, old links and those of other programs arrive
     * like this. Only a page that is read: a task, a script's request and a view without words stay where they are.
     *
     * @return string '' when the request stays where it is
     */
    protected function getReadableAddress(): string
    {
        $request = request();

        if (!ShopPage::isReadable() || !$request->isMethod('GET') || $request->ajax() || !\is_string($request->query('view'))) {
            return '';
        }

        $this->runner->beginRequest(['option' => 'com_configbox']);

        $languageTag = (string) Cbx::get(Languages::class)->getLanguageTag();
        $query = $this->getQueryToKeep();
        $written = Cbx::get(PageAddresses::class)->write('index.php?' . \http_build_query($query, '', '&', PHP_QUERY_RFC3986), $languageTag);

        return ($written === null) ? '' : $request->getBaseUrl() . ShopPage::getAddress($languageTag, $written->path, $written->query);
    }

    /**
     * @return array<array-key, mixed> The request's query without what the address itself says already
     */
    protected function getQueryToKeep(): array
    {
        $query = request()->query();
        unset($query['lang'], $query['option']);

        return $query;
    }

    /**
     * Where a page is that was asked with its language in the query (/shop?lang=de&view=cart), when the shop's
     * addresses name the language in their path: /de/shop?view=cart. Old links and those of other programs
     * arrive like this. Only a request that reads is sent on; one that writes is answered where it is.
     *
     * @return string '' when the request stays where it is
     */
    protected function getAddressWithLanguageInPath(string $path = ''): string
    {
        $request = request();
        $named = $request->query('lang');

        if (!AddressLanguage::isInPath() || !\is_string($named) || !$request->isMethod('GET') || $request->ajax()) {
            return '';
        }

        $languageTag = AddressLanguage::getTagOf($named);

        if ($languageTag === '' || $languageTag === AddressLanguage::getTagOfPath()) {
            return '';
        }

        $query = $request->query();
        unset($query['lang']);

        return $request->getBaseUrl() . ShopPage::getAddress($languageTag, $path, $query);
    }

    /**
     * A screen of the back office, or what one of its scripts asks: /cbx-admin?controller=adminproducts. Without
     * a controller it is the dashboard. The middleware EnterBackOffice has made sure that somebody of the staff
     * is signed in; CBX checks the screen and the task for their rights.
     */
    public function backOffice(): Response
    {
        return $this->answer((isset($_GET['view']) || isset($_GET['controller']) || isset($_POST['controller'])) ? [] : ['controller' => 'admindashboard']);
    }

    /**
     * The list of products that /shop shows: the store's list for "continue shopping", else the published
     * list with the most products. CBX has to be started.
     *
     * @return int 0 when the store has no published list
     */
    protected function getMainListId(): int
    {
        // An old static class of the core: the lookup has no service yet
        return (int) \ConfigboxStorefrontCatalogHelper::getMainListId();
    }

    /**
     * The addresses under /cbx-api (XHR of the pages, the HTTP API, MCP, payment notifications), and
     * /llms.txt and /.well-known/... at the root of the website. They answer alone, without the page around.
     */
    public function endpoint(LaravelRequest $request): Response
    {
        // The language's word in front (/de/cbx-api/...) is the route's to read, not the core's. A document
        // at an address of its own (the routes of EndpointAddresses::DOCUMENTS) has no such word.
        $isEndpoint = \str_starts_with((string) $request->route()?->getName(), 'cbx.endpoint');
        $rest = $request->route('rest');
        $path = $isEndpoint ? EndpointAddresses::FIRST_WORD . '/' . (\is_string($rest) ? $rest : '') : $request->path();

        $route = (new EndpointAddresses())->read($path);
        abort_if($route === null, 404);

        return $this->answer($route);
    }

    /**
     * A view of CBX for a page of the application's own, from one of its controllers:
     *
     *     $list = app(CbxController::class)->embed('productlist', ['list_id' => 3]);
     *
     * It never redirects and never ends the request: the Response says what the view wanted instead.
     * The middleware FinishCbxResponse (in the group `web`) stores CBX's session and adds its cookies
     * to the page the application answers with.
     *
     * A view is told which record it shows by its controller, which is not asked here. So each value the view
     * has a setter for is given to it: `list_id` to setListId(), `page_id` to setPageId(), `prod_id` to
     * setProductId(). `$prepare` does it your way instead: it gets the view before it is shown.
     *
     * @param array<string, mixed>              $values  Request values for this view only
     * @param (Closure(CbxView): mixed)|null $prepare
     */
    public function embed(string $view, array $values = [], ?Closure $prepare = null): CbxResponse
    {
        $this->runner->beginRequest();

        return Cbx::get(Kernel::class)->renderView($view, $values, $prepare ?? $this->getSetterCalls($values));
    }

    /**
     * What a view's controller does before it shows the view: the record it is about, from the request's values.
     *
     * @param array<string, mixed> $values
     * @return Closure(CbxView): void
     */
    protected function getSetterCalls(array $values): Closure
    {
        return static function (CbxView $view) use ($values): void {
            foreach ($values as $name => $value) {
                // CBX's request says prod_id, its views say setProductId()
                $setter = 'set' . Str::studly(($name === 'prod_id') ? 'product_id' : $name);

                if (\is_scalar($value) && \method_exists($view, $setter)) {
                    $view->{$setter}($value);
                }
            }
        };
    }

    /**
     * What CBX refused: a page that is not there or not allowed gets the package's page for it, in the
     * application's layout (LaravelDelivery::refuse()). Everything else (what a script asked for, an answer that
     * stands alone, another status) is Laravel's own answer for that status, for the application's error handling.
     *
     * @param string $reason What CBX said about it, for the person; '' when it said nothing
     */
    protected function refuse(int $status, CbxRequest $cbxRequest, string $reason = ''): Response
    {
        $this->speakPagesLanguage();

        $request = request();
        $delivery = Cbx::get(ResponseDelivery::class);
        $isPage = $cbxRequest->getOutputMode() !== CbxRequest::OUTPUT_ALONE
            && !$request->ajax()
            && !$request->expectsJson()
            && $request->routeIs('cbx.storefront', 'cbx.storefront.*', 'cbx.back-office');

        if (!$isPage || !$delivery instanceof LaravelDelivery || !\in_array($status, [403, 404, 410], true)) {
            abort($status);
        }

        try {
            return $this->runner->finishResponse($delivery->refuse($status, $reason));
        } catch (Throwable) {
            abort($status);
        }
    }

    /**
     * The application speaks the language of CBX's page from here on: the texts of its layout, its dates, the
     * mails its listeners send (Http\ApplicationLocale; `locale.follow` in config/cbx.php). CBX has to be started.
     */
    protected function speakPagesLanguage(): void
    {
        app(ApplicationLocale::class)->follow((string) Cbx::get(Languages::class)->getLanguageTag());
    }

    /**
     * Whether an exception with a code like 404 is CBX refusing the page. It is when CBX or the store's
     * customization raised it, or the framework did (abort()). The same code on an exception of a library is the
     * answer some other server gave (a payment provider's 404, a carrier's 429): a fault, which Laravel reports
     * and shows as one, and no "page not found" for the shopper.
     */
    protected function isRefusalOfCbx(Throwable $failure): bool
    {
        if ($failure instanceof HttpExceptionInterface) {
            return true;
        }

        $class = $failure::class;

        return \str_starts_with($class, 'Rovexo\\CbxCore\\')
            || \str_starts_with($class, 'CbxCustom\\')
            || app(CbxFiles::class)->has($failure->getFile());
    }

    /**
     * @param array<string, string> $route
     */
    protected function answer(array $route): Response
    {
        $request = $this->runner->beginRequest(['option' => 'com_configbox'] + $route);
        $this->speakPagesLanguage();

        // With Laravel's session (the group `web`): who signed in or out at the application since the last request
        if (request()->hasSession()) {
            $again = $this->runner->followAccount();

            if ($again !== null) {
                return $this->runner->finishResponse(redirect()->away($again));
            }
        }

        try {
            $response = Cbx::get(Kernel::class)->handle($request);
        } catch (Throwable $failure) {
            // The code says how a page failed: 404 not there, 403 not allowed
            $status = (int) $failure->getCode();

            if ($status >= 400 && $status < 500 && $this->isRefusalOfCbx($failure)) {
                // What a class of the framework says is for developers; what CBX says is written for the person
                return $this->refuse($status, $request, ($failure instanceof HttpExceptionInterface) ? '' : $failure->getMessage());
            }

            throw $failure;
        }

        $delivery = Cbx::get(ResponseDelivery::class);
        \assert($delivery instanceof LaravelDelivery);

        return $this->runner->finishResponse($delivery->toLaravel($response));
    }
}
