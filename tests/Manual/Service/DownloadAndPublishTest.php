<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Manual\Service;

use Exception;
use PHPUnit\Framework\TestCase;
use PierreMiniggio\TiktokToShorts\Entity\VideoInfo;
use PierreMiniggio\TiktokToShorts\Repository\LinkedChannelRepository;
use PierreMiniggio\TiktokToShorts\Repository\NonUploadedVideoRepository;
use PierreMiniggio\TiktokToShorts\Repository\VideoRepository;
use PierreMiniggio\TiktokToShorts\Service\PublishResult;
use PierreMiniggio\TiktokToShorts\Service\VideoDownloader;
use PierreMiniggio\TiktokToShorts\Service\VideoInfoBuilder;
use PierreMiniggio\TiktokToShorts\Service\VideoPublisher;
use PierreMiniggioManual\TiktokToShorts\Service\DownloadAndPublish;

class DownloadAndPublishTest extends TestCase
{
    private const TIKTOK_URL = 'https://tiktok.com/@a/video/134';

    private string $cacheFolder;
    private LinkedChannelRepository $channels;
    private NonUploadedVideoRepository $nonUploaded;
    private VideoRepository $videos;
    private VideoInfoBuilder $infoBuilder;
    private VideoDownloader $downloader;
    private VideoPublisher $publisher;
    private VideoInfo $videoInfo;

    protected function setUp(): void
    {
        $this->cacheFolder = sys_get_temp_dir() . '/dap-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->cacheFolder);

        $this->channels = $this->createMock(LinkedChannelRepository::class);
        $this->nonUploaded = $this->createMock(NonUploadedVideoRepository::class);
        $this->videos = $this->createMock(VideoRepository::class);
        $this->infoBuilder = $this->createMock(VideoInfoBuilder::class);
        $this->downloader = $this->createMock(VideoDownloader::class);
        $this->publisher = $this->createMock(VideoPublisher::class);
        $this->videoInfo = new VideoInfo('Legend', 'Title', 'Description', ['tag'], false, false, false);

        $this->videos->method('find')->willReturn(['id' => 134, 'legend' => 'Legend', 'url' => self::TIKTOK_URL]);
        $this->channels->method('findActive')->willReturn([$this->channel(4, 9)]);
        $this->nonUploaded->method('findByShortsAndTiktokChannelIds')->willReturn([['id' => 134]]);
        $this->infoBuilder->method('getVideoInfos')->willReturn($this->videoInfo);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->cacheFolder . '*') ?: []);
        rmdir($this->cacheFolder);
    }

    /**
     * @return array<string, mixed>
     */
    private function channel(int $shortsId, int $tiktokId): array
    {
        return ['s_id' => $shortsId, 't_id' => $tiktokId, 'youtube_id' => 'yt-channel', 'description' => 'Channel description'];
    }

    private function service(): DownloadAndPublish
    {
        return new DownloadAndPublish(
            $this->cacheFolder,
            $this->channels,
            $this->nonUploaded,
            $this->videos,
            $this->infoBuilder,
            $this->downloader,
            $this->publisher
        );
    }

    private function runService(?callable $output = null): PublishResult
    {
        return $this->service()->run(134, 4, $output ?? function (string $message): void {});
    }

    public function testDownloadsTheVideoThenPublishesIt(): void
    {
        $file = $this->cacheFolder . '134.mp4';
        $this->downloader->expects(self::once())->method('download')->with($file, self::TIKTOK_URL);
        $this->infoBuilder
            ->expects(self::once())
            ->method('getVideoInfos')
            ->with(134, 'Legend', 'Channel description')
            ->willReturn($this->videoInfo)
        ;
        $this->publisher
            ->expects(self::once())
            ->method('publish')
            ->with($this->channel(4, 9), 134, self::TIKTOK_URL, $this->videoInfo, $file, self::isType('callable'))
            ->willReturn(PublishResult::success('yt1'))
        ;

        $result = $this->runService();

        self::assertTrue($result->success);
        self::assertSame('yt1', $result->youtubeId);
    }

    public function testDoesNotDownloadAgainAVideoThatIsAlreadyDownloaded(): void
    {
        file_put_contents($this->cacheFolder . '134.mp4', 'video');
        $this->downloader->expects(self::never())->method('download');
        $this->publisher->expects(self::once())->method('publish')->willReturn(PublishResult::success('yt1'));

        self::assertTrue($this->runService()->success);
    }

    public function testAFailedDownloadStopsBeforePublishing(): void
    {
        $this->downloader->method('download')->willThrowException(new Exception('boom'));
        $this->publisher->expects(self::never())->method('publish');

        $result = $this->runService();

        self::assertFalse($result->success);
        self::assertSame('Downloading file failed : boom', $result->error);
    }

    public function testPassesThePublisherProgressMessagesOn(): void
    {
        file_put_contents($this->cacheFolder . '134.mp4', 'video');
        $this->publisher
            ->method('publish')
            ->willReturnCallback(function (...$arguments): PublishResult {
                $arguments[5]('Trying Scraping...');

                return PublishResult::success('yt1');
            })
        ;
        $messages = [];

        $this->runService(function (string $message) use (&$messages): void {
            $messages[] = $message;
        });

        self::assertSame(['Trying Scraping...'], $messages);
    }

    public function testRefusesAnUnknownVideo(): void
    {
        $this->videos = $this->createMock(VideoRepository::class);
        $this->videos->method('find')->willReturn(null);
        $this->publisher->expects(self::never())->method('publish');

        $result = $this->runService();

        self::assertFalse($result->success);
        self::assertSame('No video for id 134', $result->error);
    }

    public function testRefusesAnUnknownChannel(): void
    {
        $this->channels = $this->createMock(LinkedChannelRepository::class);
        $this->channels->method('findActive')->willReturn([$this->channel(7, 9)]);
        $this->publisher->expects(self::never())->method('publish');

        $result = $this->runService();

        self::assertFalse($result->success);
        self::assertSame('No active channel for id 4', $result->error);
    }

    public function testRefusesAVideoThatIsNotWaitingToBePostedOnTheChannel(): void
    {
        $this->nonUploaded = $this->createMock(NonUploadedVideoRepository::class);
        $this->nonUploaded->method('findByShortsAndTiktokChannelIds')->willReturn([['id' => 999]]);
        $this->downloader->expects(self::never())->method('download');
        $this->publisher->expects(self::never())->method('publish');

        $result = $this->runService();

        self::assertFalse($result->success);
        self::assertStringContainsString('not waiting to be posted on channel 4', (string) $result->error);
    }

    public function testUsesTheTikTokAccountThatOwnsTheVideoWhenTheChannelHasSeveral(): void
    {
        $this->channels = $this->createMock(LinkedChannelRepository::class);
        $this->channels->method('findActive')->willReturn([$this->channel(4, 9), $this->channel(4, 10), $this->channel(5, 11)]);
        $this->nonUploaded = $this->createMock(NonUploadedVideoRepository::class);
        $this->nonUploaded
            ->method('findByShortsAndTiktokChannelIds')
            ->willReturnCallback(fn (int $shortsId, int $tiktokId, int $limit): array => $tiktokId === 10 ? [['id' => 134]] : [])
        ;
        file_put_contents($this->cacheFolder . '134.mp4', 'video');
        $this->publisher
            ->expects(self::once())
            ->method('publish')
            ->with($this->channel(4, 10))
            ->willReturn(PublishResult::success('yt1'))
        ;

        self::assertTrue($this->runService()->success);
    }
}
