<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);

$closureId = (int) read_text($_POST, 'closure');

$queryText = "DELETE cl FROM CourtClosure cl JOIN Court c ON c.CourtID = cl.CourtID
              WHERE cl.ClosureID = ? AND c.VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$closureId, $venueRecord['VenueID']]);
if ($queryResult === false) { show_db_error(); }

if (sqlsrv_rows_affected($queryResult) > 0) {
    add_message('success', 'Those hours are open for booking again.');
} else {
    add_message('error', 'We could not find those closed hours.');
}
go_to('admin_closures.php');
