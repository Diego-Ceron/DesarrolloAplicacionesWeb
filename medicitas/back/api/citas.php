<?php
// API de citas (Integrante 2)
//   GET    /api/citas.php                 -> lista (acepta ?date=, ?from=, ?to=, ?doctorId=, ?patientId=, ?status=)
//   GET    /api/citas.php?id=5            -> una cita
//   POST   /api/citas.php                 -> agendar    { patientId, doctorId, date, time, reason }
//   PUT    /api/citas.php?id=5            -> reprogramar { doctorId, date, time, reason }
//   PUT    /api/citas.php?id=5 { status } -> cambiar estado (arrived, missed, attended)
//   DELETE /api/citas.php?id=5            -> cancelar (la cita no se borra, pasa a "cancelled")
// Cada rol ve solo lo suyo: el doctor sus citas y el paciente las suyas.
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';
require_once __DIR__ . '/../includes/horarios.php';

const BOOKING_ROLES = ['admin', 'reception', 'patient']; // quién agenda, reprograma y cancela
const MANAGER_ROLES = ['admin', 'reception'];
const SELECT_APPOINTMENTS = 'SELECT * FROM vw_appointments';

const STATUS_NAMES = [
    'pending' => 'pendiente',
    'arrived' => 'asistió',
    'attended' => 'atendida',
    'missed' => 'no asistió',
    'cancelled' => 'cancelada',
];

// Cambios de estado permitidos: de qué estado parten y qué roles los pueden hacer
// (recepción: llegó o no asistió; doctor: atendida; el paciente solo cancela)
const STATUS_RULES = [
    'arrived' => ['from' => 'pending', 'roles' => ['admin', 'reception']],
    'missed' => ['from' => 'pending', 'roles' => ['admin', 'reception']],
    'attended' => ['from' => 'arrived', 'roles' => ['admin', 'doctor']],
];

$user = require_login();
$id = get_id_param();

switch (get_method()) {
    case 'GET':
        $id === null ? list_appointments($user) : send_json(to_json(get_visible_appointment($user, $id)));
        break;

    case 'POST':
        require_role(BOOKING_ROLES);
        create_appointment($user);
        break;

    case 'PUT':
        update_appointment($user, $id);
        break;

    case 'DELETE':
        require_role(BOOKING_ROLES);
        cancel_appointment($user, $id);
        break;

    default:
        send_error('Método no permitido.', 405);
}

function to_json($row)
{
    return [
        'id' => (int) $row['id'],
        'patientId' => (int) $row['patient_id'],
        'doctorId' => (int) $row['doctor_id'],
        'patientName' => $row['patient_name'],
        'doctorName' => $row['doctor_name'],
        'specialtyName' => $row['specialty_name'],
        'date' => $row['date'],
        'time' => substr($row['time'], 0, 5),
        'reason' => $row['reason'],
        'status' => $row['status'],
    ];
}

// Solo recepción y administrador ven todo; el doctor y el paciente, únicamente lo suyo
function can_see($user, $row)
{
    if (in_array($user['role'], MANAGER_ROLES, true)) {
        return true;
    }

    if ($user['role'] === 'doctor') {
        return $user['doctorId'] !== null && (int) $row['doctor_id'] === $user['doctorId'];
    }

    return $user['patientId'] !== null && (int) $row['patient_id'] === $user['patientId'];
}

// Devuelve la cita o responde 404 (también si existe pero el usuario no puede verla)
function get_visible_appointment($user, $id)
{
    if ($id === null) {
        send_error('Falta el identificador de la cita.', 400);
    }

    $row = fetch_one(SELECT_APPOINTMENTS . ' WHERE id = ?', 'i', [$id]);

    if ($row === null || !can_see($user, $row)) {
        send_error('No se encontró la cita.', 404);
    }

    return $row;
}

function list_appointments($user)
{
    $where = [];
    $types = '';
    $params = [];

    foreach (['date' => '=', 'from' => '>=', 'to' => '<='] as $name => $operator) {
        $value = (string) ($_GET[$name] ?? '');

        if ($value === '') {
            continue;
        }

        if (!is_valid_date($value)) {
            send_error("La fecha \"$name\" no es válida.", 400);
        }

        $where[] = "date $operator ?";
        $types .= 's';
        $params[] = $value;
    }

    foreach (['doctorId' => 'doctor_id', 'patientId' => 'patient_id'] as $name => $column) {
        $value = get_id_param($name);

        if ($value !== null) {
            $where[] = "$column = ?";
            $types .= 'i';
            $params[] = $value;
        }
    }

    $status = (string) ($_GET['status'] ?? '');

    if ($status !== '') {
        if (!isset(STATUS_NAMES[$status])) {
            send_error('El estado no es válido.', 400);
        }

        $where[] = 'status = ?';
        $types .= 's';
        $params[] = $status;
    }

    // Cada rol solo ve lo suyo
    if ($user['role'] === 'doctor') {
        $where[] = 'doctor_id = ?';
        $types .= 'i';
        $params[] = $user['doctorId'] ?? 0;
    } elseif ($user['role'] === 'patient') {
        $where[] = 'patient_id = ?';
        $types .= 'i';
        $params[] = $user['patientId'] ?? 0;
    }

    $sql = SELECT_APPOINTMENTS . (empty($where) ? '' : ' WHERE ' . implode(' AND ', $where)) . ' ORDER BY date, time';
    send_json(array_map('to_json', fetch_all($sql, $types, $params)));
}

