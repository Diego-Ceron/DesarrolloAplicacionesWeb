<?php
// API de sesión
//   POST   /api/sesion.php  -> iniciar sesión  { "login": "...", "password": "...", "remember": true }
//   GET    /api/sesion.php  -> quién inició sesión ({ "user": null } si nadie)
//   DELETE /api/sesion.php  -> cerrar sesión
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

// Cookies (no son httponly porque JavaScript las lee para mostrarlas en pantalla)
const REMEMBER_COOKIE = 'medicitas_usuario';       // "Recordar mi usuario" (30 días)
const LAST_ACCESS_COOKIE = 'medicitas_ultimo_acceso'; // fecha del último inicio de sesión (1 año)
const DAY_SECONDS = 86400;

const PANELS = [
    'admin' => 'administrador.html',
    'reception' => 'recepcion.html',
    'doctor' => 'doctor.html',
    'patient' => 'paciente.html',
];

function session_response($user)
{
    return [
        'user' => $user,
        'panel' => PANELS[$user['role']],
        'lastAccess' => $_SESSION['last_access'] ?? null,
    ];
}

function save_cookie($name, $value, $days)
{
    setcookie($name, $value, [
        'expires' => $days > 0 ? time() + $days * DAY_SECONDS : time() - 3600,
        'path' => '/',
        'samesite' => 'Lax',
    ]);
}

// Guarda las cookies después de iniciar sesión
function save_login_cookies($login, $remember)
{
    // Fecha del acceso anterior (la que había en la cookie antes de este inicio de sesión)
    $previous = $_COOKIE[LAST_ACCESS_COOKIE] ?? null;
    $_SESSION['last_access'] = $previous !== null && strtotime($previous) !== false ? $previous : null;

    save_cookie(LAST_ACCESS_COOKIE, date('Y-m-d H:i:s'), 365);

    if ($remember) {
        save_cookie(REMEMBER_COOKIE, $login, 30);
    } else {
        save_cookie(REMEMBER_COOKIE, '', 0); // borrar la cookie
    }
}

switch (get_method()) {
    case 'GET':
        // Responde 200 aunque no haya sesión, para que el login pueda preguntar sin generar errores
        $user = current_user();
        send_json($user === null ? ['user' => null] : session_response($user));
        break;

    case 'POST':
        login();
        break;

    case 'DELETE':
        logout_user();
        send_no_content();
        break;

    default:
        send_error('Método no permitido.', 405);
}

function login()
{
    // Protección contra fuerza bruta: después de varios intentos se bloquea un momento
    $lockedUntil = $_SESSION['login_locked_until'] ?? 0;
    if ($lockedUntil > time()) {
        send_error('Demasiados intentos. Espera ' . ($lockedUntil - time()) . ' segundos.', 429);
    }

    $data = read_json_body();
    $login = strtolower(clean_login($data['login'] ?? ''));
    $password = (string) ($data['password'] ?? '');

    if ($login === '' || $password === '') {
        send_error('Escribe tu usuario o correo y tu contraseña.', 400);
    }

    // Se puede entrar con el usuario o con el correo del paciente
    $user = fetch_one(
        'SELECT u.* FROM users u
         LEFT JOIN patients p ON p.id = u.patient_id
         WHERE u.username = ? OR p.email = ?
         LIMIT 1',
        'ss',
        [$login, $login]
    );

    if ($user === null || !password_verify($password, $user['password_hash'])) {
        register_failed_attempt();
        send_error('Usuario o contraseña incorrectos.', 401);
    }

    if (!$user['active']) {
        send_error('Tu cuenta está desactivada. Habla con el administrador.', 403);
    }

    unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
    login_user($user);
    save_login_cookies($login, !empty($data['remember']));
    send_json(session_response(current_user()));
}

function clean_login($value)
{
    return trim((string) $value);
}

function register_failed_attempt()
{
    $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;

    if ($_SESSION['login_attempts'] >= MAX_LOGIN_ATTEMPTS) {
        $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_SECONDS;
        $_SESSION['login_attempts'] = 0;
    }
}
