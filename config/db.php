<?php
declare(strict_types=1);

const DB_HOST = 'localhost';
const DB_NAME = 'quiz_platform';
const DB_USER = 'root';
const DB_PASS = '';
const DB_CHARSET = 'utf8mb4';
const ADMIN_PASSWORD_HASH = '$2y$10$xk6HoXSvqYXHAKQe6UoxKOmR/iI7yPDmeuo1NmOC1cgHgNMj8sls2';

const OCR_API_URL = 'https://api.ocr.space/parse/image';
const OCR_API_KEY = 'K8688895626429988957';

$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

$pdo = new PDO($dsn, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

return $pdo;
