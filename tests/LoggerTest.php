<?php

namespace PierreMiniggio\TiktokToShorts\Tests;

use Exception;
use PHPUnit\Framework\TestCase;
use PierreMiniggio\TiktokToShorts\Logger;

class LoggerTest extends TestCase
{
    /**
     * @dataProvider provideLevels
     */
    public function testSendsTheMessagesToTheGivenOutput(string $level): void
    {
        $received = [];
        $logger = new Logger(function (string $level, $message, array $context) use (&$received): void {
            $received[] = [$level, (string) $message, $context];
        });

        $logger->$level('Something happened', ['key' => 'value']);

        self::assertSame([[$level, 'Something happened', ['key' => 'value']]], $received);
    }

    /**
     * @return string[][]
     */
    public function provideLevels(): array
    {
        return [['alert'], ['critical'], ['error'], ['warning'], ['notice'], ['info'], ['debug']];
    }

    public function testAnEmergencyStillThrows(): void
    {
        $logger = new Logger(function (): void {
            self::fail('An emergency is thrown, not logged.');
        });

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Emergency : Broken Context :[]');

        $logger->emergency('Broken');
    }
}
