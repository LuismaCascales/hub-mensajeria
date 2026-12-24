<?php

namespace Tests\Feature;

use App\Jobs\DeliverCrmWebhook;
use App\Jobs\RecordQueueHeartbeat;
use App\Models\Channel;
use App\Models\WebhookEvent;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\CreatesHubData;
use Tests\TestCase;

class ProductionOperationsTest extends TestCase
{
    use CreatesHubData, RefreshDatabase;

    public function test_up_does_not_require_a_queue_unless_enabled(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_up_fails_when_the_queue_is_silent_and_recovers_with_a_heartbeat(): void
    {
        config(['operations.health.check_queue' => true, 'app.debug' => false]);

        $this->getJson('/up')->assertStatus(500)->assertJson(['status' => 'down']);

        (new RecordQueueHeartbeat)->handle();
        $this->getJson('/up')->assertOk();

        $this->travel(6)->minutes();
        $this->getJson('/up')->assertStatus(500);
    }

    public function test_up_fails_without_leaking_details_when_the_cache_is_down(): void
    {
        config(['app.debug' => false]);
        Cache::shouldReceive('get')->andThrow(new \RuntimeException('redis://usuario:clave@10.0.0.1'));

        $this->get('/up')->assertStatus(500)->assertDontSee('10.0.0.1');
    }

    public function test_the_scheduler_queues_the_heartbeat_only_when_enabled(): void
    {
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertNull(Cache::get(RecordQueueHeartbeat::CACHE_KEY));

        config(['operations.health.check_queue' => true]);
        $this->artisan('schedule:run')->assertSuccessful();
        $this->assertNotNull(Cache::get(RecordQueueHeartbeat::CACHE_KEY));
    }

    public function test_old_processed_webhook_copies_are_pruned_only_with_a_retention_period(): void
    {
        $old = $this->webhookEvent(processedDaysAgo: 40);
        $recent = $this->webhookEvent(processedDaysAgo: 5);
        $unprocessed = $this->webhookEvent(processedDaysAgo: null);

        $this->artisan('model:prune', ['--model' => WebhookEvent::class])->assertSuccessful();
        $this->assertSame(3, WebhookEvent::count());

        config(['operations.webhook_events_retention_days' => 30]);
        $this->artisan('model:prune', ['--model' => WebhookEvent::class])->assertSuccessful();

        $this->assertNull($old->fresh());
        $this->assertNotNull($recent->fresh());
        $this->assertNotNull($unprocessed->fresh());
    }

    public function test_crm_notices_are_encrypted_in_the_queue(): void
    {
        $this->setUpHub();
        config(['queue.default' => 'database']);

        DeliverCrmWebhook::for($this->account, 'message.received', ['message' => ['body' => 'Me duele la rodilla']]);

        $payload = DB::table('jobs')->sole()->payload;
        $this->assertStringNotContainsString('rodilla', $payload);
    }

    public function test_check_command_passes_with_a_production_configuration(): void
    {
        $this->setUpHub();
        $this->productionConfig();
        (new RecordQueueHeartbeat)->handle();

        $this->artisan('hub:comprobar')->expectsOutputToContain('Todo correcto')->assertSuccessful();
    }

    public function test_check_command_detects_data_encrypted_with_another_key(): void
    {
        $this->setUpHub();
        $this->productionConfig();
        (new RecordQueueHeartbeat)->handle();

        $other = new Encrypter(random_bytes(32), 'AES-256-CBC');
        DB::table('channels')->where('id', $this->channel->id)->update(['access_token' => $other->encryptString('EAAG-secreto')]);

        $this->artisan('hub:comprobar')
            ->expectsOutputToContain('channels: 1 de 1 filas no se descifran')
            ->doesntExpectOutputToContain('EAAG')
            ->assertFailed();
        $this->assertSame(1, Channel::count());
    }

    public function test_check_command_flags_a_local_configuration(): void
    {
        $this->artisan('hub:comprobar')->expectsOutputToContain('✗')->assertFailed();
    }

    private function webhookEvent(?int $processedDaysAgo): WebhookEvent
    {
        return WebhookEvent::create([
            'source' => 'meta',
            'payload' => ['object' => 'x'],
            'processed_at' => $processedDaysAgo === null ? null : now()->subDays($processedDaysAgo),
        ]);
    }

    /** La caché sigue en memoria: solo se cambia el nombre del almacén. */
    private function productionConfig(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false,
            'app.url' => 'https://hub.test',
            'queue.default' => 'redis',
            'cache.default' => 'redis',
            'cache.stores.redis' => ['driver' => 'array'],
            'operations.health.check_queue' => true,
        ]);
    }
}
