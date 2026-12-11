<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

/**
 * A notification that is about a record other than its notifiable, e.g. a donation sent to a donor.
 *
 * The package does not use it. Applications that log sent messages read it to link each message to its record.
 */
interface HasQontakSubject
{
    public function getQontakSubject(): ?object;
}
