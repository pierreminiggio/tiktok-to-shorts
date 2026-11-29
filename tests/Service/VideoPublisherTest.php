<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Service;

use Exception;
use PHPUnit\Framework\TestCase;
use PierreMiniggio\GoogleTokenRefresher\GoogleClient;
use PierreMiniggio\HeropostAndYoutubeAPIBasedVideoPoster\Video;
use PierreMiniggio\HeropostAndYoutubeAPIBasedVideoPoster\VideoPoster;
use PierreMiniggio\HeropostYoutubePosting\YoutubeCategoriesEnum;
use PierreMiniggio\TiktokToShorts\Entity\VideoInfo;
use PierreMiniggio\TiktokToShorts\Repository\VideoToPostRepository;
use PierreMiniggio\TiktokToShorts\Service\ScrapingApiException;
use PierreMiniggio\TiktokToShorts\Service\ScrapingApiPoster;
use PierreMiniggio\TiktokToShorts\Service\UploadedVideoMetadataUpdater;
use PierreMiniggio\TiktokToShorts\Service\VideoPublisher;

class VideoPublisherTest extends TestCase
{
    private const TIKTOK_URL = 'https://tiktok.com/@a/video/134';

    private VideoPoster $poster;
    private ScrapingApiPoster $scrapingApiPoster;
    private UploadedVideoMetadataUpdater $metadataUpdater;
    private VideoToPostRepository $repository;
    private string $videoFile;

    /** @var string[] */
    private array $output = [];

    protected function setUp(): void
    {
        $this->poster = $this->createMock(VideoPoster::class);
        $this->scrapingApiPoster = $this->createMock(ScrapingApiPoster::class);
        $this->metadataUpdater = $this->createMock(UploadedVideoMetadataUpdater::class);
        $this->repository = $this->createMock(VideoToPostRepository::class);
        $this->videoFile = sys_get_temp_dir() . '/publisher-test-' . bin2hex(random_bytes(4)) . '.mp4';
        file_put_contents($this->videoFile, 'video bytes');
    }

    protected function tearDown(): void
    {
        @unlink($this->videoFile);
    }

    /**
     * @return array<string, mixed>
     */
    private function channel(): array
    {
        return [
            's_id' => 4,
            't_id' => 9,
            'youtube_id' => 'youtubeChannelId',
            'heropost_login' => 'login',
            'heropost_password' => 'password',
            'google_client_id' => 'clientId',
            'google_client_secret' => 'clientSecret',
            'google_refresh_token' => 'refreshToken',
            'description' => 'channel description',
        ];
    }

    private function publish(): \PierreMiniggio\TiktokToShorts\Service\PublishResult
    {
        return (new VideoPublisher(
            $this->poster,
            $this->scrapingApiPoster,
            $this->metadataUpdater,
            $this->repository
        ))->publish(
            $this->channel(),
            134,
            self::TIKTOK_URL,
            new VideoInfo('The legend', 'The title', 'The description', ['tag1', 'tag2'], false, false, false),
            $this->videoFile,
            function (string $message): void {
                $this->output[] = $message;
            }
        );
    }

    public function testPostsWithThePosterThenRecordsTheVideoAndDeletesTheFile(): void
    {
        $this->poster
            ->expects(self::once())
            ->method('post')
            ->with(
                'login',
                'password',
                'youtubeChannelId',
                self::callback(function (Video $video): bool {
                    return $video->youtubeVideo->title === 'The title'
                        && $video->youtubeVideo->description === 'The description'
                        && $video->youtubeVideo->categoryId === YoutubeCategoriesEnum::EDUCATION
                        && $video->tags === ['tag1', 'tag2']
                        && $video->selfDeclaredMadeForKids === false
                        && $video->videoFilePath === $this->videoFile
                        && $video->thumbnailFilePath === null;
                }),
                self::callback(function (GoogleClient $client): bool {
                    return $client->clientId === 'clientId'
                        && $client->clientSecret === 'clientSecret'
                        && $client->refreshToken === 'refreshToken';
                })
            )
            ->willReturn('yt1')
        ;
        $this->scrapingApiPoster->expects(self::never())->method('post');
        $this->metadataUpdater->expects(self::never())->method('update');
        $this->repository->expects(self::once())->method('insertVideoIfNeeded')->with('yt1', 4, 134);

        $result = $this->publish();

        self::assertTrue($result->success);
        self::assertSame('yt1', $result->youtubeId);
        self::assertSame([], $this->output);
        self::assertFileDoesNotExist($this->videoFile);
    }

