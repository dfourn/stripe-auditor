<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Rules;

use Dfourn\StripeAuditor\Rule;

/** Base rule: default {@see scanAllFiles()} = false, like the Java interface default. */
abstract class AbstractRule implements Rule
{
    public function scanAllFiles(): bool
    {
        return false;
    }
}
