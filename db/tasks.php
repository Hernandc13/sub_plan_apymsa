<?php
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        'classname' => '\local_sub_plan_apymsa\task\sync_capacitacion_task',
        'blocking' => 0,
        'minute' => 'R',
        'hour' => '*/2',
        'day' => '*',
        'dayofweek' => '*',
        'month' => '*',
    ],
];