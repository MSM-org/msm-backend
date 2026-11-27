<?php

$config = [
    'private_key_bits' => 2048,
    'private_key_type' => OPENSSL_KEYTYPE_RSA,
    'config' => 'C:/xampp/php/extras/ssl/openssl.cnf',
];

$key = openssl_pkey_new($config);

if ($key === false) {
    throw new RuntimeException(
        "Key generation failed: " . openssl_error_string()
    );
}

openssl_pkey_export($key, $privateKey);

$details = openssl_pkey_get_details($key);
$publicKey = $details['key'];

$directory = __DIR__ . '/storage/app/keys';

if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}

file_put_contents(
    $directory . '/private.pem',
    $privateKey
);

file_put_contents(
    $directory . '/public.pem',
    $publicKey
);

echo "RSA keys generated successfully!";
