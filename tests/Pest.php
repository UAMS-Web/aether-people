<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use UAMSWeb\Aether\People\Tests\TestCase;

require_once __DIR__.'/Support/TypeNarrowing.php';
require_once __DIR__.'/Support/Throwables.php';
require_once __DIR__.'/Support/IsolatedStache.php';
require_once __DIR__.'/Support/RequestRoute.php';
require_once __DIR__.'/Support/PendingArtisan.php';
require_once __DIR__.'/Support/TermRepositoryMock.php';
require_once __DIR__.'/Support/CertificationTerms.php';
require_once __DIR__.'/Support/RoleTitleScopeUnitFixtures.php';

pest()->extend(TestCase::class)->in('Integration');
