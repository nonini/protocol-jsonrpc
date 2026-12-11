<?php

namespace nonini\Protocol\JsonRpc\Handler;

use nonini\Protocol\JsonRpc\Error;
use nonini\Protocol\JsonRpc\JsonRpcConnection;
use nonini\Protocol\JsonRpc\Notification;
use nonini\Protocol\JsonRpc\Request;
use React\Promise\PromiseInterface;

interface JsonRpcHandler
{
    /**
     * @param Request $request
     * @return Error|PromiseInterface|mixed
     */
    public function processRequest(Request $request, JsonRpcConnection $connection);

    /**
     * @param Notification $notification
     * @return void
     */
    public function processNotification(Notification $notification, JsonRpcConnection $connection);
}
