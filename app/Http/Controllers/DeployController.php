<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Run deployment tasks from a browser.
 *
 * The site is on cPanel shared hosting with no reliable shell, so `php artisan
 * migrate` cannot be run the usual way. These endpoints cover the three things
 * that actually have to happen after a file upload: check what is pending, run
 * the migrations, and clear the caches.
 *
 * This is a deliberately narrow door, and it is bolted shut by default:
 *
 *  - Nothing exists unless DEPLOY_TOKEN is set. With no token every route here
 *    returns a plain 404, so the endpoints are invisible on a normal install.
 *  - The token must be at least 32 characters, and is compared with
 *    hash_equals() so it cannot be guessed a character at a time.
 *  - Requests are throttled, and every attempt — pass or fail — is logged with
 *    the caller's IP.
 *  - Only these three fixed commands can run. There is no way to pass an
 *    arbitrary artisan command, which is what makes this safe to expose at all.
 *  - Failures return a short message. Stack traces would leak the database
 *    credentials that appear in connection errors.
 *
 * Remove DEPLOY_TOKEN from .env once the deploy is done and the door is gone.
 */
class DeployController extends Controller
{
    /** Anything shorter is not worth calling a secret. */
    private const MIN_TOKEN_LENGTH = 32;

    /** What is waiting to run. Read-only — safe to open first. */
    public function status(Request $req)
    {
        $this->authorizeToken($req);

        Artisan::call('migrate:status');

        return $this->text("MIGRATION STATUS\n\n" . Artisan::output());
    }

    /** Run the pending migrations. */
    public function migrate(Request $req)
    {
        $this->authorizeToken($req);

        try {
            // --force: the framework refuses to migrate in production without it.
            Artisan::call('migrate', ['--force' => true]);
            $output = Artisan::output();

            Artisan::call('config:clear');
            Artisan::call('cache:clear');

            Log::warning('Deploy: migrations run from browser', ['ip' => $req->ip()]);

            return $this->text("MIGRATIONS RUN\n\n" . $output
                . "\nCaches cleared.\n\nRemove DEPLOY_TOKEN from .env now.");
        } catch (\Throwable $e) {
            Log::error('Deploy: migration failed', ['ip' => $req->ip(), 'error' => $e->getMessage()]);

            // Deliberately terse: a connection error carries the DB password.
            return $this->text(
                "MIGRATION FAILED\n\n" . class_basename($e)
                . "\n\nCheck storage/logs/laravel.log on the server for the detail.",
                500
            );
        }
    }

    /**
     * Clear the caches.
     *
     * Needed after any .env change — config values are read from the cached
     * file, so editing .env alone changes nothing until this runs.
     */
    public function clear(Request $req)
    {
        $this->authorizeToken($req);

        foreach (['config:clear', 'cache:clear', 'view:clear', 'route:clear'] as $command) {
            Artisan::call($command);
        }

        Log::info('Deploy: caches cleared from browser', ['ip' => $req->ip()]);

        return $this->text("CACHES CLEARED\n\nconfig, cache, view, route.");
    }

    /**
     * No token configured means these routes do not exist. A wrong token is
     * the same 404 — a 403 would confirm the endpoint is real.
     */
    private function authorizeToken(Request $req): void
    {
        $expected = (string) config('app.deploy_token');
        $given    = (string) ($req->query('token') ?? '');

        if (strlen($expected) < self::MIN_TOKEN_LENGTH) {
            abort(404);
        }

        if (! hash_equals($expected, $given)) {
            Log::warning('Deploy: bad token', ['ip' => $req->ip(), 'path' => $req->path()]);
            abort(404);
        }
    }

    private function text(string $body, int $status = 200): Response
    {
        return response($body, $status)
            ->header('Content-Type', 'text/plain; charset=utf-8')
            // Never let a proxy or search engine hold on to this.
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
