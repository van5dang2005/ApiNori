<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class SocketService
{
    protected string $socketUrl;

    public function __construct()
    {
        $this->socketUrl = config('services.socket.url');
    }

    public function emit(string $event, array $payload)
    {
        try {
            Http::timeout(2)->post($this->socketUrl . '/emit', [
                'event' => $event,
                'payload' => $payload,
            ]);
        } catch (\Throwable $e) {
            // shared host → không throw, chỉ log
            logger()->warning('Socket emit failed', [
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
