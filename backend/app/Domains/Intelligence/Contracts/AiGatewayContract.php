<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Contracts;

interface AiGatewayContract
{
    /**
     * Generate a strictly read-only narrative explanation grounded in the provided
     * authoritative PHP snapshot. Never performs authoritative math.
     *
     * @param  array<string, mixed>  $authoritativeSnapshot
     * @return array{content: string, provider: string, tokens_used: int}
     */
    public function explain(string $sanitizedPrompt, array $authoritativeSnapshot): array;
}
