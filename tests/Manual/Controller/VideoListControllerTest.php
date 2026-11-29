<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Manual\Controller;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\TiktokToShorts\Entity\VideoInfo;
use PierreMiniggio\TiktokToShorts\Repository\LinkedChannelRepository;
use PierreMiniggio\TiktokToShorts\Repository\NonUploadedVideoRepository;
use PierreMiniggio\TiktokToShorts\Service\VideoInfoBuilder;
use PierreMiniggioManual\TiktokToShorts\Controller\VideoListController;

class VideoListControllerTest extends TestCase
{
    private string $cacheFolder;

    protected function setUp(): void
    {
        $this->cacheFolder = sys_get_temp_dir() . '/vlc-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->cacheFolder);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->cacheFolder . '*') ?: []);
        rmdir($this->cacheFolder);
    }

    private function render(): string
    {
        $channels = $this->createMock(LinkedChannelRepository::class);
        $channels->method('findActive')->willReturn([
            ['t_id' => 9, 's_id' => 4, 'youtube_id' => 'yt-channel', 'description' => 'Channel description']
        ]);
        $nonUploaded = $this->createMock(NonUploadedVideoRepository::class);
        $nonUploaded->method('findByShortsAndTiktokChannelIds')->willReturn([
            ['id' => 134, 'legend' => 'Legend', 'url' => 'https://tiktok.com/@a/video/134']
        ]);
        $infoBuilder = $this->createMock(VideoInfoBuilder::class);
        $infoBuilder->method('getVideoInfos')->willReturn(
            new VideoInfo('Legend', 'Title', 'Description', ['tag'], false, false, false)
        );

        ob_start();
        (new VideoListController('https://cache.com', $this->cacheFolder, $channels, $nonUploaded, $infoBuilder))();

        return (string) ob_get_clean();
    }

    public function testOffersToDownloadAndUploadAVideoThatIsNotDownloadedYet(): void
    {
        $html = $this->render();

        self::assertStringContainsString('value="Download and upload"', $html);
        self::assertStringContainsString('action="?page=publish&videoId=134&shortsChannelId=4" method="POST"', $html);
    }

    public function testOffersToUploadAVideoThatIsAlreadyDownloaded(): void
    {
        file_put_contents($this->cacheFolder . '134.mp4', 'video');

        $html = $this->render();

        self::assertStringContainsString('value="Upload"', $html);
        self::assertStringNotContainsString('Download and upload', $html);
        self::assertStringContainsString('action="?page=publish&videoId=134&shortsChannelId=4" method="POST"', $html);
    }

    public function testStillOffersTheManualActions(): void
    {
        $html = $this->render();

        self::assertStringContainsString('value="Mark as uploaded"', $html);
        self::assertStringContainsString('value="Mark as unpostable"', $html);
    }
}
