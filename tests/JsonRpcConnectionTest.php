<?php

namespace nonini\Tests\Protocol\JsonRpc;

use nonini\Protocol\JsonRpc\JsonRpcConnection;
use nonini\Protocol\JsonRpc\Packet;
use nonini\Protocol\JsonRpc\Response;
use React\EventLoop\Loop;
use React\Stream\DuplexResourceStream;

class JsonRpcConnectionTest extends TestCase
{
    protected array $examples = [
        '{"jsonrpc":"2.0","method":"math.subtract","params":[42,23],"id":1}',
    ];

    public function testAcceptsASimpleDuplexStream(): void
    {
        $errors = [];
        $this->collectErrorsForNotices($errors);
        [$socketLeft, $socketRight] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        $streamA = new DuplexResourceStream($socketLeft);
        $connection = new JsonRpcConnection($streamA);
        $this->throwErrorsIfAny($errors);
        $this->assertInstanceOf(JsonRpcConnection::class, $connection); // Just to have an assertion
    }

    public function testRequestForMissingMethod(): void
    {
        $errors = [];
        [$socketLeft, $socketRight] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        $clientStream = new DuplexResourceStream($socketLeft);
        $serverStream = new DuplexResourceStream($socketRight);
        $client = new JsonRpcConnection($clientStream);
        $server = new JsonRpcConnection($serverStream);
        $failure = null;
        $client->request('test', [
            'some' => 'parameter'
        ])->then(function () {
            $this->fail('Request succeeded, it should not');
        }, function (\Exception $e) use (&$failure) {
            $failure = $e;
        })->finally(fn () => Loop::stop());
        $this->failAfterSeconds(1);
        Loop::run();
        $this->assertInstanceOf(\Exception::class, $failure);
        $this->throwErrorsIfAny($errors);
    }

    public function testARequestWithNoRelatedHandlerGetsAnError(): void
    {
        $errors = [];
        $this->collectErrorsForNotices($errors);
        list($sockA, $sockB) = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        $streamA = new DuplexResourceStream($sockA);
        $streamB = new DuplexResourceStream($sockB);
        $server = new JsonRpcConnection($streamA);
        $this->failAfterSeconds(1);
        $packet = $this->parseExample(0);
        $streamB->write($packet->toString());
        $streamB->on('data', function ($data) use ($streamA, $streamB, $server) {
            $response = Packet::decode($data);
            $this->assertInstanceOf(Response::class, $response);
            $this->assertTrue($response->isError());
            $this->assertEquals(-32601, $response->getError()->getCode());
            Loop::stop();
        });
        Loop::run();
        $this->throwErrorsIfAny($errors);
    }

    public function testConnectionDoesNotLeakMemory(): void
    {
        $errors = [];
        $this->collectErrorsForNotices($errors);
        list($sockA, $sockB) = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        $streamA = new DuplexResourceStream($sockA);
        $streamB = new DuplexResourceStream($sockB);
        $server = new JsonRpcConnection($streamA);
        $mem = memory_get_usage(true); // Hint: this is wrong, and it fails w/o true
        $this->failAfterSeconds(2);
        $packet = $this->parseExample(0);
        $streamB->write($packet->toString());
        $streamB->on('data', function ($data) use ($mem) {
            $response = Packet::decode($data);
            $this->assertInstanceOf(Response::class, $response);
            $this->assertTrue($response->isError());
            $this->assertEquals(-32601, $response->getError()->getCode());
            Loop::stop();
        });
        Loop::run();
        unset($packet);
        gc_collect_cycles();
        $diff = memory_get_usage(true) - $mem;
        $this->assertEquals($diff, 0);
        $this->throwErrorsIfAny($errors);
    }
}
