<?php

namespace PierreMiniggio\TiktokToShorts\Service;

use Exception;
use PierreMiniggio\GoogleTokenRefresher\AccessTokenProvider;
use PierreMiniggio\GoogleTokenRefresher\GoogleClient;
use PierreMiniggio\HeropostYoutubePosting\YoutubeCategoriesEnum;
use PierreMiniggio\YoutubeVideoUpdater\VideoUpdater;

/**
 * Sets the title, description and tags of a video that was uploaded without them (by the scraping API).
 * It never throws: the video is already on YouTube, so a failed update must not stop it from being recorded.
 */
class UploadedVideoMetadataUpdater
{
    public function __construct(
        private AccessTokenProvider $tokenProvider,
        private VideoUpdater $videoUpdater
    )
    {
    }

    /**
     * @param string[] $tags
     *
     * @return string|null the error message, null when the video was updated
     */
    public function update(
        GoogleClient $client,
        string $youtubeId,
        string $title,
        string $description,
        array $tags
    ): ?string
    {
        try {
            $this->videoUpdater->update(
                $this->tokenProvider->getFromClient($client),
                $youtubeId,
                $title,
                $description,
                $tags,
                YoutubeCategoriesEnum::EDUCATION,
                false
            );
        } catch (Exception $e) {
            return $e->getMessage();
        }

        return null;
    }
}
