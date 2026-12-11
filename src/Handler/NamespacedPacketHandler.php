<?php

namespace nonini\Protocol\JsonRpc\Handler;

use Exception;
use InvalidArgumentException;
use nonini\Json\JsonSerialization;
use nonini\OpenRpc\Reflection\MetaDataClass;
use nonini\OpenRpc\Reflection\MetaDataMethod;
use nonini\Protocol\JsonRpc\Error;
use nonini\Protocol\JsonRpc\JsonRpcConnection;
use nonini\Protocol\JsonRpc\JsonRpcRequestException;
use nonini\Protocol\JsonRpc\Notification;
use nonini\Protocol\JsonRpc\Request;
use React\Promise\PromiseInterface;
use RuntimeException;
use stdClass;
use Throwable;
use TypeError;

use function React\Promise\reject;
use function React\Promise\resolve;
use function sprintf;
use function strpos;

class NamespacedPacketHandler implements JsonRpcHandler
{
    protected string $nsSeparator = '.';
    /** @var array<string, object> */
    protected array $handlers = [];

    /**
     * @var MetaDataMethod[]
     */
    protected array $knownMethods = [];

    public function processNotification(Notification $notification, JsonRpcConnection $connection): void
    {
        [$namespace, $method] = $this->splitMethod($notification->getMethod());
        try {
            $this->call($namespace, $method, $notification, $connection);
        } catch (Exception $exception) {
            // Well... we might want to log this
        } catch (TypeError $exception) {
            // Well... we might want to log this
        }
    }

    /**
     * @return PromiseInterface<mixed>
     */
    public function processRequest(Request $request, JsonRpcConnection $connection): PromiseInterface
    {
        [$namespace, $method] = $this->splitMethod($request->getMethod());
        if ($namespace === null) {
            // We have no default ns right now:
            return $this->notFoundPromise($request, 'no handler for ');
        }

        try {
            $result = $this->call($namespace, $method, $request, $connection);

            if ($result instanceof PromiseInterface) {
                return $result;
            }

            return resolve($result);
        } catch (Throwable $e) {
            return reject($e);
        }
    }

    /**
     * @return string[]
     */
    public function listRegisteredNamespaces(): array
    {
        return array_keys($this->handlers);
    }

    /**
     * @return array<string, class-string>
     */
    public function getRegisteredNamespaceClasses(): array
    {
        $result = [];
        foreach ($this->handlers as $key => $handler) {
            $result[$key] = get_class($handler);
        }

        return $result;
    }

    /**
     * @param string $namespace
     * @param object $handler
     */
    public function registerNamespace($namespace, $handler)
    {
        if (isset($this->handlers[$namespace])) {
            throw new RuntimeException("Cannot register a namespace twice: '$namespace'");
        }
        $this->handlers[$namespace] = $handler;
        $this->analyzeNamespace($namespace, $handler);
    }

    protected function analyzeNamespace($namespace, $handler)
    {
        $meta = MetaDataClass::analyze(get_class($handler));
        foreach ($meta->getMethods() as $method) {
            $this->knownMethods[$namespace . $this->nsSeparator . $method->getName()] = $method;
        }
    }

    public function removeNamespace(string $namespace): void
    {
        unset($this->handlers[$namespace]);
    }

    public function setNamespaceSeparator(string $separator): self
    {
        $this->nsSeparator = $separator;

        return $this;
    }

    /**
     * @return PromiseInterface<mixed>|null
     */
    protected function call(
        string $namespace,
        string $method,
        Notification $notification,
        JsonRpcConnection $connection
    ): ?PromiseInterface {
        if (! isset($this->handlers[$namespace])) {
            return $this->notFoundPromise($notification, ', no handler for ' . $namespace);
        }

        $handler = $this->handlers[$namespace];
        if ($handler instanceof JsonRpcHandler) {
            if ($notification instanceof Request) {
                return $handler->processRequest($notification, $connection);
            } else {
                $handler->processNotification($notification, $connection);
            }
        }

        $params = $notification->getParams() ?? [];
        if ($params instanceof stdClass) {
            try {
                $params = $this->prepareParams($notification->getMethod(), $params, $connection);
            } catch (Exception $e) {
                return reject($e);
            }
        }
        if ($notification instanceof Request) {
            $rpcMethod = $method . 'Request';
            if (is_callable([$handler, $rpcMethod])) {
                return $handler->$rpcMethod(...$params);
            }

            return $this->notFoundPromise($notification, ', no ' . $rpcMethod);
        } else {
            $rpcMethod = $method . 'Notification';
            if (is_callable([$handler, $rpcMethod])) {
                $handler->$rpcMethod(...$params);
            }

            return null;
        }
    }

    protected function prepareParams(string $method, stdClass $params, JsonRpcConnection $connection): array
    {
        if (! isset($this->knownMethods[$method])) {
            throw new RuntimeException('Cannot map params for unknown method');
        }

        $meta = $this->knownMethods[$method];
        $result = [];
        foreach ($meta->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (property_exists($params, $name)) {
                $value = $params->$name;
                if ($value === null) {
                    // TODO: check if required
                    $result[] = $value;
                    continue;
                }
                switch ($parameter->getType()) {
                    case 'int':
                        $result[] = (int) $value;
                        break;
                    case 'float':
                        $result[] = (float) $value;
                        break;
                    case 'string':
                        $result[] = (string) $value;
                        break;
                    case 'array':
                        $result[] = (array) $value;
                        break;
                    case 'bool':
                    case 'boolean':
                        $result[] = (bool) $value;
                        break;
                    case 'object':
                        $result[] = (object) $value;
                        break;
                    default:
                        $type = $parameter->getType();
                        if (class_exists($type)) {
                            foreach (class_implements($type) as $implement) {
                                if ($implement === JsonSerialization::class) {
                                    $result[] = $type::fromSerialization($value);
                                    break 2;
                                }
                            }
                        }
                        throw new InvalidArgumentException(sprintf(
                            'Unsupported parameter type for %s: %s',
                            $method,
                            $parameter->getType()
                        ));
                }
            } else {
                $type = $parameter->getType();
                if (class_exists($type) && ltrim($type, '\\') === JsonRpcConnection::class) {
                    $result[] = $connection;
                } else {
                    // TODO: isRequired? Set null
                    throw new InvalidArgumentException("Missing parameter for $method: $name ($type)");
                }
            }
        }

        return $result;
    }

    /**
     * @param non-empty-string $method
     * @return array{0: ?string, 1: string}
     */
    protected function splitMethod(string $method): array
    {
        if (strpos($method, $this->nsSeparator) === false) {
            return [null, $method];
        }

        return explode($this->nsSeparator, $method, 2);
    }

    /**
     * @return PromiseInterface<Error>
     */
    protected function notFoundPromise(Notification $notification, string $suffix = ''): PromiseInterface
    {
        return reject(new JsonRpcRequestException($this->notFound($notification, $suffix)));
    }

    protected function notFound(Notification $notification, string $suffix = ''): Error
    {
        $error = new Error(Error::METHOD_NOT_FOUND);
        $error->setMessage(sprintf(
            '%s: %s' . $suffix,
            $error->getMessage(),
            $notification->getMethod()
        ));

        return $error;
    }
}
