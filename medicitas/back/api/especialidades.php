<?php
// API de especialidades (Integrante 4)
//   GET    /api/especialidades.php        -> lista (cualquier usuario con sesión)
//   POST   /api/especialidades.php        -> crear    (admin)
//   PUT    /api/especialidades.php?id=1   -> editar   (admin)
//   DELETE /api/especialidades.php?id=1   -> eliminar (admin, solo si no tiene doctores)
require_once __DIR__ . '/../includes/conexion.php';
require_once __DIR__ . '/../includes/sesion.php';
require_once __DIR__ . '/../includes/validacion.php';

const SELECT_SPECIALTIES = 'SELECT s.*, (SELECT COUNT(*) FROM doctors d WHERE d.specialty_id = s.id) AS doctors_count FROM specialties s';

require_login();
$id = get_id_param();

switch (get_method()) {
    case 'GET':
        $rows = fetch_all(SELECT_SPECIALTIES . ' ORDER BY s.name');
        send_json(array_map('to_json', $rows));
        break;

    case 'POST':
        require_role(['admin']);
        save_specialty(null);
        break;

    case 'PUT':
        require_role(['admin']);
        find_specialty($id);
        save_specialty($id);
        break;

    case 'DELETE':
        require_role(['admin']);
        delete_specialty($id);
        break;

    default:
        send_error('Método no permitido.', 405);
}

function to_json($row)
{
    return [
        'id' => (int) $row['id'],
        'name' => $row['name'],
        'description' => $row['description'],
        'doctorsCount' => (int) $row['doctors_count'],
    ];
}

function find_specialty($id)
{
    $row = $id !== null ? fetch_one(SELECT_SPECIALTIES . ' WHERE s.id = ?', 'i', [$id]) : null;

    if ($row === null) {
        send_error('Especialidad no encontrada.', 404);
    }

    return $row;
}

function save_specialty($id)
{
    $data = read_json_body();
    $name = clean_text($data['name'] ?? '');
    $description = clean_text($data['description'] ?? '');

    $errors = [];
    if (mb_strlen($name) < 3 || mb_strlen($name) > 80) {
        $errors['name'] = 'Escribe el nombre de la especialidad (mínimo 3 letras).';
    } elseif (fetch_one('SELECT id FROM specialties WHERE LOWER(name) = LOWER(?) AND id <> ?', 'si', [$name, $id ?? 0]) !== null) {
        $errors['name'] = 'Ya existe una especialidad con ese nombre.';
    }
    if (mb_strlen($description) > 255) {
        $errors['description'] = 'La descripción es demasiado larga (máximo 255 caracteres).';
    }
    stop_if_errors($errors);

    if ($id === null) {
        execute('INSERT INTO specialties (name, description) VALUES (?, ?)', 'ss', [$name, $description]);
        send_json(to_json(find_specialty(last_insert_id())), 201);
    }

    execute('UPDATE specialties SET name = ?, description = ? WHERE id = ?', 'ssi', [$name, $description, $id]);
    send_json(to_json(find_specialty($id)));
}

function delete_specialty($id)
{
    $specialty = find_specialty($id);

    if ($specialty['doctors_count'] > 0) {
        send_error("No se puede eliminar \"{$specialty['name']}\": tiene {$specialty['doctors_count']} doctor(es) asignado(s). Cámbialos de especialidad primero.", 409);
    }

    execute('DELETE FROM specialties WHERE id = ?', 'i', [$id]);
    send_no_content();
}
