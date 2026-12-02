<?php
// Funciones para responder en JSON con el código HTTP correcto.
require_once __DIR__ . '/../config/config.php';

ini_set('display_errors', SHOW_ERRORS ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', LOG_FILE);

header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function send_json($data, $status = 200)
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function send_error($message, $status = 400, $fields = [])
{
    $body = ['error' => $message];

    if (!empty($fields)) {
        $body['fields'] = $fields;
    }

    send_json($body, $status);
}

function send_no_content()
{
    http_response_code(204);
    exit;
}

// Lee el cuerpo JSON que manda fetch() en POST y PUT
function read_json_body()
{
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        send_error('El cuerpo de la petición debe ser JSON válido.', 400);
    }

    return $data;
}

function get_method()
{
    return $_SERVER['REQUEST_METHOD'];
}

// Lee ?id= de la URL como entero, o null si no viene
function get_id_param($name = 'id')
{
    if (!isset($_GET[$name]) || $_GET[$name] === '') {
        return null;
    }

    $id = filter_var($_GET[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($id === false) {
        send_error('El identificador no es válido.', 400);
    }

    return $id;
}

// Atrapa cualquier error no controlado: se registra en el log y el usuario ve un mensaje genérico
set_exception_handler(function ($error) {
    error_log('[' . date('Y-m-d H:i:s') . '] ' . $error->getMessage() . ' en ' . $error->getFile() . ':' . $error->getLine());
    send_error('Ocurrió un problema en el servidor. Intenta más tarde.', 500);
});
