<?php
// API del catálogo de pacientes (CRUD)

require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

const EDITOR_ROLES = ['admin', 'reception'];

const SELECT_PATIENTS = 'SELECT p.*, (SELECT COUNT(*) FROM files f WHERE f.patient_id = p.id) AS files_count FROM patients p';

$user = require_login();
$id = get_id_param();

switch (get_method()) {
    case 'GET':
        $id === null ? list_patients($user) : send_json(get_visible_patient($user, $id));
        break;

    case 'POST':
        require_role(EDITOR_ROLES);
        create_patient();
        break;

    case 'PUT':
        update_patient($user, $id);
        break;

    case 'DELETE':
        require_role(EDITOR_ROLES);
        delete_patient($id);
        break;

    default:
        send_error('Método no permitido', 405);
}

function to_json($row)
{
    return [
        'id' => (int) $row['id'],
        'firstName' => $row['first_name'],
        'lastName' => $row['last_name'],
        'phone' => $row['phone'],
        'birthDate' => $row['birth_date'],
        'email' => $row['email'],
        'age' => calculate_age($row['birth_date']),
        'filesCount' => (int) $row['files_count'],
    ];
}

// el doctor solo ve a sus pacientes y el paciente solo a sí mismo
function list_patients($user)
{
    $search = '%' . clean_text($_GET['q'] ?? '') . '%';
    $where = '(CONCAT(p.first_name, " ", p.last_name) LIKE ? OR p.phone LIKE ? OR p.email LIKE ?)';
    $types = 'sss';
    $params = [$search, $search, $search];

    if ($user['role'] === 'doctor') {
        $where .= ' AND p.id IN (SELECT patient_id FROM appointments WHERE doctor_id = ?)';
        $types .= 'i';
        $params[] = $user['doctorId'];
    } elseif ($user['role'] === 'patient') {
        $where .= ' AND p.id = ?';
        $types .= 'i';
        $params[] = $user['patientId'];
    }

    $rows = fetch_all(SELECT_PATIENTS . " WHERE $where ORDER BY p.last_name, p.first_name", $types, $params);
    send_json(array_map('to_json', $rows));
}

// si no tiene permiso da 404 para no dar pistas de que existe
function get_visible_patient($user, $id)
{
    $row = fetch_one(SELECT_PATIENTS . ' WHERE p.id = ?', 'i', [$id]);

    $allowed = $row !== null && (
        in_array($user['role'], EDITOR_ROLES, true)
        || ($user['role'] === 'patient' && $user['patientId'] === $id)
        || ($user['role'] === 'doctor' && fetch_one(
            'SELECT 1 FROM appointments WHERE patient_id = ? AND doctor_id = ? LIMIT 1',
            'ii',
            [$id, $user['doctorId']]
        ) !== null)
    );

    if (!$allowed) {
        send_error('Paciente no encontrado.', 404);
    }

    return to_json($row);
}

function read_patient_data($currentId = null)
{
    $data = read_json_body();
    $patient = [
        'firstName' => clean_text($data['firstName'] ?? ''),
        'lastName' => clean_text($data['lastName'] ?? ''),
        'phone' => clean_text($data['phone'] ?? ''),
        'birthDate' => (string) ($data['birthDate'] ?? ''),
        'email' => strtolower(clean_text($data['email'] ?? '')),
    ];

    $errors = [];

    if (!is_valid_name($patient['firstName'])) {
        $errors['firstName'] = 'Escribe un nombre válido (solo letras)';
    }
    if (!is_valid_name($patient['lastName'])) {
        $errors['lastName'] = 'Escribe apellidos válidos (solo letras)';
    }
    if (!is_valid_phone($patient['phone'])) {
        $errors['phone'] = 'El teléfono debe tener 10 dígitos';
    }
    if (!is_valid_date($patient['birthDate']) || $patient['birthDate'] > date('Y-m-d') || calculate_age($patient['birthDate']) > 120) {
        $errors['birthDate'] = 'Escribe una fecha de nacimiento válida';
    }
    if (!is_valid_email($patient['email'])) {
        $errors['email'] = 'Escribe un correo válido.';
    } elseif (fetch_one('SELECT id FROM patients WHERE email = ? AND id <> ?', 'si', [$patient['email'], $currentId ?? 0]) !== null) {
        $errors['email'] = 'Ya existe un paciente con ese correo';
    }

    stop_if_errors($errors);
    return $patient;
}

function create_patient()
{
    $p = read_patient_data();

    execute(
        'INSERT INTO patients (first_name, last_name, phone, birth_date, email) VALUES (?, ?, ?, ?, ?)',
        'sssss',
        [$p['firstName'], $p['lastName'], $p['phone'], $p['birthDate'], $p['email']]
    );

    $row = fetch_one(SELECT_PATIENTS . ' WHERE p.id = ?', 'i', [last_insert_id()]);
    send_json(to_json($row), 201);
}

function update_patient($user, $id)
{
    if ($id === null) {
        send_error('Falta el identificador del paciente.', 400);
    }

    $isOwner = $user['role'] === 'patient' && $user['patientId'] === $id;
    if (!$isOwner && !in_array($user['role'], EDITOR_ROLES, true)) {
        send_error('No tienes permiso para realizar esta acción.', 403);
    }

    if (fetch_one('SELECT id FROM patients WHERE id = ?', 'i', [$id]) === null) {
        send_error('Paciente no encontrado.', 404);
    }

    $p = read_patient_data($id);

    execute(
        'UPDATE patients SET first_name = ?, last_name = ?, phone = ?, birth_date = ?, email = ? WHERE id = ?',
        'sssssi',
        [$p['firstName'], $p['lastName'], $p['phone'], $p['birthDate'], $p['email'], $id]
    );

    $row = fetch_one(SELECT_PATIENTS . ' WHERE p.id = ?', 'i', [$id]);
    send_json(to_json($row));
}

// no se borra si tiene citas pendientes; también borra sus archivos del disco
function delete_patient($id)
{
    if ($id === null) {
        send_error('Falta el identificador del paciente.', 400);
    }

    $patient = fetch_one('SELECT first_name FROM patients WHERE id = ?', 'i', [$id]);
    if ($patient === null) {
        send_error('Paciente no encontrado.', 404);
    }

    $active = fetch_one(
        "SELECT COUNT(*) AS total FROM appointments WHERE patient_id = ? AND status IN ('pending', 'arrived')",
        'i',
        [$id]
    )['total'];

    if ($active > 0) {
        send_error("No se puede eliminar a {$patient['first_name']}: tiene $active cita(s) pendiente(s). Cancélalas primero.", 409);
    }

    $files = fetch_all('SELECT stored_name FROM files WHERE patient_id = ?', 'i', [$id]);

    $conn = get_connection();

    // transacción para no dejar cosas a medias
    mysqli_begin_transaction($conn);
    try {
        execute('DELETE FROM appointments WHERE patient_id = ?', 'i', [$id]);
        execute('DELETE FROM patients WHERE id = ?', 'i', [$id]);
        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    foreach ($files as $file) {
        $path = UPLOADS_DIR . $file['stored_name'];
        if (is_file($path)) {
            unlink($path);
        }
    }

    send_no_content();
}
