<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WebhookEvent;
use App\Support\CrmWebhookSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\CreatesHubData;
use Tests\TestCase;

class MetaWebhookTest extends TestCase
{
    use CreatesHubData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHub();
        Http::preventStrayRequests();
        Http::fake(['crm.test/*' => Http::response(['ok' => true])]);
    }

    public function test_meta_verification_returns_challenge_only_with_right_token(): void
    {
        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=12345')
            ->assertOk()->assertSee('12345');

        $this->get('/api/webhooks/meta?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=12345')
            ->assertForbidden();
    }

    public function test_rejects_unsigned_or_badly_signed_webhooks(): void
    {
        $this->postMetaWebhook($this->inboundText('wamid.1', 'Hola'), 'secreto-falso')->assertForbidden();

        $this->assertSame(0, WebhookEvent::count());
        $this->assertSame(0, Message::count());
    }

    public function test_inbound_message_is_routed_to_its_account_and_forwarded_to_the_crm(): void
    {
        $this->postMetaWebhook($this->inboundText('wamid.1', 'Quiero cambiar mi cita'))->assertOk();

        $conversation = Conversation::with('contact')->sole();
        $this->assertSame($this->account->id, $conversation->account_id);
        $this->assertSame('34600111222', $conversation->contact->external_id);
        $this->assertSame('Ana López', $conversation->contact->name);
        $this->assertSame(1, $conversation->unread_count);
        $this->assertTrue($conversation->isCustomerWindowOpen());

        $message = Message::sole();
        $this->assertSame('in', $message->direction);
        $this->assertSame('Quiero cambiar mi cita', $message->body);
        $this->assertNotNull(WebhookEvent::sole()->processed_at);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://crm.test/hub/webhook'
                && $request->header('X-Hub-Event')[0] === 'message.received'
                && CrmWebhookSignature::verify($request->body(), $this->crm->webhook_secret, $request->header('X-Hub-Signature')[0])
                && $request['account_external_id'] === 'clinica-1'
                && $request['data']['message']['body'] === 'Quiero cambiar mi cita';
        });
    }

    public function test_message_content_is_encrypted_at_rest(): void
    {
        $this->postMetaWebhook($this->inboundText('wamid.1', 'Me duele la rodilla'))->assertOk();

        $raw = DB::table('messages')->value('body');
        $this->assertStringNotContainsString('rodilla', $raw);
        $this->assertStringNotContainsString('Ana', DB::table('contacts')->value('name'));
    }

    public function test_duplicate_webhooks_are_ignored(): void
    {
        $payload = $this->inboundText('wamid.1', 'Hola');
        $this->postMetaWebhook($payload)->assertOk();
        $this->postMetaWebhook($payload)->assertOk();

        $this->assertSame(1, Message::count());
        $this->assertSame(1, Conversation::sole()->unread_count);
    }

    public function test_messages_for_unknown_numbers_are_ignored(): void
    {
        $payload = $this->inboundText('wamid.1', 'Hola');
        $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] = '0000';

        $this->postMetaWebhook($payload)->assertOk();

        $this->assertSame(0, Message::count());
        Http::assertNothingSent();
    }

    public function test_status_updates_move_forward_only_and_notify_the_crm(): void
    {
        $contact = Contact::create(['account_id' => $this->account->id, 'channel_type' => 'whatsapp', 'external_id' => '34600111222']);
        $conversation = Conversation::create([
            'account_id' => $this->account->id,
            'channel_id' => $this->channel->id,
            'contact_id' => $contact->id,
        ]);
        $message = $conversation->messages()->create([
            'direction' => 'out', 'type' => 'template', 'provider_message_id' => 'wamid.out', 'status' => 'sent', 'reference' => 'cita-55',
        ]);

        $status = fn (string $s) => $this->whatsappPayload(['statuses' => [['id' => 'wamid.out', 'status' => $s, 'timestamp' => '1', 'recipient_id' => '34600111222']]]);

        $this->postMetaWebhook($status('read'))->assertOk();
        $this->postMetaWebhook($status('delivered'))->assertOk(); // llega tarde: no retrocede

        $this->assertSame('read', $message->fresh()->status);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['event'] === 'message.status' && $r['data']['reference'] === 'cita-55');
    }

    public function test_crm_without_webhook_url_is_not_notified(): void
    {
        $this->crm->update(['webhook_url' => null]);

        $this->postMetaWebhook($this->inboundText('wamid.1', 'Hola'))->assertOk();

        $this->assertSame(1, Message::count());
        Http::assertNothingSent();
    }
}
