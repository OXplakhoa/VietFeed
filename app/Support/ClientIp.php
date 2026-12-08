<?php

namespace App\Support;

use Illuminate\Http\Request;

class ClientIp
{
    /** Real visitor IP: behind Cloudflare the header is honoured only when the hop came from a trusted proxy. */
    public static function of(Request $request): string
    {
        $cf = $request->headers->get('CF-Connecting-IP');
        if ($cf && $request->isFromTrustedProxy() && filter_var($cf, FILTER_VALIDATE_IP)) {
            return $cf;
        }

        return (string) $request->ip();
    }
}
