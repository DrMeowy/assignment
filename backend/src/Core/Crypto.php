<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Crypto
{
    private const CIPHER = 'aes-256-gcm';

    public function __construct(private readonly string $secret)
    {
    }

    private function deriveKey(): string
    {
        return hash('sha256', $this->secret, true);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function randomToken(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /**
     * Encrypt a digital game key using AES-256-GCM.
     *
     * @return array{encrypted: string, iv: string, tag: string, last4: string}
     */
    public function encryptKey(string $plainKey): array
    {
        $iv = random_bytes(openssl_cipher_iv_length(self::CIPHER));
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plainKey,
            self::CIPHER,
            $this->deriveKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($ciphertext === false || $tag === '') {
            throw new RuntimeException('Failed to encrypt digital key.');
        }

        $clean = preg_replace('/[^A-Za-z0-9]/', '', $plainKey) ?? $plainKey;
        $last4 = strtoupper(substr($clean, -4));

        return [
            'encrypted' => base64_encode($ciphertext),
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'last4' => $last4,
        ];
    }

    public function decryptKey(string $encryptedB64, string $ivB64, string $tagB64): string
    {
        $ciphertext = base64_decode($encryptedB64, true);
        $iv = base64_decode($ivB64, true);
        $tag = base64_decode($tagB64, true);

        if ($ciphertext === false || $iv === false || $tag === false) {
            throw new RuntimeException('Corrupted encrypted key payload.');
        }

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->deriveKey(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plain === false) {
            throw new RuntimeException('Failed to decrypt digital key.');
        }

        return $plain;
    }

    public static function maskKey(string $last4): string
    {
        return 'XXXX-XXXX-XXXX-' . strtoupper($last4);
    }
}
