<?php

namespace nonini\Protocol\JsonRpc;

use JsonException;
use nonini\Json\JsonSerialization;
use nonini\Json\JsonString;
use nonini\Protocol\Exception\ProtocolError;
use stdClass;

use function property_exists;

abstract class Packet implements JsonSerialization
{
    /** @var stdClass|null */
    protected $extraProperties;

    /**
     * @throws JsonException
     */
    public function toString(): string
    {
        return JsonString::encode($this->jsonSerialize());
    }

    /**
     * @throws JsonException
     */
    public function toPrettyString(): string
    {
        return JsonString::encode($this->jsonSerialize(), JSON_PRETTY_PRINT);
    }

    /**
     * @return bool
     */
    public function hasExtraProperties(): bool
    {
        return $this->extraProperties !== null;
    }

    public function getExtraProperties(): ?stdClass
    {
        return $this->extraProperties;
    }

    /**
     * @throws ProtocolError
     */
    public function setExtraProperties(?stdClass $extraProperties): self
    {
        foreach (['id', 'error', 'result', 'jsonrpc', 'method', 'params'] as $key) {
            if (property_exists($extraProperties, $key)) {
                throw new ProtocolError("Cannot accept '$key' as an extra property");
            }
        }
        $this->extraProperties = $extraProperties;

        return $this;
    }

    /**
     * @param mixed|null $default
     * @return mixed|null
     */
    public function getExtraProperty(string $name, $default = null)
    {
        if (isset($this->extraProperties->$name)) {
            return $this->extraProperties->$name;
        } else {
            return $default;
        }
    }


    /**
     * @param mixed $value
     */
    public function setExtraProperty(string $name, $value): self
    {
        if ($this->extraProperties === null) {
            $this->extraProperties = (object) [$name => $value];
        } else {
            $this->extraProperties->$name = $value;
        }

        return $this;
    }

    /**
     * @return Notification|Request|Response
     * @throws ProtocolError
     */
    public static function decode(string $string): Packet
    {
        try {
            return self::fromSerialization(JsonString::decode($string));
        } catch (JsonException $e) {
            throw new ProtocolError(sprintf(
                'JSON decode failed: %s (%s)',
                $e->getMessage(),
                self::shorten(self::safeString($string), 360)
            ), Error::PARSE_ERROR);
        }
    }

    protected static function shorten($string, $length)
    {
        if (strlen($string) > $length) {
            return substr($string, 0, $length) . '...';
        }

        return $string;
    }

    protected static function safeString(?string $string): ?string
    {
        if ($string !== null && function_exists('iconv')) {
            return iconv('UTF-8', 'UTF-8//IGNORE', $string);
        }

        return $string;
    }

    public static function fromSerialization($any): Packet
    {
        $version = PropertyHelper::stripRequiredProperty($any, 'jsonrpc');
        if ($version !== '2.0') {
            throw new ProtocolError(
                "Only JSON-RPC 2.0 is supported, got $version",
                Error::INVALID_REQUEST
            );
        }

        // Hint: we MUST use property_exists here, as a NULL id is allowed
        // in error responsed in case it wasn't possible to determine a
        // request id
        $hasId = property_exists($any, 'id');
        $id = PropertyHelper::stripOptionalProperty($any, 'id');
        $error = PropertyHelper::stripOptionalProperty($any, 'error');
        if (property_exists($any, 'method')) {
            $method = PropertyHelper::stripRequiredProperty($any, 'method');
            $params = PropertyHelper::stripRequiredProperty($any, 'params');

            if ($id === null) {
                $packet = new Notification($method, $params);
            } else {
                $packet = new Request($method, $id, $params);
            }
        } elseif (! $hasId) {
            throw new ProtocolError(
                "Given string is not a valid JSON-RPC 2.0 response: id is missing",
                Error::INVALID_REQUEST
            );
        } else {
            $packet = new Response($id);
            if ($error) {
                $packet->setError(new Error(
                    PropertyHelper::stripOptionalProperty($error, 'code'),
                    PropertyHelper::stripOptionalProperty($error, 'message'),
                    PropertyHelper::stripOptionalProperty($error, 'data')
                ));
            } else {
                $result = PropertyHelper::stripRequiredProperty($any, 'result');
                $packet->setResult($result);
            }
        }
        if (count((array) $any) > 0) {
            $packet->setExtraProperties($any);
        }

        return $packet;
    }
}
