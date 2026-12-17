<?php

declare(strict_types=1);

namespace App\Services\Wa;

final class WaSendResult
{
    public function __construct(
        public readonly bool $sukses,
        public readonly ?string $providerMessageId = null,
        public readonly ?string $error = null,
        public readonly bool $retryable = false,
        public readonly bool $configError = false,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfterSeconds = null
    ) {
    }

    public static function ok(?string $providerMessageId = null, int $httpStatus = 200): self
    {
        return new self(
            sukses: true,
            providerMessageId: $providerMessageId,
            httpStatus: $httpStatus
        );
    }

    public static function temporaryFailure(
        string $error,
        ?int $httpStatus = null,
        ?int $retryAfterSeconds = null
    ): self {
        return new self(
            sukses: false,
            error: mb_substr($error, 0, 255),
            retryable: true,
            configError: false,
            httpStatus: $httpStatus,
            retryAfterSeconds: $retryAfterSeconds
        );
    }

    public static function permanentFailure(string $error, ?int $httpStatus = null): self
    {
        return new self(
            sukses: false,
            error: mb_substr($error, 0, 255),
            retryable: false,
            configError: false,
            httpStatus: $httpStatus
        );
    }

    public static function configurationFailure(string $error, int $httpStatus): self
    {
        return new self(
            sukses: false,
            error: mb_substr($error, 0, 255),
            retryable: true,
            configError: true,
            httpStatus: $httpStatus
        );
    }
}
