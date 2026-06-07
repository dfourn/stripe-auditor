<?php

// GOOD: ordinary code with no Stripe usage at all. No findings.

function add(int $a, int $b): int
{
    return $a + $b;
}

$total = add(2, 3);
echo $total;
