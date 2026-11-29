<?php

namespace PierreMiniggio\TiktokToShorts\Service;

use PierreMiniggio\GoogleTokenRefresher\AccessTokenProvider;
use PierreMiniggio\HeropostAndYoutubeAPIBasedVideoPoster\VideoPosterFactory;
use PierreMiniggio\TiktokToShorts\Repository\VideoToPostRepository;
use PierreMiniggio\VideoRenderForTiktokVideoChecker\VideoRenderForTiktokVideoChecker;
use PierreMiniggio\YoutubeVideoUpdater\VideoUpdater;
use Psr\Log\LoggerInterface;

class VideoPublisherFactory
{
    /**
     * @param array<string, mixed> $config the content of config.php
     */
    public function make(
        array $config,
        VideoToPostRepository $videoToPostRepository,
        LoggerInterface $logger
    ): VideoPublisher
    {
        $spinnerApiConfig = $config['spinner_api'] ?? null;

        return new VideoPublisher(
            (new VideoPosterFactory())->make($logger),
            new ScrapingApiPoster(
                $config['api']['url'],
                $config['api']['token'],
                $config['cache_url'],
                $spinnerApiConfig !== null
                    ? new VideoRenderForTiktokVideoChecker($spinnerApiConfig['url'], $spinnerApiConfig['token'])
                    : null
            ),
            new UploadedVideoMetadataUpdater(new AccessTokenProvider(), new VideoUpdater()),
            $videoToPostRepository
        );
    }
}
