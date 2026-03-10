<?php
require_once(__DIR__ . '/../../config.php');

require_login();

$systemcontext = context_system::instance();

if (!is_siteadmin()
    && !has_capability('local/sub_plan_apymsa:access', $systemcontext)
    && !has_capability('moodle/site:config', $systemcontext)
    && !has_capability('moodle/category:manage', $systemcontext)) {
    throw new required_capability_exception($systemcontext, 'local/sub_plan_apymsa:access', 'nopermissions', '');
}

redirect(
    new moodle_url('/local/sub_plan_apymsa/index.php'),
    'La edición ahora se realiza desde la pantalla principal del plugin.',
    null,
    \core\output\notification::NOTIFY_INFO
);