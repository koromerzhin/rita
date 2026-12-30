<?php

declare(strict_types=1);

namespace App\GitHub;

final class GitHubApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?string $rateLimitResetIso = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
