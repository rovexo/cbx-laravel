<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use ConfigboxRateLimitHelper;
use ConfigboxSignInLockout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\View as ViewFactory;
use KText;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorUses;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\SignInHelp;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\PendingSignIns;
use Rovexo\CbxCore\Customer\AccountSecurity\SecondStep;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Customer\SignIn\PasswordSignIns;
use Rovexo\CbxCore\Customer\SignIn\SignInCompletion;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\HttpFoundation\Response;

/**
 * The staff's sign-in page of the back office, and the way out of it.
 *
 * Everything is checked by CBX's own sign-in services, so the page behaves like the shop's sign-in: the limit on
 * tries, the lock after wrong passwords, the refusal of a suspended account (PasswordSignIns), the second step with
 * a code of the authenticator app, a backup code or a passkey (SecondStep), signing in with a passkey alone, and
 * asking for help when none of these is left (SignInHelp). The page is drawn by the server in each state; only the
 * passkey needs the browser's script.
 *
 * Only somebody who works in the back office is signed in here: for everybody else the password is never looked
 * at, and the answer is the one for a wrong password, so that the page tells nobody who is staff.
 *
 * The forms carry Laravel's own token (`_token`); CBX's token is for CBX's forms.
 */
class StaffSignInController
{
    public function __construct(protected Runner $runner)
    {
    }

    /**
     * The page: the password's form, the second step where a sign-in waits for it, or, for somebody signed in
     * with an account that does not work here (a customer), who they are and the ways on.
     */
    public function show(Request $request): Response
    {
        $this->runner->beginRequest();

        if ($this->staff()->getBackOfficeUserId() > 0) {
            return $this->runner->finishResponse(redirect()->to($this->getReturnAddress($request)));
        }

        $pending = $this->pending()->get();

        if ($pending !== null) {
            return $this->getStepPage($request, $pending, (string) $request->query('way', ''));
        }

        $users = $this->users();
        $otherAccount = $users->isLoggedIn() ? $users->getUserFullName() : '';

        return $this->getPage($request, ($otherAccount !== '') ? 'other' : 'password', ['otherAccount' => $otherAccount], ($otherAccount !== '') ? 403 : 200);
    }

    public function signIn(Request $request): Response
    {
        $this->runner->beginRequest();
        $this->pending()->clear();

        $name = \trim(Value::text($request->input('username', '')));
        $password = Value::text($request->input('password', ''));
        $accountId = $this->getStaffAccountId($name);

        $outcome = ($accountId > 0 && $password !== '') ? $this->passwords()->attempt($name, $password) : $this->refuse($password);

        if ($outcome === PasswordSignIns::OK) {
            return $this->runner->finishResponse(redirect()->to($this->getReturnAddress($request)));
        }

        if ($outcome === PasswordSignIns::SECOND_STEP && ($pending = $this->pending()->get()) !== null) {
            return $this->getStepPage($request, $pending, '');
        }

        [$message, $status, $kind] = $this->getAnswer($outcome);

        return $this->getPage($request, 'password', ['message' => $message, 'messageKind' => $kind], $status);
    }

