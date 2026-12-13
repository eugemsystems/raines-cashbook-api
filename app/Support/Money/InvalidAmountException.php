<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * An amount a person typed (or a number we were handed) that cannot be turned
 * into a valid money value. The message is safe to show to the user.
 */
class InvalidAmountException extends InvalidArgumentException {}
