<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People;

/**
 * Scratch fixture for the breadth comparison on #371. Never merged.
 */
final class ScratchBreadthSeed
{
    // Scratch: one marker over two comparisons, to prove both breadth jobs flag it.
    // @pest-mutate-ignore: GreaterToGreaterOrEqual
    public static function both(int $a, int $b): bool
    {
        return $a > 1 && $b > 2;
    }
}
