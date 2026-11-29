<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Manual\Controller;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use PierreMiniggio\TiktokToShorts\Service\PublishResult;
use PierreMiniggioManual\TiktokToShorts\Controller\PublishVideoController;
use PierreMiniggioManual\TiktokToShorts\Service\DownloadAndPublish;

class PublishVideoControllerTest extends TestCase
{
    private DownloadAndPublish $service;

    /** @var ArrayObject<int, string> */
    private ArrayObject $logMessages;

    protected function setUp(): void
    {
        $this->service = $this->createMock(DownloadAndPublish::class);
        $this->logMessages = new ArrayObject();
        $_GET = [];
        $_SERVER['REQUEST_METHOD'] = 'POST';
    }

    protected function tearDown(): void
    {
        $_GET = [];
        unset($_SERVER['REQUEST_METHOD']);
    }

    /** @var int[] */
    private array $statuses = [];

    private function call(): string
    {
        $statuses = &$this->statuses;
        $controller = new class ($this->service, $this->logMessages, $statuses) extends PublishVideoController {
            public function __construct(DownloadAndPublish $service, ArrayObject $logMessages, private array &$statuses)
            {
                parent::__construct($service, $logMessages);
            }

            protected function setStatus(int $status): void
            {
                $this->statuses[] = $status;
            }
        };

        ob_start();
        $controller();

        return (string) ob_get_clean();
    }

    public function testOnlyAcceptsPost(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET = ['videoId' => '134', 'shortsChannelId' => '4'];
        $this->service->expects(self::never())->method('run');

        self::assertStringContainsString('POST', $this->call());
        self::assertSame([405], $this->statuses);
    }

    public function testNeedsTheVideoAndTheChannel(): void
    {
        $_GET = ['videoId' => '134'];
        $this->service->expects(self::never())->method('run');

        self::assertStringContainsString('Missing videoId or shortsChannelId', $this->call());
        self::assertSame([400], $this->statuses);
    }

    public function testShowsTheLinkOfThePostedVideo(): void
    {
        $_GET = ['videoId' => '134', 'shortsChannelId' => '4'];
        $this->service
            ->expects(self::once())
            ->method('run')
            ->with(134, 4, self::isType('callable'))
            ->willReturn(PublishResult::success('abc123'))
        ;

        $html = $this->call();

        self::assertStringContainsString('https://youtube.com/shorts/abc123', $html);
        self::assertStringContainsString('?page=videos', $html);
        self::assertSame([], $this->statuses);
    }

    public function testShowsTheErrorEscaped(): void
    {
        $_GET = ['videoId' => '134', 'shortsChannelId' => '4'];
        $this->service->method('run')->willReturn(PublishResult::failure('Posting failed : <b>bad</b>'));

        $html = $this->call();

        self::assertStringContainsString('Posting failed : &lt;b&gt;bad&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>bad</b>', $html);
        self::assertSame([500], $this->statuses);
        self::assertStringContainsString('?page=videos', $html);
    }

    public function testShowsTheProgressAndTheLogMessages(): void
    {
        $_GET = ['videoId' => '134', 'shortsChannelId' => '4'];
        $this->logMessages[] = '[error] Thumbnail failed';
        $this->service
            ->method('run')
            ->willReturnCallback(function (int $videoId, int $channelId, callable $output): PublishResult {
                $output('Trying Scraping...');

                return PublishResult::success('abc123');
            })
        ;

        $html = $this->call();

        self::assertStringContainsString('Trying Scraping...', $html);
        self::assertStringContainsString('[error] Thumbnail failed', $html);
    }
}
