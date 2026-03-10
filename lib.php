<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/cohort/lib.php');
require_once($CFG->libdir . '/enrollib.php');

/**
 * Obtiene el campo custom con shortname = puesto.
 */
function sub_plan_apymsa_get_puesto_field(): ?stdClass {
    global $DB;

    $field = $DB->get_record(
        'user_info_field',
        ['shortname' => 'puesto'],
        'id, shortname, name, datatype, param1',
        IGNORE_MISSING
    );

    return $field ?: null;
}

/**
 * Opciones del campo custom shortname=puesto.
 */
function sub_plan_apymsa_get_puesto_options(): array {
    $field = sub_plan_apymsa_get_puesto_field();

    if (!$field || $field->datatype !== 'menu') {
        return [];
    }

    $raw = trim((string)$field->param1);
    if ($raw === '') {
        return [];
    }

    $lines = preg_split("/\r\n|\n|\r/", $raw);
    $out = [];

    foreach ($lines as $line) {
        $value = trim((string)$line);
        if ($value !== '') {
            $out[] = $value;
        }
    }

    return array_values(array_unique($out));
}

/**
 * Opciones para plantilla.
 */
function sub_plan_apymsa_get_planoptions_for_template(): array {
    $out = [];
    foreach (sub_plan_apymsa_get_puesto_options() as $opt) {
        $out[] = [
            'value' => $opt,
            'label' => $opt,
        ];
    }
    return $out;
}

/**
 * Valida si el puesto existe como opción del menú "puesto".
 */
function sub_plan_apymsa_puesto_exists(string $puesto): bool {
    $puesto = trim($puesto);
    if ($puesto === '') {
        return false;
    }

    return in_array($puesto, sub_plan_apymsa_get_puesto_options(), true);
}

/**
 * Obtiene el puesto actual del usuario desde user_info_data.
 */
function sub_plan_apymsa_get_user_puesto(int $userid): string {
    global $DB;

    $sql = "
        SELECT d.data
          FROM {user_info_data} d
          JOIN {user_info_field} f
            ON f.id = d.fieldid
         WHERE d.userid = :userid
           AND f.shortname = :shortname
    ";

    $value = $DB->get_field_sql($sql, [
        'userid' => $userid,
        'shortname' => 'puesto',
    ]);

    return trim((string)($value ?? ''));
}

/**
 * Días para UI.
 */
function sub_plan_apymsa_get_day_options(): array {
    return [
        ['value' => 1, 'label' => 'Lunes'],
        ['value' => 2, 'label' => 'Martes'],
        ['value' => 3, 'label' => 'Miércoles'],
        ['value' => 4, 'label' => 'Jueves'],
        ['value' => 5, 'label' => 'Viernes'],
        ['value' => 6, 'label' => 'Sábado'],
    ];
}

/**
 * Etiqueta de día.
 */
function sub_plan_apymsa_day_label(int $dia): string {
    $map = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
    ];

    return $map[$dia] ?? 'Día ' . $dia;
}

/**
 * Catálogo de cursos.
 */
