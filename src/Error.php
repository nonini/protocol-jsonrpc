<?php

namespace nonini\Protocol\JsonRpc;

use JsonSerializable;
use stdClass;
use Throwable;
use TypeError;

class Error implements JsonSerializable
{
    public const PARSE_ERROR = -32700;

    public const INVALID_REQUEST = -32600;

    public const METHOD_NOT_FOUND = -32601;

    public const INVALID_PARAMS = 32602;

    public const INTERNAL_ERROR = 32603;

    // Reserved for implementation-defined server-errors:
    public const MIN_CUSTOM_ERROR = -32000;

    public const MAX_CUSTOM_ERROR = -32099;

    /** @var int[] */
    protected static array $wellKnownErrorCodes = [
        self::PARSE_ERROR,
        self::INVALID_REQUEST,
        self::METHOD_NOT_FOUND,
        self::INVALID_PARAMS,
        self::INTERNAL_ERROR,
    ];

    /** @var array<int, string> */
    protected static array $errorMessages = [
        self::PARSE_ERROR => 'Invalid JSON was received by the server.',
        self::INVALID_REQUEST => 'The JSON sent is not a valid Request object',
        self::METHOD_NOT_FOUND => 'The method does not exist / is not available',
        self::INVALID_PARAMS => 'Invalid method parameter(s)',
        self::INTERNAL_ERROR => 'Internal JSON-RPC error',
    ];

    protected static string $defaultCustomMessage = 'Server error. Reserved for implementation-defined server-errors.';

    protected int $code;
    protected string $message;
    /** @var mixed|null */
    protected $data;

    /**
     * @param mixed|null $data
     */
    public function __construct(int $code, ?string $message = null, $data = null)
    {
        if ($message === null) {
            if ($this->isCustomErrorCode($code)) {
                $message = self::$defaultCustomMessage;
            } elseif (static::isWellKnownErrorCode($code)) {
                $message = self::$errorMessages[$code];
            } else {
                $message = 'Unknown error';
            }
        }
        $this->code    = $code;
        $this->message = $message;
        $this->data    = $data;
    }

    public static function forException(Throwable $exception): Error
    {
        $code = $exception->getCode();
        if (
            ! static::isCustomErrorCode($code)
            && ! static::isWellKnownErrorCode($code)
        ) {
            $code = self::INTERNAL_ERROR;
        }
        if (static::isWellKnownErrorCode($code) && $code !== self::INTERNAL_ERROR) {
            $data = null;
        } else {
            $data = $exception->getTraceAsString();
        }
        if ($data !== null && function_exists('iconv')) {
            $data = iconv('UTF-8', 'UTF-8//IGNORE', $data);
        }

        return new Error($code, sprintf(
            '%s in %s(%d)',
            $exception->getMessage(),
            $exception->getFile(),
            $exception->getLine()
        ), $data);
    }

    public static function forTypeError(TypeError $error): Error
    {
        $code = self::INVALID_PARAMS;

        return new Error($code, sprintf(
            '%s in %s(%d)',
            $error->getMessage(),
            $error->getFile(),
            $error->getLine()
        ));
    }

    public function getCode(): int
    {
        return $this->code;
    }

    public function setCode(int $code): self
    {
        $this->code = $code;
        return $this;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function setMessage(string $message): self
    {
        $this->message = $message;
        return $this;
    }

    /**
     * @return mixed|null
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * @param mixed|null $data
     */
    public function setData($data): self
    {
        $this->data = $data;
        return $this;
    }

    public function jsonSerialize(): stdClass
    {
        $result = [
            'code'    => $this->code,
            'message' => $this->message,
        ];

        if ($this->data !== null) {
            $result['data'] = $this->data;
        }

        return (object) $result;
    }

    public static function isWellKnownErrorCode(int $code): bool
    {
        return isset(self::$errorMessages[$code]);
    }

    public static function isCustomErrorCode(int $code): bool
    {
        // Hint: they are negative
        return ($code <= self::MIN_CUSTOM_ERROR) && ($code >= self::MAX_CUSTOM_ERROR);
    }
}
