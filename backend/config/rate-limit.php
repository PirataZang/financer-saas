<?php

/*
| Named request limits, keyed by the client IP. Each profile becomes a Laravel rate limiter
| (registered in AppServiceProvider) and is applied with the native middleware:
|     Route::middleware('throttle:public')
| `default` covers every API route (bootstrap/app.php). A request beyond max_attempts within
| decay_seconds gets HTTP 429 with Retry-After / X-RateLimit-* headers.
|
| The client IP is resolved through TrustProxies (TRUSTED_PROXIES in .env) so users behind
| Nginx/Docker don't share one bucket and X-Forwarded-For can't be spoofed by direct clients.
*/

return [
    // Authenticated SPA traffic: a single screen already makes several calls
    // (session check, listing, pagination), so this is per-IP headroom, not 5/30.
    'default' => [
        'max_attempts' => (int) env('RATE_LIMIT_DEFAULT_MAX', 120),
        'decay_seconds' => (int) env('RATE_LIMIT_DEFAULT_DECAY', 60),
    ],

    // Unauthenticated endpoints (e.g. POST /api/public/customers).
    'public' => [
        'max_attempts' => (int) env('RATE_LIMIT_PUBLIC_MAX', 5),
        'decay_seconds' => (int) env('RATE_LIMIT_PUBLIC_DECAY', 30),
    ],

    // Login: slows down password guessing.
    'authentication' => [
        'max_attempts' => (int) env('RATE_LIMIT_AUTH_MAX', 5),
        'decay_seconds' => (int) env('RATE_LIMIT_AUTH_DECAY', 30),
    ],

    // Password recovery codes (each one may land in someone's inbox). Also capped per account in AuthService.
    'password-code' => [
        'max_attempts' => (int) env('RATE_LIMIT_PASSWORD_CODE_MAX', 5),
        'decay_seconds' => (int) env('RATE_LIMIT_PASSWORD_CODE_DECAY', 600),
    ],

    // Portal do cliente: e-mail checks + code e-mails (each one also lands in a customer's inbox).
    'portal-code' => [
        'max_attempts' => (int) env('RATE_LIMIT_PORTAL_CODE_MAX', 10),
        'decay_seconds' => (int) env('RATE_LIMIT_PORTAL_CODE_DECAY', 600),
    ],

    // Integrations: each manual sync calls the provider's API many times; the scheduler covers the rest.
    'integration-sync' => [
        'max_attempts' => (int) env('RATE_LIMIT_INTEGRATION_SYNC_MAX', 6),
        'decay_seconds' => (int) env('RATE_LIMIT_INTEGRATION_SYNC_DECAY', 600),
    ],

    // Connection attempts (each one validates a token against the provider).
    'integration-connect' => [
        'max_attempts' => (int) env('RATE_LIMIT_INTEGRATION_CONNECT_MAX', 10),
        'decay_seconds' => (int) env('RATE_LIMIT_INTEGRATION_CONNECT_DECAY', 600),
    ],

    // "Enviar e-mail de teste" (Portal do cliente › E-mail): each one connects to an outside SMTP server.
    'mail-test' => [
        'max_attempts' => (int) env('RATE_LIMIT_MAIL_TEST_MAX', 5),
        'decay_seconds' => (int) env('RATE_LIMIT_MAIL_TEST_DECAY', 600),
    ],

    // Telegram bot (routes/api.php `bot`). Every bot request comes from the same container IP,
    // so these are keyed per Telegram user (`by_header`, set by the bot and checked by BotMiddleware).
    'bot' => [
        'max_attempts' => (int) env('RATE_LIMIT_BOT_MAX', 60),
        'decay_seconds' => (int) env('RATE_LIMIT_BOT_DECAY', 60),
        'by_header' => 'X-Telegram-User-Id',
    ],

    // Activation-code guesses.
    'bot-activation' => [
        'max_attempts' => (int) env('RATE_LIMIT_BOT_ACTIVATION_MAX', 5),
        'decay_seconds' => (int) env('RATE_LIMIT_BOT_ACTIVATION_DECAY', 600),
        'by_header' => 'X-Telegram-User-Id',
    ],

    // Caps how many transactions one Telegram user can create (runaway loops, stolen phone).
    'bot-transactions' => [
        'max_attempts' => (int) env('RATE_LIMIT_BOT_TRANSACTIONS_MAX', 30),
        'decay_seconds' => (int) env('RATE_LIMIT_BOT_TRANSACTIONS_DECAY', 3600),
        'by_header' => 'X-Telegram-User-Id',
    ],
];
