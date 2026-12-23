<?php

namespace Tests\Feature;

use App\Jobs\DeleteWebsiteJob;
use App\Jobs\FinishWebsiteMigrationJob;
use App\Jobs\IssueWebsiteSslJob;
use App\Jobs\RewriteWebsiteUrlsJob;
use App\Models\User;
use App\Models\Website;
use App\Services\Backup\CloneShareJobStatus;
use App\Services\EdgeGatewayReloader;
use App\Services\Website\WebsiteMigrationService;
use App\Services\Wordpress\WpCliClient;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WebsiteDomainChangeTest extends TestCase
{
    private string $token;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = str_repeat('d', 64);
        URL::defaults(['token' => $this->token]);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('role')->nullable();
            $table->unsignedBigInteger('reseller_id')->nullable();
            $table->timestamps();
        });
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 64);
            $table->string('subject_type', 128)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->json('properties')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamps();
        });
        Schema::create('websites', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('domain');
            $table->string('hostname')->nullable();
            $table->string('scope')->default('user');
            $table->string('root_path')->nullable();
            $table->string('project_root')->nullable();
            $table->string('site_owner')->nullable();
            $table->string('runtime')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->unsignedBigInteger('assigned_reseller_id')->nullable();
            $table->string('start_directory')->nullable();
            $table->string('php_version')->nullable();
            $table->string('parent_id', 64)->nullable();
            $table->string('type')->nullable();
            $table->boolean('enable_ssl')->default(false);
            $table->boolean('ssl_wildcard')->default(false);
            $table->string('ssl_mode')->nullable();
            $table->boolean('manage_dns')->default(false);
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('managed_domains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->boolean('ssl_enabled')->default(false);
            $table->string('ssl_status')->nullable();
            $table->timestamp('ssl_expires_at')->nullable();
            $table->timestamp('ssl_checked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ssl_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('domain');
            $table->unsignedBigInteger('website_id')->nullable();
            $table->timestamps();
        });
        Schema::create('cron_jobs', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('website_id', 64);
            $table->string('domain')->nullable();
            $table->timestamps();
        });
        Schema::create('database_requests', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('domain');
            $table->timestamps();
        });
        Schema::create('redis_config_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('website_id', 64);
            $table->timestamps();
        });

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $site = ['scope' => 'user', 'site_owner' => 'shopuser', 'project_root' => '/home/shopuser', 'runtime' => 'php', 'php_version' => '8.3'];
        DB::table('websites')->insert([
            ['id' => 'site-1', 'domain' => 'old.test', 'hostname' => 'old.test', 'root_path' => '/home/shopuser/public_html', 'type' => 'primary', 'parent_id' => null, 'enable_ssl' => false, ...$site],
            ['id' => 'www-1', 'domain' => 'www.old.test', 'hostname' => 'www.old.test', 'root_path' => '/home/shopuser/public_html', 'type' => 'alias', 'parent_id' => 'site-1', 'enable_ssl' => false, ...$site],
            ['id' => 'blog-1', 'domain' => 'blog.old.test', 'hostname' => 'blog.old.test', 'root_path' => '/home/shopuser/blog', 'type' => 'subdomain', 'parent_id' => 'site-1', 'enable_ssl' => false, ...$site],
            ['id' => 'other', 'domain' => 'taken.test', 'hostname' => 'taken.test', 'root_path' => '/home/other/public_html', 'type' => 'primary', 'parent_id' => null, 'enable_ssl' => false, ...$site],
        ]);
        DB::table('cron_jobs')->insert(['id' => 'c1', 'website_id' => 'site-1', 'domain' => 'old.test']);
        DB::table('database_requests')->insert(['id' => 'd1', 'domain' => 'old.test']);
        DB::table('ssl_certificates')->insert(['domain' => 'old.test']);

        $this->mock(EdgeGatewayReloader::class)->shouldReceive('reloadDomains')->andReturn(true);
        config([
            'app.server_base_dir' => '/home',
            'dpanel.execution_api_base_url' => 'http://drust.test',
            'dpanel.execution_api_token' => 'secret',
        ]);
        Http::fake(fn () => Http::response(['success' => true, 'message' => 'ok', 'data' => ['created' => [], 'missing' => []]]));
    }

    public function test_a_domain_change_renames_the_site_its_www_alias_and_its_subdomains(): void
    {
        Queue::fake();

        $this->request()
            ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['domain' => 'New.test', 'rewrite_urls' => true])
            ->assertOk()
            ->assertJsonPath('renamed', ['old.test' => 'new.test', 'www.old.test' => 'www.new.test', 'blog.old.test' => 'blog.new.test']);

        $this->assertSame('new.test', Website::query()->findOrFail('site-1')->domain);
        $this->assertSame('new.test', Website::query()->findOrFail('site-1')->hostname);
        $this->assertSame('www.new.test', Website::query()->findOrFail('www-1')->domain);
        $this->assertSame('blog.new.test', Website::query()->findOrFail('blog-1')->domain);
        $this->assertSame('new.test', DB::table('cron_jobs')->value('domain'));
        $this->assertSame('new.test', DB::table('database_requests')->value('domain'));
        $this->assertSame(0, DB::table('ssl_certificates')->where('domain', 'old.test')->count());
        // The site and its subdomain each have a database to rewrite; the alias shares one.
        Queue::assertPushed(RewriteWebsiteUrlsJob::class, 2);
        Queue::assertPushed(RewriteWebsiteUrlsJob::class, fn ($job) => $job->websiteId === 'site-1' && $job->fromDomain === 'old.test' && $job->toDomain === 'new.test');
    }

    public function test_subdomains_stay_when_not_asked_to_move(): void
    {
        Queue::fake();

        $this->request()
            ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['domain' => 'new.test', 'include_subdomains' => false])
            ->assertOk();

        $this->assertSame('blog.old.test', Website::query()->findOrFail('blog-1')->domain);
        $this->assertSame('www.new.test', Website::query()->findOrFail('www-1')->domain);
        Queue::assertNotPushed(RewriteWebsiteUrlsJob::class);
    }

    public function test_a_domain_in_use_is_refused_and_nothing_changes(): void
    {
        $this->request()
            ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['domain' => 'taken.test'])
            ->assertStatus(422);

        $this->assertSame('old.test', Website::query()->findOrFail('site-1')->domain);
        $this->assertSame('www.old.test', Website::query()->findOrFail('www-1')->domain);
    }

    public function test_ssl_is_requested_again_for_every_renamed_name(): void
    {
        Bus::fake();
        DB::table('websites')->whereIn('id', ['site-1', 'www-1'])->update(['enable_ssl' => true, 'ssl_mode' => 'custom']);
        // .test names are never certified, so this site needs a public name.
        DB::table('websites')->where('id', 'site-1')->update(['domain' => 'old.example.com']);
        DB::table('websites')->where('id', 'www-1')->update(['domain' => 'www.old.example.com']);

        $this->request()
            ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['domain' => 'new.example.com', 'include_subdomains' => false])
            ->assertOk();

        $this->assertSame('letsencrypt', Website::query()->findOrFail('site-1')->ssl_mode);
        Bus::assertChained([IssueWebsiteSslJob::class, IssueWebsiteSslJob::class]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/api/v1/ssl/remove') && ($request['domain'] ?? '') === 'www.old.example.com');
    }

    public function test_a_subdomain_moves_to_an_account_of_its_own(): void
    {
        $created = Website::query()->findOrFail('other');
        $this->mock(WebsiteMigrationService::class, function ($mock) use ($created): void {
            $mock->shouldReceive('migratesToNewAccount')->andReturn(true);
            $mock->shouldReceive('refusal')->andReturnNull();
            $mock->shouldReceive('start')->once()
                ->withArgs(fn ($request, $site, $domain, $deleteOld) => $site->id === 'blog-1' && $domain === 'blog.elsewhere.test' && $deleteOld === false)
                ->andReturn(['website' => $created, 'task_id' => 'task-1']);
        });

        $this->request()
            ->patchJson("/dpt{$this->token}/websites/blog-1/domain", ['domain' => 'blog.elsewhere.test', 'delete_old' => false])
            ->assertOk()
            ->assertJsonPath('mode', 'migrate')
            ->assertJsonPath('task_id', 'task-1');

        // The copy runs in the background; the old site is untouched for now.
        $this->assertSame('blog.old.test', Website::query()->findOrFail('blog-1')->domain);
    }

    public function test_which_sites_move_to_an_account_of_their_own(): void
    {
        $migration = app(WebsiteMigrationService::class);

        $this->assertTrue($migration->migratesToNewAccount(Website::query()->findOrFail('blog-1')));
        $this->assertTrue($migration->migratesToNewAccount(Website::query()->findOrFail('other')));
        // A main site with subdomains shares its account with them: renamed in place.
        $this->assertFalse($migration->migratesToNewAccount(Website::query()->findOrFail('site-1')));
        $this->assertFalse($migration->migratesToNewAccount(Website::query()->findOrFail('www-1')));
    }

    public function test_a_move_is_refused_when_the_name_or_account_is_taken(): void
    {
        $migration = app(WebsiteMigrationService::class);
        $blog = Website::query()->findOrFail('blog-1');

        $this->assertSame(['owner' => 'bdsoft_likesoftbd_com', 'root_path' => '/home/bdsoft_likesoftbd_com/public_html'], $migration->target('bdsoft.likesoftbd.com'));
        $this->assertNull($migration->refusal($blog, 'bdsoft.likesoftbd.com'));
        $this->assertStringContainsString('already a website', (string) $migration->refusal($blog, 'taken.test'));
        DB::table('websites')->where('id', 'other')->update(['site_owner' => 'bdsoft_likesoftbd_com']);
        $this->assertStringContainsString('already used by taken.test', (string) $migration->refusal($blog, 'bdsoft.likesoftbd.com'));
        $blog->runtime = 'docker';
        $this->assertStringContainsString('Only PHP', (string) $migration->refusal($blog, 'fresh.test'));
    }

    public function test_the_old_site_is_retired_only_after_the_copy_finished(): void
    {
        Queue::fake();
        DB::table('websites')->insert(['id' => 'alias-2', 'domain' => 'shop.test', 'type' => 'alias', 'parent_id' => 'blog-1', 'site_owner' => 'shopuser', 'root_path' => '/home/shopuser/blog']);
        DB::table('websites')->where('id', 'other')->update(['site_owner' => 'newuser', 'root_path' => '/home/newuser/public_html']);
        $this->mock(WpCliClient::class)->shouldReceive('run')->andThrow(new \RuntimeException('not wordpress'));
        $job = new FinishWebsiteMigrationJob('task-1', 'blog-1', 'other', (int) $this->admin->id, 'blog.old.test', true);

        CloneShareJobStatus::set('task-1', ['stage' => 'failed']);
        app()->call([$job, 'handle']);
        Queue::assertNotPushed(DeleteWebsiteJob::class);
        $this->assertSame('blog-1', Website::query()->findOrFail('alias-2')->parent_id);

        CloneShareJobStatus::set('task-1', ['stage' => 'ready']);
        app()->call([$job, 'handle']);
        Queue::assertPushed(DeleteWebsiteJob::class, fn ($job) => $job->websiteId === 'blog-1' && $job->toTrash && ! $job->dropDatabases);
        $alias = Website::query()->findOrFail('alias-2');
        $this->assertSame('other', $alias->parent_id);
        $this->assertSame('newuser', $alias->site_owner);
        $this->assertSame('/home/newuser/public_html', $alias->root_path);
    }

    public function test_the_folder_moves_for_the_site_and_its_aliases(): void
    {
        Queue::fake();

        $this->request()
            ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['root_path' => '/home/shopuser/sites/shop/'])
            ->assertOk();

        $this->assertSame('/home/shopuser/sites/shop', Website::query()->findOrFail('site-1')->root_path);
        $this->assertSame('/home/shopuser/sites/shop', Website::query()->findOrFail('www-1')->root_path);
        $this->assertSame('/home/shopuser/blog', Website::query()->findOrFail('blog-1')->root_path);
        $this->assertSame('old.test', Website::query()->findOrFail('site-1')->domain);
    }

    public function test_a_folder_outside_the_owners_home_is_refused(): void
    {
        foreach (['/home/other/public_html', '/etc', '/home/shopuser', '/home/shopuser/../other/x', 'public_html'] as $path) {
            $this->request()
                ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['root_path' => $path])
                ->assertStatus(422);
        }

        $this->assertSame('/home/shopuser/public_html', Website::query()->findOrFail('site-1')->root_path);
    }

    public function test_an_alias_cannot_move_the_folder(): void
    {
        $this->request()
            ->patchJson("/dpt{$this->token}/websites/www-1/domain", ['root_path' => '/home/shopuser/other'])
            ->assertStatus(422);
    }

    public function test_a_user_who_does_not_own_the_site_cannot_move_it(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('general');
        DB::table('websites')->where('id', 'site-1')->update(['assigned_user_id' => $owner->id + 100]);

        $this->withoutMiddleware()
            ->actingAs($owner)
            ->withSession(['panel_session_token' => $this->token])
            ->patchJson("/dpt{$this->token}/websites/site-1/domain", ['domain' => 'new.test'])
            ->assertNotFound();
        $this->assertSame('old.test', Website::query()->findOrFail('site-1')->domain);
    }

    public function test_wordpress_addresses_keep_their_scheme_port_and_path(): void
    {
        $this->assertSame([
            ['https://old.test/shop', 'https://new.test/shop'],
            ['http://old.test/shop', 'http://new.test/shop'],
        ], RewriteWebsiteUrlsJob::replacements('https://old.test/shop/', 'old.test', 'new.test'));
        $this->assertSame([
            ['http://www.old.test:8080', 'http://www.new.test:8080'],
            ['https://www.old.test:8080', 'https://www.new.test:8080'],
        ], RewriteWebsiteUrlsJob::replacements('http://www.old.test:8080', 'old.test', 'new.test'));
        // After a copy into a new account the address already names the new domain.
        $this->assertSame([
            ['https://old.test', 'https://new.test'],
            ['http://old.test', 'http://new.test'],
        ], RewriteWebsiteUrlsJob::replacements('https://new.test', 'old.test', 'new.test'));
        // An address on another domain is left alone.
        $this->assertSame([], RewriteWebsiteUrlsJob::replacements('https://cdn.example.com', 'old.test', 'new.test'));
    }

    private function request(): static
    {
        return $this
            ->withoutMiddleware()
            ->actingAs($this->admin)
            ->withSession(['panel_session_token' => $this->token]);
    }
}
