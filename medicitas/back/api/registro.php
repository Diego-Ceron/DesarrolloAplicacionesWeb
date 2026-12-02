<?php
// API de registro de pacientes
//   POST /api/registro.php -> crea la cuenta de un paciente nuevo
//   { "fullName", "email", "phone", "birthDate", "password", "passwordConfirmation" }
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

if (get_method() !== 'POST') {
    send_error('Método no permitido.', 405);
}

$data = read_json_body();
$fullName = clean_text($data['fullName'] ?? '');
$email = strtolower(clean_text($data['email'] ?? ''));
$phone = clean_text($data['phone'] ?? '');
$birthDate = (string) ($data['birthDate'] ?? '');
$password = (string) ($data['password'] ?? '');
$confirmation = (string) ($data['passwordConfirmation'] ?? '');

// El nombre completo se separa en nombre(s) y apellidos (primera palabra = nombre)
$parts = explode(' ', $fullName, 2);
$firstName = $parts[0] ?? '';
$lastName = $parts[1] ?? '';

$errors = [];

if (!is_valid_name($fullName) || $lastName === '') {
    $errors['fullName'] = 'Escribe tu nombre y apellidos (solo letras).';
}
if (!is_valid_email($email)) {
    $errors['email'] = 'Escribe un correo válido.';
}
if (!is_valid_phone($phone)) {
    $errors['phone'] = 'El teléfono debe tener 10 dígitos.';
}
if (!is_valid_date($birthDate) || $birthDate > date('Y-m-d') || calculate_age($birthDate) > 120) {
    $errors['birthDate'] = 'Escribe una fecha de nacimiento válida.';
}
if (!is_valid_password($password)) {
    $errors['password'] = 'La contraseña debe tener mínimo 8 caracteres, con letras y números.';
}
if ($password !== $confirmation) {
    $errors['passwordConfirmation'] = 'Las contraseñas no coinciden.';
}

stop_if_errors($errors);

$conn = get_connection();
mysqli_begin_transaction($conn);

try {
    // Si recepción ya lo había registrado, se usa ese expediente
    $patient = fetch_one('SELECT id FROM patients WHERE email = ?', 's', [$email]);

    if ($patient !== null) {
        $hasAccount = fetch_one('SELECT id FROM users WHERE patient_id = ?', 'i', [$patient['id']]);

        if ($hasAccount !== null) {
            mysqli_rollback($conn);
            send_error('Ya existe una cuenta con ese correo. Inicia sesión.', 409, ['email' => 'Ya existe una cuenta con ese correo.']);
        }

        $patientId = (int) $patient['id'];
    } else {
        execute(
            'INSERT INTO patients (first_name, last_name, phone, birth_date, email) VALUES (?, ?, ?, ?, ?)',
            'sssss',
            [$firstName, $lastName, $phone, $birthDate, $email]
        );
        $patientId = last_insert_id();
    }

    $usernameTaken = fetch_one('SELECT id FROM users WHERE username = ?', 's', [$email]);
    if ($usernameTaken !== null) {
        mysqli_rollback($conn);
        send_error('Ya existe una cuenta con ese correo.', 409, ['email' => 'Ya existe una cuenta con ese correo.']);
    }

    execute(
        'INSERT INTO users (name, username, password_hash, role, patient_id) VALUES (?, ?, ?, ?, ?)',
        'ssssi',
        [$fullName, $email, password_hash($password, PASSWORD_DEFAULT), 'patient', $patientId]
    );
    $userId = last_insert_id();

    mysqli_commit($conn);
} catch (Throwable $error) {
    mysqli_rollback($conn);
    throw $error;
}

// Al registrarse queda con la sesión iniciada
login_user(fetch_one('SELECT * FROM users WHERE id = ?', 'i', [$userId]));
send_json(['user' => current_user(), 'panel' => 'paciente.html'], 201);
