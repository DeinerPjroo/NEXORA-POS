<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Symfony\Component\HttpFoundation\Cookie;

final class CloudRequestForgery extends PreventRequestForgery
{
    protected function runningUnitTests()
    {
        return false;
    }

    protected function newCookie($request, $config)
    {
        return new Cookie('NEXORA-CLOUD-XSRF', $request->session()->token(), $this->availableAt(60 * $config['lifetime']), '/', $config['domain'], $config['secure'], false, false, $config['same_site'] ?? null, $config['partitioned'] ?? false);
    }
}
