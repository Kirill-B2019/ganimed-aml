<?php

// | KB @CerberRus00 - Nexus Invest Team
namespace App\Services\PublicAml;

use RuntimeException;

class PublicAmlException extends RuntimeException
{
    public const CODE_NETWORK = 'network';

    public const CODE_TIMEOUT = 'timeout';

    public const CODE_HTTP_CLIENT = 'http_client';

    public const CODE_HTTP_SERVER = 'http_server';

    public const CODE_INVALID_JSON = 'invalid_json';

    public const CODE_UNEXPECTED = 'unexpected';

    public function __construct(
        string $message,
        public readonly string $errorCode = self::CODE_UNEXPECTED,
        public readonly ?int $httpStatus = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function isRetryable(): bool
    {
        return in_array($this->errorCode, [
            self::CODE_NETWORK,
            self::CODE_TIMEOUT,
            self::CODE_HTTP_SERVER,
        ], true) || $this->httpStatus === 429;
    }
}
