<?php
if ($url = getenv('MYSQL_URL')) {
    $p    = parse_url($url);
    $host = $p['host'];
    $port = $p['port'] ?? 3306;
    $db   = ltrim($p['path'] ?? '/railway', '/');
    $user = $p['user'];
    $pass = $p['pass'] ?? '';
} else {
    $host = getenv('MYSQLHOST') ?: 'localhost';
    $port = getenv('MYSQLPORT') ?: '3306';
    $db   = getenv('MYSQLDATABASE') ?: 'barangay_incident_db';
    $user = getenv('MYSQLUSER') ?: 'root';
    $pass = getenv('MYSQLPASSWORD') ?: '';
}

$pdo = new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $pass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
]);
$pdo->exec("SET time_zone = '+08:00'");