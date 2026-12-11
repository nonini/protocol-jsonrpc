<?php

namespace nonini\Protocol\JsonRpc;

use Exception;

class JsonRpcRequestException extends Exception
{
    public Error $error;

    public function __construct(Error $error)
    {
        $this->error = $error;
        parent::__construct($error->getMessage(), $error->getCode());
    }
}
