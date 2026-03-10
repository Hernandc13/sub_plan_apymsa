<?php
// local/sub_plan_apymsa/index.php

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

global $DB, $CFG, $PAGE, $OUTPUT;

$systemcontext = context_system::instance();
$PAGE->set_context($systemcontext);
$PAGE->set_url(new moodle_url('/local/sub_plan_apymsa/index.php'));
$PAGE->set_pagelayout('report');
$PAGE->set_title('Ruta de Aprendizaje');

if (!is_siteadmin()
    && !has_capability('local/sub_plan_apymsa:access', $systemcontext)
    && !has_capability('moodle/site:config', $systemcontext)
    && !has_capability('moodle/category:manage', $systemcontext)) {
    throw new required_capability_exception($systemcontext, 'local/sub_plan_apymsa:access', 'nopermissions', '');
}

$PAGE->requires->jquery();
$PAGE->requires->css(new moodle_url('/local/sub_plan_apymsa/styles.css'));
$PAGE->requires->js(new moodle_url('/local/sub_plan_apymsa/app.js'));
$PAGE->requires->css(new moodle_url('https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css'));
$PAGE->requires->js(new moodle_url('https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js'), true);
$PAGE->requires->css(new moodle_url('https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css'));
$PAGE->requires->js(new moodle_url('https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js'), true);
$PAGE->requires->js(new moodle_url('https://cdn.jsdelivr.net/npm/sweetalert2@11'), true);

echo $OUTPUT->header();

// -----------------------------------------------------------------------------
// Validación del campo custom fijo: shortname = puesto
// -----------------------------------------------------------------------------
$puestofield = sub_plan_apymsa_get_puesto_field();
$planoptions = sub_plan_apymsa_get_planoptions_for_template();
$days = sub_plan_apymsa_get_day_options();

$fieldready = false;
if (!$puestofield) {
    \core\notification::warning(
        '⚠️ No existe el campo personalizado de usuario con shortname "puesto". Debe existir y ser de tipo menú.'
    );
} else if ($puestofield->datatype !== 'menu') {
    \core\notification::warning(
        '⚠️ El campo personalizado con shortname "puesto" debe ser de tipo menú.'
    );
} else if (empty($planoptions)) {
    \core\notification::warning(
        '⚠️ El campo personalizado "puesto" no tiene opciones configuradas.'
    );
} else {
    $fieldready = true;
}

if (!sub_plan_apymsa_is_cohort_sync_available()) {
    \core\notification::warning(
        '⚠️ El método de matrícula "Cohort sync" no está habilitado. El plan se guardará, pero la inscripción/desinscripción automática no funcionará hasta habilitarlo.'
    );
}

// -----------------------------------------------------------------------------
// Catálogo de cursos
// -----------------------------------------------------------------------------
$cursos = sub_plan_apymsa_courses_menu();
$coursesbyid = [];
foreach ($cursos as $course) {
    $coursesbyid[(int)$course->id] = (string)$course->fullname;
}

// -----------------------------------------------------------------------------
// Helper de sincronización posterior a cambios
// -----------------------------------------------------------------------------
$syncafterchange = function(array $toast, array $puestos): array {
    $processed = [];
    $warnings = [];

    foreach ($puestos as $puesto) {
        $puesto = trim((string)$puesto);
        if ($puesto === '' || isset($processed[$puesto])) {
            continue;
        }

        $processed[$puesto] = true;

        try {
            sub_plan_apymsa_sync_puesto_full($puesto);
        } catch (\Throwable $e) {
            $warnings[] = "No se pudo sincronizar el puesto {$puesto}: " . $e->getMessage();
        }
    }

    if (!empty($warnings)) {
        $toast['type'] = 'warning';
        $toast['text'] .= ' ' . implode(' ', $warnings);
    }

    return $toast;
};

// -----------------------------------------------------------------------------
// Acciones
// -----------------------------------------------------------------------------
$action = optional_param('action', '', PARAM_ALPHA);
$toast = null;

