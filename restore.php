<?php
session_start();
include("connectDatabase.php");
header('Content-Type: application/json');

$id   = intval($_POST['id'] ?? 0);
$role = $_SESSION['role'] ?? '';

if (!$id || !isset($_SESSION['userId']) || !in_array($role, ['admin', 'agent'])) {
    echo json_encode(["success" => false, "error" => "Unauthorized"]);
    exit;
}

$actorId    = intval($_SESSION['userId']);
$actorEmail = $conn->real_escape_string($_SESSION['email'] ?? '');

$rowRes = $conn->query("SELECT * FROM property_listings WHERE id = $id AND deleted_at IS NOT NULL LIMIT 1");
if (!$rowRes || $rowRes->num_rows === 0) {
    echo json_encode(["success" => false, "error" => "Not found in trash"]);
    exit;
}
$row = $rowRes->fetch_assoc();

if ($role === 'agent' && (int)$row['agentID'] !== $actorId) {
    echo json_encode(["success" => false, "error" => "Not your listing"]);
    exit;
}

// Retrieve the old deleted_at value from the fetched row
$oldDeletedAt = $conn->real_escape_string($row['deleted_at'] ?? '');

$conn->begin_transaction();

// Restore the listing
$ok1 = $conn->query("UPDATE property_listings SET deleted_at = NULL, deleted_by = NULL WHERE id = $id");

// Log the action to your audit table using the correct columns
$ok2 = $conn->query("INSERT INTO property_audit 
    (propertyID, action, fieldChanged, oldValue, newValue, changedBy) 
    VALUES 
    ($id, 'Restore', 'deleted_at', '$oldDeletedAt', 'NULL', '$actorEmail')");

if ($ok1 && $ok2) {
    $conn->commit();
    echo json_encode(["success" => true]);
} else {
    $conn->rollback();
    echo json_encode(["success" => false, "error" => $conn->error]);
}
exit;