<?php

namespace App\Http\Services\Auth;

use Illuminate\Support\Facades\File;
use phpseclib3\Crypt\RSA;

class LoginDecryptor
{
    public function decrypt(string $jwe): array
    {
        // LoginRequest already checked that there are five parts.
        [$header, $wrappedKey, $iv, $ciphertext, $tag] = explode('.', $jwe);

        $privateKey = RSA::loadPrivateKey(
            config('login.private_key')
                ?? File::get(storage_path('app/private/login/private.pem'))
        )
            ->withPadding(RSA::ENCRYPTION_OAEP)
            ->withHash('sha256')
            ->withMGFHash('sha256');

        try {
            $settings = json_decode(
                $this->decode($header), true, 8, JSON_THROW_ON_ERROR
            );

            if (!is_array($settings) || count($settings) !== 3 ||
                ($settings['alg'] ?? null) !== 'RSA-OAEP-256' ||
                ($settings['enc'] ?? null) !== 'A256GCM' ||
                ($settings['kid'] ?? null) !== 'login-1') {
                throw new \UnexpectedValueException();
            }

            $wrappedKey = $this->decode($wrappedKey);
            $iv = $this->decode($iv);
            $tag = $this->decode($tag);

            if (strlen($wrappedKey) !== intdiv($privateKey->getLength() + 7, 8) ||
                strlen($iv) !== 12 || strlen($tag) !== 16) {
                throw new \UnexpectedValueException();
            }

            // RSA opens the temporary AES key that React generated.
            $aesKey = $privateKey->decrypt($wrappedKey);

            if (strlen($aesKey) !== 32) {
                throw new \UnexpectedValueException();
            }

            // AES opens the actual credentials and verifies their integrity.
            $plaintext = openssl_decrypt(
                $this->decode($ciphertext),
                'aes-256-gcm',
                $aesKey,
                OPENSSL_RAW_DATA,
                $iv,
                $tag,
                $header
            );

            if ($plaintext === false) {
                throw new \UnexpectedValueException();
            }

            $data = json_decode($plaintext, true, 8, JSON_THROW_ON_ERROR);

            if (!is_array($data) || array_is_list($data)) {
                throw new \UnexpectedValueException();
            }

            return $data;
        } catch (\Exception) {
            abort(400, 'Invalid encrypted login request.');
        }
    }

    private function decode(string $part): string
    {
        $bytes = base64_decode(strtr($part, '-_', '+/'), true);

        if ($bytes === false ||
            rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=') !== $part) {
            throw new \UnexpectedValueException();
        }

        return $bytes;
    }
}
