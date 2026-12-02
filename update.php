<?php
session_start();
include("connectDatabase.php");

header('Content-Type: application/json');

$tab = $_POST['tab'] ?? '';
$id  = intval($_POST['id'] ?? 0);

if (!$tab || !$id) {
    echo json_encode(["success" => false, "error" => "Missing tab or id"]);
    exit;
}

$role       = $_SESSION['role'] ?? '';
$actorId    = intval($_SESSION['userId'] ?? 0);
$actorEmail = $_SESSION['email'] ?? '';

if (!in_array($role, ['admin', 'agent'])) {
    echo json_encode(["success" => false, "error" => "Unauthorized operation permissions."]);
    exit;
}

// ==========================================================
// PROPERTIES (With full pre-and-post change audit logging)
// ==========================================================
if ($tab === "properties") {
    
    // 1. Snapshot the property BEFORE the update occurs
    $oldRowRes = $conn->query("SELECT * FROM property_listings WHERE id = $id LIMIT 1");
    if (!$oldRowRes || $oldRowRes->num_rows === 0) {
        echo json_encode(["success" => false, "error" => "Property not found."]);
        exit;
    }
    $oldRow = $oldRowRes->fetch_assoc();

    // 2. Ownership Check: Ensure agents can only edit their own listings
    if ($role === 'agent' && intval($oldRow['agentID']) !== $actorId) {
        echo json_encode(["success" => false, "error" => "Not your listing. You do not have permission to edit this property."]);
        exit;
    }

   $address    = $conn->real_escape_string(trim($_POST['address']    ?? ''));
$location   = $conn->real_escape_string(trim($_POST['location']   ?? ''));
$price      = floatval($_POST['price']  ?? 0);
$dimensions = $conn->real_escape_string(trim($_POST['dimensions'] ?? ''));
$specs      = $conn->real_escape_string(trim($_POST['specs']      ?? ''));
$status     = trim($_POST['status'] ?? '');

// Only these property statuses are allowed.
if (!in_array($status, ['Available', 'Sold'], true)) {
    echo json_encode(["success" => false, "error" => "Invalid property status."]);
    exit;
}

// Agents cannot change a Sold property back to Available.
if (
    $role === 'agent' &&
    $oldRow['status'] === 'Sold' &&
    $status !== 'Sold'
) {
    echo json_encode([
        "success" => false,
        "error" => "This property has already been marked as Sold. Please contact an administrator to restore it."
    ]);
    exit;
}

$status = $conn->real_escape_string($status);

    // Handle existing Photos
    $existing = [];
    if ($oldRow['photos']) {
        $existing = isset($_POST['existingPhotos'])
            ? (json_decode($_POST['existingPhotos'], true) ?? [])
            : (json_decode($oldRow['photos'], true) ?? []);
    }

    // Handle newly uploaded files
    $newPaths = [];
    if (!empty($_FILES['photos']['name'][0])) {
        $uploadDir = "uploads/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        foreach ($_FILES['photos']['tmp_name'] as $key => $tmpName) {
            if (!empty($tmpName)) {
                $fileName = time() . "_" . basename($_FILES['photos']['name'][$key]);
                $target = $uploadDir . $fileName;
                if (move_uploaded_file($tmpName, $target)) {
                    $newPaths[] = $target;
                }
            }
        }
    }

    // Merge existing photos with newly added ones
    $finalPhotos = array_merge($existing, $newPaths);
    $photosJson  = $conn->real_escape_string(json_encode($finalPhotos));

    // 3. Start secure SQL transaction
    $conn->begin_transaction();

    $q = "UPDATE property_listings 
          SET address = '$address', 
              location = '$location', 
              price = $price, 
              dimensions = '$dimensions', 
              specs = '$specs', 
              status = '$status', 
              photos = '$photosJson' 
          WHERE id = $id";

    $updateSuccess = $conn->query($q);

    if ($updateSuccess) {
        // 4. Fetch the NEW updated row to analyze what specifically changed
        $newRowRes = $conn->query("SELECT * FROM property_listings WHERE id = $id LIMIT 1");
        $newRow = $newRowRes->fetch_assoc();

        // 5. Build dynamic list of modified columns
        $changedFields = [];
        $fieldsToTrack = ['address', 'location', 'price', 'dimensions', 'specs', 'status', 'photos'];
        
        foreach ($fieldsToTrack as $field) {
            if ($field === 'price') {
                if (floatval($oldRow[$field]) !== floatval($newRow[$field])) {
                    $changedFields[] = $field;
                }
            } else {
                if ($oldRow[$field] !== $newRow[$field]) {
                    $changedFields[] = $field;
                }
            }
        }

        $auditSuccess = true;
        
        // 6. Only write to the audit log if there was an actual change
        if (!empty($changedFields)) {
            $fieldsString = $conn->real_escape_string(implode(', ', $changedFields));
            $oldSnapshot  = $conn->real_escape_string(json_encode($oldRow));
            $newSnapshot  = $conn->real_escape_string(json_encode($newRow));
            $actorEmailEscaped = $conn->real_escape_string($actorEmail);

            $auditQuery = "INSERT INTO property_audit 
                (propertyID, action, fieldChanged, oldValue, newValue, changedBy) 
                VALUES ($id, 'Updated', '$fieldsString', '$oldSnapshot', '$newSnapshot', '$actorEmailEscaped')";
            
            $auditSuccess = $conn->query($auditQuery);
        }

        // 7. Commit changes only if both actions succeeded
        if ($auditSuccess) {
            $conn->commit();
            echo json_encode(["success" => true]);
        } else {
            $conn->rollback();
            echo json_encode(["success" => false, "error" => "Database error saving audit history log: " . $conn->error]);
        }
    } else {
        $conn->rollback();
        echo json_encode(["success" => false, "error" => $conn->error]);
    }
    exit;
}

