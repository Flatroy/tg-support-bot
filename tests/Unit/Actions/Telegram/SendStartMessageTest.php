<?php

namespace Tests\Unit\Actions\Telegram;

use App\Actions\Telegram\SendStartMessage;
use App\Jobs\SendMessage\SendTelegramMessageJob;
use App\Models\BotUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Mocks\Tg\TelegramUpdateDtoMock;
use Tests\TestCase;

class SendStartMessageTest extends TestCase
{
    use RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_send_start_message(): void
    {
        $dtoUpdateParams = TelegramUpdateDtoMock::getDtoParams();
        $dtoUpdateParams['message']['text'] = '/start';

        // Вызываем фабрику DTO
        $dto = TelegramUpdateDtoMock::getDto($dtoUpdateParams);
        $botUser = BotUser::getOrCreateByTelegramUpdate($dto);

        // Act
        (new SendStartMessage())->execute($dto);

        /** @phpstan-ignore-next-line */
        $pushed = Queue::pushedJobs()[SendTelegramMessageJob::class] ?? [];
        $this->assertCount(1, $pushed);

        $job = $pushed[0]['job'];

        // Assert
        $this->assertEquals($botUser->id, $job->botUserId);
        $this->assertEquals('sendMessage', $job->queryParams->methodQuery);
    }

    public function test_send_start_message_with_keyboard(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);
        $startText = "Welcome!\n[[Button|callback:test]]";

        $this->app->setLocale('ru');
        $this->app['translator']->addLines(['messages.start' => $startText], 'ru');

        $dtoUpdateParams = TelegramUpdateDtoMock::getDtoParams();
        $dtoUpdateParams['message']['text'] = '/start mail';

        $dto = TelegramUpdateDtoMock::getDto($dtoUpdateParams);
        BotUser::getOrCreateByTelegramUpdate($dto);

        (new SendStartMessage())->execute($dto);

        /** @phpstan-ignore-next-line */
        $pushed = Queue::pushedJobs()[SendTelegramMessageJob::class] ?? [];
        $this->assertCount(1, $pushed);

        $job = $pushed[0]['job'];

        $this->assertEquals('Welcome!', $job->queryParams->text);
        $this->assertNotNull($job->queryParams->reply_markup);
        $this->assertArrayHasKey('inline_keyboard', $job->queryParams->reply_markup);
    }

    public function test_start_link_saves_service_and_unknown_one_asks(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => true])]);

        $botUser = $this->start('/start vpn');
        $this->assertSame('vpn', $botUser->service);
        $this->assertNull($this->lastStartJob()->queryParams->reply_markup);

        foreach (['/start', '/start something'] as $text) {
            $botUser = $this->start($text);
            $this->assertNull($botUser->service);

            $params = $this->lastStartJob()->queryParams;
            $this->assertSame(__('messages.choose_service'), $params->text);
            $this->assertSame([
                ['text' => 'Email', 'callback_data' => 'service_mail'],
                ['text' => 'VPN', 'callback_data' => 'service_vpn'],
            ], $params->reply_markup['inline_keyboard'][0]);
        }
    }

    private function start(string $text): BotUser
    {
        $params = TelegramUpdateDtoMock::getDtoParams();
        $params['message']['text'] = $text;
        $params['message']['chat']['id'] = random_int(1, 1_000_000);
        $dto = TelegramUpdateDtoMock::getDto($params);

        (new SendStartMessage())->execute($dto);

        return BotUser::where('chat_id', $dto->chatId)->firstOrFail();
    }

    private function lastStartJob(): SendTelegramMessageJob
    {
        /** @phpstan-ignore-next-line */
        return last(Queue::pushedJobs()[SendTelegramMessageJob::class])['job'];
    }
}
