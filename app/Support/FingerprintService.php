<?php

namespace App\Support;

use Illuminate\Http\Request;

class FingerprintService
{
    public static function forRequest(Request $r, ?int $userId): string
    {
        $salt = config('app.analytics_salt', env('ANALYTICS_HMAC_SALT', 'dev'));
        $day  = now()->toDateString();

        if ($userId) {
            $payload = "u:$userId:$day";
        } else {
            // Coarse IP (last 2 octets only) + UA hash + day
            $ip = (string) $r->ip();
            $parts = explode('.', $ip);
            if (count($parts) === 4) {
                $ipCoarse = $parts[0].'.'.$parts[1].'.x.x';
            } else {
                // IPv6: keep first 4 hextets
                $ipCoarse = implode(':', array_slice(explode(':', $ip), 0, 4)).':*:*:*:*';
            }
            $uaHash = substr(hash('sha256', (string) $r->userAgent()), 0, 16);
            $sid    = substr((string) $r->session()->getId(), 0, 16);
            $payload = "g:$ipCoarse:$uaHash:$sid:$day";
        }

        return hash_hmac('sha256', $payload, $salt);
    }
}
