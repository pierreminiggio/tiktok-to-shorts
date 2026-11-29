<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Service;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\GoogleTokenRefresher\AccessTokenProvider;
use PierreMiniggio\GoogleTokenRefresher\AuthException;
use PierreMiniggio\GoogleTokenRefresher\GoogleClient;
use PierreMiniggio\HeropostYoutubePosting\YoutubeCategoriesEnum;
use PierreMiniggio\TiktokToShorts\Service\UploadedVideoMetadataUpdater;
use PierreMiniggio\YoutubeVideoUpdater\Exception\BadVideoIdException;
use PierreMiniggio\YoutubeVideoUpdater\VideoUpdater;
use RuntimeException;

class UploadedVideoMetadataUpdaterTest extends TestCase
{
    private AccessTokenProvider $tokenProvider;
    private VideoUpdater $videoUpdater;
    private GoogleClient $client;

    protected function setUp(): void
    {
        $this->tokenProvider = $this->createMock(AccessTokenProvider::class);
        $this->videoUpdater = $this->createMock(VideoUpdater::class);
        $this->client = new GoogleClient('clientId', 'clientSecret', 'refreshToken');
    }

    private function update(): ?string
    {
        return (new UploadedVideoMetadataUpdater($this->tokenProvider, $this->videoUpdater))->update(
            $this->client,
            'youtubeId',
            'title',
            'description',
            ['tag1', 'tag2']
        );
    }

    public function testUpdatesTheVideoWithAFreshAccessToken(): void
    {
        $this->tokenProvider
            ->expects(self::once())
            ->method('getFromClient')
            ->with($this->client)
            ->willReturn('accessToken')
        ;
        $this->videoUpdater
            ->expects(self::once())
            ->method('update')
            ->with(
                'accessToken',
                'youtubeId',
                'title',
                'description',
                ['tag1', 'tag2'],
                YoutubeCategoriesEnum::EDUCATION,
                false
            )
        ;

        self::assertNull($this->update());
    }

    public function testReturnsTheErrorAndDoesNotUpdateWhenNoAccessTokenCanBeGot(): void
    {
        $this->tokenProvider->method('getFromClient')->willThrowException(new AuthException('No token'));
        $this->videoUpdater->expects(self::never())->method('update');

        self::assertSame('No token', $this->update());
    }

    public function testReturnsTheErrorWhenTheVideoIdIsBad(): void
    {
        $this->tokenProvider->method('getFromClient')->willReturn('accessToken');
        $this->videoUpdater->method('update')->willThrowException(new BadVideoIdException('Bad video'));

        self::assertSame('Bad video', $this->update());
    }

    /**
     * Regression: a token that cannot call videos.update (youtube.upload scope only) made the whole run crash
     * after the video was already on YouTube, so it was never recorded in the database.
     */
    public function testAFailingUpdateNeverThrows(): void
    {
        $this->tokenProvider->method('getFromClient')->willReturn('accessToken');
        $this->videoUpdater
            ->method('update')
            ->willThrowException(new RuntimeException('Request had insufficient authentication scopes.'))
        ;

        self::assertSame('Request had insufficient authentication scopes.', $this->update());
    }
}
