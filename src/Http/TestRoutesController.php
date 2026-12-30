<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use Illuminate\Http\Request;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxLaravel\Platform\LaravelTestPaths;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\HttpFoundation\Response;

/**
 * The routes of a test system, there only while `test_routes` in config/cbx.php is on (never on a shop):
 *
 *   /cbx-test/mock/{ai|vies|licence|google}?p=...   the component's stand-ins (build/<name>-mock/server.php)
 *   /cbx-test/receiver?task=...                      the test controller's tasks that are called without
 *                                                    credentials (a webhook's receiver, a key set, a REST fixture)
 *   /cbx-test/customization/{path}                   a program in the store's customization folder, called over
 *                                                    HTTP: <customization folder>/{path}.php. A content management
 *                                                    system serves that folder; Laravel serves public/ alone, and
 *                                                    of the customization folder only its assets.
 *
 * The stand-ins answer only on a development host and end the request themselves; a release package of the
 * component has neither them nor the test controller, and these routes answer 404 then.
 */
class TestRoutesController extends CbxController
{
    /** The test controller's tasks that need no credentials, because what calls them carries none */
    protected const RECEIVER_TASKS = ['webhookReceiver', 'jwksServe', 'materialsRestFixture'];

    protected const MOCKS = ['ai' => 'ai-mock', 'vies' => 'vies-mock', 'licence' => 'licence-mock', 'google' => 'google-mock'];

    public function mock(string $name): Response
    {
        abort_unless(isset(static::MOCKS[$name]), 404);

        $this->runner->start();
        $file = \rtrim(Cbx::get(Paths::class)->getComponentDir('com_configbox'), '/') . '/build/' . static::MOCKS[$name] . '/server.php';
        abort_unless(\is_file($file), 404);

        if ($name === 'licence' && !\defined('CB_LICENCE_MOCK_ROUTE')) {
            // The licence stand-in names its own address in what it answers
            \define('CB_LICENCE_MOCK_ROUTE', '/' . LaravelTestPaths::FIRST_WORD . '/mock/licence');
        }

        // Answers and ends the request itself
        require $file;

        exit;
    }

    /**
     * Runs a program of the store's customization folder as a web server would that serves the folder: the story
     * of a store's own image service puts one there and gives CBX its address. The address has no `.php` (the
     * web server would look for such a file itself), and the query is the program's own.
     *
     * @param string $path Below the customization folder, without the ending: journey_image_endpoint/endpoint
     */
    public function customization(string $path): Response
    {
        $folder = \realpath(Value::text(config('cbx.customization_dir')));
        $file = ($folder === false) ? false : \realpath($folder . '/' . $path . '.php');

        // Only a file that is in the folder: no way out of it with dots or a link
        abort_unless($folder !== false && $file !== false && \str_starts_with($file, $folder . '/') && \is_file($file), 404);

        // Answers and ends the request itself
        require $file;

        exit;
    }

    public function receiver(Request $request): Response
    {
        $task = (string) $request->query('task', '');
        abort_unless(\in_array($task, static::RECEIVER_TASKS, true), 404);

        return $this->answer(['controller' => 'testautomation', 'task' => $task]);
    }
}
