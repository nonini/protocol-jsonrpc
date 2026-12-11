<?php

namespace nonini\Protocol\JsonRpc;

use nonini\Protocol\Exception\ProtocolError;
use stdClass;

class PropertyHelper
{
    /**
     * @throws ProtocolError
     */
    public static function assertPropertyExists(stdClass $object, string $property): void
    {
        if (! property_exists($object, $property)) {
            throw new ProtocolError(
                "Expected valid JSON-RPC, got no '$property' property",
                Error::INVALID_REQUEST
            );
        }
    }

    /**
     * @return mixed|null
     */
    public static function stripOptionalProperty(stdClass $object, string $property)
    {
        if (property_exists($object, $property)) {
            $value = $object->$property;
            unset($object->$property);

            return $value;
        }

        return null;
    }

    /**
     * @return mixed
     * @throws ProtocolError
     */
    public static function stripRequiredProperty(stdClass $object, string $property)
    {
        if (! property_exists($object, $property)) {
            throw new ProtocolError(
                "Expected valid JSON-RPC, got no '$property' property",
                Error::INVALID_REQUEST
            );
        }

        $value = $object->$property;
        unset($object->$property);

        return $value;
    }
}
