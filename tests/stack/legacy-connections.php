<?php

// Prints the session settings of the three legacy connections, opened by the real public/db-connect.php.
// Must run as its own script: db-connect.php works through global variables.

chdir(__DIR__ . '/../../public');
require 'db-connect.php';
setPDOMap();
setPDOConv();

$sql = file_get_contents(__DIR__ . '/connection-settings.sql');
echo json_encode(array_map(
    fn(PDO $connection) => $connection->query($sql)->fetch(PDO::FETCH_ASSOC),
    ['hunts' => $pdo, 'maps' => $pdo_map, 'convertibles' => $pdo_conv],
));
