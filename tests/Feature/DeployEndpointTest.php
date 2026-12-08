<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The browser-run deploy endpoints. These sit outside authentication, so the
 * guards around them are the whole security model and are pinned here.
 */
class DeployEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'a-test-token-that-is-long-enough-to-pass-32';

    public function test_the_endpoints_do_not_exist_without_a_token_configured(): void
    {
        config(['app.deploy_token' => null]);

        foreach (['/deploy/status', '/deploy/migrate', '/deploy/clear'] as $url) {
            $this->get($url)->assertNotFound();
            $this->get($url . '?token=anything')->assertNotFound();
        }
    }

    public function test_a_short_token_is_refused_even_if_it_matches(): void
    {
        // A weak secret must not be usable just because the caller knows it.
        config(['app.deploy_token' => 'short']);

        $this->get('/deploy/status?token=short')->assertNotFound();
    }

    public function test_a_wrong_token_returns_404_not_403(): void
    {
        config(['app.deploy_token' => self::TOKEN]);

        // 403 would confirm the endpoint is real; 404 gives nothing away.
        $this->get('/deploy/status?token=wrong-but-long-enough-to-be-plausible')
            ->assertNotFound();
        $this->get('/deploy/status')->assertNotFound();
    }

    public function test_status_lists_migrations_with_the_right_token(): void
    {
        config(['app.deploy_token' => self::TOKEN]);

        $res = $this->get('/deploy/status?token=' . self::TOKEN);

        $res->assertOk();
        $res->assertSee('MIGRATION STATUS');
        $this->assertStringContainsString('text/plain', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $res->headers->get('X-Robots-Tag'));
    }

    public function test_migrate_runs_and_tells_you_to_remove_the_token(): void
    {
        config(['app.deploy_token' => self::TOKEN]);

        $this->get('/deploy/migrate?token=' . self::TOKEN)
            ->assertOk()
            ->assertSee('MIGRATIONS RUN')
            ->assertSee('Remove DEPLOY_TOKEN from .env now.');
    }

    public function test_clear_flushes_the_caches(): void
    {
        config(['app.deploy_token' => self::TOKEN]);

        $this->get('/deploy/clear?token=' . self::TOKEN)
            ->assertOk()
            ->assertSee('CACHES CLEARED');
    }

    public function test_the_endpoints_are_throttled(): void
    {
        config(['app.deploy_token' => self::TOKEN]);

        // 10 per minute; the eleventh is refused so the token cannot be
        // brute forced from a script.
        for ($i = 0; $i < 10; $i++) {
            $this->get('/deploy/status?token=nope-but-long-enough-for-the-check');
        }

        $this->get('/deploy/status?token=nope-but-long-enough-for-the-check')
            ->assertStatus(429);
    }

    public function test_no_arbitrary_command_can_be_passed(): void
    {
        config(['app.deploy_token' => self::TOKEN]);

        // There is no command parameter — the three routes are fixed.
        $this->get('/deploy/migrate?token=' . self::TOKEN . '&command=db:wipe')
            ->assertOk()
            ->assertSee('MIGRATIONS RUN');

        // The users table is still there; nothing was wiped.
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'));
    }
}
