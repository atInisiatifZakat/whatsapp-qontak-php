<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

interface QontakShouldDelay
{
    /**
     * Seconds to release the job for on 429 when the API does not announce a reset time.
     */
    public function getReleaseDelay(): int;
}
