<?php
declare(strict_types=1);

function database(): PDO
{
    static $connection = null;

    if ($connection === null) {
        $connection = new PDO(
            'mysql:host=localhost;dbname=SubZero;charset=utf8mb4',
            'root',
            '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }

    return $connection;
}
