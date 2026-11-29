<?php

namespace PierreMiniggio\TiktokToShorts\Service;

use Exception;

class ScrapingApiException extends Exception
{
    public function __construct(
        string $message,
        /** True when the API timed out: no other video should be tried on this channel right now. */
        public bool $timedOut = false
    )
    {
        parent::__construct($message);
    }
}
