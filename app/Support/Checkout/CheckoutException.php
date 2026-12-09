<?php

namespace App\Support\Checkout;

use RuntimeException;

/**
 * A checkout step that cannot go ahead. The message is safe to show the buyer.
 */
class CheckoutException extends RuntimeException {}
