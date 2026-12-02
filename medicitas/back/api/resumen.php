<?php
// API del panel del administrador
//   GET /api/resumen.php -> números del resumen y avisos
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';

if (get_method() !== 'GET') {
    send_error('Método no permitido.', 405);
}

require_role(['admin']);

function count_of($sql)
{
    return (int) fetch_one($sql)['total'];
}

$summary = [
    'appointmentsToday' => count_of("SELECT COUNT(*) AS total FROM appointments WHERE date = CURDATE() AND status <> 'cancelled'"),
    'pendingAppointments' => count_of("SELECT COUNT(*) AS total FROM appointments WHERE status = 'pending'"),
    'patients' => count_of('SELECT COUNT(*) AS total FROM patients'),
    'doctors' => count_of('SELECT COUNT(*) AS total FROM doctors'),
    'activeUsers' => count_of('SELECT COUNT(*) AS total FROM users WHERE active = 1'),
];

$warnings = [];

$withoutSchedule = fetch_all(
    'SELECT d.name FROM doctors d
     WHERE NOT EXISTS (SELECT 1 FROM availability a WHERE a.doctor_id = d.id AND a.works = 1)'
);
foreach ($withoutSchedule as $doctor) {
    $warnings[] = $doctor['name'] . ' no tiene horario de atención.';
}

$inactive = count_of('SELECT COUNT(*) AS total FROM users WHERE active = 0');
if ($inactive > 0) {
    $warnings[] = "Hay $inactive cuenta(s) desactivada(s).";
}

$summary['warnings'] = $warnings;
send_json($summary);
