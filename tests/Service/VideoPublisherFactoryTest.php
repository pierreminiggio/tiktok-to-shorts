<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Service;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\TiktokToShorts\Repository\VideoToPostRepository;
use PierreMiniggio\TiktokToShorts\Service\VideoPublisher;
use PierreMiniggio\TiktokToShorts\Service\VideoPublisherFactory;
use Psr\Log\NullLogger;

class VideoPublisherFactoryTest extends TestCase
{
    /**
     * @dataProvider provideSpinnerConfigs
     *
     * @param array{url: string, token: string}|null $spinnerApi
     */
    public function testBuildsAPublisherFromTheConfig(?array $spinnerApi): void
    {
        $publisher = (new VideoPublisherFactory())->make(
            [
                'api' => ['url' => 'https://api.com', 'token' => 'token'],
                'cache_url' => 'https://cache.com',
                'spinner_api' => $spinnerApi,
            ],
            $this->createMock(VideoToPostRepository::class),
            new NullLogger()
        );

        self::assertInstanceOf(VideoPublisher::class, $publisher);
    }

    /**
     * @return array<int, array<int, array{url: string, token: string}|null>>
     */
    public function provideSpinnerConfigs(): array
    {
        return [[null], [['url' => 'https://spinner.com', 'token' => 'token']]];
    }
}
