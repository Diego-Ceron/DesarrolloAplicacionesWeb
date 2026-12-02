<?php
// Conexión a MySQL con mysqli
require_once __DIR__ . '/../config/config.php';

// Con esto mysqli lanza excepciones y podemos usar try/catch
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function get_connection()
{
    static $conn = null;

    if ($conn === null) {
        $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        mysqli_set_charset($conn, 'utf8mb4');
    }

    return $conn;
}

// Ejecuta una consulta preparada y devuelve el statement.
// $types: 's' texto, 'i' entero, 'd' decimal. Ejemplo: run_query($sql, 'si', [$name, $id])
function run_query($sql, $types = '', $params = [])
{
    $stmt = mysqli_prepare(get_connection(), $sql);

    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    return $stmt;
}

// Devuelve todas las filas de un SELECT como arreglo
function fetch_all($sql, $types = '', $params = [])
{
    $stmt = run_query($sql, $types, $params);
    $result = mysqli_stmt_get_result($stmt);
    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

// Devuelve la primera fila, o null si no hay
function fetch_one($sql, $types = '', $params = [])
{
    $rows = fetch_all($sql, $types, $params);
    return $rows[0] ?? null;
}

// Ejecuta INSERT, UPDATE o DELETE y devuelve cuántas filas cambiaron
function execute($sql, $types = '', $params = [])
{
    $stmt = run_query($sql, $types, $params);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $affected;
}

function last_insert_id()
{
    return mysqli_insert_id(get_connection());
}
