<?php

namespace PierreMiniggio\TiktokToShorts\Service;

use Closure;
use PierreMiniggio\VideoRenderForTiktokVideoChecker\VideoRenderForTiktokVideoChecker;

/**
 * Posts a video with the scraping API, the fallback used when the poster could not upload it.
 */
class ScrapingApiPoster
{
    private Closure $http;

    /**
     * @param callable|null $http fn (string $url, string[] $headers, string $body): array{0: int, 1: string}
     *                            returning the HTTP status and the body. Curl when null.
     */
    public function __construct(
        private string $apiUrl,
        private string $apiToken,
        private string $cacheUrl,
        private ?VideoRenderForTiktokVideoChecker $renderChecker = null,
        ?callable $http = null
    )
    {
        $this->http = $http !== null ? Closure::fromCallable($http) : Closure::fromCallable([self::class, 'curlPost']);
    }

    /**
     * @return string the YouTube video id
     *
     * @throws ScrapingApiException
     */
    public function post(string $youtubeChannelId, int $tikTokVideoId, string $tikTokUrl, string $videoFile): string
    {
        $videoUrl = $this->renderChecker?->getRenderedVideoUrl($tikTokUrl);

        if ($videoUrl === null) {
            $videoUrl = $this->cacheUrl . '/' . basename($videoFile);
        }

        [$httpCode, $response] = ($this->http)(
            $this->apiUrl . '/' . $youtubeChannelId,
            ['Content-Type: application/json', 'Authorization: Bearer ' . $this->apiToken],
            (string) json_encode([
                'video_url' => $videoUrl,
                'title' => 'Shorts video ' . $tikTokVideoId,
                'description' => 'Super Shorts Description'
            ])
        );

        if ($httpCode !== 200) {
            $errorMessage = $httpCode === 503
                ? 'Feature not available at the moment, please try again later'
                : ($response !== '' ? $response : 'HTTP ' . $httpCode)
            ;

            throw new ScrapingApiException(
                'Posting failed : ' . $errorMessage,
                str_contains($response, 'TimeoutError')
            );
        }

        if ($response === '') {
            throw new ScrapingApiException('API returned an empty response');
        }

        $jsonResponse = json_decode($response, true);

        if (! $jsonResponse) {
            throw new ScrapingApiException('API returned a bad json response : ' . $response);
        }

        if (empty($jsonResponse['id'])) {
            throw new ScrapingApiException('API returned a bad json response, "id" missing : ' . $response);
        }

        return (string) $jsonResponse['id'];
    }

    /**
     * @param string[] $headers
     *
     * @return array{0: int, 1: string}
     */
    private static function curlPost(string $url, array $headers, string $body): array
    {
        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POST => 1,
            CURLOPT_POSTFIELDS => $body
        ]);

        $response = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        return [$httpCode, $response === false ? '' : (string) $response];
    }
}
