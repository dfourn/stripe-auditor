<?php

declare(strict_types=1);

namespace Dfourn\StripeAuditor\Reporters;

use Dfourn\StripeAuditor\AuditResult;

interface Reporter
{
    public function render(AuditResult $result, bool $color): string;
}
