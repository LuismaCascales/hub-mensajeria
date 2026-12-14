<?php

namespace Tests\Feature;

use App\Jobs\DeliverCrmWebhook;
use App\Models\Channel;
use App\Models\CrmApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Feature\Concerns\CreatesHubData;
use Tests\TestCase;

class OnboardingAndDeliveryTest extends TestCase
{
    use CreatesHubData, RefreshDatabase;

    public function test_crm_creation_command_prints_a_working_token(): void
    {
        $this->artisan('hub:crm-crear', ['nombre' => 'CRM Reformas', '--webhook-url' => 'https://crm.velkor.test/hub'])
            ->expectsOutputToContain('HUB_API_TOKEN=hub_')
            ->assertSuccessful();

        $crm = CrmApp::where('slug', 'crm-reformas')->sole();
        $this->assertSame('https://crm.velkor.test/hub', $crm->webhook_url);
        $this->assertSame(64, strlen($crm->api_token_hash)); // solo el hash
    }

    public function test_connect_whatsapp_command_stores_the_token_encrypted(): void
    {
        $this->setUpHub();

        $this->artisan('hub:whatsapp-conectar', ['crm' => 'fisiocrm', 'cuenta' => 'clinica-1', 'phone_number_id' => '2222', '--telefono' => '+34 600 000 000'])
            ->expectsQuestion('Token de acceso (usuario del sistema de Meta)', 'EAAG-secreto')
            ->assertSuccessful();

        $channel = Channel::where('provider_id', '2222')->sole();
        $this->assertSame('EAAG-secreto', $channel->access_token);
        $this->assertStringNotContainsString('EAAG', DB::table('channels')->where('id', $channel->id)->value('access_token'));
    }

    public function test_cannot_steal_a_number_connected_to_another_account(): void
    {
        $this->setUpHub();
        $this->crm->accounts()->create(['external_id' => 'clinica-2', 'name' => 'Otra']);

        $this->artisan('hub:whatsapp-conectar', ['crm' => 'fisiocrm', 'cuenta' => 'clinica-2', 'phone_number_id' => '1111'])
            ->assertFailed();

        $this->assertSame($this->account->id, Channel::where('provider_id', '1111')->sole()->account_id);
    }

    public function test_crm_webhook_delivery_fails_on_error_so_the_queue_retries(): void
    {
        $this->setUpHub();
        Http::fake(['crm.test/*' => Http::response('caído', 500)]);

        $this->expectException(RuntimeException::class);
        (new DeliverCrmWebhook($this->account->id, 'message.received', []))->handle();
    }
}
