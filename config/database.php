<?php
if (!is_file(__DIR__ . '/db_config.php')) {
    http_response_code(503);
    exit('Store configuration is missing.');
}
require_once __DIR__ . '/db_config.php';

$dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
// Options: how PDO should behave
$options = [
    PDO::MYSQL_ATTR_FOUND_ROWS    => true, // matching an unchanged product still counts as a successful edit
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // (1) on an error: throw an exception
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,    // (2) rows come back as ['name' => 'Wireless Mechanical Keyboard', ...]
    PDO::ATTR_EMULATE_PREPARES   => false,                // (3) real prepared statements, not emulated
];

try {
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
    http_response_code(503);
    die('Database connection failed.');
}
