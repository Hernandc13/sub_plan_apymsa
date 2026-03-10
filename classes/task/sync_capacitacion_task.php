<?php
namespace local_sub_plan_apymsa\task;

defined('MOODLE_INTERNAL') || die();

class sync_capacitacion_task extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_synccapacitacion', 'local_sub_plan_apymsa');
    }

    public function execute(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/sub_plan_apymsa/lib.php');

        sub_plan_apymsa_sync_all();
    }
}