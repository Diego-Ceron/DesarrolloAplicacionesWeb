<?php
// Horas de atención de los doctores, en bloques de 30 minutos.
// Lo usan api/horarios.php (para mostrar horas libres) y api/citas.php (para validar al agendar).
require_once __DIR__ . '/conexion.php';

const SLOT_MINUTES = 30;

// Día de la semana como en la tabla availability: 0 = lunes ... 6 = domingo
function weekday_of($date)
{
    return (int) date('N', strtotime($date)) - 1;
}

function time_to_minutes($time)
{
    [$hours, $minutes] = array_map('intval', explode(':', $time));
    return $hours * 60 + $minutes;
}

function minutes_to_time($minutes)
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

// Todas las horas que el doctor atiende en esa fecha según su horario semanal.
// Ejemplo: ['09:00', '09:30', '10:00']. Si ese día no trabaja devuelve un arreglo vacío.
function get_day_slots($doctorId, $date)
{
    $row = fetch_one(
        "SELECT works, TIME_FORMAT(start_time, '%H:%i') AS start, TIME_FORMAT(end_time, '%H:%i') AS end
         FROM availability WHERE doctor_id = ? AND day = ?",
        'ii',
        [$doctorId, weekday_of($date)]
    );

    if ($row === null || !$row['works']) {
        return [];
    }

    $slots = [];
    $end = time_to_minutes($row['end']);

    for ($cursor = time_to_minutes($row['start']); $cursor + SLOT_MINUTES <= $end; $cursor += SLOT_MINUTES) {
        $slots[] = minutes_to_time($cursor);
    }

    return $slots;
}

// Horas ocupadas del doctor en esa fecha. Llama al procedimiento almacenado sp_doctor_busy_times.
function get_busy_times($doctorId, $date)
{
    $rows = fetch_all('CALL sp_doctor_busy_times(?, ?)', 'is', [$doctorId, $date]);
    return array_column($rows, 'time');
}

// true si la fecha y hora ya pasaron (hora de México, ver config.php)
function is_in_past($date, $time)
{
    return $date . ' ' . $time < date('Y-m-d H:i');
}
