<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Services;

class PiiRedactionService
{
    public function redact(string $text): string
    {
        // Redact email addresses
        $text = (string) preg_replace('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/', '[REDACTED_EMAIL]', $text);
        // Redact 13-19 digit card/account numbers (with optional spaces/dashes)
        $text = (string) preg_replace('/\b(?:\d[ \-]?){13,19}\b/', '[REDACTED_ACCOUNT]', $text);
        // Redact phone numbers (+94 77 123 4567, 077-123-4567, etc.)
        $text = (string) preg_replace('/(?:\+?\d{1,3}[\s\-]?)?(?:\(?\d{2,4}\)?[\s\-]?){2,3}\d{3,4}/', '[REDACTED_PHONE]', $text);

        return $text;
    }
}