// ---------------------------------------------------------------------
// Agendar y reprogramar
// ---------------------------------------------------------------------

// Cuenta caracteres (no bytes), así una "ñ" o un acento cuentan como uno
function text_length($text)
{
    return (int) preg_match_all('/./us', $text);
}

// Lee y valida los datos de la cita. Si $current viene (reprogramar), lo que no se mande conserva su valor.
function read_appointment_data($user, $data, $current = null)
{
    $errors = [];

    // Paciente: el paciente solo agenda para sí mismo; al reprogramar no cambia
    if ($current !== null) {
        $patientId = (int) $current['patient_id'];
    } elseif ($user['role'] === 'patient') {
        $patientId = $user['patientId'] ?? 0;
        $sent = $data['patientId'] ?? $patientId;

        if ((int) $sent !== $patientId) {
            send_error('Solo puedes agendar citas para ti.', 403);
        }
    } else {
        $patientId = filter_var($data['patientId'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    if (!$patientId || fetch_one('SELECT id FROM patients WHERE id = ?', 'i', [$patientId]) === null) {
        $errors['patientId'] = 'Selecciona un paciente válido.';
    }

    // Doctor
    $doctorId = array_key_exists('doctorId', $data)
        ? filter_var($data['doctorId'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : ($current !== null ? (int) $current['doctor_id'] : null);

    if (!$doctorId || fetch_one('SELECT id FROM doctors WHERE id = ?', 'i', [$doctorId]) === null) {
        $errors['doctorId'] = 'Selecciona un doctor válido.';
    }

    // Fecha y hora
    $date = array_key_exists('date', $data) ? (string) $data['date'] : ($current['date'] ?? '');
    $time = array_key_exists('time', $data) ? (string) $data['time'] : substr($current['time'] ?? '', 0, 5);

    if (!is_valid_date($date)) {
        $errors['date'] = 'Escribe una fecha válida.';
    }

    if (!is_valid_time($time)) {
        $errors['time'] = 'Selecciona una hora válida.';
    }

    // Motivo
    $reason = array_key_exists('reason', $data) ? clean_text($data['reason']) : clean_text($current['reason'] ?? '');

    if ($reason === '' || text_length($reason) > 250) {
        $errors['reason'] = 'Escribe el motivo de la consulta (máximo 250 caracteres).';
    }

    stop_if_errors($errors);

    // Reglas del horario. Si al reprogramar no cambió doctor, fecha ni hora, no se vuelven a revisar
    $changed = $current === null
        || $doctorId !== (int) $current['doctor_id']
        || $date !== $current['date']
        || $time !== substr($current['time'], 0, 5);

    if ($changed) {
        if ($date < date('Y-m-d')) {
            $errors['date'] = 'No puedes agendar citas en fechas pasadas.';
        } elseif (!in_array($time, get_day_slots($doctorId, $date), true)) {
            $errors['time'] = 'Esa hora está fuera del horario del doctor.';
        } elseif (is_in_past($date, $time)) {
            $errors['time'] = 'Esa hora ya pasó.';
        }

        stop_if_errors($errors);
    }

    return [
        'patientId' => $patientId,
        'doctorId' => $doctorId,
        'date' => $date,
        'time' => $time,
        'reason' => $reason,
    ];
}

// Bloquea al doctor y al paciente hasta el commit para que dos personas no tomen la misma hora a la vez
function lock_booking_rows($doctorId, $patientId)
{
    fetch_one('SELECT id FROM doctors WHERE id = ? FOR UPDATE', 'i', [$doctorId]);
    fetch_one('SELECT id FROM patients WHERE id = ? FOR UPDATE', 'i', [$patientId]);
}

// Devuelve el mensaje del choque (para responder 409) o null si la hora está libre.
// Las citas canceladas no cuentan. $exceptId es la cita que se está reprogramando.
function find_conflict($appointment, $exceptId = null)
{
    $busyDoctor = fetch_one(
        "SELECT id FROM appointments
         WHERE doctor_id = ? AND date = ? AND time = ? AND status <> 'cancelled' AND id <> ? FOR UPDATE",
        'issi',
        [$appointment['doctorId'], $appointment['date'], $appointment['time'], $exceptId ?? 0]
    );

    if ($busyDoctor !== null) {
        return 'Esa hora ya está ocupada con este doctor.';
    }

    $busyPatient = fetch_one(
        "SELECT id FROM appointments
         WHERE patient_id = ? AND date = ? AND time = ? AND status <> 'cancelled' AND id <> ? FOR UPDATE",
        'issi',
        [$appointment['patientId'], $appointment['date'], $appointment['time'], $exceptId ?? 0]
    );

    if ($busyPatient !== null) {
        return 'El paciente ya tiene otra cita a esa misma hora.';
    }

    return null;
}

function create_appointment($user)
{
    $a = read_appointment_data($user, read_json_body());

    // Agendar es una transacción: o se guarda todo, o nada
    $conn = get_connection();
    mysqli_begin_transaction($conn);
    try {
        lock_booking_rows($a['doctorId'], $a['patientId']);
        $conflict = find_conflict($a);

        if ($conflict === null) {
            execute(
                'INSERT INTO appointments (patient_id, doctor_id, date, time, reason) VALUES (?, ?, ?, ?, ?)',
                'iisss',
                [$a['patientId'], $a['doctorId'], $a['date'], $a['time'], $a['reason']]
            );
            $newId = last_insert_id();
            mysqli_commit($conn);
        } else {
            mysqli_rollback($conn);
        }
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    if ($conflict !== null) {
        send_error($conflict, 409);
    }

    send_json(to_json(fetch_one(SELECT_APPOINTMENTS . ' WHERE id = ?', 'i', [$newId])), 201);
}

function update_appointment($user, $id)
{
    $row = get_visible_appointment($user, $id);
    $data = read_json_body();

    if (array_key_exists('status', $data)) {
        change_status($user, $row, (string) $data['status']);
    } else {
        reschedule_appointment($user, $row, $data);
    }
}

function reschedule_appointment($user, $row, $data)
{
    if (!in_array($user['role'], BOOKING_ROLES, true)) {
        send_error('No tienes permiso para realizar esta acción.', 403);
    }

    if ($row['status'] !== 'pending') {
        send_error('Solo se pueden reprogramar citas pendientes.', 409);
    }

    $id = (int) $row['id'];
    $a = read_appointment_data($user, $data, $row);

    $conn = get_connection();
    mysqli_begin_transaction($conn);
    try {
        lock_booking_rows($a['doctorId'], $a['patientId']);
        $conflict = find_conflict($a, $id);

        if ($conflict === null) {
            execute(
                "UPDATE appointments SET doctor_id = ?, date = ?, time = ?, reason = ? WHERE id = ? AND status = 'pending'",
                'isssi',
                [$a['doctorId'], $a['date'], $a['time'], $a['reason'], $id]
            );
            mysqli_commit($conn);
        } else {
            mysqli_rollback($conn);
        }
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    if ($conflict !== null) {
        send_error($conflict, 409);
    }

    send_json(to_json(fetch_one(SELECT_APPOINTMENTS . ' WHERE id = ?', 'i', [$id])));
}

// ---------------------------------------------------------------------
// Estados y cancelación
// ---------------------------------------------------------------------

function change_status($user, $row, $newStatus)
{
    if ($newStatus === 'cancelled') {
        require_role(BOOKING_ROLES);
        cancel_row($row, false);
    }

    $rule = STATUS_RULES[$newStatus] ?? null;

    if ($rule === null) {
        send_error('El estado no es válido.', 400);
    }

    if (!in_array($user['role'], $rule['roles'], true)) {
        send_error('No tienes permiso para cambiar la cita a ese estado.', 403);
    }

    if ($row['status'] !== $rule['from']) {
        send_error('La cita está ' . STATUS_NAMES[$row['status']] . ' y no puede pasar a ' . STATUS_NAMES[$newStatus] . '.', 409);
    }

    if ($newStatus === 'missed' && !is_in_past($row['date'], substr($row['time'], 0, 5))) {
        send_error('Solo puedes marcar la inasistencia después de la hora de la cita.', 409);
    }

    // El "AND status = ?" evita pisar un cambio que otra persona hizo hace un instante
    $changed = execute(
        'UPDATE appointments SET status = ? WHERE id = ? AND status = ?',
        'sis',
        [$newStatus, $row['id'], $rule['from']]
    );

    if ($changed === 0) {
        send_error('La cita cambió mientras la actualizabas. Recarga la página.', 409);
    }

    // El trigger trg_appointment_status guarda el cambio en appointment_history
    send_json(to_json(fetch_one(SELECT_APPOINTMENTS . ' WHERE id = ?', 'i', [$row['id']])));
}

function cancel_appointment($user, $id)
{
    cancel_row(get_visible_appointment($user, $id), true);
}

// Cancela la cita (no se borra: pasa a "cancelled" y su hora vuelve a quedar libre)
function cancel_row($row, $withoutContent)
{
    if ($row['status'] !== 'pending') {
        send_error('Solo se pueden cancelar citas pendientes.', 409);
    }

    $changed = execute(
        "UPDATE appointments SET status = 'cancelled' WHERE id = ? AND status = 'pending'",
        'i',
        [$row['id']]
    );

    if ($changed === 0) {
        send_error('La cita cambió mientras la cancelabas. Recarga la página.', 409);
    }

    if ($withoutContent) {
        send_no_content();
    }

    send_json(to_json(fetch_one(SELECT_APPOINTMENTS . ' WHERE id = ?', 'i', [$row['id']])));
}