<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts only GOWA webhooks signed with the shared secret
 * (X-Hub-Signature-256: sha256=<HMAC-SHA256 of the raw body>).
 */
class GowaQuery
{
    /**
     * Handle an incoming request.
     *
     * @param Request                    $request
     * @param Closure(Request): Response $next
     *
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('traffic_source.settings.whatsapp.gowa.webhook_secret');

        if ($secret === '') {
            return $this->refuse('GOWA_WEBHOOK_SECRET is not set');
        }

        $expected = 'sha256=' . hash_hmac('sha256', $request->getContent(), $secret);

        if (!hash_equals($expected, (string) $request->header('X-Hub-Signature-256', ''))) {
            return $this->refuse('signature does not match');
        }

        return $next($request);
    }

    private function refuse(string $reason): Response
    {
        Log::warning("GOWA webhook refused: {$reason}");

        return response()->json(['message' => 'Access is forbidden'], Response::HTTP_FORBIDDEN);
    }
}
