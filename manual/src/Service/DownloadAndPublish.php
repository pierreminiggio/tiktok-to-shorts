<?php

namespace PierreMiniggioManual\TiktokToShorts\Service;

use Exception;
use PierreMiniggio\TiktokToShorts\Repository\LinkedChannelRepository;
use PierreMiniggio\TiktokToShorts\Repository\NonUploadedVideoRepository;
use PierreMiniggio\TiktokToShorts\Repository\VideoRepository;
use PierreMiniggio\TiktokToShorts\Service\PublishResult;
use PierreMiniggio\TiktokToShorts\Service\VideoDownloader;
use PierreMiniggio\TiktokToShorts\Service\VideoInfoBuilder;
use PierreMiniggio\TiktokToShorts\Service\VideoPublisher;

/**
 * What the CLI does for a video, started by hand from the web interface: download the video if it is not in the
 * cache yet, then post it on the channel with the title, description and tags currently shown in the list.
 */
class DownloadAndPublish
{
    /** The list page offers this many videos per channel, so a video must be among them to be posted. */
    private const LIST_SIZE = 10;

    public function __construct(
        private string $cacheFolder,
        private LinkedChannelRepository $linkedChannelRepository,
        private NonUploadedVideoRepository $nonUploadedVideoRepository,
        private VideoRepository $videoRepository,
        private VideoInfoBuilder $videoInfoBuilder,
        private VideoDownloader $videoDownloader,
        private VideoPublisher $publisher
    )
    {
    }

    /**
     * @param callable $output fn (string $message): void, called with the progress messages
     */
    public function run(int $videoId, int $shortsChannelId, callable $output): PublishResult
    {
        $video = $this->videoRepository->find($videoId);

        if (! $video) {
            return PublishResult::failure('No video for id ' . $videoId);
        }

        $videoUrl = $video['url'] ?? null;

        if (! $videoUrl) {
            return PublishResult::failure('No TikTok video url for id ' . $videoId);
        }

        $linkedChannel = $this->findChannelWaitingForVideo($videoId, $shortsChannelId, $channelExists);

        if ($linkedChannel === null) {
            return PublishResult::failure(
                $channelExists
                    ? 'Video ' . $videoId . ' is not waiting to be posted on channel ' . $shortsChannelId
                        . ' (already posted, unpostable, or not from a TikTok account linked to it)'
                    : 'No active channel for id ' . $shortsChannelId
            );
        }

        $videoFile = $this->cacheFolder . $videoId . '.mp4';

        if (! file_exists($videoFile)) {
            try {
                $this->videoDownloader->download($videoFile, $videoUrl);
            } catch (Exception $e) {
                return PublishResult::failure('Downloading file failed : ' . $e->getMessage());
            }
        }

        return $this->publisher->publish(
            $linkedChannel,
            $videoId,
            $videoUrl,
            $this->videoInfoBuilder->getVideoInfos(
                $videoId,
                $video['legend'] ?? null,
                $linkedChannel['description']
            ),
            $videoFile,
            $output
        );
    }

    /**
     * @return array<string, mixed>|null the channel row of the TikTok account the video can be posted from
     */
    private function findChannelWaitingForVideo(int $videoId, int $shortsChannelId, ?bool &$channelExists): ?array
    {
        $channelExists = false;

        foreach ($this->linkedChannelRepository->findActive() as $linkedChannel) {
            if ((int) $linkedChannel['s_id'] !== $shortsChannelId) {
                continue;
            }

            $channelExists = true;

            $videosToPost = $this->nonUploadedVideoRepository->findByShortsAndTiktokChannelIds(
                $shortsChannelId,
                (int) $linkedChannel['t_id'],
                self::LIST_SIZE
            );

            foreach ($videosToPost as $videoToPost) {
                if ((int) $videoToPost['id'] === $videoId) {
                    return $linkedChannel;
                }
            }
        }

        return null;
    }
}