function sub_plan_apymsa_courses_menu(): array {
    global $DB;

    $courses = $DB->get_records_sql("
        SELECT id, fullname
          FROM {course}
         WHERE id <> 1
      ORDER BY fullname ASC
    ");

    return array_values($courses);
}

/**
 * Valida datos comunes.
 */
function sub_plan_apymsa_validate_common_values(string $puesto, int $semana, int $dia, int $orden): array {
    $errors = [];

    $puesto = trim($puesto);

    if ($puesto === '') {
        $errors[] = 'Debes seleccionar un puesto.';
    } else if (core_text::strlen($puesto) > 100) {
        $errors[] = 'El puesto no puede exceder 100 caracteres.';
    } else if (!sub_plan_apymsa_puesto_exists($puesto)) {
        $errors[] = 'El puesto no existe como opción válida del campo personalizado "puesto".';
    }

    if ($semana < 1) {
        $errors[] = 'La semana debe ser mayor o igual a 1.';
    }

    if ($dia < 1 || $dia > 6) {
        $errors[] = 'El día debe estar entre 1 y 6.';
    }

    if ($orden < 0) {
        $errors[] = 'El orden no puede ser negativo.';
    }

    return $errors;
}

/**
 * Valida si el curso ya existe para ese puesto.
 * UNIQUE (courseid, puesto)
 */
function sub_plan_apymsa_course_exists_in_puesto(int $courseid, string $puesto, int $excludeid = 0): bool {
    global $DB;

    $sql = "SELECT 1
              FROM {capacitacion_apymsa}
             WHERE courseid = :courseid
               AND puesto = :puesto";

    $params = [
        'courseid' => $courseid,
        'puesto' => $puesto,
    ];

    if ($excludeid > 0) {
        $sql .= " AND id <> :excludeid";
        $params['excludeid'] = $excludeid;
    }

    return $DB->record_exists_sql($sql, $params);
}

/**
 * Valida si el slot ya está ocupado.
 * UNIQUE (puesto, semana, dia, orden)
 */
function sub_plan_apymsa_slot_exists(string $puesto, int $semana, int $dia, int $orden, int $excludeid = 0): bool {
    global $DB;

    $sql = "SELECT 1
              FROM {capacitacion_apymsa}
             WHERE puesto = :puesto
               AND semana = :semana
               AND dia = :dia
               AND orden = :orden";

    $params = [
        'puesto' => $puesto,
        'semana' => $semana,
        'dia' => $dia,
        'orden' => $orden,
    ];

    if ($excludeid > 0) {
        $sql .= " AND id <> :excludeid";
        $params['excludeid'] = $excludeid;
    }

    return $DB->record_exists_sql($sql, $params);
}

/**
 * Obtiene el siguiente orden libre.
 */
function sub_plan_apymsa_next_available_order(string $puesto, int $semana, int $dia, int $startorder = 0): int {
    $startorder = max(0, $startorder);

    for ($i = $startorder; $i <= 999; $i++) {
        if (!sub_plan_apymsa_slot_exists($puesto, $semana, $dia, $i)) {
            return $i;
        }
    }

    throw new moodle_exception('No se encontró un orden disponible para ese día.');
}

/**
 * Inserta una fila.
 */
function sub_plan_apymsa_insert_item(int $courseid, string $puesto, int $semana, int $dia, int $orden): int {
    global $DB;

    $rec = (object)[
        'courseid' => $courseid,
        'puesto' => $puesto,
        'semana' => $semana,
        'dia' => $dia,
        'orden' => $orden,
    ];

    return (int)$DB->insert_record('capacitacion_apymsa', $rec);
}

/**
 * Actualiza una fila.
 */
function sub_plan_apymsa_update_item(int $id, int $courseid, string $puesto, int $semana, int $dia, int $orden): void {
    global $DB;

    $rec = (object)[
        'id' => $id,
        'courseid' => $courseid,
        'puesto' => $puesto,
        'semana' => $semana,
        'dia' => $dia,
        'orden' => $orden,
    ];

    $DB->update_record('capacitacion_apymsa', $rec);
}

/**
 * Elimina el plan completo de un puesto.
 */
function sub_plan_apymsa_delete_plan_for_puesto(string $puesto): int {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        return 0;
    }

    $count = $DB->count_records('capacitacion_apymsa', ['puesto' => $puesto]);
    if ($count > 0) {
        $DB->delete_records('capacitacion_apymsa', ['puesto' => $puesto]);
    }

    return $count;
}

/**
 * ¿Existe plan para ese puesto?
 */
function sub_plan_apymsa_puesto_has_plan(string $puesto): bool {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        return false;
    }

    return $DB->record_exists('capacitacion_apymsa', ['puesto' => $puesto]);
}

/**
 * Cursos configurados para el puesto.
 */
function sub_plan_apymsa_get_plan_courseids(string $puesto): array {
    global $DB;

    $records = $DB->get_records('capacitacion_apymsa', ['puesto' => $puesto], '', 'id, courseid');

    $out = [];
    foreach ($records as $record) {
        $out[] = (int)$record->courseid;
    }

    $out = array_values(array_unique(array_filter($out, fn($v) => $v > 0)));
    sort($out);

    return $out;
}

/**
 * Puestos con plan.
 */
function sub_plan_apymsa_get_plan_puestos(): array {
    global $DB;

    $sql = "SELECT DISTINCT puesto
              FROM {capacitacion_apymsa}
             WHERE puesto <> ''
          ORDER BY puesto ASC";

    $records = $DB->get_records_sql($sql);

    $out = [];
    foreach ($records as $record) {
        $out[] = (string)$record->puesto;
    }

    return $out;
}

/**
 * Prefijo interno para cohortes administradas por el plugin.
 */
function sub_plan_apymsa_get_cohort_prefix(): string {
    return 'subplan_apymsa_';
}

