<?php

namespace nonini\Tests\Protocol\JsonRpc;

use nonini\Protocol\JsonRpc\Response;

class ErrorTest extends TestCase
{
    protected array $examples = [
        '{"jsonrpc":"2.0","id":1,"error":'
        . '{"code":-32600,"message":"Expected valid JSON-RPC, got no \'result\' property"}}',
    ];

    public function testParsesSimpleResponseWithPositionalParams(): void
    {
        $packet = $this->parseExample(0);
        $this->assertInstanceOf(Response::class, $packet);
        $this->assertEquals(-32600, $packet->getError()->getCode());
        $this->assertEquals("Expected valid JSON-RPC, got no 'result' property", $packet->getError()->getMessage());
    }
}
