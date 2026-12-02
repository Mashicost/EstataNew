<?php
include("connectDatabase.php");
header('Content-Type: application/json');

function count_by(mysqli $conn, string $table, string $column): array {
    $result = $conn->query("
        SELECT $column, COUNT(*) as total
        FROM $table
        GROUP BY $column
    ");

    $out = [];
    while ($row = $result->fetch_assoc()) {
        $out[$row[$column]] = (int)$row['total'];
    }
    return $out;
}

echo json_encode([
    "properties" => count_by($conn, "property_listings", "status"),
    "leads"      => count_by($conn, "lead_buyers",       "priority"),
    "offers"     => count_by($conn, "offers",            "status"),
    "showings"   => count_by($conn, "sched_viewings",    "status"),
    "totals" => [
        "properties" => (int)$conn->query("SELECT COUNT(*) as c FROM property_listings")->fetch_assoc()['c'],
        "leads"      => (int)$conn->query("SELECT COUNT(*) as c FROM lead_buyers")->fetch_assoc()['c'],
        "showings"   => (int)$conn->query("SELECT COUNT(*) as c FROM sched_viewings")->fetch_assoc()['c'],
        "offers"     => (int)$conn->query("SELECT COUNT(*) as c FROM offers")->fetch_assoc()['c'],
        "agents"     => (int)$conn->query("SELECT COUNT(*) as c FROM agents")->fetch_assoc()['c'],
    ]
]);
?>