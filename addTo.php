<?php
session_start();
include("connectDatabase.php");
header("Content-Type: application/json");

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function requireRole($roles) {
    $role = $_SESSION['role'] ?? '';
    if (empty($_SESSION['userId']) || !in_array($role, $roles, true)) {
        respond(["success" => false, "error" => "Unauthorized operation permissions."], 401);
    }
}

$tab = $_POST['tab'] ?? '';

if ($tab === 'properties') {
    requireRole(['agent']);
    $agentID    = (int)($_SESSION['userId']);
    $address    = trim($_POST['address'] ?? '');
    $location   = trim($_POST['location'] ?? '');
        $allowedLocations = [
        'Consolacion',
        'Liloan',
        'Compostela',
        'Mandaue City',
        'Cebu City',
        'Talisay City'
    ];

    if (!in_array($location, $allowedLocations, true)) {
        respond(["success" => false, "error" => "Please select a valid location."]);
    }
        $price      = (float)($_POST['price'] ?? 0);
        $dimensions = trim($_POST['dimensions'] ?? '');
        $specs      = trim($_POST['specs'] ?? '');

        if ($address === '' || $location === '' || $price <= 0) {
            respond(["success" => false, "error" => "Address, location, and a valid price are required."]);
        }
        
        // Check whether this address already exists.
    $check = $conn->prepare(
        "SELECT id FROM property_listings WHERE address = ? LIMIT 1"
    );

    $check->bind_param("s", $address);
    $check->execute();

    $result = $check->get_result();

    if ($result->num_rows > 0) {
        respond([
            "success" => false,
            "error" => "A property with this address already exists. Please use a different address or contact an admin to restore it."
        ]);
    }

    // Agents cannot create a listing as Sold or choose an arbitrary status.
    $status = 'Available';
    $photoPaths = [];

    if (!empty($_FILES['photos']['name'][0])) {
        $uploadDir = __DIR__ . '/uploads/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
            respond(["success" => false, "error" => "Could not create upload directory."]);
        }

        $allowed = [
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp'
        ];
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($_FILES['photos']['tmp_name'] as $i => $tmpName) {
            if (($_FILES['photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmpName)) {
                continue;
            }
            $ext = strtolower(pathinfo($_FILES['photos']['name'][$i] ?? '', PATHINFO_EXTENSION));
            if (!isset($allowed[$ext]) || $finfo->file($tmpName) !== $allowed[$ext]) {
                continue;
            }
            $filename = 'prop_' . bin2hex(random_bytes(16)) . '.' . $ext;
            if (move_uploaded_file($tmpName, $uploadDir . $filename)) {
                $photoPaths[] = 'uploads/' . $filename;
            }
        }
    }

    $photos = json_encode($photoPaths);
    $stmt = $conn->prepare("INSERT INTO property_listings (address, location, price, dimensions, specs, status, photos, agentID) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        respond(["success" => false, "error" => "Database prepare failed."], 500);
    }

    $stmt->bind_param('ssdssssi', $address, $location, $price, $dimensions, $specs, $status, $photos, $agentID);
    $ok = $stmt->execute();
    respond($ok ? ["success" => true] : ["success" => false, "error" => "Could not add property."], $ok ? 200 : 500);
}

if ($tab === 'showings') {
    requireRole(['agent']);
    $agentID    = (int)($_SESSION['userId']);
    $propertyID = (int)($_POST['property'] ?? 0);
    $leadID     = (int)($_POST['lead'] ?? 0);
    $datetime   = trim($_POST['datetime'] ?? '');
    $status     = trim($_POST['status'] ?? 'Scheduled');

    if ($propertyID <= 0 || $leadID <= 0 || $datetime === '') {
        respond(["success" => false, "error" => "Missing required fields."]);
    }

    $own = $conn->prepare("SELECT id FROM property_listings WHERE id = ? AND agentID = ? AND deleted_at IS NULL");
    $own->bind_param('ii', $propertyID, $agentID);
    $own->execute();
    if (!$own->get_result()->num_rows) {
        respond(["success" => false, "error" => "You can only schedule viewings for your own active listings."], 403);
    }

    $lead = $conn->prepare("SELECT id FROM lead_buyers WHERE id = ?");
    $lead->bind_param('i', $leadID);
    $lead->execute();
    if (!$lead->get_result()->num_rows) {
        respond(["success" => false, "error" => "Lead not found."]);
    }

    $check = $conn->prepare("SELECT id FROM sched_viewings WHERE propertyID = ? AND datetime BETWEEN DATE_SUB(?, INTERVAL 1 HOUR) AND DATE_ADD(?, INTERVAL 1 HOUR) LIMIT 1");
    $check->bind_param('iss', $propertyID, $datetime, $datetime);
    $check->execute();
    if ($check->get_result()->num_rows) {
        respond(["success" => false, "error" => "This property already has a viewing scheduled at this time."]);
    }

    $stmt = $conn->prepare("INSERT INTO sched_viewings (propertyID, leadID, agentID, datetime, status) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('iiiss', $propertyID, $leadID, $agentID, $datetime, $status);
    $ok = $stmt->execute();
    respond($ok ? ["success" => true] : ["success" => false, "error" => "Could not schedule viewing."], $ok ? 200 : 500);
}

// Administrative CRM entry point; buyers submit offers through the buyer portal.
if ($tab === 'offers') {
    requireRole(['admin']);
    $propertyID = (int)($_POST['property'] ?? 0);
    $leadID     = (int)($_POST['lead'] ?? 0);
    $amount     = (float)($_POST['amount'] ?? 0);
    $status     = trim($_POST['status'] ?? 'Negotiating');
    $note       = trim($_POST['note'] ?? '');

    if ($propertyID <= 0 || $leadID <= 0 || $amount <= 0) {
        respond(["success" => false, "error" => "Invalid offer details."]);
    }

    $stmt = $conn->prepare("INSERT INTO offers (propertyID, leadID, amount, status, note) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('iidss', $propertyID, $leadID, $amount, $status, $note);
    $ok = $stmt->execute();
    respond($ok ? ["success" => true] : ["success" => false, "error" => "Could not add offer."], $ok ? 200 : 500);
}

if ($tab === 'buyerOffer') {
    requireRole(['buyer']);
    $propertyID = (int)($_POST['property'] ?? 0);
    $amount     = (float)($_POST['amount'] ?? 0);
    $note       = trim($_POST['note'] ?? '');
    $buyerEmail = trim($_SESSION['email'] ?? '');

    if ($propertyID <= 0 || $amount <= 0 || $buyerEmail === '') {
        respond(["success" => false, "error" => "Missing or invalid offer details."]);
    }

    $prop = $conn->prepare("SELECT id FROM property_listings WHERE id = ? AND status = 'Available' AND deleted_at IS NULL");
    $prop->bind_param('i', $propertyID);
    $prop->execute();
    if (!$prop->get_result()->num_rows) {
        respond(["success" => false, "error" => "Property is not available."]);
    }

    $lead = $conn->prepare("SELECT id FROM lead_buyers WHERE email = ? LIMIT 1");
    $lead->bind_param('s', $buyerEmail);
    $lead->execute();
    $leadRow = $lead->get_result()->fetch_assoc();
    if (!$leadRow) {
        respond(["success" => false, "error" => "Complete your buyer profile before making an offer."]);
    }

    $leadID = (int)$leadRow['id'];
    $stmt = $conn->prepare("INSERT INTO offers (propertyID, leadID, amount, status, note) VALUES (?, ?, ?, 'Received', ?)");
    $stmt->bind_param('iids', $propertyID, $leadID, $amount, $note);
    $ok = $stmt->execute();
    respond($ok ? ["success" => true] : ["success" => false, "error" => "Could not submit offer."], $ok ? 200 : 500);
}

if ($tab === 'agents') {
    requireRole(['admin']);
    $name      = trim($_POST['name'] ?? '');
    $licenseNo = trim($_POST['licenseNo'] ?? '');
    $contact   = trim($_POST['contact'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $assigned  = (int)($_POST['assigned'] ?? 0);
    $closed    = (int)($_POST['closed'] ?? 0);
    $status    = trim($_POST['status'] ?? 'pending');

    if ($name === '' || $email === '' || !in_array($status, ['pending', 'active', 'disabled'], true)) {
        respond(["success" => false, "error" => "Invalid agent details."]);
    }

    $stmt = $conn->prepare("INSERT INTO agents (name, licenseNo, contact, email, assignedProperties, closedDeals, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('ssssiis', $name, $licenseNo, $contact, $email, $assigned, $closed, $status);
    $ok = $stmt->execute();
    respond($ok ? ["success" => true] : ["success" => false, "error" => "Could not add agent."], $ok ? 200 : 500);
}

respond(["success" => false, "error" => "Invalid tab"]);
?>