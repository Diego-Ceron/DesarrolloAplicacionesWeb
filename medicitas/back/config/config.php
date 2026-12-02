<?php
// La carpeta config/ está protegida con .htaccess para que no se pueda abrir desde el navegador.

// Las fechas y horas de PHP se manejan con la hora de México
date_default_timezone_set('America/Mexico_City');

const DB_HOST = 'localhost';
const DB_USER = 'medicitas_app';     // usuario con permisos mínimos (no root)
const DB_PASSWORD = 'Medicitas2026!';
const DB_NAME = 'medicitas';

// En desarrollo se pueden ver los errores; en producción se ponen en false
const SHOW_ERRORS = false;

const UPLOADS_DIR = __DIR__ . '/../archivos_subidos/';
const LOG_FILE = __DIR__ . '/../logs/errores.log';

const MAX_FILE_SIZE = 2 * 1024 * 1024; // 2 MB
const ALLOWED_FILE_TYPES = [
    'application/pdf' => ['pdf'],
    'image/jpeg' => ['jpg', 'jpeg'],
    'image/png' => ['png'],
];

const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 60;
