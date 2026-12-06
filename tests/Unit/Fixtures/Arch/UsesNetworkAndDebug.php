<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\Tests\Unit\Fixtures\Arch;

/**
 * A class with one of each violation the architecture rules in `ArchitectureTest` forbid, so the
 * paired controls can show each rule's matcher sees it. It is test support, and no rule covers it.
 */
final class UsesNetworkAndDebug
{
    public function run(): void
    {
        curl_init();
        shell_exec('true');
        var_dump('x');
    }
}