/**
 * Idnumber estable para la cohorte de un puesto.
 */
function sub_plan_apymsa_get_cohort_idnumber(string $puesto): string {
    $puesto = trim($puesto);
    return sub_plan_apymsa_get_cohort_prefix() . sha1(core_text::strtolower($puesto));
}

/**
 * Nombre visual de la cohorte.
 */
function sub_plan_apymsa_get_cohort_name(string $puesto): string {
    return 'Plan - ' . trim($puesto);
}

/**
 * Descripción interna para poder identificar el puesto desde la cohorte.
 */
function sub_plan_apymsa_get_cohort_description(string $puesto): string {
    return 'sub_plan_apymsa_puesto=' . trim($puesto);
}

/**
 * Extrae el puesto desde la descripción interna de la cohorte.
 */
function sub_plan_apymsa_extract_puesto_from_cohort(stdClass $cohort): string {
    $description = trim((string)($cohort->description ?? ''));
    $prefix = 'sub_plan_apymsa_puesto=';

    if (strpos($description, $prefix) === 0) {
        return trim(substr($description, core_text::strlen($prefix)));
    }

    return '';
}

/**
 * Obtiene la cohorte administrada por el plugin para un puesto.
 */
function sub_plan_apymsa_get_cohort_by_puesto(string $puesto): ?stdClass {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        return null;
    }

    $systemcontext = context_system::instance();

    $cohort = $DB->get_record('cohort', [
        'contextid' => $systemcontext->id,
        'idnumber' => sub_plan_apymsa_get_cohort_idnumber($puesto),
    ], '*', IGNORE_MISSING);

    return $cohort ?: null;
}

/**
 * Obtiene todas las cohortes administradas por este plugin.
 */
function sub_plan_apymsa_get_managed_cohorts(): array {
    global $DB;

    $systemcontext = context_system::instance();
    $prefix = $DB->sql_like_escape(sub_plan_apymsa_get_cohort_prefix()) . '%';

    $sql = "SELECT *
              FROM {cohort}
             WHERE contextid = :contextid
               AND " . $DB->sql_like('idnumber', ':prefix', false, false) . "
          ORDER BY name ASC";

    return $DB->get_records_sql($sql, [
        'contextid' => $systemcontext->id,
        'prefix' => $prefix,
    ]);
}

/**
 * Crea o actualiza la cohorte automática para un puesto.
 */
function sub_plan_apymsa_get_or_create_cohort_for_puesto(string $puesto): stdClass {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        throw new moodle_exception('Puesto vacío al crear cohorte.');
    }

    $systemcontext = context_system::instance();
    $existing = sub_plan_apymsa_get_cohort_by_puesto($puesto);

    if ($existing) {
        $needsupdate = false;
        $update = (object)['id' => $existing->id];

        $expectedname = sub_plan_apymsa_get_cohort_name($puesto);
        $expecteddescription = sub_plan_apymsa_get_cohort_description($puesto);

        if ((string)$existing->name !== $expectedname) {
            $update->name = $expectedname;
            $needsupdate = true;
        }

        if ((string)$existing->description !== $expecteddescription) {
            $update->description = $expecteddescription;
            $update->descriptionformat = FORMAT_PLAIN;
            $needsupdate = true;
        }

        if ((int)$existing->contextid !== (int)$systemcontext->id) {
            $update->contextid = $systemcontext->id;
            $needsupdate = true;
        }

        if ($needsupdate) {
            cohort_update_cohort($update);
            $existing = $DB->get_record('cohort', ['id' => $existing->id], '*', MUST_EXIST);
        }

        return $existing;
    }

    $cohort = (object)[
        'contextid' => $systemcontext->id,
        'name' => sub_plan_apymsa_get_cohort_name($puesto),
        'idnumber' => sub_plan_apymsa_get_cohort_idnumber($puesto),
        'description' => sub_plan_apymsa_get_cohort_description($puesto),
        'descriptionformat' => FORMAT_PLAIN,
        'visible' => 1,
        'component' => '',
    ];

    $cohortid = cohort_add_cohort($cohort);

    return $DB->get_record('cohort', ['id' => $cohortid], '*', MUST_EXIST);
}

/**
 * Roleid por defecto para cohort sync.
 */
