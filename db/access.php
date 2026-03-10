<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    'local/sub_plan_apymsa:access' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
            'coursecreator' => CAP_ALLOW,
        ],
    ],
];