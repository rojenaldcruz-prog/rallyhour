<?php

date_default_timezone_set('Asia/Manila');

$serverName = "localhost\\SQLEXPRESS";
$connectionSettings = [
    "Database"               => "RallyHour",
    "CharacterSet"           => "UTF-8",
    "ReturnDatesAsStrings"   => true,
    "TrustServerCertificate" => true,
];

$dbConnection = sqlsrv_connect($serverName, $connectionSettings);

if ($dbConnection === false) {
    error_log("Rally Hour: database connection failed: " . print_r(sqlsrv_errors(), true));
    http_response_code(500);
    die("Rally Hour can't reach its database. Is SQL Server (SQLEXPRESS) running, and was database/schema.sql run?");
}
