<?php

namespace nonini\Protocol\JsonRpc;

use stdClass;

use function array_key_exists;
use function is_array;
use function is_object;
use function property_exists;

class Notification extends Packet
{
    /** @var non-empty-string */
    protected string $method;

    /** @var stdClass|array<string, mixed>|null */
    protected $params;

    /**
     * @param non-empty-string $method
     * @param stdClass|array|null $params
     */
    public function __construct(string $method, $params)
    {
        $this->setMethod($method);
        $this->setParams($params);
    }

    /**
     * @return non-empty-string
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    public function setMethod(string $method)
    {
        $this->method = $method;
    }

    /**
     * @return stdClass|array|null
     */
    public function getParams()
    {
        return $this->params;
    }

    /**
     * @param object|array|null $params
     */
    public function setParams($params): void
    {
        $this->params = $params;
    }

    /**
     * @param mixed $default
     * @return mixed|null
     */
    public function getParam(string $name, $default = null)
    {
        $p = & $this->params;
        if (is_object($p) && property_exists($p, $name)) {
            return $p->$name;
        } elseif (is_array($p) && array_key_exists($name, $p)) {
            return $p[$name];
        }

        return $default;
    }

    public function jsonSerialize(): stdClass
    {
        $plain = [
            'jsonrpc' => '2.0',
            'method'  => $this->method,
            'params'  => $this->params,
        ];

        if ($this->hasExtraProperties()) {
            $plain += (array) $this->getExtraProperties();
        }

        return (object) $plain;
    }
}
