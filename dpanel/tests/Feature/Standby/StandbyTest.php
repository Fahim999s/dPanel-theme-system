<?php

namespace Tests\Feature\Standby;

use App\Models\DatabaseRequest;
use App\Models\Notification;
use App\Models\PanelConnection;
use App\Models\StandbyCopy;
use App\Models\StandbySource;
use App\Models\User;
use App\Models\Website;
use App\Services\Standby\StandbyService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\PublicApi\PublicApiTestCase;

/** Standby copies: the API the main server answers, and the panel that keeps the copy. */
class StandbyTest extends PublicApiTestCase
{
    private const DRUST = 'http://drust.test';

    private const MAIN = 'https://main.example.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['dpanel.execution_api_base_url' => self::DRUST, 'dpanel.execution_api_token' => 'secret']);
        Http::preventStrayRequests();
    }

    public function test_only_a_write_token_may_ask_for_a_standby(): void
    {
        Http::fake();
        $admin = $this->user('admin');
        $this->api($this->token($admin, ['migration:read']), 'POST', '/migration/standby/check', ['domain' => 'shop.example.com'])->assertForbidden();
        $this->api($this->token($this->user('reseller'), ['migration:write']), 'POST', '/migration/standby/check', ['domain' => 'shop.example.com'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_the_main_server_names_what_is_copied_and_lets_the_standby_in(): void
    {
        Http::fake([
            self::DRUST.'/api/v1/standby/source/check' => Http::response(['success' => true, 'data' => ['binlog' => true, 'blockers' => []]]),
            self::DRUST.'/api/v1/standby/source/grant' => Http::response(['success' => true, 'data' => ['ssh_port' => 22]]),
            self::DRUST.'/api/v1/standby/source/*' => Http::response(['success' => true, 'data' => []]),
        ]);
        $admin = $this->user('admin');
        $website = $this->website(null, 'shop.example.com');
        $sub = $this->website(null, 'blog.shop.example.com', ['parent_id' => $website->id, 'type' => 'subdomain']);
        $this->database($website, 'shop_db');
        $this->database($sub, 'blog_db');
        $this->database($website, 'shop_pg', ['engine' => 'postgresql']);
        $this->database($website, 'shop_far', ['database_host' => 'db.example.net']);
        $token = $this->token($admin, ['migration:write']);

        $this->api($token, 'POST', '/migration/standby/check', ['domain' => 'Shop.example.com'])->assertOk()
            ->assertJsonPath('data.databases', ['blog_db', 'shop_db'])
            ->assertJsonPath('data.databases_left_out', ['shop_far (mariadb)', 'shop_pg (postgresql)'])
            ->assertJsonPath('data.website.subdomains.0.domain', 'blog.shop.example.com');
        $this->api($token, 'POST', '/migration/standby/check', ['domain' => 'blog.shop.example.com'])->assertUnprocessable();

        $id = (string) Str::uuid();
        $open = ['id' => $id, 'domain' => 'shop.example.com', 'public_key' => 'ssh-ed25519 AAAA', 'standby_name' => 'two'];
        $this->api($token, 'POST', '/migration/standby/copies', $open)->assertOk()->assertJsonPath('data.databases.1.password', 'pw-shop_db');

        // Another admin's token cannot use this one's standby.
        $this->api($this->token($this->user('admin'), ['migration:write']), 'POST', "/migration/standby/copies/{$id}/fence")->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->api($token, 'POST', "/migration/standby/copies/{$id}/fence")->assertOk();
        $this->api($token, 'DELETE', "/migration/standby/copies/{$id}")->assertOk();
        $source = StandbySource::query()->findOrFail($id);
        $this->assertNotNull($source->fenced_at);
        $this->assertNotNull($source->closed_at);
        // Read-only here now, so nobody follows this old copy by mistake.
        $this->api($token, 'POST', '/migration/standby/copies', ['id' => (string) Str::uuid()] + $open)->assertUnprocessable();
    }

    public function test_setting_up_uses_the_same_names_and_paths_and_starts_drust(): void
    {
        [$admin, $connection] = $this->linked();
        $website = $this->website(null, 'shop.example.com');
        $this->fakeMain();

        $copy = app(StandbyService::class)->create($admin, $connection, 'shop.example.com', ['files_every' => 60]);

        $copy->refresh();
        $this->assertSame('running', $copy->status, (string) $copy->message);
        $this->assertSame('public', $website->fresh()->start_directory);
        $this->assertSame('pw', DatabaseRequest::query()->where('database_name', 'shop_db')->firstOrFail()->database_password);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/copy/start')
            && $request['access']['ssh_host'] === 'main.example.com'
            && $request['site_owner'] === 'shop_example_com'
            // Not this website's yet: dRust must refuse if one is there.
            && $request['replace'] === []);
    }

    public function test_the_binlog_is_never_turned_on_without_consent(): void
    {
        [$admin, $connection] = $this->linked();
        $this->website(null, 'shop.example.com');
        $this->fakeMain(binlog: false);
        $standby = app(StandbyService::class);

        $copy = $standby->create($admin, $connection, 'shop.example.com', []);
        $this->assertSame('failed', $copy->refresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'binlog'));

        $copy->update(['options' => ['enable_binlog' => true]]);
        $standby->rebuild($copy);
        $this->assertSame('running', $copy->refresh()->status, (string) $copy->message);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/standby/binlog'));
    }

    public function test_a_database_of_another_website_here_is_never_taken(): void
    {
        [$admin, $connection] = $this->linked();
        $this->website(null, 'shop.example.com');
        $this->database($this->website(null, 'other.example.com'), 'shop_db');
        $this->fakeMain();

        $copy = app(StandbyService::class)->create($admin, $connection, 'shop.example.com', []);

        $this->assertSame('failed', $copy->refresh()->status);
        $this->assertStringContainsString('other.example.com', (string) $copy->message);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/copy/start'));
    }

    public function test_a_main_server_that_is_gone_is_reported_once(): void
    {
        $copy = $this->copy();
        $down = ['phase' => 'running', 'complete' => true, 'connected' => false];
        $this->fakeStatus($down);
        $this->look($copy);
        $this->assertSame(0, Notification::query()->where('type', 'standby')->count());

        $this->travel(4)->minutes();
        $this->look($copy);
        $this->look($copy);
        $this->assertSame(1, Notification::query()->where('type', 'standby')->count());
        $this->assertNotNull($copy->refresh()->main_down_since);
    }

    public function test_taking_over_from_a_dead_server_fences_it_when_it_returns(): void
    {
        $copy = $this->copy();
        $back = false;
        $phase = 'running';
        Http::fake(function (Request $request) use (&$back, &$phase) {
            if (str_starts_with($request->url(), self::MAIN)) {
                return $back ? Http::response(['data' => []]) : Http::response(['message' => 'gone'], 503);
            }
            if (str_ends_with($request->url(), '/copy/promote')) {
                $phase = 'promoted';
            }

            return Http::response(['success' => true, 'data' => ['phase' => $phase, 'complete' => true, 'connected' => false]]);
        });

        app(StandbyService::class)->promote($copy, true, false);
        $this->assertTrue($copy->refresh()->fence_pending);
        $this->look($copy);
        $this->assertSame('promoted', $copy->refresh()->status);
        $this->assertTrue($copy->fence_pending);

        $back = true;
        $this->look($copy);
        $this->assertFalse($copy->refresh()->fence_pending);
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE');
    }

    public function test_a_takeover_that_stops_opens_the_main_server_again(): void
    {
        $copy = $this->copy();
        $this->fakeStatus(['phase' => 'running', 'complete' => true, 'connected' => true, 'error' => 'behind']);

        app(StandbyService::class)->promote($copy, true, false);
        $this->assertSame('promoting', $copy->refresh()->status);
        $this->look($copy);

        $this->assertSame('running', $copy->refresh()->status);
        $this->assertStringContainsString('behind', (string) $copy->message);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/unfence'));
    }

    public function test_an_unfinished_copy_cannot_take_over(): void
    {
        $copy = $this->copy();
        $this->fakeStatus(['phase' => 'seeding', 'complete' => false]);
        $this->expectExceptionMessage('first copy has not finished');
        try {
            app(StandbyService::class)->promote($copy, true, true);
        } finally {
            Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'fence') || str_contains($request->url(), 'promote'));
        }
    }

    public function test_the_page_is_for_admins_and_asks_before_replacing_a_website(): void
    {
        Queue::fake();
        Http::fake([self::DRUST.'/capabilities' => Http::response([])]);
        [$admin, $connection] = $this->linked();
        $this->website(null, 'shop.example.com');
        $this->actingAsPanelUser($this->user('reseller'))->getJson(route('standby.status'))->assertForbidden();

        $this->actingAsPanelUser($admin)->getJson(route('standby.status'))->assertOk()->assertJsonPath('connections.0.id', $connection->id);
        $input = ['connection_id' => $connection->id, 'domain' => 'shop.example.com', 'files_every' => 60];
        $this->postJson(route('standby.store'), $input)->assertJsonValidationErrors('replace_existing');
        $this->postJson(route('standby.store'), $input + ['replace_existing' => true])->assertAccepted();
        $copy = StandbyCopy::query()->firstOrFail();
        $this->postJson(route('standby.promote', ['copy' => $copy->id]), ['confirmation' => 'wrong'])->assertJsonValidationErrors('confirmation');
    }

    private function look(StandbyCopy $copy): void
    {
        app(StandbyService::class)->refresh($copy->fresh());
    }

    /** @return array{0: User, 1: PanelConnection} */
    private function linked(): array
    {
        $admin = $this->user('admin');

        return [$admin, PanelConnection::query()->create([
            'user_id' => $admin->id, 'name' => 'Main', 'base_url' => self::MAIN, 'token' => 'dp-api-x', 'remote_scopes' => ['migration:read', 'migration:write'],
        ])];
    }

    private function copy(): StandbyCopy
    {
        [$admin, $connection] = $this->linked();

        return StandbyCopy::query()->create([
            'id' => (string) Str::uuid(), 'connection_id' => $connection->id, 'user_id' => $admin->id,
            'website_id' => $this->website(null, 'shop.example.com')->id, 'domain' => 'shop.example.com', 'status' => 'running',
        ]);
    }

    private function database(Website $website, string $name, array $attributes = []): void
    {
        DatabaseRequest::query()->create($attributes + [
            'id' => (string) Str::uuid(), 'engine' => 'mariadb', 'domain' => $website->domain, 'database_name' => $name, 'database_user' => $name.'_user',
            'database_password' => 'pw-'.$name, 'database_host' => '127.0.0.1', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'status' => 'active',
        ]);
    }

    private function fakeStatus(array $status): void
    {
        Http::fake([
            self::DRUST.'/*' => Http::response(['success' => true, 'data' => $status]),
            self::MAIN.'/*' => Http::response(['data' => ['databases' => []]]),
        ]);
    }

    private function fakeMain(bool $binlog = true): void
    {
        Http::fake([
            self::MAIN.'/api/v1/migration/standby/check' => Http::response(['data' => [
                'website' => ['domain' => 'shop.example.com', 'site_owner' => 'shop_example_com', 'start_directory' => 'public', 'php_version' => '8.3', 'subdomains' => []],
                'databases' => ['shop_db'], 'databases_left_out' => [], 'server' => ['binlog' => $binlog, 'blockers' => []],
            ]]),
            self::MAIN.'/api/v1/migration/standby/copies' => Http::response(['data' => [
                'access' => ['ssh_port' => 22], 'databases' => [['name' => 'shop_db', 'user' => 'shop_user', 'password' => 'pw']],
            ]]),
            self::MAIN.'/*' => Http::response(['data' => []]),
            self::DRUST.'/api/v1/standby/copy/key' => Http::response(['success' => true, 'data' => ['public_key' => 'ssh-ed25519 AAAA']]),
            self::DRUST.'/*' => Http::response(['success' => true, 'data' => []]),
        ]);
    }
}
