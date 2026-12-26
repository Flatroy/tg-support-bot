<?php

namespace App\Actions\Telegram;

use App\DTOs\TelegramUpdateDto;
use App\DTOs\TGTextMessageDto;
use App\Jobs\SendMessage\SendTelegramMessageJob;
use App\Models\BotUser;
use App\Services\Button\ButtonParser;
use App\Services\Button\KeyboardBuilder;
use App\TelegramBot\TelegramMethods;

/**
 * Send start message.
 */
class SendStartMessage
{
    /**
     * Send start message. "/start vpn", from the link t.me/<bot>?start=vpn,
     * names the service; without one the bot asks for it with buttons.
     *
     * @param TelegramUpdateDto $update
     *
     * @return void
     */
    public function execute(TelegramUpdateDto $update): void
    {
        TelegramMethods::sendQueryTelegram('deleteMessage', [
            'chat_id' => $update->chatId,
            'message_id' => $update->messageId,
        ]);

        if ($update->typeSource === 'private') {
            $botUser = BotUser::getOrCreateByTelegramUpdate($update);
            $service = trim(substr((string) $update->text, strlen('/start')));
            $services = config('traffic_source.settings.telegram.services');

            if (isset($services[$service])) {
                (new SetUserService())->execute($botUser, $service);
                $parsedMessage = (new ButtonParser())->parse(__('messages.start'));
                $text = $parsedMessage->text;
                $keyboard = (new KeyboardBuilder())->buildTelegramKeyboard($parsedMessage);
            } else {
                $text = __('messages.choose_service');
                $keyboard = ['inline_keyboard' => [$this->serviceButtons($services)]];
            }

            $messageParamsDTO = TGTextMessageDto::from([
                'methodQuery' => 'sendMessage',
                'chat_id' => $update->chatId,
                'message_thread_id' => $update->messageThreadId,
                'text' => $text,
                'parse_mode' => 'html',
                'reply_markup' => $keyboard,
            ]);

            SendTelegramMessageJob::dispatch(
                $botUser->id,
                $update,
                $messageParamsDTO,
                'outgoing'
            );
        }
    }

    /**
     * @param array<string, string> $services
     *
     * @return array<int, array<string, string>>
     */
    private function serviceButtons(array $services): array
    {
        $buttons = [];
        foreach ($services as $key => $label) {
            $buttons[] = [
                'text' => $label,
                'callback_data' => SetUserService::CALLBACK_PREFIX . $key,
            ];
        }

        return $buttons;
    }
}
