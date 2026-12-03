<?php
require_once __DIR__ . '/respuesta.php';
require_once __DIR__ . '/conexion.php';

// cookie de sesión con HttpOnly y SameSite
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function current_user()
{
    static $checked = false;

    // si el admin desactiva o borra la cuenta, la sesión que ya estaba abierta deja de servir
    if (!$checked && isset($_SESSION['user'])) {
        $checked = true;

        if (fetch_one('SELECT id FROM users WHERE id = ? AND active = 1', 'i', [$_SESSION['user']['id']]) === null) {
            unset($_SESSION['user']);
        }
    }

    return $_SESSION['user'] ?? null;
}

// guarda al usuario en la sesión (con id nuevo contra session fixation)
function login_user($user)
{
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'username' => $user['username'],
        'role' => $user['role'],
        'doctorId' => $user['doctor_id'] !== null ? (int) $user['doctor_id'] : null,
        'patientId' => $user['patient_id'] !== null ? (int) $user['patient_id'] : null,
    ];
}

function logout_user()
{
    $_SESSION = [];
    session_destroy();
    setcookie(session_name(), '', time() - 3600, '/');
}

function require_login()
{
    $user = current_user();

    if ($user === null) {
        send_error('Debes iniciar sesión.', 401);
    }

    return $user;
}

function require_role($roles)
{
    $user = require_login();

    if (!in_array($user['role'], $roles, true)) {
        send_error('No tienes permiso para realizar esta acción.', 403);
    }

    return $user;
}
