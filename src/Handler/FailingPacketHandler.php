<?php

namespace nonini\Protocol\JsonRpc\Handler;

use nonini\Protocol\JsonRpc\Error;
use nonini\Protocol\JsonRpc\JsonRpcConnection;
use nonini\Protocol\JsonRpc\Notification;
use nonini\Protocol\JsonRpc\Request;

class FailingPacketHandler implements JsonRpcHandler
{
    protected Error $error;

    public function __construct(Error $error)
    {
        $this->error = $error;
    }

    public function processNotification(Notification $notification, JsonRpcConnection $connection): void
    {
        // We silently ignore them
    }

    public function processRequest(Request $request, JsonRpcConnection $connection): Error
    {
        return $this->error;
    }
}
