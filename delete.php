<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
include("connectDatabase.php");

header('Content-Type: application/json');

$tab = $_POST['tab'] ?? '';
$id  = $_POST['id']  ?? '';

if (!$tab || !$id) {
    echo json_encode(["success" => false, "error" => "Missing tab or id"]);
    exit;
}

$id = intval($id); // sanitize — forces it to a plain integer

$tables = [
    "properties" => "property_listings",
    "leads"      => "lead_buyers",
    "showings"   => "sched_viewings",
    "offers"     => "offers",
    "agents"     => "agents"
];

if (!isset($tables[$tab])) {
    echo json_encode(["success" => false, "error" => "Invalid tab"]);
    exit;
}

// Properties are soft-deleted with an audit trail instead of being erased —
// this is the one tab where "delete" should be recoverable and attributable,
// since admin is removing something it doesn't itself own.
if ($tab === "properties") {
    session_start();

    $role = $_SESSION['role'] ?? '';
    if (!isset($_SESSION['userId']) || !in_array($role, ['admin', 'agent'])) {
    echo json_encode(["success" => false, "error" => "Unauthorized"]);
    exit;
}

    $actorId    = intval($_SESSION['userId']);
    $actorEmail = $conn->real_escape_string($_SESSION['email'] ?? '');

    // Agents may only delete their own listings
    if ($role === 'agent') {
    $ownerCheck = $conn->query("SELECT agentID FROM property_listings WHERE id = $id LIMIT 1");
    if (!$ownerCheck || $ownerCheck->num_rows === 0) {
        echo json_encode(["success" => false, "error" => "Property not found"]);
        exit;
    }
    if ((int)$ownerCheck->fetch_assoc()['agentID'] !== $actorId) {
        echo json_encode(["success" => false, "error" => "Not your listing"]);
        exit;
    }
}

    // Snapshot the full row before touching it, so the audit log still has
    // the record even if the property is later hard-purged.
    $rowRes = $conn->query("SELECT * FROM property_listings WHERE id = $id LIMIT 1");
    if (!$rowRes || $rowRes->num_rows === 0) {
        echo json_encode(["success" => false, "error" => "Property not found"]);
        exit;
    }
    $snapshot = $conn->real_escape_string(json_encode($rowRes->fetch_assoc()));

    $conn->begin_transaction();

    $ok1 = $conn->query("UPDATE property_listings SET deleted_at = NOW(), deleted_by = $actorId WHERE id = $id");
 $ok2 = $conn->query("INSERT INTO property_audit (propertyID, action, fieldChanged, oldValue, newValue, changedBy)
VALUES($id,'Deleted',NULL,'$snapshot', NULL,'$actorEmail')
");

    if ($ok1 && $ok2) {
        $conn->commit();
        echo json_encode(["success" => true]);
    } else {
        $conn->rollback();
        echo json_encode(["success" => false, "error" => $conn->error]);
    }
    exit;
}

$table  = $tables[$tab];
$query  = "DELETE FROM $table WHERE id = $id";
$result = mysqli_query($conn, $query);

if ($result) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["success" => false, "error" => mysqli_error($conn)]);
}
?>