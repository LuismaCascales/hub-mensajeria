<?php

namespace Tests\Feature;

use App\Models\CrmApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesHubData;
use Tests\TestCase;

class BotSettingsApiTest extends TestCase
{
    use CreatesHubData, RefreshDatabase;

    private const URL = '/api/v1/accounts/clinica-1/bot';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHub();
    }

    public function test_the_bot_is_off_by_default(): void
    {
        $this->api()->getJson(self::URL)->assertOk()
            ->assertJsonPath('data.is_enabled', false)
            ->assertJsonPath('data.resume_after_hours', 12)
            ->assertJsonPath('data.ai_available', true);
    }

    public function test_updates_only_the_fields_sent(): void
    {
        $this->api()->putJson(self::URL, [
            'is_enabled' => true,
            'clinic_info' => 'Sesión: 45 €',
            'hours' => ['mon' => [['open' => '09:00', 'close' => '14:00'], ['open' => '16:00', 'close' => '20:00']]],
            'keywords' => [['words' => ['precio'], 'action' => 'reply', 'reply' => '45 €']],
        ])->assertOk();

        $this->api()->putJson(self::URL, ['tone' => 'Formal', 'resume_after_hours' => null])->assertOk();

        $this->api()->getJson(self::URL)
            ->assertJsonPath('data.is_enabled', true)
            ->assertJsonPath('data.clinic_info', 'Sesión: 45 €')
            ->assertJsonPath('data.tone', 'Formal')
            ->assertJsonPath('data.resume_after_hours', null)
            ->assertJsonPath('data.hours.mon.1.close', '20:00');
    }

    public function test_validates_the_configuration(): void
    {
        $option = fn (array $extra = []) => ['id' => 'a', 'title' => 'Precios', 'action' => 'reply', 'reply' => 'x', ...$extra];
        $menu = fn (array $options) => ['menu' => ['text' => 'Hola', 'options' => $options]];

        $cases = [
            'hours.mon.0.close' => ['hours' => ['mon' => [['open' => '14:00', 'close' => '09:00']]]],
            'hours' => ['active_when' => 'closed'],
            'menu.options.0.title' => $menu([$option(['title' => str_repeat('x', 25)])]),
            'menu.options.0.reply' => $menu([$option(['reply' => null])]),
            'menu.options.1.id' => $menu([$option(), $option(['title' => 'Otra'])]),
            'menu.options' => $menu(array_map(fn ($i) => $option(['id' => "o$i", 'title' => "Opción $i"]), range(1, 11))),
            'menu' => ['keywords' => [['words' => ['info'], 'action' => 'menu']]],
            'keywords.0.words.0' => ['keywords' => [['words' => ['¿?'], 'action' => 'handoff']]],
            'resume_after_hours' => ['resume_after_hours' => 0],
        ];

        foreach ($cases as $field => $payload) {
            $this->api()->putJson(self::URL, $payload)->assertUnprocessable()->assertJsonValidationErrors([$field]);
        }
        $this->assertDatabaseCount('bot_settings', 0);
    }

    public function test_another_crm_cannot_read_or_change_the_bot(): void
    {
        [, $otherToken] = CrmApp::register('CRM Reformas');

        $this->withToken($otherToken)->getJson(self::URL)->assertNotFound();
        $this->withToken($otherToken)->putJson(self::URL, ['is_enabled' => true])->assertNotFound();
        $this->withToken($otherToken)->getJson('/api/v1/accounts/clinica-1/ai-usage')->assertNotFound();
    }

    public function test_reports_ai_usage_by_day(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $row = ['model' => 'claude-haiku-5-5', 'input_tokens' => 1000, 'output_tokens' => 50];
        $this->account->aiUsages()->create($row);
        $this->account->aiUsages()->create($row);
        $this->travelTo('2026-12-22 23:30:00');
        $this->account->aiUsages()->create($row);
        $this->crm->accounts()->create(['external_id' => 'otra', 'name' => 'Otra'])->aiUsages()->create($row);

        $this->api()->getJson('/api/v1/accounts/clinica-1/ai-usage?from=2026-12-01&to=2026-12-22')->assertOk()
            ->assertJsonPath('data.total.requests', 3)
            ->assertJsonPath('data.total.input_tokens', 3000)
            ->assertJsonPath('data.days.0.date', '2026-12-20')
            ->assertJsonPath('data.days.0.output_tokens', 100)
            ->assertJsonCount(2, 'data.days');

        $this->api()->getJson('/api/v1/accounts/clinica-1/ai-usage?from=2026-12-21&to=2026-12-21')
            ->assertJsonPath('data.total.requests', 0);
    }
}
