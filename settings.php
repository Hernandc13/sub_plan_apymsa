<?php
defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $ADMIN->add('courses', new admin_category(
        'sub_plan_apymsa_category',
        get_string('pluginname', 'local_sub_plan_apymsa')
    ));

    $settings = new admin_settingpage(
        'local_sub_plan_apymsa_settings',
        get_string('settings', 'local_sub_plan_apymsa')
    );

    $settings->add(new admin_setting_heading(
        'local_sub_plan_apymsa_info',
        get_string('profilefield_fixed', 'local_sub_plan_apymsa'),
        get_string('profilefield_fixed_desc', 'local_sub_plan_apymsa')
    ));

    $ADMIN->add('sub_plan_apymsa_category', $settings);

    $ADMIN->add('sub_plan_apymsa_category', new admin_externalpage(
        'adminsub_plan_apymsa',
        get_string('title', 'local_sub_plan_apymsa'),
        new moodle_url('/local/sub_plan_apymsa/index.php'),
        'local/sub_plan_apymsa:access'
    ));
}