<?php
// API del comprobante de cita (Integrante 4)
//   GET /api/comprobante.php?id=2 -> datos para imprimir el comprobante
//   Usa la vista vw_appointments. El paciente solo ve sus propios comprobantes.
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';

if (get_method() !== 'GET') {
    send_error('Método no permitido.', 405);
}

$user = require_login();
$id = get_id_param();

$appointment = $id !== null ? fetch_one('SELECT * FROM vw_appointments WHERE id = ?', 'i', [$id]) : null;

$allowed = $appointment !== null
    && !($user['role'] === 'patient' && (int) $appointment['patient_id'] !== $user['patientId'])
    && !($user['role'] === 'doctor' && (int) $appointment['doctor_id'] !== $user['doctorId']);

if (!$allowed) {
    send_error('No se encontró la cita.', 404);
}

send_json([
    'id' => (int) $appointment['id'],
    'folio' => 'C-' . str_pad($appointment['id'], 5, '0', STR_PAD_LEFT),
    'date' => $appointment['date'],
    'time' => substr($appointment['time'], 0, 5),
    'patientName' => $appointment['patient_name'],
    'patientPhone' => $appointment['patient_phone'],
    'doctorName' => $appointment['doctor_name'],
    'specialtyName' => $appointment['specialty_name'],
    'reason' => $appointment['reason'],
    'status' => $appointment['status'],
]);
