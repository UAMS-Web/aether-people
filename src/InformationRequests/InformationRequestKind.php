<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\People\InformationRequests;

/**
 * What a request for missing information is for (UAMS-Web/aether-people#486).
 */
enum InformationRequestKind: string
{
    /** The first form a person fills in, before their entry is published. */
    case FirstIntake = 'first_intake';

    /** A request after the person answered an earlier one. */
    case Later = 'later';
}
