<?php

namespace PierreMiniggio\TiktokToShorts\Service;

use Exception;
use PierreMiniggio\GoogleTokenRefresher\GoogleClient;
use PierreMiniggio\HeropostAndYoutubeAPIBasedVideoPoster\Video;
use PierreMiniggio\HeropostAndYoutubeAPIBasedVideoPoster\VideoPoster;
use PierreMiniggio\HeropostYoutubePosting\YoutubeCategoriesEnum;
use PierreMiniggio\HeropostYoutubePosting\YoutubeVideo;
use PierreMiniggio\TiktokToShorts\Entity\VideoInfo;
use PierreMiniggio\TiktokToShorts\Repository\VideoToPostRepository;

/**
 * Posts an already downloaded TikTok video on a shorts channel, and records it. Used by the CLI and the web interface.
 */
class VideoPublisher
{
    public function __construct(
        private VideoPoster $poster,
        private ScrapingApiPoster $scrapingApiPoster,
        private UploadedVideoMetadataUpdater $metadataUpdater,
        private VideoToPostRepository $videoToPostRepository
    )
    {
    }

    /**
     * @param array<string, mixed> $linkedChannel a row of LinkedChannelRepository::findActive()
     * @param callable $output fn (string $message): void, called with the progress messages
     */
    public function publish(
        array $linkedChannel,
        int $tikTokVideoId,
        string $tikTokUrl,
        VideoInfo $videoInfo,
        string $videoFile,
        callable $output
    ): PublishResult
    {
        if (filesize($videoFile) === 0) {
            return PublishResult::failure('Video file is empty !');
        }

        $client = new GoogleClient(
            $linkedChannel['google_client_id'],
            $linkedChannel['google_client_secret'],
            $linkedChannel['google_refresh_token']
        );

        $postedByPoster = false;

        try {
            $youtubeId = $this->poster->post(
                $linkedChannel['heropost_login'],
                $linkedChannel['heropost_password'],
                $linkedChannel['youtube_id'],
                new Video(
                    new YoutubeVideo(
                        $videoInfo->title,
                        $videoInfo->description,
                        YoutubeCategoriesEnum::EDUCATION
                    ),
                    $videoInfo->tags,
                    false,
                    $videoFile
                ),
                $client
            );
            $postedByPoster = true;
        } catch (Exception $e) {
            $output('Error while uploading ' . $videoInfo->legend . ' through Heropost : ' . $e->getMessage());
        }

        if ($postedByPoster && $youtubeId === null) {
            // The poster says so when the video may be online anyway: trying again could post it twice.
            return PublishResult::failure(
                'The poster gave no YouTube video id, the video may have been uploaded anyway. '
                . 'Check the YouTube channel before trying again.'
            );
        }

        if (! $postedByPoster) {
            $output('Trying Scraping...');

            try {
                $youtubeId = $this->scrapingApiPoster->post(
                    $linkedChannel['youtube_id'],
                    $tikTokVideoId,
                    $tikTokUrl,
                    $videoFile
                );
            } catch (ScrapingApiException $e) {
                return PublishResult::failure($e->getMessage(), $e->timedOut);
            }

            // The poster sets the title, description and tags itself, the scraping API does not.
            $updateError = $this->metadataUpdater->update(
                $client,
                $youtubeId,
                $videoInfo->title,
                $videoInfo->description,
                $videoInfo->tags
            );

            if ($updateError !== null) {
                $output('Video posted, but updating its title and description failed : ' . $updateError);
            }
        }

        $this->videoToPostRepository->insertVideoIfNeeded($youtubeId, $linkedChannel['s_id'], $tikTokVideoId);

        if (file_exists($videoFile)) {
            unlink($videoFile);
        }

        return PublishResult::success($youtubeId);
    }
}
