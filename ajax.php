<?php
// local/sub_plan_apymsa/ajax.php
define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');

require_login();

$context = context_system::instance();

$canmanage = has_capability('moodle/site:config', $context)
    || has_capability('moodle/category:manage', $context)
    || has_capability('moodle/course:create', $context);

if (!$canmanage) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['results' => [], 'pagination' => ['more' => false]]);
    die();
}

$term = trim(optional_param('q', '', PARAM_RAW_TRIMMED));
$page = max(1, optional_param('page', 1, PARAM_INT));

$perpage = 30;
$offset  = ($page - 1) * $perpage;

$results = [];
$more = false;

\core\session\manager::write_close();

if ($term !== '' && core_text::strlen($term) >= 2) {
    $like = '%' . $term . '%';

    $params = [
        'like' => $like,
    ];

    $where = [];
    $where[] = $DB->sql_like($DB->sql_compare_text('fullname'), ':like', false, false);
    $where[] = $DB->sql_like($DB->sql_compare_text('shortname'), ':like', false, false);
    $where[] = $DB->sql_like($DB->sql_compare_text('idnumber'), ':like', false, false);

    if (ctype_digit($term)) {
        $params['id'] = (int)$term;
        $where[] = "id = :id";
    }

    $wheresql = implode(' OR ', $where);

    $sql = "SELECT id, fullname
              FROM {course}
             WHERE id <> 1
               AND ($wheresql)
          ORDER BY fullname ASC";

    $records = $DB->get_records_sql($sql, $params, $offset, $perpage + 1);

    $i = 0;
    foreach ($records as $r) {
        $i++;
        if ($i > $perpage) {
            $more = true;
            break;
        }
        $results[] = [
            'id' => (int)$r->id,
            'text' => format_string($r->fullname),
        ];
    }
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
echo json_encode([
    'results' => $results,
    'pagination' => ['more' => $more],
], JSON_UNESCAPED_UNICODE);
die();