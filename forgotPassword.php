<?php
include("connectDatabase.php");
header("Content-Type: application/json");

$action = $_POST['action'] ?? '';

if ($action === 'check') {
    $email = $_POST['email'];

    $found = false;
    $tables = [
        'lead_buyers' => 'id',
        'agents' => 'agentID'
    ];

    foreach ($tables as $table => $idColumn) {
        $stmt = $conn->prepare("SELECT $idColumn FROM $table WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $found = true;
            break;
        }
    }

    echo json_encode(["found" => $found]);
}

if ($action === 'reset') {
    $email    = $_POST['email'];
    // Hash the new password the same way register.php does — never store plaintext.
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $updated = false;
    $tables = [
        'lead_buyers' => 'id',
        'agents' => 'agentID'
    ];

    foreach ($tables as $table => $idColumn) {
        $stmt = $conn->prepare("SELECT $idColumn FROM $table WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $upd = $conn->prepare("UPDATE $table SET pass = ? WHERE email = ?");
            $upd->bind_param("ss", $password, $email);
            $upd->execute();
            $updated = true;
            break;
        }
    }

    echo json_encode(["success" => $updated]);
}
?>