if ($action !== '') {
    require_sesskey();

    if (!$fieldready && in_array($action, ['create', 'update', 'deleteplan'], true)) {
        $toast = [
            'type' => 'error',
            'title' => 'Configuración requerida',
            'text' => 'Debes crear el campo personalizado de usuario con shortname "puesto" y tipo menú.'
        ];
    } else {
        switch ($action) {
            case 'create':
                $puesto = trim(optional_param('puesto', '', PARAM_TEXT));
                $semana = (int)optional_param('semana', 0, PARAM_INT);
                $dia = (int)optional_param('dia', 0, PARAM_INT);
                $orden = (int)optional_param('orden', 0, PARAM_INT);
                $courseids = optional_param_array('courseids', [], PARAM_INT);
                $courseids = array_values(array_unique(array_filter(array_map('intval', $courseids), fn($v) => $v > 0)));

                $errors = sub_plan_apymsa_validate_common_values($puesto, $semana, $dia, $orden);

                if (empty($courseids)) {
                    $errors[] = 'Debes seleccionar al menos un curso.';
                }

                foreach ($courseids as $courseid) {
                    if (!$DB->record_exists('course', ['id' => $courseid])) {
                        $errors[] = "El curso con ID {$courseid} no existe.";
                    }
                }

                if (!empty($errors)) {
                    $toast = [
                        'type' => 'error',
                        'title' => 'Datos inválidos',
                        'text' => implode(' ', array_unique($errors))
                    ];
                    break;
                }

                $inserted = 0;
                $skipped = [];
                $startorder = $orden;

                foreach ($courseids as $courseid) {
                    if (sub_plan_apymsa_course_exists_in_puesto($courseid, $puesto)) {
                        $skipped[] = $coursesbyid[$courseid] ?? ('Curso #' . $courseid);
                        continue;
                    }

                    $freeorder = sub_plan_apymsa_next_available_order($puesto, $semana, $dia, $startorder);
                    sub_plan_apymsa_insert_item($courseid, $puesto, $semana, $dia, $freeorder);
                    $inserted++;
                    $startorder = $freeorder + 1;
                }

                if ($inserted > 0 && empty($skipped)) {
                    $toast = [
                        'type' => 'success',
                        'title' => 'Cursos agregados',
                        'text' => "Se agregaron {$inserted} curso(s) al plan."
                    ];
                    $toast = $syncafterchange($toast, [$puesto]);
                } else if ($inserted > 0 && !empty($skipped)) {
                    $toast = [
                        'type' => 'warning',
                        'title' => 'Agregado parcial',
                        'text' => "Se agregaron {$inserted} curso(s). Se omitieron " . count($skipped) . " porque ya existían para ese puesto."
                    ];
                    $toast = $syncafterchange($toast, [$puesto]);
                } else {
                    $toast = [
                        'type' => 'warning',
                        'title' => 'Sin cambios',
                        'text' => 'No se agregó ningún curso porque todos ya existían para ese puesto.'
                    ];
                }
                break;

            case 'update':
                $id = (int)optional_param('id', 0, PARAM_INT);
                $courseid = (int)optional_param('courseid', 0, PARAM_INT);
                $puesto = trim(optional_param('puesto', '', PARAM_TEXT));
                $semana = (int)optional_param('semana', 0, PARAM_INT);
                $dia = (int)optional_param('dia', 0, PARAM_INT);
                $orden = (int)optional_param('orden', 0, PARAM_INT);

                $oldrecord = null;
                if ($id > 0) {
                    $oldrecord = $DB->get_record('capacitacion_apymsa', ['id' => $id], '*', IGNORE_MISSING);
                }

                $errors = sub_plan_apymsa_validate_common_values($puesto, $semana, $dia, $orden);

                if ($id <= 0) {
                    $errors[] = 'ID inválido.';
                }
                if ($courseid <= 0) {
                    $errors[] = 'Debes seleccionar un curso.';
                } else if (!$DB->record_exists('course', ['id' => $courseid])) {
                    $errors[] = 'El curso seleccionado no existe.';
                }

                if (empty($errors) && !$oldrecord) {
                    $errors[] = 'El registro a actualizar ya no existe.';
                }

                if (empty($errors) && sub_plan_apymsa_course_exists_in_puesto($courseid, $puesto, $id)) {
                    $errors[] = 'Ese curso ya existe para ese puesto.';
                }

                if (empty($errors) && sub_plan_apymsa_slot_exists($puesto, $semana, $dia, $orden, $id)) {
                    $errors[] = 'Ya existe otro curso ocupando ese orden en ese puesto/semana/día.';
                }

                if (!empty($errors)) {
                    $toast = [
                        'type' => 'error',
                        'title' => 'No se pudo actualizar',
                        'text' => implode(' ', array_unique($errors))
                    ];
                    break;
                }

                $oldpuesto = (string)$oldrecord->puesto;

                sub_plan_apymsa_update_item($id, $courseid, $puesto, $semana, $dia, $orden);

                $toast = [
                    'type' => 'success',
                    'title' => 'Registro actualizado',
                    'text' => 'El curso se actualizó correctamente.'
                ];
                $toast = $syncafterchange($toast, [$oldpuesto, $puesto]);
                break;

            case 'delete':
                $id = (int)optional_param('id', 0, PARAM_INT);

                if ($id <= 0) {
                    $toast = [
                        'type' => 'error',
                        'title' => 'ID inválido',
                        'text' => 'No se pudo eliminar el registro.'
                    ];
                    break;
                }

                $record = $DB->get_record('capacitacion_apymsa', ['id' => $id], '*', IGNORE_MISSING);
                if (!$record) {
                    $toast = [
                        'type' => 'warning',
                        'title' => 'Sin cambios',
                        'text' => 'El registro ya no existe.'
                    ];
                    break;
                }

                $puesto = (string)$record->puesto;

                $DB->delete_records('capacitacion_apymsa', ['id' => $id]);

                $toast = [
                    'type' => 'success',
                    'title' => 'Registro eliminado',
                    'text' => 'El curso fue retirado del plan.'
                ];
                $toast = $syncafterchange($toast, [$puesto]);
                break;

            case 'deleteplan':
                $puesto = trim(optional_param('puesto', '', PARAM_TEXT));

                if ($puesto === '') {
                    $toast = [
                        'type' => 'error',
                        'title' => 'Dato requerido',
                        'text' => 'Debes seleccionar un puesto.'
                    ];
                    break;
                }

                $deleted = sub_plan_apymsa_delete_plan_for_puesto($puesto);

                if ($deleted > 0) {
                    $toast = [
                        'type' => 'success',
                        'title' => 'Plan eliminado',
                        'text' => "Se eliminaron {$deleted} registro(s) del puesto {$puesto}."
                    ];
                    $toast = $syncafterchange($toast, [$puesto]);
                } else {
                    $toast = [
                        'type' => 'warning',
                        'title' => 'Sin registros',
                        'text' => 'No había cursos registrados para ese puesto.'
                    ];
                }
                break;
        }
    }
}

