<?php

$dbHost = '127.0.0.1';
$dbPort = 3306;
$dbName = 'moja_strona_lab8';

$dbUser = 'TWOJ_UZYTKOWNIK';
$dbPass = 'TWOJE_HASLO';


$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";

$pdoAdmin = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
