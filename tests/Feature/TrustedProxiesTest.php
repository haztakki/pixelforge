<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/client-ip', fn (Request $request) => $request->ip());
});

it('sees the visitor through Cloudflare and Kamal\'s proxy', function () {
    $this
        ->withServerVariables(['REMOTE_ADDR' => '172.18.0.2'])
        ->withHeader('X-Forwarded-For', '203.0.113.7, 104.16.0.1')
        ->get('/client-ip')
        ->assertSee('203.0.113.7');
});

it('ignores an X-Forwarded-For that did not come through Cloudflare', function () {
    $this
        ->withServerVariables(['REMOTE_ADDR' => '172.18.0.2'])
        ->withHeader('X-Forwarded-For', '203.0.113.7, 198.51.100.9')
        ->get('/client-ip')
        ->assertSee('198.51.100.9');
});