// -----------------------------------------------------------------------------
// Datos para la tabla
// -----------------------------------------------------------------------------
$records = $DB->get_records_sql("
    SELECT cp.id,
           cp.courseid,
           cp.puesto,
           cp.semana,
           cp.dia,
           cp.orden,
           c.fullname
      FROM {capacitacion_apymsa} cp
 LEFT JOIN {course} c
        ON c.id = cp.courseid
  ORDER BY cp.puesto ASC, cp.semana ASC, cp.dia ASC, cp.orden ASC, cp.id ASC
");

$capacitacion = [];
foreach ($records as $r) {
    $capacitacion[] = [
        'id' => (int)$r->id,
        'courseid' => (int)$r->courseid,
        'puesto' => (string)$r->puesto,
        'semana' => (int)$r->semana,
        'dia' => (int)$r->dia,
        'dialabel' => sub_plan_apymsa_day_label((int)$r->dia),
        'orden' => (int)$r->orden,
        'curso' => format_string($r->fullname ?: ('Curso #' . $r->courseid)),
        'deleteurl' => (new moodle_url('/local/sub_plan_apymsa/index.php', [
            'action' => 'delete',
            'id' => (int)$r->id,
            'sesskey' => sesskey(),
        ]))->out(false),
    ];
}

$totalpuestos = count(array_unique(array_map(fn($row) => $row['puesto'], $capacitacion)));
$totalcursos = count(array_unique(array_map(fn($row) => $row['courseid'], $capacitacion)));

$templatecontext = (object)[
    'wwwroot' => $CFG->wwwroot,
    'sesskey' => sesskey(),
    'planoptions' => $planoptions,
    'days' => $days,
    'cursos' => $cursos,
    'capacitacion' => $capacitacion,
    'hasrecords' => !empty($capacitacion),
    'totalrows' => count($capacitacion),
    'totalpuestos' => $totalpuestos,
    'totalcursos' => $totalcursos,
    'toastjson' => $toast ? json_encode($toast, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : 'null',
];

echo '<div class="subplan lp2 subplan-lp2">';
echo '<div class="subplan-shell"><div class="subplan-shell-inner">';
echo $OUTPUT->render_from_template('local_sub_plan_apymsa/index', $templatecontext);
echo '</div></div></div>';

echo $OUTPUT->footer();