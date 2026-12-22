<?php

declare(strict_types=1);

return [
    'onet_soc_occupation_code' => 'The value must be a valid O*Net-SOC Occupation Code beginning with two digits, followed by a hyphen, four digits, a period and two digits (e.g., \'11-1011.00\', \'13-2011.01\').',
    'resident_academic_unit' => 'The academic department for the current residency must have one of these roles: :roles.',
    'not_top_level_organization' => [
        'top_level' => ':title is at the top of the organizations tree, so it would cover nearly everyone. Choose the college, institute, service line or department instead.',
    ],
];
