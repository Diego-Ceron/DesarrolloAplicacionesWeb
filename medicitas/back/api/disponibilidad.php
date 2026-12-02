<?php
// API de disponibilidad (Integrante 4)
//   GET /api/disponibilidad.php?doctorId=1 -> horario semanal (7 días, 0 = lunes)
//   PUT /api/disponibilidad.php?doctorId=1 -> guardar { "schedule": [ { "works", "start", "end" } x 7 ] }
//   El doctor solo puede cambiar su propio horario; el administrador, el de cualquiera.
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

const DAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

$user = require_login();
$doctorId = get_id_param('doctorId');

if ($user['role'] === 'doctor' && $doctorId === null) {
    $doctorId = $user['doctorId'];
}

if ($doctorId === null || fetch_one('SELECT id FROM doctors WHERE id = ?', 'i', [$doctorId]) === null) {
    send_error('Doctor no encontrado.', 404);
}

switch (get_method()) {
    case 'GET':
        send_json(['doctorId' => $doctorId, 'schedule' => get_schedule($doctorId)]);
        break;

    case 'PUT':
        require_role(['admin', 'doctor']);
        if ($user['role'] === 'doctor' && $user['doctorId'] !== $doctorId) {
            send_error('Solo puedes cambiar tu propio horario.', 403);
        }
        save_schedule($doctorId);
        break;

    default:
        send_error('Método no permitido.', 405);
}

function get_schedule($doctorId)
{
    $rows = fetch_all(
        "SELECT day, works, TIME_FORMAT(start_time, '%H:%i') AS start, TIME_FORMAT(end_time, '%H:%i') AS end
         FROM availability WHERE doctor_id = ? ORDER BY day",
        'i',
        [$doctorId]
    );

    $schedule = [];
    for ($day = 0; $day < 7; $day++) {
        $schedule[$day] = ['works' => false, 'start' => '09:00', 'end' => '14:00'];
    }
    foreach ($rows as $row) {
        $schedule[(int) $row['day']] = ['works' => (bool) $row['works'], 'start' => $row['start'], 'end' => $row['end']];
    }

    return $schedule;
}

function save_schedule($doctorId)
{
    $data = read_json_body();
    $schedule = $data['schedule'] ?? null;

    if (!is_array($schedule) || count($schedule) !== 7) {
        send_error('El horario debe tener los 7 días de la semana.', 400);
    }

    foreach ($schedule as $day => $item) {
        $works = !empty($item['works']);
        $start = (string) ($item['start'] ?? '');
        $end = (string) ($item['end'] ?? '');

        if (!is_valid_time($start) || !is_valid_time($end)) {
            send_error('Revisa el ' . DAYS[$day] . ': las horas no son válidas.', 400);
        }
        if ($works && $end <= $start) {
            send_error('Revisa el ' . DAYS[$day] . ': la hora de fin debe ser mayor que la de inicio.', 400);
        }
    }

    // Se guardan los 7 días juntos: si uno falla, no se guarda ninguno
    $conn = get_connection();
    mysqli_begin_transaction($conn);
    try {
        foreach ($schedule as $day => $item) {
            execute(
                'INSERT INTO availability (doctor_id, day, works, start_time, end_time) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE works = VALUES(works), start_time = VALUES(start_time), end_time = VALUES(end_time)',
                'iiiss',
                [$doctorId, $day, !empty($item['works']) ? 1 : 0, $item['start'], $item['end']]
            );
        }
        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    send_json([
        'doctorId' => $doctorId,
        'schedule' => get_schedule($doctorId),
        'appointmentsOutside' => count_appointments_outside($doctorId),
    ]);
}

// Cuántas citas pendientes quedaron fuera del nuevo horario (para avisar)
function count_appointments_outside($doctorId)
{
    return (int) fetch_one(
        "SELECT COUNT(*) AS total
         FROM appointments a
         LEFT JOIN availability av ON av.doctor_id = a.doctor_id AND av.day = WEEKDAY(a.date)
         WHERE a.doctor_id = ? AND a.status = 'pending' AND a.date >= CURDATE()
           AND (av.works IS NULL OR av.works = 0 OR a.time < av.start_time OR a.time >= av.end_time)",
        'i',
        [$doctorId]
    )['total'];
}
