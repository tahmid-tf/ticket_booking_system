<?php

namespace App\Support\Payouts;

use RuntimeException;

/**
 * A payout or settlement step that cannot go ahead. The message is safe to show.
 */
class PayoutException extends RuntimeException {}
