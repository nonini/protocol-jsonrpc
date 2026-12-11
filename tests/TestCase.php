<?php

namespace nonini\Tests\Protocol\JsonRpc;

use Exception;
use nonini\Protocol\JsonRpc\Packet;
use PHPUnit\Framework\TestCase as BaseTestCase;
use React\EventLoop\Loop;
use RuntimeException;

class TestCase extends BaseTestCase
{
    /** @var array<int, string> */
    protected array $examples = [];

    protected function parseExample(int $key): Packet
    {
        return Packet::decode($this->examples[$key]);
    }

    protected function failAfterSeconds(int $seconds): void
    {
        Loop::addTimer($seconds, function () use ($seconds) {
            throw new RuntimeException("Timed out after $seconds seconds");
        });
    }

    /**
     * @param Exception[] $errors
     */
    protected function collectErrorsForNotices(array &$errors): void
    {
        \set_error_handler(function ($errno, $errstr, $errfile, $errline) use (&$errors) {
            if (\error_reporting() === 0) { // @-operator in use
                return false;
            }
            $errors[] = new \ErrorException($errstr, 0, $errno, $errfile, $errline);

            return false; // Always continue with normal error processing
        });
    }

    /**
     * @param Exception[] $errors
     */
    protected function throwErrorsIfAny(array $errors): void
    {
        foreach ($errors as $error) {
            throw $error;
        }
    }
}
