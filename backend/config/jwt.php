<?php

return [
    'secret' => env('JWT_SECRET') ?: (env('APP_KEY') ?: 'edu-library-jwt-secret-change-me'),
    'ttl' => (int) env('JWT_TTL', 60 * 24 * 7),
    'issuer' => env('JWT_ISSUER', env('APP_NAME', 'edu-library')),
    'algorithm' => 'HS256',
];
