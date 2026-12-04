<?php

// PEM keys for the encrypted login flow. Set LOGIN_PRIVATE_KEY and LOGIN_PUBLIC_KEY
// (base64 of the PEM files) on hosts with an ephemeral filesystem; otherwise the
// files from `php artisan login:generate-keys` are used.
$decode = fn (?string $value) => $value ? base64_decode($value, true) ?: null : null;

return [
    'private_key' => $decode(env('LOGIN_PRIVATE_KEY')),
    'public_key' => $decode(env('LOGIN_PUBLIC_KEY')),
];
