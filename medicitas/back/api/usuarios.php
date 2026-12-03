<?php
// API para administrar las cuentas de usuario (solo admin)

require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

const STAFF_ROLES = ['admin', 'reception', 'doctor'];

$admin = require_role(['admin']);
$id = get_id_param();

switch (get_method()) {
    case 'GET':
        list_users();
        break;

    case 'POST':
        if (($_GET['action'] ?? '') === 'reset-password') {
            reset_password($id);
        }
        create_user();
        break;

    case 'PUT':
        update_user($admin, $id);
        break;

    default:
        send_error('Método no permitido', 405);
}

// convierte una fila de la tabla users al formato JSON (nunca incluye la contraseña)
function to_json($row)
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'username' => $row['username'],
        'role' => $row['role'],
        'doctorId' => $row['doctor_id'] !== null ? (int) $row['doctor_id'] : null,
        'patientId' => $row['patient_id'] !== null ? (int) $row['patient_id'] : null,
        'active' => (bool) $row['active'],
    ];
}

function find_user($id)
{
    $user = $id !== null ? fetch_one('SELECT * FROM users WHERE id = ?', 'i', [$id]) : null;

    if ($user === null) {
        send_error('Cuenta no encontrada', 404);
    }

    return $user;
}

function list_users()
{
    $search = '%' . clean_text($_GET['q'] ?? '') . '%';
    $role = $_GET['role'] ?? '';

    $sql = 'SELECT * FROM users WHERE (name LIKE ? OR username LIKE ?)';
    $types = 'ss';
    $params = [$search, $search];

    if ($role !== '') {
        $sql .= ' AND role = ?';
        $types .= 's';
        $params[] = $role;
    }

    $rows = fetch_all($sql . ' ORDER BY name', $types, $params);
    send_json(array_map('to_json', $rows));
}

function is_last_active_admin($user)
{
    if ($user['role'] !== 'admin' || !$user['active']) {
        return false;
    }

    $total = fetch_one("SELECT COUNT(*) AS total FROM users WHERE role = 'admin' AND active = 1")['total'];
    return $total <= 1;
}

function read_user_data($currentId, $isNew)
{
    $data = read_json_body();
    $user = [
        'name' => clean_text($data['name'] ?? ''),
        'username' => strtolower(clean_text($data['username'] ?? '')),
        'role' => $data['role'] ?? '',
        'doctorId' => isset($data['doctorId']) && $data['doctorId'] !== '' ? (int) $data['doctorId'] : null,
        'password' => (string) ($data['password'] ?? ''),
    ];

    if ($user['role'] !== 'doctor') {
        $user['doctorId'] = null;
    }

    $errors = [];

    if (!is_valid_name($user['name'])) {
        $errors['name'] = 'Escribe un nombre válido (solo letras)';
    }
    if (!preg_match('/^[a-z0-9._-]{3,30}$/', $user['username'])) {
        $errors['username'] = 'El usuario debe tener de 3 a 30 caracteres: letras, números, punto o guion';
    } elseif (fetch_one('SELECT id FROM users WHERE username = ? AND id <> ?', 'si', [$user['username'], $currentId ?? 0]) !== null) {
        $errors['username'] = 'Ese usuario ya existe';
    }
    if (!in_array($user['role'], STAFF_ROLES, true)) {
        $errors['role'] = 'Selecciona un rol válido';
    }
    if ($user['role'] === 'doctor') {
        if ($user['doctorId'] === null || fetch_one('SELECT id FROM doctors WHERE id = ?', 'i', [$user['doctorId']]) === null) {
            $errors['doctorId'] = 'Selecciona el doctor de esta cuenta';
        } elseif (fetch_one('SELECT id FROM users WHERE doctor_id = ? AND id <> ?', 'ii', [$user['doctorId'], $currentId ?? 0]) !== null) {
            $errors['doctorId'] = 'Ese doctor ya tiene una cuenta';
        }
    }
    if (($isNew || $user['password'] !== '') && !is_valid_password($user['password'])) {
        $errors['password'] = 'La contraseña debe tener mínimo 8 caracteres, con letras y números';
    }

    stop_if_errors($errors);
    return $user;
}

function create_user()
{
    $u = read_user_data(null, true);

    execute(
        'INSERT INTO users (name, username, password_hash, role, doctor_id) VALUES (?, ?, ?, ?, ?)',
        'ssssi',
        [$u['name'], $u['username'], password_hash($u['password'], PASSWORD_DEFAULT), $u['role'], $u['doctorId']]
    );

    send_json(to_json(find_user(last_insert_id())), 201);
}

function update_user($admin, $id)
{
    $current = find_user($id);
    $body = json_decode(file_get_contents('php://input'), true);

    if (is_array($body) && array_key_exists('active', $body) && count($body) === 1) {
        change_status($admin, $current, (bool) $body['active']);
    }

    if ($current['role'] === 'patient') {
        send_error('Las cuentas de paciente solo se pueden activar, desactivar o restablecer su contraseña', 400);
    }

    $u = read_user_data($id, false);

    if (is_last_active_admin($current) && $u['role'] !== 'admin') {
        send_error('Debe quedar al menos un administrador activo', 409, ['role' => 'Debe quedar al menos un administrador activo']);
    }

    execute(
        'UPDATE users SET name = ?, username = ?, role = ?, doctor_id = ? WHERE id = ?',
        'sssii',
        [$u['name'], $u['username'], $u['role'], $u['doctorId'], $id]
    );

    if ($u['password'] !== '') {
        execute('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($u['password'], PASSWORD_DEFAULT), $id]);
    }

    send_json(to_json(find_user($id)));
}

// no deja desactivarte a ti mismo ni al último admin
function change_status($admin, $user, $active)
{
    if (!$active && (int) $user['id'] === $admin['id']) {
        send_error('No puedes desactivar tu propia cuenta', 409);
    }
    if (!$active && is_last_active_admin($user)) {
        send_error('No se puede desactivar al último administrador', 409);
    }

    execute('UPDATE users SET active = ? WHERE id = ?', 'ii', [$active ? 1 : 0, $user['id']]);
    send_json(to_json(find_user((int) $user['id'])));
}

// contraseña temporal sin letras confusas como O/0 o l/1
function reset_password($id)
{
    $user = find_user($id);
    $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz';
    $numbers = '23456789';

    $password = '';
    for ($i = 0; $i < 7; $i++) {
        $password .= $letters[random_int(0, strlen($letters) - 1)];
    }
    for ($i = 0; $i < 3; $i++) {
        $password .= $numbers[random_int(0, strlen($numbers) - 1)];
    }

    execute('UPDATE users SET password_hash = ? WHERE id = ?', 'si', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    send_json(['username' => $user['username'], 'temporaryPassword' => $password]);
}
