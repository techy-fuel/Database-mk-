<?php

namespace App\Support\Messaging;

/**
 * What happened to one attempt.
 * sent, simulated, failed (will not work for this person), retry (try again later),
 * pause (nothing will work until somebody fixes it), unknown (it may or may not have been sent).
 */
final readonly class Outcome
{
    public function __construct(
        public string $kind,
        public ?string $messageId = null,
        public ?string $userId = null,
        public ?int $code = null,
        public ?string $error = null,
    ) {}
}
