<?php

namespace App\Modules\Integrations\Marketplace\Services;

/** HMAC-SHA256 over the timestamp, a dot and the raw body, with a secret that only the Marketplace knows. */
class WebhookSignature
{
    private const int MAX_AGE_SECONDS = 300;

    /** @return list<string> the present secret, and the former one while it is being replaced */
    public function secrets(): array
    {
        return array_values(array_filter([config('marketplace.webhooks.secret'), config('marketplace.webhooks.previous_secret')], filled(...)));
    }

    public function isValid(string $timestamp, string $signature, string $body): bool
    {
        if (! ctype_digit($timestamp) || strlen($timestamp) > 12 || abs(now()->getTimestamp() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            return false;
        }

        foreach ($this->secrets() as $secret) {
            if (hash_equals(self::sign($timestamp, $body, $secret), $signature)) {
                return true;
            }
        }

        return false;
    }

    public static function sign(string $timestamp, string $body, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
