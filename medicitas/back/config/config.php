<?php
// hora de México, si no las citas salen con la hora del servidor
date_default_timezone_set('America/Mexico_City');

// usuario medicitas_app (no root), con permisos mínimos
const DB_HOST = 'localhost';
const DB_USER = 'medicitas_app';
const DB_PASSWORD = 'Medicitas2026!';
const DB_NAME = 'medicitas';

const SHOW_ERRORS = false;

const UPLOADS_DIR = __DIR__ . '/../archivos_subidos/';
const LOG_FILE = __DIR__ . '/../logs/errores.log';

const MAX_FILE_SIZE = 2 * 1024 * 1024;
const ALLOWED_FILE_TYPES = [
    'application/pdf' => ['pdf'],
    'image/jpeg' => ['jpg', 'jpeg'],
    'image/png' => ['png'],
];

const MAX_LOGIN_ATTEMPTS = 5;
const LOGIN_LOCK_SECONDS = 60;