// ==========================================================
// LEADS
// ==========================================================
if ($tab === "leads") {
    $name         = $conn->real_escape_string(trim($_POST['name']         ?? ''));
    $email        = $conn->real_escape_string(trim($_POST['email']        ?? ''));
    $phone        = $conn->real_escape_string(trim($_POST['phone']        ?? ''));
    $interest     = $conn->real_escape_string(trim($_POST['interest']     ?? ''));
    $neighborhood = $conn->real_escape_string(trim($_POST['neighborhood'] ?? ''));
    $priority     = $conn->real_escape_string(trim($_POST['priority']     ?? ''));

    $q = "UPDATE lead_buyers
          SET name='$name', email='$email', phone='$phone',
              interest='$interest', neighborhood='$neighborhood', priority='$priority'
          WHERE id = $id";

    echo json_encode($conn->query($q)
        ? ["success" => true]
        : ["success" => false, "error" => $conn->error]);
    exit;
}

// ==========================================================
// SHOWINGS
// ==========================================================
if ($tab === "showings") {
    $property = intval($_POST['property'] ?? 0);
    $lead     = intval($_POST['lead']     ?? 0);
    $datetime = $conn->real_escape_string(trim($_POST['datetime'] ?? ''));
    $status   = $conn->real_escape_string(trim($_POST['status']   ?? ''));

    $q = "UPDATE sched_viewings
          SET propertyID=$property, leadID=$lead,
              datetime='$datetime', status='$status'
          WHERE id = $id";

    echo json_encode($conn->query($q)
        ? ["success" => true]
        : ["success" => false, "error" => $conn->error]);
    exit;
}

// ==========================================================
// OFFERS
// ==========================================================
if ($tab === "offers") {
    $property = intval($_POST['property'] ?? 0);
    $lead     = intval($_POST['lead']     ?? 0);
    $amount   = floatval($_POST['amount'] ?? 0);
    $status   = $conn->real_escape_string(trim($_POST['status'] ?? ''));

    $q = "UPDATE offers
          SET propertyID=$property, leadID=$lead,
              amount=$amount, status='$status'
          WHERE id = $id";

    echo json_encode($conn->query($q)
        ? ["success" => true]
        : ["success" => false, "error" => $conn->error]);
    exit;
}