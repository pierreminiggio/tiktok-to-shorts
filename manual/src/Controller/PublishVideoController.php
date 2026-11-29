<?php

namespace PierreMiniggioManual\TiktokToShorts\Controller;

use ArrayObject;
use PierreMiniggioManual\TiktokToShorts\Service\DownloadAndPublish;

class PublishVideoController
{
    /**
     * @param ArrayObject<int, string> $logMessages what the poster's logger collected during the request
     */
    public function __construct(
        private DownloadAndPublish $downloadAndPublish,
        private ArrayObject $logMessages
    )
    {
    }

    public function __invoke(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->setStatus(405);
            echo json_encode(['message' => 'This page only accepts POST requests']);

            return;
        }

        $videoId = (int) ($_GET['videoId'] ?? 0);
        $shortsChannelId = (int) ($_GET['shortsChannelId'] ?? 0);

        if (! $videoId || ! $shortsChannelId) {
            $this->setStatus(400);
            echo json_encode(['message' => 'Missing videoId or shortsChannelId']);

            return;
        }

        set_time_limit(0);
        // A closed tab must not stop the process between the upload and the recording of the video.
        ignore_user_abort(true);
        // The session is only read here: do not block the other pages while the upload runs.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $progress = [];
        $result = $this->downloadAndPublish->run(
            $videoId,
            $shortsChannelId,
            function (string $message) use (&$progress): void {
                $progress[] = $message;
            }
        );

        if (! $result->success) {
            $this->setStatus(500);
        }

        $messages = array_merge($progress, iterator_to_array($this->logMessages, false));

        echo $this->render($videoId, $result->success, $result->youtubeId, $result->error, $messages);
    }

    protected function setStatus(int $status): void
    {
        http_response_code($status);
    }

    /**
     * @param string[] $messages
     */
    private function render(int $videoId, bool $success, ?string $youtubeId, ?string $error, array $messages): string
    {
        $summary = $success
            ? 'Video ' . $videoId . ' posted : <a href="https://youtube.com/shorts/' . self::escape((string) $youtubeId)
                . '" target="_blank" rel="noreferrer">' . self::escape((string) $youtubeId) . '</a>'
            : 'Posting video ' . $videoId . ' failed : ' . self::escape((string) $error)
        ;

        $messagesHtml = '';
        foreach ($messages as $message) {
            $messagesHtml .= '<li>' . self::escape($message) . '</li>';
        }

        return '<body><p>' . $summary . '</p>'
            . ($messagesHtml !== '' ? '<ul>' . $messagesHtml . '</ul>' : '')
            . '<p><a href="?page=videos">Back to videos</a></p></body>'
        ;
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
