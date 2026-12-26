<?php

use App\Http\Controllers\AiTelegramBotController;
use App\Http\Controllers\ExternalTrafficController;
use App\Http\Controllers\FilesController;
use App\Http\Controllers\GowaBotController;
use App\Http\Controllers\TelegramBotController;
use App\Http\Controllers\VkBotController;
use App\Http\Controllers\WahaBotController;
use App\Http\Controllers\WahaValidationController;
use App\Http\Controllers\WhatsAppBotController;
use App\Middleware\ApiQuery;
use App\Middleware\GowaQuery;
use App\Middleware\TelegramQuery;
use App\Middleware\VkQuery;
use App\Middleware\WhatsAppQuery;
use App\TelegramBot\TelegramMethods;
use Illuminate\Support\Facades\Route;

Route::group([
    'prefix' => 'telegram',
], function () {
    Route::post('ai/bot', [AiTelegramBotController::class, 'bot_query'])->middleware(TelegramQuery::class);

    Route::post('bot', [TelegramBotController::class, 'bot_query'])->middleware(TelegramQuery::class);

    Route::get('set_webhook', function () {
        $queryParams = [
            'url' => config('app.url') . '/api/telegram/bot',
            'max_connections' => 40,
            'drop_pending_updates' => true,
            'secret_token' => config('traffic_source.settings.telegram.secret_key'),
        ];
        $result = TelegramMethods::sendQueryTelegram('setWebhook', $queryParams);

        return response()->json($result->rawData);
    });
});

Route::group([
    'prefix' => 'vk',
], function () {
    Route::post('bot', [VkBotController::class, 'bot_query'])->middleware(VkQuery::class);
});

Route::group([
    'prefix' => 'whatsapp',
], function () {
    Route::get('bot', [WhatsAppBotController::class, 'verify']);
    Route::post('bot', [WhatsAppBotController::class, 'bot_query'])->middleware(WhatsAppQuery::class);
});

Route::group([
    'prefix' => 'waha',
], function () {
    Route::post('bot', [WahaBotController::class, 'bot_query']);
    Route::post('validate', [WahaValidationController::class, 'validateConnection']);
    Route::get('health', [WahaValidationController::class, 'health']);
    Route::post('test-image', [WahaValidationController::class, 'testImage']);
});

Route::group([
    'prefix' => 'gowa',
], function () {
    Route::post('bot', [GowaBotController::class, 'bot_query'])->middleware(GowaQuery::class);
});

Route::group([
    'prefix' => 'external',
    'middleware' => ApiQuery::class,
], function () {
    Route::group([
        'prefix' => '{external_id}',
    ], function () {
        Route::group([
            'prefix' => 'messages',
        ], function () {
            Route::get('/{id_message}', [ExternalTrafficController::class, 'show'])->name('show');
            Route::get('/', [ExternalTrafficController::class, 'index'])->name('index');
            Route::post('/', [ExternalTrafficController::class, 'store'])->name('store');
            Route::put('/', [ExternalTrafficController::class, 'update'])->name('update');
            Route::delete('/', [ExternalTrafficController::class, 'destroy'])->name('destroy');
        });

        Route::group([
            'prefix' => 'files',
        ], function () {
            Route::post('/', [ExternalTrafficController::class, 'sendFile'])->name('file_send');
        });
    });
});

Route::group([
    'prefix' => 'files',
], function () {
    Route::get('{file_id}', [FilesController::class, 'getFileStream'])
        ->where('file_id', '[A-Za-z0-9\-_]+')
        ->name('stream_file');

    Route::post('{file_id}', [FilesController::class, 'getFileDownload'])
        ->where('file_id', '[A-Za-z0-9\-_]+')
        ->name('download_file');
});
