<?php
// Manejo de la sesión y de los permisos por rol.
require_once __DIR__ . '/respuesta.php';

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,   // JavaScript no puede leer la cookie de sesión
    'samesite' => 'Lax',  // ayuda contra peticiones desde otros sitios
]);
session_start();

function current_user()
{
    return $_SESSION['user'] ?? null;
}

function login_user($user)
{
    session_regenerate_id(true); // nuevo identificador para evitar robo de sesión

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

// Detiene la petición con 401 si no hay sesión
function require_login()
{
    $user = current_user();

    if ($user === null) {
        send_error('Debes iniciar sesión.', 401);
    }

    return $user;
}

// Detiene la petición con 403 si el rol no está permitido
function require_role($roles)
{
    $user = require_login();

    if (!in_array($user['role'], $roles, true)) {
        send_error('No tienes permiso para realizar esta acción.', 403);
    }

    return $user;
}
