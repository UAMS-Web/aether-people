<?php

declare(strict_types=1);

return [
    'onet_soc_occupation_code' => 'The value must be a valid O*Net-SOC Occupation Code beginning with two digits, followed by a hyphen, four digits, a period and two digits (e.g., \'11-1011.00\', \'13-2011.01\').',
    'resident_academic_unit' => 'The academic department for the current residency must have one of these roles: :roles.',
    'board_certification_term' => [
        'not_found' => 'The selected certification term (:id) could not be found.',
        'wrong_taxonomy' => 'The selected term (:id) must belong to the certifications taxonomy (found: :taxonomy).',
        'wrong_query_flag' => 'The selected certification must be a board certification.',
    ],
    'other_certification_term' => [
        'not_found' => 'The selected certification term (:id) could not be found.',
        'wrong_taxonomy' => 'The selected term (:id) must belong to the certifications taxonomy (found: :taxonomy).',
        'wrong_query_flag' => 'The selected certification must not be a board certification.',
    ],
    'credential_type_certification' => [
        'not_found' => 'The selected credential term (:id) could not be found.',
        'wrong_taxonomy' => 'The selected term (:id) must belong to the credentials taxonomy (found: :taxonomy).',
        'wrong_ctdl_ceterms_type' => 'The selected credential term (:id) must have CTDL ceterms_type ":expected" before evaluating credential subtype (found: :root).',
        'wrong_credential_type' => 'The selected credential term (:id) has CTDL type ":type", which this certification\'s kind does not accept (accepted: :expected).',
    ],
    'not_top_level_organization' => [
        'top_level' => ':title is at the top of the organizations tree, so it would cover nearly everyone. Choose the college, institute, service line or department instead.',
    ],
];
