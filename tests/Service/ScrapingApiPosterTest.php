<?php

namespace PierreMiniggio\TiktokToShorts\Tests\Service;

use PHPUnit\Framework\TestCase;
use PierreMiniggio\TiktokToShorts\Service\ScrapingApiException;
use PierreMiniggio\TiktokToShorts\Service\ScrapingApiPoster;
use PierreMiniggio\VideoRenderForTiktokVideoChecker\VideoRenderForTiktokVideoChecker;

class ScrapingApiPosterTest extends TestCase
{
    /** @var array<int, array{url: string, headers: array<int, string>, body: string}> */
    private array $requests = [];

    /**
     * @param array{0: int, 1: string} $answer
     */
    private function poster(array $answer, ?VideoRenderForTiktokVideoChecker $checker = null): ScrapingApiPoster
    {
        return new ScrapingApiPoster(
            'https://api.com',
            'apiToken',
            'https://cache.com',
            $checker,
            function (string $url, array $headers, string $body) use ($answer): array {
                $this->requests[] = ['url' => $url, 'headers' => $headers, 'body' => $body];

                return $answer;
            }
        );
    }

    private function post(ScrapingApiPoster $poster): string
    {
        return $poster->post('youtubeChannelId', 134, 'https://tiktok.com/@a/video/134', '/some/cache/134.mp4');
    }

    public function testPostsTheCachedVideoAndReturnsTheYoutubeId(): void
    {
        $id = $this->post($this->poster([200, '{"id":"abc123"}']));

        self::assertSame('abc123', $id);
        self::assertCount(1, $this->requests);
        $request = $this->requests[0];
        self::assertSame('https://api.com/youtubeChannelId', $request['url']);
        self::assertSame(['Content-Type: application/json', 'Authorization: Bearer apiToken'], $request['headers']);
        self::assertSame(
            [
                'video_url' => 'https://cache.com/134.mp4',
                'title' => 'Shorts video 134',
                'description' => 'Super Shorts Description'
            ],
            json_decode($request['body'], true)
        );
    }

    public function testPostsTheRenderedVideoWhenTheSpinnerHasOne(): void
    {
        $checker = $this->createMock(VideoRenderForTiktokVideoChecker::class);
        $checker
            ->expects(self::once())
            ->method('getRenderedVideoUrl')
            ->with('https://tiktok.com/@a/video/134')
            ->willReturn('https://spinner.com/rendered.mp4')
        ;

        $this->post($this->poster([200, '{"id":"abc123"}'], $checker));

        self::assertSame('https://spinner.com/rendered.mp4', json_decode($this->requests[0]['body'], true)['video_url']);
    }

    public function testPostsTheCachedVideoWhenTheSpinnerHasNoRender(): void
    {
        $checker = $this->createMock(VideoRenderForTiktokVideoChecker::class);
        $checker->method('getRenderedVideoUrl')->willReturn(null);

        $this->post($this->poster([200, '{"id":"abc123"}'], $checker));

        self::assertSame('https://cache.com/134.mp4', json_decode($this->requests[0]['body'], true)['video_url']);
    }

    public function testAnErrorStatusIsReportedWithTheApiAnswer(): void
    {
        $exception = $this->failureOf([500, 'Something broke']);

        self::assertSame('Posting failed : Something broke', $exception->getMessage());
        self::assertFalse($exception->timedOut);
    }

    public function testAServiceUnavailableStatusHasAFriendlyMessage(): void
    {
        self::assertSame(
            'Posting failed : Feature not available at the moment, please try again later',
            $this->failureOf([503, 'whatever'])->getMessage()
        );
    }

    public function testAnErrorWithoutBodyStillSaysSomething(): void
    {
        self::assertSame('Posting failed : HTTP 0', $this->failureOf([0, ''])->getMessage());
    }

    public function testATimeoutIsFlaggedSoTheChannelCanBeSkipped(): void
    {
        self::assertTrue($this->failureOf([500, 'TimeoutError: waiting for selector'])->timedOut);
    }

    public function testAnEmptyAnswerIsAFailure(): void
    {
        self::assertSame('API returned an empty response', $this->failureOf([200, ''])->getMessage());
    }

    public function testAnAnswerThatIsNotJsonIsAFailure(): void
    {
        self::assertSame('API returned a bad json response : <html>', $this->failureOf([200, '<html>'])->getMessage());
    }

    public function testAnAnswerWithoutIdIsAFailure(): void
    {
        self::assertSame(
            'API returned a bad json response, "id" missing : {"ok":true}',
            $this->failureOf([200, '{"ok":true}'])->getMessage()
        );
    }

    /**
     * @param array{0: int, 1: string} $answer
     */
    private function failureOf(array $answer): ScrapingApiException
    {
        try {
            $this->post($this->poster($answer));
        } catch (ScrapingApiException $e) {
            return $e;
        }

        self::fail('A ScrapingApiException was expected.');
    }
}
