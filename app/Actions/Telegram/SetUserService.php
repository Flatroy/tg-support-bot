<?php

namespace App\Actions\Telegram;

use App\DTOs\TelegramUpdateDto;
use App\DTOs\TGTextMessageDto;
use App\Jobs\SendTelegramSimpleQueryJob;
use App\Jobs\TopicCreateJob;
use App\Models\BotUser;
use App\TelegramBot\TelegramMethods;

/**
 * Remember which service the user writes about and show it in the topic.
 */
class SetUserService
{
    public const CALLBACK_PREFIX = 'service_';

    /**
     * Save the service. An existing topic is renamed and gets a new contact
     * card, so the managers see from which message on it applies.
     *
     * @param BotUser $botUser
     * @param string  $service Key of traffic_source.settings.telegram.services
     *
     * @return void
     */
    public function execute(BotUser $botUser, string $service): void
    {
        if ($botUser->service === $service) {
            return;
        }

        $botUser->update(['service' => $service]);

        if (empty($botUser->topic_id)) {
            return;
        }

        TelegramMethods::sendQueryTelegram('editForumTopic', [
            'chat_id' => config('traffic_source.settings.telegram.group_id'),
            'message_thread_id' => $botUser->topic_id,
            'name' => (new TopicCreateJob($botUser->id))->topicName($botUser),
        ]);

        (new SendContactMessage())->execute($botUser);
    }

    /**
     * The user tapped a service button under the question of /start.
     *
     * @param BotUser           $botUser
     * @param TelegramUpdateDto $update
     *
     * @return void
     */
    public function executeFromButton(BotUser $botUser, TelegramUpdateDto $update): void
    {
        TelegramMethods::sendQueryTelegram('answerCallbackQuery', [
            'callback_query_id' => $update->callbackId,
        ]);

        $service = substr((string) $update->callbackData, strlen(self::CALLBACK_PREFIX));
        $label = config('traffic_source.settings.telegram.services')[$service] ?? null;

        if ($label === null || $botUser->isBanned()) {
            return;
        }

        $this->execute($botUser, $service);

        SendTelegramSimpleQueryJob::dispatch(TGTextMessageDto::from([
            'methodQuery' => 'editMessageText',
            'chat_id' => $update->chatId,
            'message_id' => $update->messageId,
            'text' => "<b>{$label}</b>\n" . __('messages.start'),
            'parse_mode' => 'html',
        ]));
    }
}
