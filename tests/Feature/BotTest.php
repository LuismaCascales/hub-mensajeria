<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Jobs\RunBot;
use App\Models\AiUsage;
use App\Models\Conversation;
use App\Models\Message;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Concerns\CreatesHubData;
use Tests\TestCase;

class BotTest extends TestCase
{
    use CreatesHubData, RefreshDatabase;

    private const MENU = [
        'text' => '¡Hola! ¿En qué te ayudamos?',
        'options' => [
            ['id' => 'precios', 'title' => 'Precios', 'action' => 'reply', 'reply' => 'La sesión cuesta 45 €.'],
            ['id' => 'persona', 'title' => 'Hablar con alguien', 'action' => 'handoff'],
        ],
    ];

    /** Peticiones hechas a Claude. */
    private array $aiRequests = [];

    private int $wamid = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHub();
        Http::preventStrayRequests();
        Http::fake([
            'crm.test/*' => Http::response(['ok' => true]),
            'graph.facebook.com/*' => fn () => Http::response(['messages' => [['id' => 'wamid.out'.++$this->wamid]]]),
        ]);
        $this->fakeAi(); // sin respuestas: cualquier llamada no prevista falla
    }

    private function enableBot(array $settings = []): void
    {
        $this->account->botSettings()->create(['is_enabled' => true, 'clinic_info' => 'Aparcamiento gratuito.', ...$settings]);
    }

    private function fakeAi(Response|callable ...$responses): void
    {
        $this->aiRequests = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->aiRequests));

        $this->app->instance(Client::class, new Client(
            apiKey: 'test-anthropic-key',
            requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0],
            openTelemetry: false,
        ));
    }

    private function aiResponse(string $action, string $reply = '', string $stopReason = 'end_turn'): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'x'],
                ['type' => 'text', 'text' => json_encode(['action' => $action, 'reply' => $reply])],
            ],
            'stop_reason' => $stopReason, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 900, 'output_tokens' => 40, 'cache_read_input_tokens' => 600, 'cache_creation_input_tokens' => 0],
        ]));
    }

    private function customerSays(string $text): void
    {
        $this->postMetaWebhook($this->inboundText('wamid.in'.++$this->wamid, $text))->assertOk();
    }

    private function customerSends(array $message): void
    {
        $this->postMetaWebhook($this->whatsappPayload(['messages' => [[
            'from' => '34600111222', 'id' => 'wamid.in'.++$this->wamid, 'timestamp' => (string) now()->timestamp, ...$message,
        ]]]))->assertOk();
    }

    /** @return list<?string> */
    private function botReplies(): array
    {
        return Message::where('sent_by', 'bot')->orderBy('id')->get()->pluck('body')->all();
    }

    private function assertHandoff(string $reason): void
    {
        $this->assertSame(Conversation::HUMAN, Conversation::sole()->currentMode());
        Http::assertSent(fn (Request $r) => ($r['event'] ?? null) === 'conversation.handoff'
            && $r['data']['reason'] === $reason
            && $r['data']['contact']['id'] === '34600111222');
    }

    public function test_stays_silent_when_disabled_or_not_configured(): void
    {
        $this->customerSays('Hola');
        $this->enableBot(['is_enabled' => false, 'menu' => self::MENU]);
        $this->customerSays('Hola');

        $this->assertSame([], $this->botReplies());
    }

    public function test_greeting_shows_the_menu_as_buttons_and_the_pressed_option_is_answered(): void
    {
        $this->enableBot(['menu' => self::MENU]);

        $this->customerSays('¡Hola, buenos días!');
        Http::assertSent(fn (Request $r) => ($r['type'] ?? null) === 'interactive'
            && $r['interactive']['type'] === 'button'
            && $r['interactive']['action']['buttons'][0]['reply'] === ['id' => 'bot:menu:precios', 'title' => 'Precios']);

        $this->customerSends(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'bot:menu:precios', 'title' => 'Precios']]]);

        $this->assertSame(['¡Hola! ¿En qué te ayudamos?', 'La sesión cuesta 45 €.'], $this->botReplies());
        $this->assertSame([], $this->aiRequests);
    }

    public function test_long_menus_are_sent_as_a_list(): void
    {
        $menu = self::MENU;
        $menu['options'][0]['description'] = 'Tarifas y bonos';
        $this->enableBot(['menu' => $menu]);

        $this->customerSays('menú');

        Http::assertSent(fn (Request $r) => ($r['interactive']['type'] ?? null) === 'list'
            && $r['interactive']['action']['sections'][0]['rows'][0] === ['id' => 'bot:menu:precios', 'title' => 'Precios', 'description' => 'Tarifas y bonos']
            && $r['interactive']['action']['sections'][0]['rows'][1] === ['id' => 'bot:menu:persona', 'title' => 'Hablar con alguien']);
    }

    public function test_keywords_ignore_accents_and_case_and_need_the_whole_word(): void
    {
        $this->enableBot(['ai_enabled' => false, 'keywords' => [
            ['words' => ['ubicación', 'dónde estáis'], 'action' => 'reply', 'reply' => 'Calle Mayor, 1'],
        ]]);

        $this->customerSays('Hola, ¿DONDE ESTAIS?');
        $this->assertSame(['Calle Mayor, 1'], $this->botReplies());

        $this->customerSays('ubicaciones');
        $this->assertHandoff('ai_unsure');
    }

    public function test_ai_answers_with_clinic_info_and_recent_messages_and_records_usage(): void
    {
        $this->travelTo('2026-12-21 10:00:00'); // lunes, 11:00 en Madrid
        $this->enableBot(['tone' => 'De usted', 'hours' => ['mon' => [['open' => '09:00', 'close' => '14:00']]]]);
        $this->fakeAi($this->aiResponse('reply', 'Sí, es gratuito.'), $this->aiResponse('reply', 'Hasta luego.'));

        $this->customerSays('¿Hay aparcamiento?');
        $this->customerSays('Gracias');

        $this->assertSame(['Sí, es gratuito.', 'Hasta luego.'], $this->botReplies());

        $raw = (string) $this->aiRequests[1]['request']->getBody();
        $body = json_decode($raw, true);
        $this->assertSame('claude-haiku-5-5', $body['model']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('ephemeral', $body['system'][0]['cache_control']['type']);
        $this->assertStringContainsString('Aparcamiento gratuito.', $body['system'][0]['text']);
        $this->assertStringContainsString('De usted', $body['system'][0]['text']);
        $this->assertStringContainsString('Lunes, 21/12/2026, y son las 11:00. Según el horario, está abierto.', $body['system'][1]['text']);
        $this->assertSame([
            ['role' => 'user', 'content' => '¿Hay aparcamiento?'],
            ['role' => 'assistant', 'content' => 'Sí, es gratuito.'],
            ['role' => 'user', 'content' => 'Gracias'],
        ], $body['messages']);
        $this->assertStringNotContainsString('34600111222', $raw);
        $this->assertStringNotContainsString('Ana L', $raw);

        $this->assertSame(2, AiUsage::count());
        $usage = AiUsage::first();
        $this->assertSame([$this->account->id, 900, 40, 600], [$usage->account_id, $usage->input_tokens, $usage->output_tokens, $usage->cache_read_tokens]);
    }

    public function test_ai_hands_off_when_it_does_not_know_or_the_topic_is_sensitive(): void
    {
        $this->enableBot();
        $this->fakeAi($this->aiResponse('handoff_sensitive'));

        $this->customerSays('Me duele la rodilla, ¿qué puede ser?');

        $this->assertHandoff('sensitive_topic');
        $this->assertSame([config('bot.texts.handoff')], $this->botReplies());

        // Ya la lleva una persona: el bot no vuelve a hablar.
        $this->customerSays('¿Hola?');
        $this->assertCount(1, $this->botReplies());
        $this->assertCount(1, $this->aiRequests);
    }

    public function test_ai_failures_and_refusals_hand_off(): void
    {
        $this->enableBot();
        $cases = [
            'ai_unsure' => $this->aiResponse('handoff_unknown'),
            'sensitive_topic' => $this->aiResponse('reply', 'x', 'refusal'),
            'customer_request' => $this->aiResponse('handoff_requested'),
            'error' => new Response(500, [], '{}'),
        ];

        foreach ($cases as $reason => $response) {
            Conversation::query()->update(['mode' => 'bot', 'bot_resumes_at' => null]);
            $this->fakeAi($response);
            $this->customerSays('¿Tenéis convenio con mi seguro?');
            $this->assertHandoff($reason);
        }

        // Una respuesta cortada tampoco se envía.
        Conversation::query()->update(['mode' => 'bot', 'bot_resumes_at' => null]);
        $this->fakeAi($this->aiResponse('reply', 'a medias', 'max_tokens'));
        $this->customerSays('¿Y con otro?');
        $this->assertNotContains('a medias', $this->botReplies());
    }

    public function test_customer_request_emergencies_and_media_go_to_a_person_without_ai(): void
    {
        $this->enableBot(['keywords' => [['words' => ['cita'], 'action' => 'reply', 'reply' => 'Pide cita en la web']]]);

        $this->customerSays('Quiero hablar con una persona sobre mi cita');
        $this->assertHandoff('customer_request');

        Conversation::sole()->resumeBot();
        $this->customerSays('Tengo cita mañana pero me duele, es una urgencia');
        $this->assertHandoff('emergency');
        $this->assertStringContainsString('112', collect($this->botReplies())->last());

        Conversation::sole()->resumeBot();
        $this->customerSends(['type' => 'audio', 'audio' => ['id' => '1']]);
        $this->assertHandoff('unsupported_message');

        $this->assertSame([], $this->aiRequests);
    }

    public function test_ignores_reactions_and_buttons_that_belong_to_the_crm(): void
    {
        $this->enableBot(['menu' => self::MENU]);

        $this->customerSends(['type' => 'button', 'button' => ['text' => 'Confirmo', 'payload' => 'cita-55']]);
        $this->customerSends(['type' => 'interactive', 'interactive' => ['type' => 'button_reply', 'button_reply' => ['id' => 'encuesta-1', 'title' => 'Bien']]]);
        $this->customerSends(['type' => 'reaction', 'reaction' => ['emoji' => '👍']]);

        $this->assertSame([], $this->botReplies());
        $this->assertSame(Conversation::BOT, Conversation::sole()->mode);
        Http::assertSent(fn (Request $r) => ($r['data']['message']['reply'] ?? null) === ['id' => 'encuesta-1', 'title' => 'Bien']);
    }

    public function test_bot_is_silent_after_a_person_replies_and_returns_after_the_configured_hours(): void
    {
        $this->enableBot(['menu' => self::MENU, 'resume_after_hours' => 3]);
        $this->customerSays('Hola');
        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'text' => 'Soy Marta, dime'])->assertCreated();

        $this->travel(2)->hours();
        $this->customerSays('Hola');
        $this->assertCount(1, $this->botReplies());

        $this->travel(61)->minutes();
        $this->customerSays('Hola');
        $this->assertCount(2, $this->botReplies());
        $this->assertSame(Conversation::BOT, Conversation::sole()->mode);
    }

    public function test_templates_and_automated_texts_do_not_silence_the_bot(): void
    {
        $this->enableBot(['menu' => self::MENU]);
        $this->customerSays('Hola');

        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'template' => ['name' => 'recordatorio_cita', 'language' => 'es']])->assertCreated();
        $this->api()->postJson('/api/v1/accounts/clinica-1/messages', ['to' => '34600111222', 'text' => 'Factura enviada', 'automated' => true])->assertCreated();

        $this->assertSame(Conversation::BOT, Conversation::sole()->mode);
    }

    public function test_discards_the_ai_answer_if_a_person_replied_meanwhile(): void
    {
        $this->enableBot();
        $this->fakeAi(function () {
            Conversation::sole()->pauseBot(12);

            return $this->aiResponse('reply', 'Llego tarde');
        });

        $this->customerSays('¿Hay aparcamiento?');

        $this->assertSame([], $this->botReplies());
        $this->assertSame(1, AiUsage::count());
    }

    public function test_only_acts_when_the_schedule_says_so(): void
    {
        $this->enableBot(['menu' => self::MENU, 'active_when' => 'closed', 'hours' => ['mon' => [['open' => '09:00', 'close' => '14:00']]]]);

        $this->travelTo('2026-12-21 12:59:00'); // 13:59 en Madrid
        $this->customerSays('Hola');
        $this->assertSame([], $this->botReplies());

        $this->travelTo('2026-12-21 13:00:00'); // 14:00: cerrado
        $this->customerSays('Hola');
        $this->assertCount(1, $this->botReplies());
    }

    public function test_without_ai_offers_the_menu_once_and_then_a_person(): void
    {
        $this->enableBot(['menu' => self::MENU, 'ai_enabled' => false]);

        $this->customerSays('¿Hay aparcamiento?');
        $this->assertSame([self::MENU['text']], $this->botReplies());

        $this->customerSays('¿Pero hay aparcamiento?');
        $this->assertHandoff('ai_unsure');
    }

    public function test_consecutive_messages_are_answered_together_once(): void
    {
        $this->enableBot();
        Queue::fake([RunBot::class]);
        $this->customerSays('Quiero hablar con una persona');
        $this->customerSays('Gracias');
        $jobs = Queue::pushed(RunBot::class);
        $this->assertCount(2, $jobs);

        $this->app->call([$jobs[0], 'handle']);
        $this->assertSame([], $this->botReplies());

        $this->app->call([$jobs[1], 'handle']);
        $this->app->call([$jobs[1], 'handle']); // repetido: no contesta dos veces
        $this->assertCount(1, $this->botReplies());
        $this->assertHandoff('customer_request');
    }

    public function test_a_failed_job_notifies_the_crm(): void
    {
        $this->enableBot();
        Queue::fake([RunBot::class]);
        $this->customerSays('Hola');

        Queue::pushed(RunBot::class)->first()->failed(null);

        $this->assertHandoff('error');
    }

    public function test_hands_off_when_whatsapp_rejects_the_reply(): void
    {
        $this->enableBot(['menu' => self::MENU]);
        Http::swap(new Factory);
        Http::fake([
            'crm.test/*' => Http::response(['ok' => true]),
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'x', 'code' => 1]], 400),
        ]);

        $this->customerSays('Hola');

        $this->assertHandoff('error');
    }

    public function test_crm_can_change_the_mode(): void
    {
        $this->enableBot(['menu' => self::MENU]);
        $this->customerSays('Hola');
        $url = '/api/v1/accounts/clinica-1/conversations/'.Conversation::sole()->id.'/mode';

        $this->api()->putJson($url, ['mode' => 'human', 'resume_after_hours' => null])->assertOk()
            ->assertJsonPath('data.mode', 'human')->assertJsonPath('data.bot_resumes_at', null);
        $this->travel(30)->days();
        $this->customerSays('Hola');
        $this->assertCount(1, $this->botReplies());

        $this->api()->putJson($url, ['mode' => 'bot'])->assertOk()->assertJsonPath('data.mode', 'bot');
        $this->customerSays('Hola');
        $this->assertCount(2, $this->botReplies());

        $this->api()->putJson($url, ['mode' => 'human'])->assertOk()
            ->assertJsonPath('data.bot_resumes_at', now()->addHours(12)->toIso8601String());
        $this->api()->putJson($url, ['mode' => 'otro'])->assertUnprocessable();
    }

    public function test_crm_can_send_buttons_and_lists(): void
    {
        $this->customerSays('Hola');
        $url = '/api/v1/accounts/clinica-1/messages';
        $base = ['to' => '34600111222', 'text' => '¿Qué día prefieres?'];
        $rows = fn (int $n) => array_map(fn ($i) => ['id' => "d$i", 'title' => "Día $i"], range(1, $n));

        $this->api()->postJson($url, [...$base, 'buttons' => [['id' => 'lun', 'title' => 'Lunes'], ['id' => 'mar', 'title' => 'Martes']]])
            ->assertCreated()->assertJsonPath('data.type', 'interactive')->assertJsonPath('data.body', '¿Qué día prefieres?');
        $this->api()->postJson($url, [...$base, 'list' => ['button' => 'Ver días', 'sections' => [['title' => 'Enero', 'rows' => $rows(10)]]]])->assertCreated();

        Http::assertSent(fn (Request $r) => ($r['interactive']['action']['buttons'][1]['reply']['id'] ?? null) === 'mar');
        Http::assertSent(fn (Request $r) => count($r['interactive']['action']['sections'][0]['rows'] ?? []) === 10);

        $sections = [['title' => 'A', 'rows' => $rows(6)], ['title' => 'B', 'rows' => array_map(fn ($r) => ['id' => 'b'.$r['id'], 'title' => $r['title']], $rows(5))]];
        $this->api()->postJson($url, [...$base, 'list' => ['button' => 'Ver', 'sections' => $sections]])->assertJsonValidationErrors('list');
        $this->api()->postJson($url, [...$base, 'buttons' => $rows(4)])->assertJsonValidationErrors('buttons');
        $this->api()->postJson($url, [...$base, 'buttons' => []])->assertJsonValidationErrors('buttons');
        $this->api()->postJson($url, [...$base, 'buttons' => [['id' => 'bot:menu:x', 'title' => 'X']]])->assertJsonValidationErrors('buttons.0.id');
        $this->api()->postJson($url, [...$base, 'text' => str_repeat('x', 1025), 'buttons' => $rows(1)])->assertJsonValidationErrors('buttons');
    }
}
