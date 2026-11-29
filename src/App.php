<?php

namespace PierreMiniggio\TiktokToShorts;

use Exception;
use PierreMiniggio\ConfigProvider\ConfigProvider;
use PierreMiniggio\DatabaseFetcher\DatabaseFetcher;
use PierreMiniggio\MultiSourcesTiktokDownloader\MultiSourcesTiktokDownloader;
use PierreMiniggio\MultiSourcesTiktokDownloader\Repository;
use PierreMiniggio\TiktokToShorts\Connection\DatabaseConnectionFactory;
use PierreMiniggio\TiktokToShorts\Repository\LinkedChannelRepository;
use PierreMiniggio\TiktokToShorts\Repository\NonUploadedVideoRepository;
use PierreMiniggio\TiktokToShorts\Repository\ShortsValueForTikTokVideoRepository;
use PierreMiniggio\TiktokToShorts\Repository\VideoToPostRepository;
use PierreMiniggio\TiktokToShorts\Service\VideoDownloader;
use PierreMiniggio\TiktokToShorts\Service\VideoInfoBuilder;
use PierreMiniggio\TiktokToShorts\Service\VideoPublisherFactory;

class App
{

    public function run(): int
    {
        $code = 0;

        $projectDirectory = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR;

        $configProvider = new ConfigProvider($projectDirectory);
        $config = $configProvider->get();

        if (empty($config['db'])) {
            echo 'No DB config';

            return $code;
        }

        $cacheDir = $projectDirectory . 'cache';
        if (! file_exists($cacheDir)) {
            mkdir($cacheDir);
        }

        $snapTikApiActionConfig = $config['snap_tik_api_action'] ?? null;

        $downloader = MultiSourcesTiktokDownloader::buildSelf(
            $snapTikApiActionConfig ? new Repository(...$snapTikApiActionConfig) : null
        );

        $databaseFetcher = new DatabaseFetcher((new DatabaseConnectionFactory())->makeFromConfig($config['db']));
        $channelRepository = new LinkedChannelRepository($databaseFetcher);
        $nonUploadedVideoRepository = new NonUploadedVideoRepository($databaseFetcher);
        $videoToPostRepository = new VideoToPostRepository($databaseFetcher);

        $publisher = (new VideoPublisherFactory())->make($config, $videoToPostRepository, new Logger());

        $linkedChannels = $channelRepository->findActive();

        if (! $linkedChannels) {
            echo 'No linked channels';

            return $code;
        }

        /** @var string[] */
        $alreadyPostedChannelIds = [];

        foreach ($linkedChannels as $linkedChannel) {
            $shortsChannelId = $linkedChannel['s_id'];

            echo PHP_EOL . PHP_EOL . 'Checking channel ' . $shortsChannelId . '...';

            if (in_array($shortsChannelId, $alreadyPostedChannelIds)) {
                echo ' Already posted to this channel right now !';
                continue;
            }

            $videosToPost = $nonUploadedVideoRepository->findByShortsAndTiktokChannelIds(
                $shortsChannelId,
                $linkedChannel['t_id'],
                1
            );
            echo PHP_EOL . count($videosToPost) . ' videos to post :' . PHP_EOL;

            $videoInfoBuilder = new VideoInfoBuilder(new ShortsValueForTikTokVideoRepository($databaseFetcher));
            foreach ($videosToPost as $videoToPost) {
                $videoToPostId = $videoToPost['id'];
                $videoInfos = $videoInfoBuilder->getVideoInfos(
                    $videoToPostId,
                    $videoToPost['legend'] ?? null,
                    $linkedChannel['description']
                );

                echo PHP_EOL . 'Posting TikTok ' . $videoToPostId . ' : ' . $videoInfos->legend . ' ...';

                $videoFile = $cacheDir . DIRECTORY_SEPARATOR . $videoToPostId . '.mp4';
                $videoToPostUrl = $videoToPost['url'];

                try {
                    $this->downloadVideoFileIfNeeded($downloader, $videoToPostUrl, $videoFile);
                } catch (Exception $e) {
                    echo PHP_EOL . PHP_EOL . 'Error : Downloading file failed : ' . $e->getMessage();
                    break;
                }

                $result = $publisher->publish(
                    $linkedChannel,
                    $videoToPostId,
                    $videoToPostUrl,
                    $videoInfos,
                    $videoFile,
                    fn (string $message) => print(PHP_EOL . $message)
                );

                if (! $result->success) {
                    echo PHP_EOL . PHP_EOL . 'Error : ' . $result->error;

                    if ($result->channelTimedOut) {
                        $alreadyPostedChannelIds[] = $shortsChannelId;
                    }

                    continue;
                }

                echo PHP_EOL . $videoInfos->legend . ' posted !';
                $alreadyPostedChannelIds[] = $shortsChannelId;
                break;
            }

            echo PHP_EOL . PHP_EOL . 'Done for channel ' . $shortsChannelId . ' !';
        }

        return $code;
    }
    
    /**
     * @throws Exception
     */
    protected function downloadVideoFileIfNeeded(
        MultiSourcesTiktokDownloader $downloader,
        string $videoToPostUrl,
        string $videoFile
    ): void
    {
        if (file_exists($videoFile)) {
            return;
        }

        $videoDownloader = new VideoDownloader($downloader);
        $videoDownloader->download($videoFile, $videoToPostUrl);
    }
}
