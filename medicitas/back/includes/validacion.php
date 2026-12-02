<?php
// Validaciones que se repiten en varias APIs.
// Nunca se confía en la validación de JavaScript: todo se vuelve a revisar del lado del servidor.

function clean_text($value)
{
    return trim(preg_replace('/\s+/u', ' ', (string) ($value ?? '')));
}

function is_valid_name($value)
{
    return preg_match('/^[\p{L} .\'-]{2,100}$/u', $value) === 1;
}

function is_valid_phone($value)
{
    return preg_match('/^\d{10}$/', $value) === 1;
}

function is_valid_email($value)
{
    return filter_var($value, FILTER_VALIDATE_EMAIL) !== false && strlen($value) <= 100;
}

function is_valid_date($value)
{
    $date = DateTime::createFromFormat('Y-m-d', (string) $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function is_valid_time($value)
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value) === 1;
}

function is_valid_password($value)
{
    return strlen($value) >= 8 && preg_match('/[A-Za-z]/', $value) && preg_match('/\d/', $value);
}

function calculate_age($birthDate)
{
    return (new DateTime($birthDate))->diff(new DateTime('today'))->y;
}

// Si hay errores responde 400 con la lista de campos
function stop_if_errors($errors)
{
    if (!empty($errors)) {
        send_error(reset($errors), 400, $errors);
    }
}
