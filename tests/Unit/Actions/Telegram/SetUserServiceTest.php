<?php

namespace Tests\Unit\Actions\Telegram;

use App\Actions\Telegram\SetUserService;
use App\DTOs\TelegramUpdateDto;
use App\Jobs\SendMessage\SendTelegramMessageJob;
use App\Jobs\SendTelegramSimpleQueryJob;
use App\Models\BotUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Mocks\Tg\TelegramUpdateDtoMock;
use Tests\TestCase;

class SetUserServiceTest extends TestCase
{
    use RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();

        config([
            'traffic_source.settings.telegram.group_id' => '-1001',
            'traffic_source.settings.telegram.secret_key' => 'secret',
            'traffic_source.settings.telegram.template_topic_name' => '{first_name}',
        ]);
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['first_name' => 'John', 'username' => 'john']])]);
    }

    public function test_existing_topic_is_renamed_and_gets_contact_card(): void
    {
        $botUser = $this->botUser(['topic_id' => 77]);

        (new SetUserService())->execute($botUser, 'vpn');

        $this->assertSame('vpn', $botUser->fresh()->service);
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/editForumTopic')
            && $request['name'] === '[VPN] John'
            && $request['message_thread_id'] === 77);
        Queue::assertPushed(
            SendTelegramSimpleQueryJob::class,
            fn (SendTelegramSimpleQueryJob $job): bool => str_contains($job->queryParams->text, 'Сервис: VPN') && $job->queryParams->message_thread_id === 77
        );
    }

    public function test_same_service_or_no_topic_sends_nothing(): void
    {
        (new SetUserService())->execute($this->botUser(['topic_id' => 77, 'service' => 'vpn']), 'vpn');
        (new SetUserService())->execute($this->botUser(['chat_id' => 6]), 'mail');

        Http::assertNothingSent();
        Queue::assertNothingPushed();
        $this->assertSame('mail', BotUser::where('chat_id', 6)->firstOrFail()->service);
    }

    public function test_button_saves_service_and_replaces_question(): void
    {
        $botUser = $this->botUser();

        (new SetUserService())->executeFromButton($botUser, $this->buttonUpdate('service_mail'));

        $this->assertSame('mail', $botUser->fresh()->service);
        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/answerCallbackQuery') && $request['callback_query_id'] === '4382bfdwdsb323b2d9');
        Queue::assertPushed(
            SendTelegramSimpleQueryJob::class,
            fn (SendTelegramSimpleQueryJob $job): bool => $job->queryParams->methodQuery === 'editMessageText'
                && $job->queryParams->message_id === 15
                && str_starts_with($job->queryParams->text, '<b>Email</b>')
        );
    }

    public function test_unknown_button_and_banned_user_change_nothing(): void
    {
        $botUser = $this->botUser();
        (new SetUserService())->executeFromButton($botUser, $this->buttonUpdate('service_other'));

        $botUser->update(['is_banned' => true]);
        (new SetUserService())->executeFromButton($botUser, $this->buttonUpdate('service_mail'));

        $this->assertNull($botUser->fresh()->service);
        Queue::assertNothingPushed();
    }

    #[TestWith(['/start vpn', 'outgoing', 'vpn'])]
    #[TestWith(['/started a trial', 'incoming', null])]
    public function test_webhook_handles_start_link_and_passes_other_text_to_managers(string $text, string $typeMessage, ?string $service): void
    {
        $params = TelegramUpdateDtoMock::getDtoParams();
        $params['message']['chat']['id'] = 5;
        $params['message']['text'] = $text;

        $this->postJson('/api/telegram/bot', $params, ['X-Telegram-Bot-Api-Secret-Token' => 'secret'])->assertOk();

        Queue::assertPushed(SendTelegramMessageJob::class, fn (SendTelegramMessageJob $job): bool => $job->typeMessage === $typeMessage);
        $this->assertSame($service, BotUser::where('chat_id', 5)->firstOrFail()->service);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function botUser(array $attributes = []): BotUser
    {
        return BotUser::create(['chat_id' => 5, 'platform' => 'telegram', ...$attributes])->refresh();
    }

    private function buttonUpdate(string $data): TelegramUpdateDto
    {
        $update = TelegramUpdateDto::fromRequest(Request::create('api/telegram/bot', 'POST', [
            'update_id' => 1,
            'callback_query' => [
                'id' => '4382bfdwdsb323b2d9',
                'from' => ['id' => 5, 'is_bot' => false],
                'message' => ['message_id' => 15, 'chat' => ['id' => 5, 'type' => 'private'], 'text' => 'question'],
                'data' => $data,
            ],
        ]));
        $this->assertNotNull($update);

        return $update;
    }
}