    /**
     * The second step of the sign-in that waits: a code of the app, a backup code, or what the browser answered for
     * a passkey (fields way and code or response).
     */
    public function confirm(Request $request): Response
    {
        $this->runner->beginRequest();

        $way = Value::text($request->input('way', 'authenticator'));
        $pending = $this->pending()->get();
        $value = ($way === 'passkey') ? Value::text($request->input('response', '')) : \trim(Value::text($request->input('code', '')));

        $step = Cbx::get(SecondStep::class);
        \assert($step instanceof SecondStep);
        $result = $step->check($way, $value);

        if ($result === SecondStep::EXPIRED || $pending === null) {
            return $this->getPage($request, 'password', ['message' => KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'), 'messageKind' => 'warning'], 401);
        }

        if ($result === SecondStep::LOCKED) {
            return $this->getPage($request, 'password', ['message' => KText::_('LOGIN_SECOND_STEP_LOCKED', 'Too many wrong codes. Please sign in again in a few minutes.'), 'messageKind' => 'warning'], 429);
        }

        if ($result !== SecondStep::OK) {
            $message = ($way === 'passkey')
                ? KText::_('LOGIN_SECOND_STEP_PASSKEY_FAILED', 'The passkey was not accepted. Please try again or use a code.')
                : KText::_('LOGIN_SECOND_STEP_WRONG_CODE', 'That code is not right. Please check it and try again.');

            return $this->getStepPage($request, $pending, $way, $message, 401);
        }

        $accountId = Value::int($pending['platformUserId']);
        $completion = Cbx::get(SignInCompletion::class);
        \assert($completion instanceof SignInCompletion);

        if (!$completion->completePending(true)) {
            return $this->getPage($request, 'password', ['message' => KText::_('HOST_SIGNIN_WRONG', 'The e-mail address or the password is not right.')], 401);
        }

        return $this->finishSignIn($request, $accountId, ($way === 'passkey') ? $value : '');
    }

    /**
     * The passkey's question for the browser, as JSON {options}: for the second step of the sign-in that waits, or,
     * with a username, for signing in with the passkey alone. One answer whether the name is unknown, is no staff
     * or has no passkey.
     */
    public function passkeyOptions(Request $request): JsonResponse
    {
        $this->runner->beginRequest();

        $session = $this->session();
        $session->delete(PendingSignIns::PASSKEY_SESSION_KEY);
        $pending = $this->pending()->get();
        $name = \trim(Value::text($request->input('username', '')));
        if ($pending !== null && $name === '') {
            $options = $this->getPasskeyOptions(Value::int($pending['platformUserId']));

            return $this->json(($options !== '') ? ['options' => $options] : ['message' => KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.')], ($options !== '') ? 200 : 401);
        }

        $limit = ConfigboxRateLimitHelper::hit('signin');

        if (empty($limit['allowed'])) {
            return $this->json(['message' => KText::_('LOGIN_TOO_MANY_ATTEMPTS', 'Too many sign-in attempts. Please wait a few minutes and try again.')], 429);
        }

        if ($name === '') {
            return $this->json(['message' => KText::_('LOGIN_PASSKEY_ENTER_EMAIL', 'Enter your e-mail address first, then choose to sign in with a passkey.')], 422);
        }

        $accountId = $this->getStaffAccountId($name);
        $options = ($accountId > 0) ? $this->getPasskeyOptions($accountId) : '';

        if ($options === '') {
            return $this->json(['message' => KText::_('LOGIN_PASSKEY_NONE', 'There is no passkey for this e-mail address. Please sign in with your password.')], 404);
        }

        $session->set(PendingSignIns::PASSKEY_SESSION_KEY, ['platformUserId' => (string) $accountId, 'cbUserId' => 0, 'expires' => \time() + PendingSignIns::SECONDS]);

        return $this->json(['options' => $options], 200);
    }

    /**
     * Signing in with a passkey alone: it counts as both steps (field response).
     */
    public function passkey(Request $request): Response
    {
        $this->runner->beginRequest();

        $session = $this->session();
        $started = $session->get(PendingSignIns::PASSKEY_SESSION_KEY);
        $session->delete(PendingSignIns::PASSKEY_SESSION_KEY);

        if (!\is_array($started) || empty($started['platformUserId']) || Value::int($started['expires'] ?? 0) < \time()) {
            return $this->getPage($request, 'password', ['message' => KText::_('LOGIN_PASSKEY_EXPIRED', 'The passkey sign-in took too long. Please try again.'), 'messageKind' => 'warning'], 401);
        }

        $accountId = Value::int($started['platformUserId']);
        $response = Value::text($request->input('response', ''));
        $limit = ConfigboxRateLimitHelper::hit('signin_second_step', 'account:' . $accountId);
        $factors = Cbx::get(HostFactors::class);
        $completion = Cbx::get(SignInCompletion::class);
        $suspended = Cbx::get(SuspendedAccounts::class);
        \assert($factors instanceof HostFactors && $completion instanceof SignInCompletion && $suspended instanceof SuspendedAccounts);

        if (empty($limit['allowed']) || $this->staff()->isPlatformBackOfficeUser($accountId) !== true || !$factors->checkPasskey($accountId, $response)) {
            return $this->getPage($request, 'password', ['message' => KText::_('LOGIN_PASSKEY_FAILED', 'The passkey was not accepted. Please try again or sign in with your password.')], 401);
        }

        if ($suspended->isAccountSuspended($accountId)) {
            return $this->getPage($request, 'password', ['message' => $suspended->getMessage()], 403);
        }

        $this->pending()->clear();

        if (!$completion->complete($accountId, 0, false, true)) {
            return $this->getPage($request, 'password', ['message' => KText::_('HOST_SIGNIN_WRONG', 'The e-mail address or the password is not right.')], 401);
        }

        return $this->finishSignIn($request, $accountId, $response);
    }

    /**
     * "I have none of these any more", at the second step: what happened, and the request for help.
     */
    public function help(Request $request): Response
    {
        $this->runner->beginRequest();
        $pending = $this->pending()->get();

        if ($pending === null) {
            return $this->getPage($request, 'password', ['message' => KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'), 'messageKind' => 'warning'], 401);
        }

        if (!$request->isMethod('POST')) {
            return $this->getPage($request, 'help', ['storeName' => $this->getStoreName()], 200);
        }

        $help = Cbx::get(SignInHelp::class);
        \assert($help instanceof SignInHelp);
        $help->ask(Value::int($pending['platformUserId']), Value::text($request->input('what', '')) === 'stolen');
        $this->pending()->clear();

        return $this->getPage($request, 'asked', [], 200);
    }

    /**
     * "Back to sign in" from the second step: the sign-in that waits is dropped.
     */
    public function cancel(): Response
    {
        $this->runner->beginRequest();
        $this->pending()->clear();
        $this->session()->delete(PendingSignIns::PASSKEY_SESSION_KEY);

        return $this->runner->finishResponse(redirect()->route('cbx.staff.sign-in'));
    }

    public function signOut(): Response
    {
        $this->runner->beginRequest();
        $this->users()->logout();

        return $this->runner->finishResponse(redirect()->route('cbx.staff.sign-in'));
    }

    /**
     * The question a passkey of the account answers; '' when it has none or the host keeps no passkeys.
     */
    protected function getPasskeyOptions(int $accountId): string
    {
        if (!Cbx::container()->has(AccountSecurity::class)) {
            return '';
        }

        $security = Cbx::get(AccountSecurity::class);
        \assert($security instanceof AccountSecurity);

        return $security->getPasskeySignInOptions($accountId);
    }

    /**
     * The account of a name when it works in the back office, else 0.
     */
    protected function getStaffAccountId(string $name): int
    {
        $accountId = ($name !== '') ? $this->users()->getUserIdByUsername($name) : 0;

        return ($accountId > 0 && $this->staff()->isPlatformBackOfficeUser($accountId) === true) ? $accountId : 0;
    }

    /**
     * A name that is no account of the staff. The try counts towards the limit of the visitor's address and takes
     * as long as a real check, so neither the answer nor its time tells which names are staff: the password is
     * hashed the way a new one would be, and the hash is thrown away.
     */
    protected function refuse(string $password): string
    {
        $limit = ConfigboxRateLimitHelper::hit('signin');

        try {
            Hash::make($password);
        } catch (\Throwable) {
            // A hasher refuses what it would never accept (a NUL byte, too many characters): nothing to spend
        }

        return empty($limit['allowed']) ? PasswordSignIns::LIMITED : PasswordSignIns::FAILED;
    }

    /**
     * What the page says to a password that did not get through, the HTTP status and the kind of message.
     *
     * @return array{string, int, string}
     */
    protected function getAnswer(string $outcome): array
    {
        if ($outcome === PasswordSignIns::LIMITED) {
            return [KText::_('LOGIN_TOO_MANY_ATTEMPTS', 'Too many sign-in attempts. Please wait a few minutes and try again.'), 429, 'warning'];
        }

        if ($outcome === PasswordSignIns::LOCKED) {
            return [(string) ConfigboxSignInLockout::getLockedMessage(), 429, 'warning'];
        }

        if ($outcome === PasswordSignIns::SUSPENDED) {
            $suspended = Cbx::get(SuspendedAccounts::class);
            \assert($suspended instanceof SuspendedAccounts);

            return [$suspended->getMessage(), 403, 'error'];
        }

        return [KText::_('HOST_SIGNIN_WRONG', 'The e-mail address or the password is not right.'), 401, 'error'];
    }

    /**
     * After the last check passed: the use of a passkey is noted, an open request for help is done with (unless the
     * device was stolen: this may be the thief), and the person goes where they wanted to.
     */
    protected function finishSignIn(Request $request, int $accountId, string $passkeyResponse): Response
    {
        if ($passkeyResponse !== '') {
            $answer = \json_decode((string) \base64_decode($passkeyResponse, true), true);

            if (\is_array($answer) && !empty($answer['rawId']) && \is_string($answer['rawId'])) {
                $uses = Cbx::get(FactorUses::class);
                \assert($uses instanceof FactorUses);
                $uses->record($accountId, 'passkey:' . $answer['rawId']);
            }
        }

        $resets = Cbx::get(OpenResets::class);
        \assert($resets instanceof OpenResets);
        $resets->finishUnlessStolen($accountId);

        return $this->runner->finishResponse(redirect()->to($this->getReturnAddress($request)));
    }

    /**
     * The second step's page for the sign-in that waits.
     *
     * @param array<array-key, mixed> $pending
     * @param string $way The way the person chose; '' or one the account has not: the account's first
     */
    protected function getStepPage(Request $request, array $pending, string $way, string $message = '', int $status = 200): Response
    {
        $step = Cbx::get(SecondStep::class);
        \assert($step instanceof SecondStep);
        $ways = \array_values(\array_intersect($step->getMethods(Value::int($pending['platformUserId'])), ['authenticator', 'passkey', 'backup_code']));

        if ($ways === []) {
            // Nothing this page can check (the factors were removed meanwhile): the password starts again
            $this->pending()->clear();

            return $this->getPage($request, 'password', ['message' => KText::_('LOGIN_SECOND_STEP_EXPIRED', 'Your sign-in took too long. Please sign in again.'), 'messageKind' => 'warning'], 401);
        }

        return $this->getPage($request, 'step', ['way' => \in_array($way, $ways, true) ? $way : $ways[0], 'ways' => $ways, 'message' => $message], $status);
    }

    /**
     * @param string $state password | step | help | asked | other
     * @param array<string, mixed> $data
     */
    protected function getPage(Request $request, string $state, array $data, int $status): Response
    {
        $languages = Cbx::get(Languages::class);
        \assert($languages instanceof Languages);
        $public = \trim(Value::text(config('cbx.public_dir')), '/');

        $page = ViewFactory::make(Value::text(config('cbx.staff_sign_in_view', 'cbx::staff-sign-in')), $data + [
            'state' => $state,
            'language' => $languages->getLanguageTag(),
            'siteName' => Value::text(config('app.name')),
            'message' => '',
            'messageKind' => 'error',
            'username' => Value::text($request->input('username', '')),
            'return' => $this->getReturnAddress($request),
            'otherAccount' => '',
            'forgotUrl' => $this->getForgotAddress(),
            'shopUrl' => route('cbx.storefront'),
            'passkeysUrl' => asset($public . '/assets/javascript/passkeys.js'),
            'way' => '',
            'ways' => [],
            'storeName' => '',
        ])->render();

        return $this->runner->finishResponse(response($page, $status, ['Cache-Control' => 'no-store']));
    }

    /**
     * @param array<string, string> $data
     */
    protected function json(array $data, int $status): JsonResponse
    {
        $response = response()->json($data, $status, ['Cache-Control' => 'no-store']);
        $this->runner->finishResponse($response);

        return $response;
    }

    /**
     * Whom the page tells to ask for help: the store, by its name.
     */
    protected function getStoreName(): string
    {
        $settings = Cbx::get(HostSettings::class);
        \assert($settings instanceof HostSettings);

        return $settings->getSiteName();
    }

    /**
     * Where "Forgot your password?" leads: the shop's sign-in page, which sends the code for a new password.
     */
    protected function getForgotAddress(): string
    {
        return route('cbx.storefront', ['view' => 'user', 'layout' => 'login']);
    }

    /**
     * Where to go after signing in: an address of the back office on this website, never one somebody else names.
     */
    protected function getReturnAddress(Request $request): string
    {
        $home = Area::getBackOfficePath();
        $wanted = Value::text($request->input('return', ''));

        $isOurs = \preg_match('#^' . \preg_quote($home, '#') . '(\?[^\s\\\\]*)?$#', $wanted) === 1;

        return $isOurs ? $wanted : $home;
    }

    protected function users(): HostUsers
    {
        $users = Cbx::get(HostUsers::class);
        \assert($users instanceof HostUsers);

        return $users;
    }

    protected function staff(): BackOfficeUsers
    {
        $staff = Cbx::get(BackOfficeUsers::class);
        \assert($staff instanceof BackOfficeUsers);

        return $staff;
    }

    protected function passwords(): PasswordSignIns
    {
        $passwords = Cbx::get(PasswordSignIns::class);
        \assert($passwords instanceof PasswordSignIns);

        return $passwords;
    }

    protected function pending(): PendingSignIns
    {
        $pending = Cbx::get(PendingSignIns::class);
        \assert($pending instanceof PendingSignIns);

        return $pending;
    }

    protected function session(): Session
    {
        $session = Cbx::get(Session::class);
        \assert($session instanceof Session);

        return $session;
    }
}
