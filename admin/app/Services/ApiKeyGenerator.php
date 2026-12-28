<?php

namespace App\Services;

class ApiKeyGenerator
{
    /**
     * Generate a random API key and its SHA-256 digest.
     * The plaintext key is returned once and must never be persisted.
     *
     * @return array{plain: string, hash: string}
     */
    public function generate(): array
    {
        $plain = 'gg_'.bin2hex(random_bytes(24));

        return [
            'plain' => $plain,
            'hash' => $this->hash($plain),
        ];
    }

    public function hash(string $plainKey): string
    {
        return hash('sha256', $plainKey);
    }
}