function sub_plan_apymsa_get_default_course_roleid(): int {
    global $DB;

    $roles = get_archetype_roles('student');
    if (!empty($roles)) {
        $first = reset($roles);
        return (int)$first->id;
    }

    $student = $DB->get_record('role', ['shortname' => 'student'], 'id', IGNORE_MISSING);
    if ($student) {
        return (int)$student->id;
    }

    return 5;
}

/**
 * ¿Está disponible cohort sync?
 */
function sub_plan_apymsa_is_cohort_sync_available(): bool {
    $plugin = enrol_get_plugin('cohort');
    return $plugin !== null && enrol_is_enabled('cohort');
}

/**
 * Plugin enrol_cohort.
 */
function sub_plan_apymsa_get_cohort_enrol_plugin(): ?enrol_plugin {
    return enrol_get_plugin('cohort');
}

/**
 * Devuelve usuarios que tienen el puesto indicado en su perfil.
 */
function sub_plan_apymsa_get_userids_for_puesto(string $puesto): array {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        return [];
    }

    $sql = "
        SELECT u.id
          FROM {user} u
          JOIN {user_info_data} d
            ON d.userid = u.id
          JOIN {user_info_field} f
            ON f.id = d.fieldid
         WHERE f.shortname = :shortname
           AND " . $DB->sql_compare_text('d.data') . " = " . $DB->sql_compare_text(':puesto') . "
           AND u.deleted = 0
           AND u.suspended = 0
           AND u.id <> :guestid
      ORDER BY u.id ASC
    ";

    $records = $DB->get_records_sql($sql, [
        'shortname' => 'puesto',
        'puesto' => $puesto,
        'guestid' => 1,
    ]);

    return array_map(fn($record) => (int)$record->id, array_values($records));
}

/**
 * Sincroniza los miembros de la cohorte de un puesto.
 */
function sub_plan_apymsa_sync_puesto_members(string $puesto, ?stdClass $cohort = null): void {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        return;
    }

    if (!$cohort) {
        if (!sub_plan_apymsa_puesto_has_plan($puesto)) {
            return;
        }
        $cohort = sub_plan_apymsa_get_or_create_cohort_for_puesto($puesto);
    }

    $desireduserids = sub_plan_apymsa_get_userids_for_puesto($puesto);
    $desiredmap = array_fill_keys($desireduserids, true);

    $members = $DB->get_records('cohort_members', ['cohortid' => $cohort->id], '', 'id, userid');
    $currentmap = [];

    foreach ($members as $member) {
        $currentmap[(int)$member->userid] = true;
    }

    foreach ($currentmap as $userid => $unused) {
        if (!isset($desiredmap[$userid])) {
            cohort_remove_member($cohort->id, $userid);
        }
    }

    foreach ($desiredmap as $userid => $unused) {
        if (!isset($currentmap[$userid])) {
            cohort_add_member($cohort->id, $userid);
        }
    }
}

/**
 * Sincroniza las instancias cohort sync de un puesto con sus cursos del plan.
 */
