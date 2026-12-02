<?php
// API de doctores (Integrante 4)
//   GET    /api/doctores.php              -> lista (acepta ?q= y ?specialtyId=)
//   GET    /api/doctores.php?id=1         -> un doctor
//   POST   /api/doctores.php              -> crear    (admin)
//   PUT    /api/doctores.php?id=1         -> editar   (admin)
//   DELETE /api/doctores.php?id=1         -> eliminar (admin, solo si no tiene citas)
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

const SELECT_DOCTORS = "SELECT d.*, s.name AS specialty_name,
    (SELECT COUNT(*) FROM appointments a WHERE a.doctor_id = d.id AND a.status = 'pending') AS pending_count
    FROM doctors d JOIN specialties s ON s.id = d.specialty_id";

require_login();
$id = get_id_param();

switch (get_method()) {
    case 'GET':
        $id === null ? list_doctors() : send_json(to_json(find_doctor($id)));
        break;

    case 'POST':
        require_role(['admin']);
        save_doctor(null);
        break;

    case 'PUT':
        require_role(['admin']);
        find_doctor($id);
        save_doctor($id);
        break;

    case 'DELETE':
        require_role(['admin']);
        delete_doctor($id);
        break;

    default:
        send_error('Método no permitido.', 405);
}

function to_json($row)
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'license' => $row['license'],
        'specialtyId' => (int) $row['specialty_id'],
        'specialtyName' => $row['specialty_name'],
        'phone' => $row['phone'],
        'pendingCount' => (int) $row['pending_count'],
    ];
}

function find_doctor($id)
{
    $row = $id !== null ? fetch_one(SELECT_DOCTORS . ' WHERE d.id = ?', 'i', [$id]) : null;

    if ($row === null) {
        send_error('Doctor no encontrado.', 404);
    }

    return $row;
}

function list_doctors()
{
    $search = '%' . clean_text($_GET['q'] ?? '') . '%';
    $sql = SELECT_DOCTORS . ' WHERE (d.name LIKE ? OR d.license LIKE ?)';
    $types = 'ss';
    $params = [$search, $search];

    $specialtyId = get_id_param('specialtyId');
    if ($specialtyId !== null) {
        $sql .= ' AND d.specialty_id = ?';
        $types .= 'i';
        $params[] = $specialtyId;
    }

    $rows = fetch_all($sql . ' ORDER BY d.name', $types, $params);
    send_json(array_map('to_json', $rows));
}

function save_doctor($id)
{
    $data = read_json_body();
    $name = clean_text($data['name'] ?? '');
    $license = clean_text($data['license'] ?? '');
    $specialtyId = (int) ($data['specialtyId'] ?? 0);
    $phone = clean_text($data['phone'] ?? '');

    $errors = [];
    if (!is_valid_name($name)) {
        $errors['name'] = 'Escribe un nombre válido (solo letras).';
    }
    if (!preg_match('/^\d{7,8}$/', $license)) {
        $errors['license'] = 'La cédula debe tener 7 u 8 dígitos.';
    } elseif (fetch_one('SELECT id FROM doctors WHERE license = ? AND id <> ?', 'si', [$license, $id ?? 0]) !== null) {
        $errors['license'] = 'Ya existe un doctor con esa cédula.';
    }
    if (fetch_one('SELECT id FROM specialties WHERE id = ?', 'i', [$specialtyId]) === null) {
        $errors['specialtyId'] = 'Selecciona una especialidad.';
    }
    if (!is_valid_phone($phone)) {
        $errors['phone'] = 'El teléfono debe tener 10 dígitos.';
    }
    stop_if_errors($errors);

    if ($id !== null) {
        execute(
            'UPDATE doctors SET name = ?, license = ?, specialty_id = ?, phone = ? WHERE id = ?',
            'ssisi',
            [$name, $license, $specialtyId, $phone, $id]
        );
        send_json(to_json(find_doctor($id)));
    }

    // Al crear un doctor también se crea su horario (lunes a viernes de 9 a 14)
    $conn = get_connection();
    mysqli_begin_transaction($conn);
    try {
        execute(
            'INSERT INTO doctors (name, license, specialty_id, phone) VALUES (?, ?, ?, ?)',
            'ssis',
            [$name, $license, $specialtyId, $phone]
        );
        $newId = last_insert_id();

        for ($day = 0; $day < 7; $day++) {
            execute(
                "INSERT INTO availability (doctor_id, day, works, start_time, end_time) VALUES (?, ?, ?, '09:00', '14:00')",
                'iii',
                [$newId, $day, $day < 5 ? 1 : 0]
            );
        }

        mysqli_commit($conn);
    } catch (Throwable $error) {
        mysqli_rollback($conn);
        throw $error;
    }

    send_json(to_json(find_doctor($newId)), 201);
}

function delete_doctor($id)
{
    $doctor = find_doctor($id);

    if ($doctor['pending_count'] > 0) {
        send_error("No se puede eliminar a {$doctor['name']}: tiene {$doctor['pending_count']} cita(s) pendiente(s).", 409);
    }

    $history = fetch_one('SELECT COUNT(*) AS total FROM appointments WHERE doctor_id = ?', 'i', [$id])['total'];
    if ($history > 0) {
        send_error("No se puede eliminar a {$doctor['name']}: tiene citas en el historial.", 409);
    }

    execute('DELETE FROM doctors WHERE id = ?', 'i', [$id]); // su horario se borra en cascada
    send_no_content();
}
