<?php
defined('MOODLE_INTERNAL') || die();


function local_sub_plan_apymsa_build_capacitacion_table(string $tablename = 'capacitacion_apymsa'): xmldb_table {
    $table = new xmldb_table($tablename);

    $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
    $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
    $table->add_field('puesto', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, '');
    $table->add_field('semana', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '1');
    $table->add_field('dia', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
    $table->add_field('orden', XMLDB_TYPE_INTEGER, '3', null, XMLDB_NOTNULL, null, '0');

    $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
    $table->add_index('uix_cou_pue', XMLDB_INDEX_UNIQUE, ['courseid', 'puesto']);
    $table->add_index('uix_pue_sem_dia_ord', XMLDB_INDEX_UNIQUE, ['puesto', 'semana', 'dia', 'orden']);
    $table->add_index('ix_puesto', XMLDB_INDEX_NOTUNIQUE, ['puesto']);

    return $table;
}


function local_sub_plan_apymsa_extract_weeknum(string $label): int {
    $label = trim($label);
    if ($label === '') {
        return 1;
    }
    if (preg_match('/(\d+)/', $label, $m)) {
        return max(1, (int)$m[1]);
    }
    return 1;
}


function local_sub_plan_apymsa_is_legacy_csv_table(xmldb_table $table, database_manager $dbman): bool {
    return $dbman->field_exists($table, new xmldb_field('tipo_puesto'))
        || $dbman->field_exists($table, new xmldb_field('semanas'))
        || $dbman->field_exists($table, new xmldb_field('cursoid'))
        || $dbman->field_exists($table, new xmldb_field('curso_id'));
}

/**
 * Upgrade principal.
 */
function xmldb_local_sub_plan_apymsa_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2026031001) {
        $newtable = new xmldb_table('capacitacion_apymsa');
        $legacytable = new xmldb_table('capacitacion');

        $newexists = $dbman->table_exists($newtable);
        $legacyexists = $dbman->table_exists($legacytable);

        if (!$newexists) {
            if ($legacyexists && local_sub_plan_apymsa_is_legacy_csv_table($legacytable, $dbman)) {
                $oldcoursecolumn = $dbman->field_exists($legacytable, new xmldb_field('cursoid')) ? 'cursoid' : 'curso_id';

                $legacyrows = $DB->get_records_sql("
                    SELECT id, tipo_puesto, semanas, {$oldcoursecolumn} AS coursecsv
                      FROM {capacitacion}
                  ORDER BY id ASC
                ");

                $createdtable = local_sub_plan_apymsa_build_capacitacion_table('capacitacion_apymsa');
                $dbman->create_table($createdtable);

                $seenbypuestoandcourse = [];
                $nextorderbyslot = [];

                foreach ($legacyrows as $row) {
                    $puesto = trim((string)$row->tipo_puesto);
                    if ($puesto === '') {
                        continue;
                    }

                    $puesto = core_text::substr($puesto, 0, 100);
                    $semana = local_sub_plan_apymsa_extract_weeknum((string)$row->semanas);
                    $dia = 1; 

                    $csv = trim((string)$row->coursecsv);
                    if ($csv === '') {
                        continue;
                    }

                    $courseids = array_filter(array_map('intval', array_map('trim', explode(',', $csv))));
                    if (empty($courseids)) {
                        continue;
                    }

                    foreach ($courseids as $courseid) {
                        if ($courseid <= 0) {
                            continue;
                        }

                        $dupkey = $puesto . '|' . $courseid;
                        if (isset($seenbypuestoandcourse[$dupkey])) {
                            continue;
                        }

                        $slotkey = $puesto . '|' . $semana . '|' . $dia;
                        if (!isset($nextorderbyslot[$slotkey])) {
                            $nextorderbyslot[$slotkey] = 0;
                        }

                        $orden = $nextorderbyslot[$slotkey];
                        $nextorderbyslot[$slotkey]++;

                        $newrec = (object)[
                            'courseid' => (int)$courseid,
                            'puesto'   => $puesto,
                            'semana'   => (int)$semana,
                            'dia'      => (int)$dia,
                            'orden'    => (int)$orden,
                        ];

                        $DB->insert_record('capacitacion_apymsa', $newrec);
                        $seenbypuestoandcourse[$dupkey] = true;
                    }
                }

              
                $dbman->drop_table($legacytable);

            } else if ($legacyexists && !$newexists) {
               
                $dbman->rename_table($legacytable, 'capacitacion_apymsa');

                $renamedtable = new xmldb_table('capacitacion_apymsa');

                $idx1 = new xmldb_index('uix_cou_pue', XMLDB_INDEX_UNIQUE, ['courseid', 'puesto']);
                if (!$dbman->index_exists($renamedtable, $idx1)) {
                    $dbman->add_index($renamedtable, $idx1);
                }

                $idx2 = new xmldb_index('uix_pue_sem_dia_ord', XMLDB_INDEX_UNIQUE, ['puesto', 'semana', 'dia', 'orden']);
                if (!$dbman->index_exists($renamedtable, $idx2)) {
                    $dbman->add_index($renamedtable, $idx2);
                }

                $idx3 = new xmldb_index('ix_puesto', XMLDB_INDEX_NOTUNIQUE, ['puesto']);
                if (!$dbman->index_exists($renamedtable, $idx3)) {
                    $dbman->add_index($renamedtable, $idx3);
                }

            } else {
                
                $createdtable = local_sub_plan_apymsa_build_capacitacion_table('capacitacion_apymsa');
                $dbman->create_table($createdtable);
            }
        } else {
           
            $idx1 = new xmldb_index('uix_cou_pue', XMLDB_INDEX_UNIQUE, ['courseid', 'puesto']);
            if (!$dbman->index_exists($newtable, $idx1)) {
                $dbman->add_index($newtable, $idx1);
            }

            $idx2 = new xmldb_index('uix_pue_sem_dia_ord', XMLDB_INDEX_UNIQUE, ['puesto', 'semana', 'dia', 'orden']);
            if (!$dbman->index_exists($newtable, $idx2)) {
                $dbman->add_index($newtable, $idx2);
            }

            $idx3 = new xmldb_index('ix_puesto', XMLDB_INDEX_NOTUNIQUE, ['puesto']);
            if (!$dbman->index_exists($newtable, $idx3)) {
                $dbman->add_index($newtable, $idx3);
            }
        }

        upgrade_plugin_savepoint(true, 2026031001, 'local', 'sub_plan_apymsa');
    }

    return true;
}