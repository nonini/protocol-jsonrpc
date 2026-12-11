<?php

namespace nonini\Protocol\JsonRpc;

use nonini\Protocol\Exception\ProtocolError;
use stdClass;

class Request extends Notification
{
    /** @var mixed */
    protected $id;

    /**

     * @param mixed $id
     * @param stdClass|array|null $params
     */
    public function __construct(string $method, $id = null, $params = null)
    {
        parent::__construct($method, $params);

        $this->id = $id;
    }

    /**
     * @throws ProtocolError
     */
    public function jsonSerialize(): stdClass
    {
        if ($this->id === null) {
            throw new ProtocolError(
                'A request without an ID is not valid'
            );
        }

        $plain = parent::jsonSerialize();
        $plain->id = $this->id;

        return $plain;
    }

    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @param mixed $id
     */
    public function setId($id)
    {
        $this->id = $id;
    }
}
