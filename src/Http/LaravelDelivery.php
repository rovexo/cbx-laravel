<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use ConfigboxCurrencyHelper;
use ConfigboxLoginHelper;
use Illuminate\Support\Facades\View as ViewFactory;
use KenedoObserver;
use KText;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\CapturedResponse;
use Rovexo\CbxCore\Framework\Http\CollectedHead;
use Rovexo\CbxCore\Framework\Http\FailureResponse;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\RedirectResponse;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Http\Response;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Mvc\View;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Messages;
use Rovexo\CbxCore\Framework\Platform\ResponseHead;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePage;
use Rovexo\CbxCore\Pricing\Views\BlockCurrenciesView;
use Rovexo\CbxCore\Store\Views\Admin\MainMenuView;
use Rovexo\CbxLaravel\Platform\LaravelMessages;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\HttpFoundation;

/**
 * Turns what CBX answered into a response of Laravel's, so that the application's middleware and its tests
 * see a normal response. A page goes into the layout config/cbx.php names.
 */
class LaravelDelivery implements ResponseDelivery
{
    public function __construct(
        protected Request $request,
        protected StandalonePage $page,
        protected Languages $languages,
        protected ResponseHead $head,
        protected Messages $messages,
        protected HostUsers $users,
    ) {
    }

    /** For code of CBX that delivers by itself; the controller takes toLaravel() */
    public function deliver(Response $response): void
    {
        $this->toLaravel($response)->send();
    }

    public function toLaravel(Response $response): HttpFoundation\Response
    {
        // What CBX said about the answer outside of it (status, "private"): added where the answer does not
        // say it itself
        if ($this->head instanceof CollectedHead) {
            $this->head->applyTo($response);
        }

        if ($response instanceof CapturedResponse && $response->wasStreamed()) {
            // It is out already, status and headers included
            return new SentResponse('', $response->getStatus());
        }

        if ($response instanceof RedirectResponse) {
            $redirect = redirect()->away($response->getUrl(), $response->getStatus(), $response->getHeadersToSend());

            // The message of a redirect is for the visitor's next page
            if ($response->getMessage() !== '') {
                $this->messages->sendSystemMessage($response->getMessage());
            }

            return $redirect;
        }

        if ($response instanceof FileResponse && $response->getPath() !== null) {
            return (new HttpFoundation\BinaryFileResponse($response->getPath(), $response->getStatus(), $response->getHeadersToSend()))->deleteFileAfterSend($response->isTemporary());
        }

        if ($response instanceof FileResponse && $response->getStream() !== null) {
            return new HttpFoundation\StreamedResponse($response->getStream(), $response->getStatus(), $response->getHeadersToSend());
        }

        $body = $response->getBody();

        // A store's observers may change what a page or a task puts out; not a failure, and not an answer
        // that a task made complete by itself
        if (!$response instanceof FailureResponse && !($response instanceof CapturedResponse && $response->isComplete())) {
            KenedoObserver::triggerEvent('onBeforeRender', [&$body]);
        }

        if ($this->isPage($response)) {
            $body = Area::isBackOffice() ? $this->getBackOfficePage($body) : ViewFactory::make(Value::text(config('cbx.layout')), [
                'page' => $this->page,
                'body' => $body,
                'language' => $this->languages->getLanguageTag(),
                'messages' => $this->takeMessages(),
                // Before the layout: the block's view names its script for the head
                'currencies' => $this->getCurrencyBlock($response),
            ])->render();
        }

        return new HttpFoundation\Response($body, $response->getStatus(), $response->getHeadersToSend());
    }