function sub_plan_apymsa_sync_puesto_courses(string $puesto, ?stdClass $cohort = null): void {
    global $DB;

    $puesto = trim($puesto);
    if ($puesto === '') {
        return;
    }

    if (!$cohort) {
        $cohort = sub_plan_apymsa_get_cohort_by_puesto($puesto);

        if (!$cohort && sub_plan_apymsa_puesto_has_plan($puesto)) {
            $cohort = sub_plan_apymsa_get_or_create_cohort_for_puesto($puesto);
        }

        if (!$cohort) {
            return;
        }
    }

    $plugin = sub_plan_apymsa_get_cohort_enrol_plugin();
    if (!$plugin) {
        return;
    }

    $desiredcourseids = sub_plan_apymsa_get_plan_courseids($puesto);

    $instances = $DB->get_records('enrol', [
        'enrol' => 'cohort',
        'customint1' => $cohort->id,
    ], '', '*');

    $currentcourseids = [];
    foreach ($instances as $instance) {
        $currentcourseids[(int)$instance->courseid] = true;
    }

    foreach ($instances as $instance) {
        if (!in_array((int)$instance->courseid, $desiredcourseids, true)) {
            $plugin->delete_instance($instance);
        }
    }

    foreach ($desiredcourseids as $courseid) {
        if (isset($currentcourseids[$courseid])) {
            continue;
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
        if (!$course) {
            continue;
        }

        $plugin->add_instance($course, [
            'status' => ENROL_INSTANCE_ENABLED,
            'customint1' => (int)$cohort->id,
            'roleid' => sub_plan_apymsa_get_default_course_roleid(),
            'customint2' => 0,
            'customint4' => 0,
        ]);
    }
}

/**
 * Sincroniza totalmente un puesto:
 * - cohorte
 * - cohort sync en cursos
 * - miembros de la cohorte
 */
function sub_plan_apymsa_sync_puesto_full(string $puesto): void {
    $puesto = trim($puesto);
    if ($puesto === '') {
        return;
    }

    if (sub_plan_apymsa_puesto_has_plan($puesto)) {
        $cohort = sub_plan_apymsa_get_or_create_cohort_for_puesto($puesto);
        sub_plan_apymsa_sync_puesto_courses($puesto, $cohort);
        sub_plan_apymsa_sync_puesto_members($puesto, $cohort);
        return;
    }

    $cohort = sub_plan_apymsa_get_cohort_by_puesto($puesto);
    if ($cohort) {
        sub_plan_apymsa_sync_puesto_courses($puesto, $cohort);
    }
}

/**
 * Sincroniza las cohortes administradas por el plugin para un usuario.
 * El usuario quedará solo en la cohorte de su puesto actual, si ese puesto tiene plan.
 */
function sub_plan_apymsa_sync_user_managed_cohorts(int $userid): void {
    global $DB;

    if ($userid <= 0) {
        return;
    }

    $user = $DB->get_record('user', ['id' => $userid], 'id, deleted, suspended', IGNORE_MISSING);
    if (!$user) {
        return;
    }

    $managedcohorts = sub_plan_apymsa_get_managed_cohorts();
    if (empty($managedcohorts)) {
        return;
    }

    $targetcohortid = 0;

    if (empty($user->deleted) && empty($user->suspended)) {
        $puesto = sub_plan_apymsa_get_user_puesto($userid);
        if ($puesto !== '' && sub_plan_apymsa_puesto_has_plan($puesto)) {
            $targetcohort = sub_plan_apymsa_get_or_create_cohort_for_puesto($puesto);
            $targetcohortid = (int)$targetcohort->id;
        }
    }

    foreach ($managedcohorts as $cohort) {
        $cohortid = (int)$cohort->id;
        $ismember = cohort_is_member($cohortid, $userid);

        if ($cohortid === $targetcohortid) {
            if (!$ismember) {
                cohort_add_member($cohortid, $userid);
            }
            continue;
        }

        if ($ismember) {
            cohort_remove_member($cohortid, $userid);
        }
    }
}

/**
 * Sincroniza todo:
 * - puestos con plan
 * - cursos por puesto
 * - usuarios por puesto
 * - limpiezas pendientes de cohortes administradas
 */
function sub_plan_apymsa_sync_all(): void {
    global $DB;

    $planpuestos = sub_plan_apymsa_get_plan_puestos();
    $planpuestosmap = array_fill_keys($planpuestos, true);

    foreach ($planpuestos as $puesto) {
        sub_plan_apymsa_sync_puesto_full($puesto);
    }

    $managedcohorts = sub_plan_apymsa_get_managed_cohorts();
    $userids = [];

    foreach ($managedcohorts as $cohort) {
        $cohortpuesto = sub_plan_apymsa_extract_puesto_from_cohort($cohort);

        if ($cohortpuesto !== '' && !isset($planpuestosmap[$cohortpuesto])) {
            sub_plan_apymsa_sync_puesto_courses($cohortpuesto, $cohort);
        }

        $members = $DB->get_records('cohort_members', ['cohortid' => $cohort->id], '', 'userid');
        foreach ($members as $member) {
            $userids[(int)$member->userid] = true;
        }
    }

    if (!empty($planpuestos)) {
        [$insql, $params] = $DB->get_in_or_equal($planpuestos, SQL_PARAMS_NAMED);

        $sql = "
            SELECT DISTINCT u.id
              FROM {user} u
              JOIN {user_info_data} d
                ON d.userid = u.id
              JOIN {user_info_field} f
                ON f.id = d.fieldid
             WHERE f.shortname = :shortname
               AND d.data {$insql}
               AND u.deleted = 0
               AND u.id <> :guestid
        ";

        $params['shortname'] = 'puesto';
        $params['guestid'] = 1;

        $records = $DB->get_records_sql($sql, $params);
        foreach ($records as $record) {
            $userids[(int)$record->id] = true;
        }
    }

    foreach (array_keys($userids) as $userid) {
        sub_plan_apymsa_sync_user_managed_cohorts((int)$userid);
    }
}