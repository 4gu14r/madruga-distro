<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\TelegramConnection;
use App\Models\TelegramLinkToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TelegramIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.locale' => 'pt_BR',
            'services.telegram.bot_token' => '123456:test-token',
            'services.telegram.webhook_secret' => 'test-webhook-secret',
        ]);

        Http::fake([
            'https://api.telegram.org/*' => Http::response([
                'ok' => true,
                'result' => [
                    'username' => 'madruga_low_stock_bot',
                    'message_id' => 1,
                ],
            ], 200),
        ]);

        $adminRole = Role::findOrCreate('admin', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole($adminRole);
    }

    public function test_command_setup_removes_slash_commands_from_the_telegram_menu(): void
    {
        config(['app.url' => 'https://madruga.example']);

        $this->artisan('telegram:webhook:set')->assertExitCode(0);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/setWebhook')
            && $request['url'] === 'https://madruga.example/api/telegram/webhook');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/deleteMyCommands'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/setMyCommands'));
    }

    public function test_command_setup_refreshes_the_keyboard_for_the_confirmed_chat(): void
    {
        config(['app.url' => 'https://madruga.example']);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $this->artisan('telegram:webhook:set')->assertExitCode(0);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Use o botão abaixo')
            && $request['reply_markup']['keyboard'] === [['🔎 Verificar estoque']]
            && $request['reply_markup']['is_persistent'] === true
            && $request['reply_markup']['resize_keyboard'] === true);
    }

    public function test_linked_private_chat_can_request_a_manual_low_stock_check_with_the_button(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Cerveja',
            'category_id' => $category->id,
        ]);

        Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 107,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '🔎 Verificar estoque',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'VERIFICAÇÃO MANUAL DE ESTOQUE')
            && str_contains($request['text'], 'Cerveja')
            && str_contains($request['text'], '2')
            && $request['reply_markup']['keyboard'] === [['🔎 Verificar estoque']]
            && $request['reply_markup']['is_persistent'] === true);
    }

    public function test_linked_private_chat_can_request_a_manual_low_stock_check(): void
    {
        $category = Category::factory()->create();
        $lowStockProduct = Product::factory()->create([
            'name' => 'Refrigerante',
            'category_id' => $category->id,
        ]);
        $normalStockProduct = Product::factory()->create([
            'name' => 'Água mineral',
            'category_id' => $category->id,
        ]);

        Stock::query()->create([
            'product_id' => $lowStockProduct->id,
            'quantity' => 3,
        ]);
        Stock::query()->create([
            'product_id' => $normalStockProduct->id,
            'quantity' => 6,
        ]);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 105,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '/check@madruga_low_stock_bot',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'VERIFICAÇÃO MANUAL DE ESTOQUE')
            && str_contains($request['text'], 'Refrigerante')
            && str_contains($request['text'], '3')
            && ! str_contains($request['text'], 'Água mineral')
            && $request['reply_markup']['keyboard'] === [['🔎 Verificar estoque']]
            && $request['reply_markup']['is_persistent'] === true);
    }

    public function test_manual_low_stock_check_reports_when_there_are_no_low_stock_items(): void
    {
        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $this->sendCheckUpdate('/check', '987654321');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Verificação concluída')
            && str_contains($request['text'], 'Nenhum produto está com estoque baixo'));
    }

    public function test_manual_low_stock_check_explains_when_no_telegram_chat_is_confirmed(): void
    {
        $this->sendCheckUpdate('/check', '987654321');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Para consultar o estoque')
            && str_contains($request['text'], 'confirme a conexão'));

        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_manual_low_stock_check_does_not_disclose_stock_to_another_chat(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Produto reservado',
            'category_id' => $category->id,
        ]);

        Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'connected_at' => now(),
        ]);

        $this->sendCheckUpdate('/check', '123123123');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '123123123'
            && str_contains($request['text'], 'Para consultar o estoque')
            && ! str_contains($request['text'], 'Produto reservado'));
    }

    public function test_admin_can_link_a_private_chat_and_confirm_it_from_the_panel(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Refrigerante',
            'category_id' => $category->id,
        ]);

        Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        $plainToken = $this->requestLink($this->admin);

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 100,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '/start ' . $plainToken,
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Seu Telegram foi identificado')
            && str_contains($request['text'], 'Confirmar conexão')
            && $request['reply_markup']['keyboard'] === [['🔎 Verificar estoque']]
            && $request['reply_markup']['is_persistent'] === true);

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->assertSame('987654321', $linkToken->pending_chat_id);
        $this->assertNotNull($linkToken->used_at);

        $this->actingAs($this->admin)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('telegram.can_manage', true)
                ->where('telegram.connected', false)
                ->where('telegram.pending_link_token_id', $linkToken->id)
                ->missing('telegram.chat_id')
            );

        $this->actingAs($this->admin)
            ->post(route('profile.telegram.confirm', $linkToken->id))
            ->assertRedirect();

        $connection = TelegramConnection::query()
            ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
            ->firstOrFail();

        $this->assertSame('987654321', $connection->chat_id);
        $this->assertSame($this->admin->id, $connection->linked_by_user_id);
        $this->assertNotNull($connection->connected_at);
        $this->assertDatabaseCount('telegram_link_tokens', 0);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Refrigerante'));
    }

    public function test_super_admin_can_manage_the_telegram_integration_from_the_profile(): void
    {
        $superAdminRole = Role::findOrCreate('Super Admin', 'web');
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole($superAdminRole);

        $this->actingAs($superAdmin)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Edit')
                ->where('telegram.can_manage', true)
                ->where('telegram.connected', false)
            );

        $plainToken = $this->requestLink($superAdmin);
        $this->sendStartUpdate($plainToken, '987654321');

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->actingAs($superAdmin)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('telegram.can_manage', true)
                ->where('telegram.pending_link_token_id', $linkToken->id)
            );

        $this->actingAs($superAdmin)
            ->post(route('profile.telegram.confirm', $linkToken->id))
            ->assertRedirect();

        $connection = TelegramConnection::query()
            ->where('connection_key', TelegramConnection::PRIMARY_CONNECTION)
            ->firstOrFail();

        $this->assertSame('987654321', $connection->chat_id);
        $this->assertSame($superAdmin->id, $connection->linked_by_user_id);

        $this->actingAs($superAdmin)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('telegram.can_manage', true)
                ->where('telegram.connected', true)
            );

        $this->actingAs($superAdmin)
            ->delete(route('profile.telegram.disconnect'))
            ->assertRedirect();

        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_pending_telegram_link_does_not_receive_alerts_before_panel_confirmation(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'name' => 'Produto pendente',
            'category_id' => $category->id,
        ]);
        $stock = Stock::query()->create([
            'product_id' => $product->id,
            'quantity' => 5,
        ]);

        $plainToken = $this->requestLink($this->admin);
        $this->sendStartUpdate($plainToken, '987654321');

        // The webhook sends onboarding guidance but does not activate the connection.
        app(\App\Services\Stock\LowStockService::class)->synchronizeStock($stock->id);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && str_contains($request['text'], 'ESTOQUE BAIXO'));
        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_users_without_administrator_roles_cannot_manage_the_integration(): void
    {
        $regularUser = User::factory()->create();

        $this->actingAs($regularUser)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('telegram.can_manage', false));

        $this->actingAs($regularUser)
            ->post(route('profile.telegram.link'))
            ->assertForbidden();

        $this->actingAs($regularUser)
            ->delete(route('profile.telegram.disconnect'))
            ->assertForbidden();

        $this->assertDatabaseCount('telegram_link_tokens', 0);
        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_webhook_rejects_missing_or_incorrect_secret_header(): void
    {
        $payload = [
            'update_id' => 101,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '/start ' . str_repeat('a', 48),
            ],
        ];

        $this->postJson('/api/telegram/webhook', $payload)->assertForbidden();

        $this->postJson('/api/telegram/webhook', $payload, [
            'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
        ])->assertForbidden();

        $this->assertDatabaseCount('telegram_link_tokens', 0);
    }

    public function test_webhook_ignores_group_chats_and_non_start_messages(): void
    {
        $plainToken = $this->requestLink($this->admin);

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 102,
            'message' => [
                'chat' => ['id' => -100123456789, 'type' => 'supergroup'],
                'text' => '/start ' . $plainToken,
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        $this->postJson('/api/telegram/webhook', [
            'update_id' => 103,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '/unsupported',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->assertNull($linkToken->used_at);
        $this->assertNull($linkToken->pending_chat_id);
        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_link_token_is_single_use_and_cannot_be_confirmed_by_another_admin(): void
    {
        $plainToken = $this->requestLink($this->admin);
        $this->sendStartUpdate($plainToken, '987654321');

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        // A replay from another private chat must not replace the first pending chat.
        $this->sendStartUpdate($plainToken, '123123123');

        $linkToken->refresh();
        $this->assertSame('987654321', $linkToken->pending_chat_id);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '123123123'
            && str_contains($request['text'], 'Não foi possível validar este link'));

        $anotherAdminRole = Role::findOrCreate('admin', 'web');
        $anotherAdmin = User::factory()->create();
        $anotherAdmin->assignRole($anotherAdminRole);

        $this->actingAs($anotherAdmin)
            ->post(route('profile.telegram.confirm', $linkToken->id))
            ->assertRedirect();

        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_profile_explains_when_the_latest_telegram_link_has_expired(): void
    {
        $plainToken = $this->requestLink($this->admin);

        TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->update(['expires_at' => now()->subSecond()]);

        $this->actingAs($this->admin)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('telegram.link_expired', true)
                ->where('telegram.pending_link_token_id', null));
    }

    public function test_expired_link_token_is_ignored_by_the_webhook(): void
    {
        $plainToken = $this->requestLink($this->admin);

        TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->update(['expires_at' => now()->subSecond()]);

        $this->sendStartUpdate($plainToken, '987654321');

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->assertNull($linkToken->used_at);
        $this->assertNull($linkToken->pending_chat_id);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Não foi possível validar este link'));
    }

    public function test_plain_start_explains_how_to_connect_from_the_profile(): void
    {
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 104,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '/start',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Conectar Telegram')
            && str_contains($request['text'], 'Verificar estoque')
            && $request['reply_markup']['keyboard'] === [['🔎 Verificar estoque']]);

        $this->assertDatabaseCount('telegram_link_tokens', 0);
        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_same_private_chat_can_repeat_start_to_receive_the_onboarding_guidance_again(): void
    {
        $plainToken = $this->requestLink($this->admin);

        $this->sendStartUpdate($plainToken, '987654321');
        $this->sendStartUpdate($plainToken, '987654321');

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->assertSame('987654321', $linkToken->pending_chat_id);
        $this->assertNotNull($linkToken->used_at);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Seu Telegram foi identificado')
            && $request['reply_markup']['keyboard'] === [['🔎 Verificar estoque']]);
    }

    public function test_unknown_start_token_receives_a_generic_message_without_exposing_token_details(): void
    {
        $this->sendStartUpdate(str_repeat('z', 48), '987654321');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], 'Não foi possível validar este link'));

        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_telegram_api_failure_does_not_prevent_a_valid_link_from_becoming_pending(): void
    {
        Http::fake([
            'https://api.telegram.org/*' => Http::response([
                'ok' => false,
                'description' => 'Telegram API unavailable',
            ], 503),
        ]);

        $plainToken = $this->requestLink($this->admin);
        $this->sendStartUpdate($plainToken, '987654321');

        $linkToken = TelegramLinkToken::query()
            ->where('token_hash', hash('sha256', $plainToken))
            ->firstOrFail();

        $this->assertSame('987654321', $linkToken->pending_chat_id);
        $this->assertNotNull($linkToken->used_at);
    }

    public function test_disconnect_removes_the_only_destination_immediately(): void
    {
        TelegramConnection::query()->create([
            'connection_key' => TelegramConnection::PRIMARY_CONNECTION,
            'chat_id' => '987654321',
            'linked_by_user_id' => $this->admin->id,
            'connected_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('profile.telegram.disconnect'), ['chat_id' => '123123123'])
            ->assertRedirect();

        $this->assertDatabaseCount('telegram_connections', 0);
    }

    public function test_help_command_lists_all_commands_without_a_confirmed_connection(): void
    {
        $this->postJson('/api/telegram/webhook', [
            'update_id' => 106,
            'message' => [
                'chat' => ['id' => 987654321, 'type' => 'private'],
                'text' => '/help@madruga_low_stock_bot',
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/sendMessage')
            && (string) $request['chat_id'] === '987654321'
            && str_contains($request['text'], '/start')
            && str_contains($request['text'], '/check')
            && str_contains($request['text'], '/help'));

        $this->assertDatabaseCount('telegram_connections', 0);
    }

    private function requestLink(User $admin): string
    {
        $this->actingAs($admin)
            ->post(route('profile.telegram.link'))
            ->assertRedirect()
            ->assertSessionHas('telegram_link_url');

        $url = (string) session('telegram_link_url');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $this->assertStringStartsWith('https://t.me/madruga_low_stock_bot?start=', $url);
        $this->assertArrayHasKey('start', $query);
        $this->assertSame(48, strlen($query['start']));

        return $query['start'];
    }

    private function sendStartUpdate(string $plainToken, string $chatId): void
    {
        $this->postJson('/api/telegram/webhook', [
            'update_id' => random_int(1000, 999999),
            'message' => [
                'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                'text' => '/start ' . $plainToken,
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();
    }

    private function sendCheckUpdate(string $command, string $chatId): void
    {
        $this->postJson('/api/telegram/webhook', [
            'update_id' => random_int(1000, 999999),
            'message' => [
                'chat' => ['id' => (int) $chatId, 'type' => 'private'],
                'text' => $command,
            ],
        ], [
            'X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret',
        ])->assertOk();
    }
}