    /**
     * The page for what CBX refused: a screen that is not part of this shop (an add-on it has not, a record that is
     * gone, an address that is no page) or that the person may not open. In the application's layout, in the back
     * office inside the frame, with the way on, and with the status CBX gave. The content is the view
     * `cbx::unavailable`, or the one `cbx.unavailable_view` names.
     *
     * @param int    $status 403, 404 or 410
     * @param string $reason What CBX said about it, for the person ("This record was not found among your sales
     *                       partners."); '' when it said nothing
     */
    public function refuse(int $status, string $reason = ''): HttpFoundation\Response
    {
        $isBackOffice = Area::isBackOffice();
        $title = ($status === 403) ? KText::_('HOST_FORBIDDEN_TITLE', 'You cannot open this page') : KText::_('HOST_UNAVAILABLE_TITLE', 'This page is not available');

        $this->page->title = $title;

        $body = ViewFactory::make(Value::text(config('cbx.unavailable_view', 'cbx::unavailable')), [
            'status' => $status,
            'title' => $title,
            'reason' => \trim($reason),
            'isBackOffice' => $isBackOffice,
            'isSignedIn' => $this->users->isLoggedIn(),
            'shopUrl' => ShopPage::getAddress($this->languages->getLanguageTag()),
            // An old static class of the core: the address of the shop's sign-in has no service yet
            'signInUrl' => $isBackOffice ? '' : Value::text(ConfigboxLoginHelper::getLoginUrl()),
        ])->render();

        return $this->toLaravel((new Response($body, $status, ['Cache-Control' => 'no-store']))->setIndexable(false));
    }

    /**
     * CBX's currency block as CBX prints it: the choice a visitor changes the currency with, and the conversion
     * table where the store shows one. A content management system shows it as a module or a widget beside CBX's
     * pages; here the layout prints it (the part `cbx::parts.currencies`).
     *
     * @return string '' for a store with one currency (there is nothing to choose and nothing to convert), and
     *                for an answer that is the same for everybody: the block is a form with the visitor's token
     */
    protected function getCurrencyBlock(Response $response): string
    {
        if ($response->isPublic()) {
            return '';
        }

        // An old static class of the core: the currencies have no service yet
        if (\count(ConfigboxCurrencyHelper::getCurrencies()) < 2) {
            return '';
        }

        return (string) View::getView(BlockCurrenciesView::class)->getHtml();
    }

    /**
     * A screen of the back office in its layout, with the package's frame around it.
     */
    protected function getBackOfficePage(string $body): string
    {
        $staff = $this->getStaff();

        // Before the layout: the menu's views name styles and scripts for the head
        $frame = ($staff !== null && config('cbx.back_office_frame', true) !== false) ? ['menu' => $this->getMenu()] : null;

        return ViewFactory::make(Value::text(config('cbx.back_office_layout', 'cbx::back-office')), [
            'page' => $this->page,
            'body' => $body,
            'language' => $this->languages->getLanguageTag(),
            'messages' => $this->takeMessages(),
            'siteName' => Value::text(config('app.name')),
            'staff' => $staff,
            'frame' => $frame,
        ])->render();
    }

    /**
     * CBX's menu as CBX prints it, the catalogue's tree included: what it holds is CBX's alone, so an entry a store
     * adds (onConfigboxGetAdminMenu) is in it too.
     */
    protected function getMenu(): string
    {
        return (string) View::getView(MainMenuView::class)->getHtml();
    }

    /**
     * @return array{name: string, securityUrl: string}|null Who is signed in to the back office; null for nobody
     */
    protected function getStaff(): ?array
    {
        if (!$this->users->isLoggedIn()) {
            return null;
        }

        // The staff's own page for their password, passkeys, app and backup codes (StaffSecurityController)
        return ['name' => $this->users->getUserFullName(), 'securityUrl' => route('cbx.staff.security')];
    }

    /**
     * @return list<array{text: string, type: string}>
     */
    protected function takeMessages(): array
    {
        return ($this->messages instanceof LaravelMessages) ? $this->messages->take() : [];
    }

    protected function isPage(Response $response): bool
    {
        return $this->request->getOutputMode() !== Request::OUTPUT_ALONE
            && !($response instanceof CapturedResponse && $response->isComplete())
            && \in_array($response->getMimeType(), ['', 'text/html'], true);
    }
}
