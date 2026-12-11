<?php

declare(strict_types=1);

namespace Inisiatif\WhatsappQontakPhp\Illuminate;

/**
 * Marks a notification sent in bulk (recaps, mass announcements). With a Throttle, bulk sends only use the
 * bulk share of the budget, so transactional messages are not delayed behind them.
 */
interface QontakBulkNotification
{
}
