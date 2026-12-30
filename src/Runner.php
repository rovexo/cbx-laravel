<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel;

use Illuminate\Cookie\Middleware\EncryptCookies;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\HostAccountSync;
use Rovexo\CbxCore\Framework\Http\CollectedCookies;
use Rovexo\CbxCore\Framework\Http\Cookies;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxCore\Framework\Updates\Updates;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Starts CBX when a request of the application needs it, and lets go of the request afterwards.
 *
 * CBX is not started with the application: a request that shows nothing of CBX pays nothing for it.
 * One object per application (a singleton); what it keeps of a request is dropped in endRequest().
 */
class Runner
{
    protected bool $inRequest = false;

    /** Whether CBX was started as the console's command since the last endWork() */
    protected bool $inConsole = false;

    public function __construct(protected LaravelHost $host)
    {
    }

    /**
     * Whether CBX was started for the request that is being answered.
     */
    public function isInRequest(): bool
    {
        return $this->inRequest;
    }

    /**
     * Starts CBX for a visitor's request and hands it the request as the visitor sent it. A second call
     * in the same request gives the same request.
     *
     * CBX may run already when the controller comes to its address: an event of the application started it
     * before (start(): the account's model was saved on the first request after a sign-in, say). What the
     * address means is told to that request then; without it CBX would be asked for nothing and answer with
     * an empty page.
     *
     * @param array<string, string> $route What the address means, in the words of CBX (view, controller, task)
     */
    public function beginRequest(array $route = []): Request
    {
        if ($this->inRequest) {
            $request = Cbx::get(Request::class);
            \assert($request instanceof Request);

            foreach ($route as $name => $value) {
                $request->set($name, $value, Request::FROM_QUERY);
            }

            return $request;
        }

        // A visitor's request: no console, nobody trusted, and updates of the database are a step of the deployment
        Runtime::declare(console: false, trusted: false);
        Runtime::applyUpdatesAtBoot(false);
        Cbx::boot($this->host);
        $this->tellWhetherUpToDate();

        // PHP's own arrays, not Laravel's request: Laravel trims texts, makes empty ones null and empties
        // the cookies it did not encrypt itself
        $request = new Request($route + $_GET, $_POST, $_SERVER, $_COOKIE, $_FILES);
        Cbx::container()->set(Request::class, $request);
        $this->inRequest = true;

        return $request;
    }

    /**
     * Tells CBX that its database is at the version of its files, when it is. CBX remembers across requests which
     * tables and columns there are only once somebody has said so; where it applies updates at its start that is
     * said there, and here they are a step of the deployment, so that every page would ask the database again.
     * The question is one statement (Updates::confirmUpToDate()), which tells the rest of the request by itself.
     * While updates are pending or one has failed nothing is said, and CBX looks each time, as before.
     */
    protected function tellWhetherUpToDate(): void
    {
        Cbx::get(Updates::class)->confirmUpToDate();
    }

    /**
     * What a command or a job of the application is to CBX: a command of the store, trusted as one. Updates of the
     * database stay a step of the deployment here too (cbx:host:install, the end of php artisan migrate): a command
     * that starts CBX does not apply them on the way. Also for the scheduler's entry (CbxServiceProvider), so that
     * there is one place that says it.
     */
    public function declareCommand(): void
    {
        Runtime::declare(console: true, trusted: true);
        Runtime::applyUpdatesAtBoot(false);
    }

    /**
     * Starts CBX for code outside of its own addresses (a model event, a job): as a command of the store
     * in the console, as a visitor's request elsewhere. Does nothing when CBX runs already.
     */
    public function start(): void
    {
        if ($this->inRequest) {
            return;
        }

        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            $this->declareCommand();
            Cbx::boot($this->host);
            $this->inConsole = true;

            return;
        }

        $this->beginRequest();
    }

    /**
     * Makes CBX's session follow who is signed in at Laravel: the customer of the user that signed in at the
     * application's own form, a guest again after signing out there. For the start of a storefront request.
     *
     * @return string|null An address to send the browser to instead of answering (CBX signed a suspended account out)
     */
    public function followAccount(): ?string
    {
        // A browser that sent no cookie has neither a sign-in nor a customer to let go of, and gets no session for asking
        if (!$this->inRequest || $_COOKIE === []) {
            return null;
        }

        $sync = Cbx::get(HostAccountSync::class);
        \assert($sync instanceof HostAccountSync);
        $sync->sync();

        return $sync->getPageToAskAgain();
    }

    /**
     * The last step before a response leaves that CBX had a part in: CBX's session is written and its
     * cookies go into the response. Calling it again for the same request adds nothing.
     *
     * The session first: after a form that redirects, the browser's next request can arrive before
     * endRequest() has run, and would read the session from before.
     */
    public function finishResponse(Response $response): Response
    {
        if (!$this->inRequest) {
            return $response;
        }

        $made = Cbx::container()->getSharedReference();
        $session = $made[Session::class] ?? null;

        // Only a session the request asked for: none is made to be stored
        if ($session instanceof Session) {
            $session->store();
        }

        $cookies = $made[Cookies::class] ?? null;

        foreach (($cookies instanceof CollectedCookies) ? $cookies->take() : [] as $cookie) {
            // CBX reads its cookies as the browser sends them: Laravel must not encrypt them
            EncryptCookies::except($cookie->name);

            $response->headers->setCookie(new Cookie(
                $cookie->name,
                $cookie->value,
                $cookie->expires,
                $cookie->path,
                ($cookie->domain !== '') ? $cookie->domain : null,
                $cookie->secure,
                $cookie->httpOnly,
                false,
                match (\strtolower($cookie->sameSite)) {
                    'strict' => 'strict',
                    'none' => 'none',
                    '' => null,
                    default => 'lax',
                },
            ));
        }

        return $response;
    }

    /**
     * After the answer was sent: the work CBX kept for then (mails of an order, the search index), and
     * nothing of this request stays for the next one of the process.
     */
    public function endRequest(): void
    {
        if (!$this->inRequest) {
            return;
        }

        $this->inRequest = false;
        Cbx::get(Kernel::class)->forgetRequest();
    }

    /**
     * Lets go of what CBX kept for one piece of work in a process that lives on: a job of a queue worker. Without
     * it the worker's next job would read what the last one remembered (the session, records, cache entries another
     * process has replaced since). A command that runs once and ends needs none of it.
     */
    public function endWork(): void
    {
        if ($this->inRequest) {
            $this->endRequest();

            return;
        }

        if ($this->inConsole) {
            $this->inConsole = false;
            Cbx::get(Kernel::class)->forgetRequest();
        }
    }
}
