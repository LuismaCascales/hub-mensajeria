<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\CrmApp;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesHubData;
use Tests\TestCase;

class CrmApiTest extends TestCase
{
    use CreatesHubData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHub();
        Http::preventStrayRequests();
    }

    private function fakeMetaOk(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.sent']]])]);
    }

    private function openConversation(int $hoursAgo = 1): Conversation
    {
        $contact = Contact::create(['account_id' => $this->account->id, 'channel_type' => 'whatsapp', 'external_id' => '34600111222']);

        return Conversation::create([
            'account_id' => $this->account->id,
            'channel_id' => $this->channel->id,
            'contact_id' => $contact->id,
            'last_inbound_at' => now()->subHours($hoursAgo),
            'last_message_at' => now()->subHours($hoursAgo),
            'unread_count' => 2,
        ]);
    }

    public function test_requires_a_valid_token(): void
    {
        $this->getJson('/api/v1/accounts/clinica-1')->assertUnauthorized();
        $this->withToken('hub_falso')->getJson('/api/v1/accounts/clinica-1')->assertUnauthorized();

        $this->crm->update(['is_active' => false]);
        $this->api()->getJson('/api/v1/accounts/clinica-1')->assertUnauthorized();
    }

    public function test_crm_can_create_and_update_accounts(): void
    {
        $this->api()->putJson('/api/v1/accounts/clinica-2', ['name' => 'Fisio Norte'])
            ->assertCreated()->assertJsonPath('data.name', 'Fisio Norte');

        $this->api()->putJson('/api/v1/accounts/clinica-2', ['name' => 'Fisio Norte SL', 'timezone' => 'Atlantic/Canary'])
            ->assertOk()->assertJsonPath('data.timezone', 'Atlantic/Canary');

        $this->api()->getJson('/api/v1/accounts/clinica-1')
            ->assertOk()
            ->assertJsonPath('data.channels.0.type', 'whatsapp')
            ->assertJsonMissingPath('data.channels.0.access_token');
    }

    public function test_a_crm_cannot_see_accounts_of_another_crm(): void
    {
        [, $otherToken] = CrmApp::register('CRM Reformas');
        $conversation = $this->openConversation();

        $this->withToken($otherToken)->getJson('/api/v1/accounts/clinica-1')->assertNotFound();
        $this->withToken($otherToken)->getJson("/api/v1/accounts/clinica-1/conversations/{$conversation->id}/messages")->assertNotFound();
        $this->withToken($otherToken)->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'text' => 'x'])->assertNotFound();
    }

    public function test_lists_conversations_and_messages_and_marks_read(): void
    {
        $conversation = $this->openConversation();
        $conversation->messages()->create(['direction' => 'in', 'type' => 'text', 'body' => 'Hola', 'status' => 'received']);

        $this->api()->getJson('/api/v1/accounts/clinica-1/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.contact.id', '34600111222')
            ->assertJsonPath('data.0.customer_window_open', true);

        $this->api()->getJson("/api/v1/accounts/clinica-1/conversations/{$conversation->id}/messages")
            ->assertOk()->assertJsonPath('data.0.body', 'Hola');

        $this->api()->postJson("/api/v1/accounts/clinica-1/conversations/{$conversation->id}/read")->assertOk();
        $this->assertSame(0, $conversation->fresh()->unread_count);
    }

    public function test_sends_free_text_inside_the_24h_window(): void
    {
        $this->fakeMetaOk();
        $this->openConversation(hoursAgo: 3);

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'text' => 'Te esperamos mañana'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'sent')
            ->assertJsonPath('data.body', 'Te esperamos mañana');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v24.0/1111/messages'
            && $r->header('Authorization')[0] === 'Bearer meta-token'
            && $r['to'] === '34600111222'
            && $r['text']['body'] === 'Te esperamos mañana');

        $this->assertSame('wamid.sent', Message::sole()->provider_message_id);
    }

    public function test_free_text_outside_the_window_is_rejected_without_calling_meta(): void
    {
        $this->fakeMetaOk();
        $this->openConversation(hoursAgo: 25);

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'text' => 'Hola'])
            ->assertUnprocessable()->assertJsonPath('code', 'outside_customer_window');

        // Con un número nuevo tampoco hay ventana abierta.
        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34699999999', 'text' => 'Hola'])
            ->assertUnprocessable()->assertJsonPath('code', 'outside_customer_window');

        Http::assertNothingSent();
    }

    public function test_sends_templates_any_time_with_reference(): void
    {
        $this->fakeMetaOk();
        $components = [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'Ana'], ['type' => 'text', 'text' => 'martes 10:00']]]];

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', [
            'to' => '34699999999',
            'contact_name' => 'Ana',
            'template' => ['name' => 'recordatorio_cita', 'language' => 'es', 'components' => $components],
            'reference' => 'cita-55',
        ])->assertCreated()->assertJsonPath('data.type', 'template')->assertJsonPath('data.reference', 'cita-55');

        Http::assertSent(fn (Request $r) => $r['type'] === 'template'
            && $r['template']['name'] === 'recordatorio_cita'
            && $r['template']['language']['code'] === 'es'
            && $r['template']['components'] === $components);
    }

    public function test_meta_errors_are_reported_and_stored(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template name does not exist', 'code' => 132001]], 400)]);

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', [
            'to' => '34699999999',
            'template' => ['name' => 'no_existe', 'language' => 'es'],
        ])->assertStatus(502)->assertJsonPath('code', 'provider_error')->assertJsonPath('error.code', 132001);

        $this->assertSame('failed', Message::sole()->status);
    }

    public function test_validates_phone_format_and_payload(): void
    {
        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '+34 600 111 222', 'text' => 'Hola'])
            ->assertUnprocessable()->assertJsonValidationErrors('to');

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222'])
            ->assertUnprocessable()->assertJsonValidationErrors(['text', 'template']);
    }

    public function test_account_without_whatsapp_channel(): void
    {
        $this->channel->update(['is_active' => false]);

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'text' => 'Hola'])
            ->assertUnprocessable()->assertJsonPath('code', 'no_channel');
    }
}
