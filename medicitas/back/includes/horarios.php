<?php
require_once __DIR__ . '/conexion.php';

const SLOT_MINUTES = 30;

function weekday_of($date)
{
    return (int) date('N', strtotime($date)) - 1;
}

// convierte una hora HH:MM a minutos transcurridos desde la medianoche
function time_to_minutes($time)
{
    [$hours, $minutes] = array_map('intval', explode(':', $time));
    return $hours * 60 + $minutes;
}

// convierte minutos desde la medianoche a una hora con formato HH:MM
function minutes_to_time($minutes)
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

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

// consulta las horas ya ocupadas llamando al procedimiento almacenado
function get_busy_times($doctorId, $date)
{
    $rows = fetch_all('CALL sp_doctor_busy_times(?, ?)', 'is', [$doctorId, $date]);
    return array_column($rows, 'time');
}

function is_in_past($date, $time)
{
    return $date . ' ' . $time < date('Y-m-d H:i');
}
