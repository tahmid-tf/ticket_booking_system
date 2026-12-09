<?php

namespace App\Support\Payments;

use RuntimeException;

/**
 * The webhook failed its signature check or could not be read.
 */
class InvalidWebhook extends RuntimeException {}
