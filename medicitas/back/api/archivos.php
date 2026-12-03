<?php
// API de archivos de pacientes

require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';

const EDITOR_ROLES = ['admin', 'reception'];

$user = require_login();

if (!is_dir(UPLOADS_DIR)) {
    mkdir(UPLOADS_DIR, 0755, true);
}

switch (get_method()) {
    case 'GET':
        if (isset($_GET['download'])) {
            download_file($user, get_id_param('download'));
        }
        list_files($user, get_id_param('patientId'));
        break;

    case 'POST':
        require_role(EDITOR_ROLES);
        upload_file($user);
        break;

    case 'DELETE':
        require_role(EDITOR_ROLES);
        delete_file(get_id_param());
        break;

    default:
        send_error('Método no permitido', 405);
}

// recepción/admin ven todo, el paciente lo suyo y el doctor solo sus pacientes
function can_see_patient($user, $patientId)
{
    if (in_array($user['role'], EDITOR_ROLES, true)) {
        return true;
    }
    if ($user['role'] === 'patient') {
        return $user['patientId'] === $patientId;
    }
    if ($user['role'] === 'doctor') {
        return fetch_one(
            'SELECT 1 FROM appointments WHERE patient_id = ? AND doctor_id = ? LIMIT 1',
            'ii',
            [$patientId, $user['doctorId']]
        ) !== null;
    }
    return false;
}

function to_json($row)
{
    return [
        'id' => (int) $row['id'],
        'patientId' => (int) $row['patient_id'],
        'name' => $row['original_name'],
        'type' => $row['mime_type'],
        'size' => (int) $row['size'],
        'date' => $row['created_at'],
    ];
}

function list_files($user, $patientId)
{
    if ($patientId === null) {
        send_error('Indica el paciente (?patientId=).', 400);
    }
    if (!can_see_patient($user, $patientId)) {
        send_error('Paciente no encontrado', 404);
    }

    $rows = fetch_all('SELECT * FROM files WHERE patient_id = ? ORDER BY created_at DESC, id DESC', 'i', [$patientId]);
    send_json(array_map('to_json', $rows));
}

function download_file($user, $id)
{
    $file = fetch_one('SELECT * FROM files WHERE id = ?', 'i', [$id]);

    if ($file === null || !can_see_patient($user, (int) $file['patient_id'])) {
        send_error('Archivo no encontrado', 404);
    }

    $path = UPLOADS_DIR . $file['stored_name'];
    if (!is_file($path)) {
        send_error('Archivo no encontrado', 404);
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($file['original_name']));
    header('Content-Transfer-Encoding: binary');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

// valida tamaño, tipo MIME real y extensión, y lo guarda con un nombre aleatorio
function upload_file($user)
{
    $patientId = filter_var($_POST['patientId'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($patientId === false || fetch_one('SELECT id FROM patients WHERE id = ?', 'i', [$patientId]) === null) {
        send_error('Paciente no encontrado', 404);
    }

    if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] === UPLOAD_ERR_NO_FILE) {
        send_error('Selecciona un archivo', 400);
    }

    $upload = $_FILES['archivo'];

    if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE || $upload['size'] > MAX_FILE_SIZE) {
        send_error('El archivo pesa más de 2 MB', 400);
    }
    if ($upload['error'] !== UPLOAD_ERR_OK) {
        send_error('No se pudo subir el archivo. Intenta de nuevo', 400);
    }

    // basename por si mandan algo como ../../
    $originalName = basename(str_replace('\\', '/', $upload['name']));
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    // se revisa el tipo real, el que manda el navegador se puede falsificar
    $mimeType = mime_content_type($upload['tmp_name']);

    if (!isset(ALLOWED_FILE_TYPES[$mimeType]) || !in_array($extension, ALLOWED_FILE_TYPES[$mimeType], true)) {
        send_error("\"$originalName\" no es válido: solo se aceptan PDF, JPG o PNG", 400);
    }

    $storedName = bin2hex(random_bytes(16));

    if (!move_uploaded_file($upload['tmp_name'], UPLOADS_DIR . $storedName)) {
        send_error('No se pudo guardar el archivo.', 500);
    }

    execute(
        'INSERT INTO files (patient_id, original_name, stored_name, mime_type, size, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)',
        'isssii',
        [$patientId, $originalName, $storedName, $mimeType, $upload['size'], $user['id']]
    );

    $row = fetch_one('SELECT * FROM files WHERE id = ?', 'i', [last_insert_id()]);
    send_json(to_json($row), 201);
}

function delete_file($id)
{
    if ($id === null) {
        send_error('Falta el identificador del archivo', 400);
    }

    $file = fetch_one('SELECT stored_name FROM files WHERE id = ?', 'i', [$id]);
    if ($file === null) {
        send_error('Archivo no encontrado', 404);
    }

    execute('DELETE FROM files WHERE id = ?', 'i', [$id]);

    $path = UPLOADS_DIR . $file['stored_name'];
    if (is_file($path)) {
        unlink($path);
    }

    send_no_content();
}
