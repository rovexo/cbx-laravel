<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use ConfigboxPasswordRules;
use ConfigboxRateLimitHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFactory;
use KText;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\AccountKinds;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorNames;
use Rovexo\CbxCore\Customer\AccountSecurity\FactorUses;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\OpenResets;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInPolicies;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInRequirement;
use Rovexo\CbxCore\Framework\Http\Response as CbxResponse;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Logging\Log;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Messages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * "Sign-in security" of the back office: the page where somebody who works there looks after their own sign-in.
 * Their password, an authenticator app, backup codes and passkeys.
 *
 * It is the staff's own page and stays in the back office: it works by the account that is signed in and needs no
 * customer record. (The shop's "Account security" is the customer's and works by the customer.) The factors are
 * kept where the sign-in asks for them: behind CBX's contract AccountSecurity, by the account's id. So what is set
 * up here is asked for by the staff's sign-in page (StaffSignInController) and by the shop's sign-in alike.
 *
 * The page is drawn by the server in each state; what is secret (the app's key, backup codes) is only in the
 * answer to the form that asked for it, never in the page as it is opened. Only adding a passkey needs the
 * browser's script (resources/assets/staff-security.js).
 *
 * The page is the view `cbx::staff-security` with its parts in `cbx::security.*`; publish and change them, or name
 * another view in `cbx.staff_security_view`. An application that keeps its staff elsewhere and has such a page of
 * its own names it in a published copy of `parts/frame-topbar.blade.php`. The routes are behind the middleware
 * EnterBackOffice: only somebody who works in the back office reaches them. The forms carry Laravel's own token.
 */
class StaffSecurityController
{
    /** What the page can be asked to do: the last part of the address, and the method that does it */
    public const ACTIONS = [
        'password' => 'changePassword',
        'app' => 'startApp',
        'app-confirm' => 'confirmApp',
        'backup-codes' => 'makeBackupCodes',
        'remove' => 'removeFactor',
        'passkey-options' => 'getPasskeyOptions',
        'passkey' => 'addPasskey',
        'passkey-rename' => 'renamePasskey',
    ];

    public function __construct(protected Runner $runner)
    {
    }

    /**
     * GET: the page.
     */
    public function show(Request $request): Response
    {
        $this->runner->beginRequest();

        return $this->runner->finishResponse($this->getPage($request, $this->users()->getUserId()));
    }

    /**
     * POST: one of ACTIONS.
     */
    public function act(Request $request, string $action): Response
    {
        $method = static::ACTIONS[$action] ?? null;
        abort_if($method === null, 404);

        $this->runner->beginRequest();
        $response = $this->$method($request, $this->users()->getUserId());
        \assert($response instanceof Response);

        return $this->runner->finishResponse($response);
    }

    /**
     * Fields: current_password, new_password.
     */
    protected function changePassword(Request $request, int $accountId): Response
    {
        $users = $this->users();
        $new = Value::text($request->input('new_password', ''));

        if (!$this->isCurrentPasswordGiven($request, $accountId)) {
            return $this->askPasswordAgain($request, $accountId, 'password');
        }

        $problem = ($new === '') ? KText::_('Please enter a new password.') : ConfigboxPasswordRules::getProblem($new, $this->getEmailOf($accountId));
        if ($problem !== '') {
            return $this->getPage($request, $accountId, ['problem' => ['at' => 'password', 'text' => $problem]], 422);
        }

        if (!$users->changeUserPassword($accountId, $new)) {
            return $this->getPage($request, $accountId, ['problem' => ['at' => 'password', 'text' => $users->getError()]], 500);
        }

        $this->note($accountId, 'changed their password');

        return $this->goBack(KText::_('ACCOUNT_SECURITY_PASSWORD_CHANGED', 'Your password is changed.'));
    }

    /**
     * Whether the form brought the account's present password (field current_password). Each asking counts towards the
     * limit of sign-ins. A host whose staff confirm themselves another way overwrites this and the view
     * `cbx::security.current-password`.
     */
    protected function isCurrentPasswordGiven(Request $request, int $accountId): bool
    {
        $password = Value::text($request->input('current_password', ''));
        $limit = ConfigboxRateLimitHelper::hit('signin');

        return !empty($limit['allowed']) && $password !== '' && $this->users()->authenticateAccount($accountId, $password) === true;
    }

    /**
     * The page again, with the sentence about the password at the form's section.
     *
     * @param string $asked Which of the small forms is open: 'codes', a factor's id, '' for none
     */
    protected function askPasswordAgain(Request $request, int $accountId, string $at, string $asked = ''): Response
    {
        $text = KText::_('ACCOUNT_SECURITY_PASSWORD_CURRENT_WRONG', 'Your current password is not right.');

        return $this->getPage($request, $accountId, ['problem' => ['at' => $at, 'text' => $text], 'asked' => $asked], 422);
    }

    /**
     * Begins adding an authenticator app: the answer is the page with the key, as a QR code and as text.
     */
    protected function startApp(Request $request, int $accountId): Response
    {
        $security = $this->security();
        if ($security === null || !$this->getSupport()['secondFactor']) {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_NOT_AVAILABLE', 'Account security settings are not available in this shop.'), 'error');
        }

        $setup = $security->startAuthenticatorSetup($accountId, $this->getEmailOf($accountId), Value::text(config('app.name')));

        return $this->getPage($request, $accountId, ['setup' => $this->describeSetup(Value::text($setup['secret'] ?? ''), Value::text($setup['uri'] ?? ''))]);
    }

    /**
     * Finishes adding the app. Fields: code, title, and what the set-up showed (setup_secret, setup_uri), so that
     * a wrong code shows the same QR code again. Only what the server kept at the start is checked.
     */
    protected function confirmApp(Request $request, int $accountId): Response
    {
        $security = $this->security();
        if ($security === null) {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_NOT_AVAILABLE', 'Account security settings are not available in this shop.'), 'error');
        }

        $code = (string) \preg_replace('/\D/', '', Value::text($request->input('code', '')));
        $title = \trim(Value::text($request->input('title', '')));
        $setup = $this->describeSetup(Value::text($request->input('setup_secret', '')), Value::text($request->input('setup_uri', '')));
        $again = fn (string $text, int $status): Response => $this->getPage($request, $accountId, ['setup' => $setup, 'problem' => ['at' => 'app', 'text' => $text]], $status);

        if (\strlen($code) !== 6) {
            return $again(KText::_('ACCOUNT_SECURITY_APP_CODE_SIX_DIGITS', 'Please enter the six digits your app shows.'), 422);
        }

        $limit = ConfigboxRateLimitHelper::hit('signin_second_step', 'setup:' . $accountId);
        if (!$limit['allowed']) {
            return $again(KText::_('ACCOUNT_SECURITY_TOO_MANY_TRIES', 'Too many tries. Please wait a few minutes and start again.'), 429);
        }

        $result = $security->confirmAuthenticatorSetup($accountId, $code, ($title !== '') ? $title : KText::_('ACCOUNT_SECURITY_KIND_AUTHENTICATOR', 'Authenticator app'));
        if (empty($result['ok'])) {
            if (($result['message'] ?? '') === 'NO_SETUP') {
                return $this->getPage($request, $accountId, ['problem' => ['at' => 'app', 'text' => KText::_('ACCOUNT_SECURITY_APP_START_AGAIN', 'The set-up took too long. Please start again.')]], 422);
            }

            return $again(KText::_('ACCOUNT_SECURITY_APP_CODE_WRONG', 'That code is not right. Check that the time on your phone is correct and enter the code that is shown now.'), 422);
        }

        $this->added($accountId, Value::text($result['factorId'] ?? ''), 'added an authenticator app');

        return $this->getPage($request, $accountId, [
            'codes' => \array_values((array) ($result['backupCodes'] ?? [])),
            'done' => ['at' => 'app', 'text' => KText::_('ACCOUNT_SECURITY_APP_ADDED', 'Your authenticator app is set up. From now on you confirm each sign-in with a code from it.')],
        ]);
    }

    /**
     * New backup codes; the ones before stop working. The answer is the page with the codes, shown this once.
     * Field: current_password.
     */
    protected function makeBackupCodes(Request $request, int $accountId): Response
    {
        if (!$this->isCurrentPasswordGiven($request, $accountId)) {
            return $this->askPasswordAgain($request, $accountId, 'codes', 'codes');
        }

        $security = $this->security();
        if ($security === null || !$this->isProtected($this->getFactors($accountId))) {
            return $this->getPage($request, $accountId, ['problem' => ['at' => 'codes', 'text' => KText::_('ACCOUNT_SECURITY_BACKUP_NEEDS_ONE', 'Backup codes come with an authenticator app or a passkey. Please set one up first.')]], 422);
        }

        $codes = \array_values($security->createBackupCodes($accountId));
        $this->note($accountId, 'made new backup codes');

        return $this->getPage($request, $accountId, ['codes' => $codes]);
    }

    /**
     * Removes an app or a passkey. Fields: factor_id, current_password.
     */
    protected function removeFactor(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $factorId = Value::text($request->input('factor_id', ''));
        $target = null;
        $protecting = 0;
        foreach ($this->getFactors($accountId) as $factor) {
            $protecting += ($factor['kind'] !== 'backup_codes') ? 1 : 0;
            $target = ($factor['id'] === $factorId) ? $factor : $target;
        }

        if (!$this->isCurrentPasswordGiven($request, $accountId)) {
            return $this->askPasswordAgain($request, $accountId, (($target['kind'] ?? '') === 'passkey') ? 'passkeys' : 'app', $factorId);
        }
        if ($security === null || $target === null || $target['kind'] === 'backup_codes') {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_FACTOR_GONE', 'This was removed already. Please reload the page.'), 'error');
        }
        if ($protecting <= 1 && $this->getPolicy() === SignInPolicies::REQUIRED) {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_LAST_REQUIRED', 'Your account needs a second step. Add another authenticator app or passkey before you remove this one.'), 'error');
        }
        if (!$security->removeSignInFactor($accountId, $factorId)) {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_NOT_REMOVED', 'This could not be removed. Please try again.'), 'error');
        }

        $this->note($accountId, 'removed a sign-in factor (' . $target['kind'] . ')');

        return $this->goBack(KText::_('ACCOUNT_SECURITY_REMOVED', 'Removed.'));
    }

    /**
     * For the script: the question the browser answers by making a passkey. JSON {options} or {message}.
     */
    protected function getPasskeyOptions(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $options = ($security !== null && $this->getSupport()['passkeys']) ? $security->getPasskeyRegistrationOptions($accountId) : '';
        if ($options === '') {
            return new JsonResponse(['message' => KText::_('ACCOUNT_SECURITY_PASSKEYS_NOT_AVAILABLE', 'Passkeys are not available in this shop.')], 404, ['Cache-Control' => 'no-store']);
        }

        return new JsonResponse(['options' => $options], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Keeps the passkey the browser made. Fields: response (as the script got it), title. An account's first
     * protection brings its backup codes, shown this once.
     */
    protected function addPasskey(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $names = $this->names();
        $title = \trim(Value::text($request->input('title', '')));
        $title = ($title === '' || $names->isUntranslatedKey($title)) ? $names->getDefaultPasskeyName() : $title;

        $result = ($security !== null) ? $security->savePasskey($accountId, Value::text($request->input('response', '')), $title) : [];
        if (empty($result['ok'])) {
            return $this->getPage($request, $accountId, ['problem' => ['at' => 'passkeys', 'text' => KText::_('ACCOUNT_SECURITY_PASSKEY_NOT_ADDED', 'The passkey could not be added. Please try again.')]], 422);
        }

        $this->added($accountId, Value::text($result['factorId'] ?? ''), 'added a passkey');
        $done = KText::_('ACCOUNT_SECURITY_PASSKEY_ADDED', 'Your passkey is added. You can sign in with it now, without your password.');
        $codes = $this->makeFirstBackupCodes($accountId);

        return ($codes === []) ? $this->goBack($done) : $this->getPage($request, $accountId, ['codes' => $codes, 'done' => ['at' => 'passkeys', 'text' => $done]]);
    }

    /**
     * Fields: factor_id, title.
     */
    protected function renamePasskey(Request $request, int $accountId): Response
    {
        $security = $this->security();
        $title = \trim(Value::text($request->input('title', '')));
        if ($title === '') {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_NAME_REQUIRED', 'Please enter a name.'), 'error');
        }
        if ($security === null || !$security->renamePasskey($accountId, Value::text($request->input('factor_id', '')), \mb_substr($title, 0, 100))) {
            return $this->goBack(KText::_('ACCOUNT_SECURITY_FACTOR_GONE', 'This was removed already. Please reload the page.'), 'error');
        }

        return $this->goBack('');
    }

    /**
     * @return list<string> To show once; none when the account has codes already or the host keeps none
     */
    protected function makeFirstBackupCodes(int $accountId): array
    {
        $security = $this->security();
        if ($security === null || !$this->getSupport()['secondFactor']) {
            return [];
        }
        foreach ($this->getFactors($accountId) as $factor) {
            if ($factor['kind'] === 'backup_codes') {
                return [];
            }
        }

        return \array_values($security->createBackupCodes($accountId));
    }

    /**
     * After a factor was added: the date for the list, a request for help that is answered by it, the log.
     */
    protected function added(int $accountId, string $factorId, string $what): void
    {
        $uses = Cbx::get(FactorUses::class);
        \assert($uses instanceof FactorUses);
        $uses->record($accountId, $factorId, true);

        $resets = Cbx::get(OpenResets::class);
        \assert($resets instanceof OpenResets);
        $resets->finish($accountId);

        $this->note($accountId, $what);
    }

    protected function note(int $accountId, string $what): void
    {
        Log::log('Staff account ' . $accountId . ' ' . $what . '.', 'custom_account_security');
    }

    /**
     * The page, in the back office's frame.
     *
     * @param array<string, mixed> $data problem and done {at, text}: what a form answered, shown at its section;
     *        setup {secret, uri, qr}: an app's set-up that waits for its code; codes: backup codes to show this once;
     *        asked: the small form that is open ('codes' or a factor's id)
     */
    protected function getPage(Request $request, int $accountId, array $data = [], int $status = 200): Response
    {
        $document = Cbx::get(Document::class);
        \assert($document instanceof Document);
        $document->setDocumentTitle(KText::_('HOST_FRAME_SECURITY', 'Sign-in security'));

        $factors = $this->getFactors($accountId);
        $public = \trim(Value::text(config('cbx.public_dir')), '/');
        $requirement = Cbx::get(SignInRequirement::class);
        \assert($requirement instanceof SignInRequirement);

        $body = ViewFactory::make(Value::text(config('cbx.staff_security_view', 'cbx::staff-security')), $data + [
            'problem' => ['at' => '', 'text' => ''],
            'done' => ['at' => '', 'text' => ''],
            'setup' => null,
            'codes' => [],
            'asked' => '',
            'support' => $this->getSupport(),
            'apps' => \array_values(\array_filter($factors, static fn (array $factor): bool => $factor['kind'] === 'authenticator')),
            'passkeys' => \array_values(\array_filter($factors, static fn (array $factor): bool => $factor['kind'] === 'passkey')),
            'backupCodes' => \array_values(\array_filter($factors, static fn (array $factor): bool => $factor['kind'] === 'backup_codes'))[0] ?? null,
            'isProtected' => $this->isProtected($factors),
            'asksSecondStep' => $requirement->needsSecondStep($accountId),
            'policy' => $this->getPolicy(),
            'email' => $this->getEmailOf($accountId),
            'title' => Value::text($request->input('title', '')),
            'passkeysUrl' => asset($public . '/assets/javascript/passkeys.js'),
            'scriptUrl' => asset($public . '/host/staff-security.js'),
        ])->render();

        $delivery = Cbx::get(ResponseDelivery::class);
        \assert($delivery instanceof LaravelDelivery);

        return $delivery->toLaravel((new CbxResponse($body, $status, ['Cache-Control' => 'no-store']))->setPrivate(true));
    }

    /**
     * Back to the page as it is opened, with a sentence in the back office's messages ('' for none: the page shows
     * what changed).
     */
    protected function goBack(string $text, string $type = ''): Response
    {
        if ($text !== '') {
            $messages = Cbx::get(Messages::class);
            \assert($messages instanceof Messages);
            $messages->sendSystemMessage($text, $type);
        }

        return redirect()->route('cbx.staff.security', [], 303);
    }

    /**
     * The account's factors as the page lists them: the host's, with the dates CBX noted where the host keeps
     * none, each with id, kind, title, added and used (dates as texts, '' for none) and remaining (backup codes).
     *
     * @return list<array{id: string, kind: string, title: string, added: string, used: string, remaining: int}>
     */
    protected function getFactors(int $accountId): array
    {
        if ($this->security() === null) {
            return [];
        }

        $uses = Cbx::get(FactorUses::class);
        \assert($uses instanceof FactorUses);
        $host = Cbx::get(HostFactors::class);
        \assert($host instanceof HostFactors);
        $names = $this->names();
        $notes = $uses->getOf($accountId);

        $factors = [];
        foreach ($host->getOf($accountId) as $factor) {
            $id = Value::text($factor['id'] ?? '');
            $kind = Value::text($factor['kind'] ?? '');
            $title = Value::text($factor['title'] ?? '');
            $note = $notes[$uses->hash($id)] ?? null;
            $added = Value::text($factor['createdAt'] ?? '');
            $used = Value::text($factor['lastUsedAt'] ?? '');
            $added = ($added === '' && $note !== null) ? $note->string('created_at') : $added;
            $used = ($used === '' && $note !== null) ? $note->string('last_used_at') : $used;

            $factors[] = [
                'id' => $id,
                'kind' => $kind,
                'title' => ($title !== '' && !$names->isUntranslatedKey($title)) ? $title : (($kind === 'passkey') ? $names->getDefaultPasskeyName(($added !== '') ? $added : 'NOW') : $names->getKindLabel($kind)),
                'added' => ($added !== '' && !\str_starts_with($added, '0000')) ? $names->formatDate($added) : '',
                'used' => ($used !== '' && !\str_starts_with($used, '0000')) ? $names->formatDate($used) : '',
                'remaining' => Value::int($factor['remaining'] ?? 0),
            ];
        }

        return $factors;
    }

    /**
     * @param list<array{kind: string}> $factors
     * @return bool Whether an app or a passkey is there (backup codes alone protect nothing)
     */
    protected function isProtected(array $factors): bool
    {
        foreach ($factors as $factor) {
            if ($factor['kind'] !== 'backup_codes') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{secret: string, uri: string, qr: string} The app's key in groups of four, what the QR code
     *         says, and the QR code as SVG, made here: no outside service sees the key
     */
    protected function describeSetup(string $secret, string $uri): array
    {
        $secret = (string) \preg_replace('/[^A-Za-z2-7]/', '', $secret);
        $uri = \str_starts_with($uri, 'otpauth://') ? $uri : '';

        return ['secret' => \trim(\chunk_split($secret, 4, ' ')), 'uri' => $uri, 'qr' => $this->getQrCode($uri)];
    }

    /**
     * The QR code of an app's set-up, with the library CBX brings for it.
     */
    protected function getQrCode(string $uri): string
    {
        if ($uri === '') {
            return '';
        }

        try {
            $paths = Cbx::get(Paths::class);
            \assert($paths instanceof Paths);
            require_once $paths->getComponentDir() . '/external/chillerlan/autoload.php';
            \configboxChillerlanAutoload();

            $options = new \chillerlan\QRCode\QROptions([
                'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
                'outputBase64' => false,
                'addQuietzone' => true,
                'svgAddXmlHeader' => false,
            ]);

            return Value::text((new \chillerlan\QRCode\QRCode($options))->render($uri));
        } catch (Throwable $failure) {
            Log::log('The QR code of an authenticator set-up could not be made: ' . $failure->getMessage(), 'error');

            return '';
        }
    }

    /**
     * @return array{secondFactor: bool, passkeys: bool}
     */
    protected function getSupport(): array
    {
        if ($this->security() === null) {
            return ['secondFactor' => false, 'passkeys' => false];
        }

        $host = Cbx::get(HostFactors::class);
        \assert($host instanceof HostFactors);

        return $host->getSupport();
    }

    /**
     * @return string What the store asks of its staff's sign-in: SignInPolicies::OPTIONAL, RECOMMENDED or REQUIRED
     */
    protected function getPolicy(): string
    {
        $policies = Cbx::get(SignInPolicies::class);
        \assert($policies instanceof SignInPolicies);

        return $policies->get(AccountKinds::STAFF);
    }

    protected function getEmailOf(int $accountId): string
    {
        $contact = $this->users()->getPlatformUserContact($accountId);
        $email = \is_array($contact) ? Value::text($contact['email'] ?? '') : '';

        return ($email !== '') ? $email : $this->users()->getUserName($accountId);
    }

    /**
     * The contract behind which the factors are kept; null where CBX has none on this site.
     */
    protected function security(): ?AccountSecurity
    {
        if (!Cbx::container()->has(AccountSecurity::class)) {
            return null;
        }

        $security = Cbx::get(AccountSecurity::class);
        \assert($security instanceof AccountSecurity);

        return $security;
    }

    protected function users(): HostUsers
    {
        $users = Cbx::get(HostUsers::class);
        \assert($users instanceof HostUsers);

        return $users;
    }

    protected function names(): FactorNames
    {
        $names = Cbx::get(FactorNames::class);
        \assert($names instanceof FactorNames);

        return $names;
    }
}
