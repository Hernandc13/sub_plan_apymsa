<?php
namespace local_sub_plan_apymsa;

defined('MOODLE_INTERNAL') || die();

class observer {
    /**
     * Sincroniza cohortes cuando se crea un usuario.
     */
    public static function user_created(\core\event\user_created $event): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/sub_plan_apymsa/lib.php');

        sub_plan_apymsa_sync_user_managed_cohorts((int)$event->objectid);
    }

    /**
     * Sincroniza cohortes cuando se actualiza un usuario.
     */
    public static function user_updated(\core\event\user_updated $event): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/sub_plan_apymsa/lib.php');

        sub_plan_apymsa_sync_user_managed_cohorts((int)$event->objectid);
    }
}