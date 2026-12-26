<?php

declare(strict_types=1);

namespace Tests\Unit\Middleware;

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GowaQueryTest extends TestCase
{
    // The controller answers an event that it does not know with 200 and does nothing else
    private const BODY = '{"event":"unknown","payload":{}}';

    private const SECRET = 'test-secret';

    public function test_signed_request_reaches_controller(): void
    {
        $this->sendWebhook(self::SECRET, $this->sign(self::BODY, self::SECRET))->assertOk();
    }

    #[TestWith([''])]
    #[TestWith(['sha256='])]
    #[TestWith(['sha256=wrong'])]
    public function test_bad_signature_is_refused(string $signature): void
    {
        $this->sendWebhook(self::SECRET, $signature)->assertForbidden();
    }

    public function test_signature_of_another_body_is_refused(): void
    {
        $this->sendWebhook(self::SECRET, $this->sign('{}', self::SECRET))->assertForbidden();
    }

    public function test_request_is_refused_when_secret_is_not_set(): void
    {
        $this->sendWebhook('', $this->sign(self::BODY, ''))->assertForbidden();
    }

    private function sign(string $body, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $body, $secret);
    }

    /**
     * @return TestResponse<\Illuminate\Http\Response>
     */
    private function sendWebhook(string $secret, string $signature): TestResponse
    {
        config(['traffic_source.settings.whatsapp.gowa.webhook_secret' => $secret]);

        return $this->call('POST', '/api/gowa/bot', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ], self::BODY);
    }
}
