<?php

namespace PierreMiniggio\TiktokToShorts\Service;

class PublishResult
{
    private function __construct(
        public bool $success,
        public ?string $youtubeId,
        public ?string $error,
        /** True when no other video should be tried on this channel right now. */
        public bool $channelTimedOut
    )
    {
    }

    public static function success(string $youtubeId): self
    {
        return new self(true, $youtubeId, null, false);
    }

    public static function failure(string $error, bool $channelTimedOut = false): self
    {
        return new self(false, null, $error, $channelTimedOut);
    }
}
