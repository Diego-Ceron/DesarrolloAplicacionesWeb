<?php
// API de horarios (Integrante 2)
//   GET /api/horarios.php?doctorId=1&date=2026-12-01
//   -> { "doctorId": 1, "date": "2026-12-01", "slots": [ { "time": "09:00", "free": true }, ... ] }
//   Las horas salen del horario semanal del doctor (bloques de 30 minutos).
//   "free" es false si la hora está ocupada o si ya pasó.
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';
require_once __DIR__ . '/../includes/horarios.php';

if (get_method() !== 'GET') {
    send_error('Método no permitido.', 405);
}

require_login();

$doctorId = get_id_param('doctorId');
$date = (string) ($_GET['date'] ?? '');

if ($doctorId === null) {
    send_error('Falta el doctor.', 400);
}

if (!is_valid_date($date)) {
    send_error('La fecha no es válida.', 400);
}

if (fetch_one('SELECT id FROM doctors WHERE id = ?', 'i', [$doctorId]) === null) {
    send_error('Doctor no encontrado.', 404);
}

$busy = get_busy_times($doctorId, $date);
$slots = [];

foreach (get_day_slots($doctorId, $date) as $time) {
    $slots[] = [
        'time' => $time,
        'free' => !in_array($time, $busy, true) && !is_in_past($date, $time),
    ];
}

send_json(['doctorId' => $doctorId, 'date' => $date, 'slots' => $slots]);
