<?php
require_once __DIR__ . '/../config/config.php';

// que mysqli lance excepciones en vez de warnings
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// conexión a la BD, se crea una vez y se reusa
function get_connection()
{
    static $conn = null;

    if ($conn === null) {
        $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        mysqli_set_charset($conn, 'utf8mb4');
    }

    return $conn;
}

// consulta preparada con bind_param (contra inyección SQL)
function run_query($sql, $types = '', $params = [])
{
    $stmt = mysqli_prepare(get_connection(), $sql);

    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    return $stmt;
}

function fetch_all($sql, $types = '', $params = [])
{
    $stmt = run_query($sql, $types, $params);
    $result = mysqli_stmt_get_result($stmt);
    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

function fetch_one($sql, $types = '', $params = [])
{
    $rows = fetch_all($sql, $types, $params);
    return $rows[0] ?? null;
}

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
