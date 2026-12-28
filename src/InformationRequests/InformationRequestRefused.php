<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

use RuntimeException;

/**
 * Raised when a person cannot be asked for information, with the reason to show the editor
 * (UAMS-Web/aether-people#486).
 */
final class InformationRequestRefused extends RuntimeException {}