    public function testAnEmptyFileIsNotPosted(): void
    {
        file_put_contents($this->videoFile, '');
        $this->poster->expects(self::never())->method('post');
        $this->scrapingApiPoster->expects(self::never())->method('post');
        $this->repository->expects(self::never())->method('insertVideoIfNeeded');

        $result = $this->publish();

        self::assertFalse($result->success);
        self::assertSame('Video file is empty !', $result->error);
    }

    public function testFallsBackToTheScrapingApiAndCompletesTheVideo(): void
    {
        $this->poster->method('post')->willThrowException(new Exception('Heropost down'));
        $this->scrapingApiPoster
            ->expects(self::once())
            ->method('post')
            ->with('youtubeChannelId', 134, self::TIKTOK_URL, $this->videoFile)
            ->willReturn('yt2')
        ;
        $this->metadataUpdater
            ->expects(self::once())
            ->method('update')
            ->with(self::isInstanceOf(GoogleClient::class), 'yt2', 'The title', 'The description', ['tag1', 'tag2'])
            ->willReturn(null)
        ;
        $this->repository->expects(self::once())->method('insertVideoIfNeeded')->with('yt2', 4, 134);

        $result = $this->publish();

        self::assertTrue($result->success);
        self::assertSame('yt2', $result->youtubeId);
        self::assertSame(
            ['Error while uploading The legend through Heropost : Heropost down', 'Trying Scraping...'],
            $this->output
        );
        self::assertFileDoesNotExist($this->videoFile);
    }

    public function testAFailedMetadataUpdateIsReportedButTheVideoIsStillRecorded(): void
    {
        $this->poster->method('post')->willThrowException(new Exception('Heropost down'));
        $this->scrapingApiPoster->method('post')->willReturn('yt2');
        $this->metadataUpdater->method('update')->willReturn('Request had insufficient authentication scopes.');
        $this->repository->expects(self::once())->method('insertVideoIfNeeded')->with('yt2', 4, 134);

        $result = $this->publish();

        self::assertTrue($result->success);
        self::assertContains(
            'Video posted, but updating its title and description failed : Request had insufficient authentication scopes.',
            $this->output
        );
    }

    public function testNothingIsRecordedWhenTheScrapingApiFailsToo(): void
    {
        $this->poster->method('post')->willThrowException(new Exception('Heropost down'));
        $this->scrapingApiPoster->method('post')->willThrowException(new ScrapingApiException('Posting failed : x', true));
        $this->metadataUpdater->expects(self::never())->method('update');
        $this->repository->expects(self::never())->method('insertVideoIfNeeded');

        $result = $this->publish();

        self::assertFalse($result->success);
        self::assertSame('Posting failed : x', $result->error);
        self::assertTrue($result->channelTimedOut);
        self::assertFileExists($this->videoFile);
    }

    public function testAScrapingFailureWithoutTimeoutDoesNotFlagTheChannel(): void
    {
        $this->poster->method('post')->willThrowException(new Exception('Heropost down'));
        $this->scrapingApiPoster->method('post')->willThrowException(new ScrapingApiException('Posting failed : x'));

        self::assertFalse($this->publish()->channelTimedOut);
    }

    public function testNothingIsTriedNorRecordedWhenThePosterGivesNoVideoId(): void
    {
        // The poster returns null when the video may be online anyway: another upload could duplicate it.
        $this->poster->method('post')->willReturn(null);
        $this->scrapingApiPoster->expects(self::never())->method('post');
        $this->repository->expects(self::never())->method('insertVideoIfNeeded');

        $result = $this->publish();

        self::assertFalse($result->success);
        self::assertStringContainsString('Check the YouTube channel', (string) $result->error);
        self::assertFileExists($this->videoFile);
    }
}
