<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);
include("connectDatabase.php");
if (!$conn) {
    die(json_encode([
        "success" => false,
        "error" => mysqli_connect_error()
    ]));
}

header('Content-Type: application/json');

$tab    = $_GET['tab']  ?? '';
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit  = 8; // matches buyer portal PAGE_SIZE
$offset = ($page - 1) * $limit;
$method = $_POST['tab'] ?? '';

// Buyer identity must come from the authenticated session, never the request.
$buyerEmail = trim($_SESSION['email'] ?? '');
$buyerProtectedRequest = in_array($tab, ['profile', 'offers', 'viewings'], true)
    || in_array($method, ['saveProfile', 'buyerOffer'], true);

if ($buyerProtectedRequest && $buyerEmail === '') {
    http_response_code(401);
    echo json_encode(["success" => false, "error" => "Authentication required"]);
    exit;
}

// ── PROFILE COMPLETENESS HELPERS ───────────────────────────────────────────
// A buyer's profile counts as "complete" once every CRM field on their
// account has been filled in (contact, budget, interest, neighborhood,
// priority). These are the same fields filled out in the Profile tab, and
// the same fields used to seed their lead_buyers record on first offer.
function buyerProfileRow($conn, $email) {
    $emailEsc = $conn->real_escape_string($email);
    return mysqli_fetch_assoc(mysqli_query($conn, "
        SELECT firstName, lastName, email, contact, budget, interest, neighborhood
        FROM lead_buyers WHERE email = '$emailEsc' LIMIT 1
    "));
}

function isProfileComplete($row) {
    if (!$row) return false;
    return trim($row['contact']) !== ''
        && (float)$row['budget'] > 0
        && trim($row['interest']) !== ''
        && trim($row['neighborhood']) !== '';
}

// ── GET BUYER PROFILE ──────────────────────────────────────────────────────
if ($tab === "profile") {
    $row = buyerProfileRow($conn, $buyerEmail);

    if (!$row) {
        echo json_encode(["error" => "Buyer account not found"]);
        exit;
    }

    $row['complete'] = isProfileComplete($row);
    echo json_encode(["data" => $row]);
    exit;
}

// ── SAVE BUYER PROFILE ─────────────────────────────────────────────────────
if ($method === "saveProfile") {
    $contact      = trim($_POST['contact'] ?? '');
    $budget       = floatval($_POST['budget'] ?? 0);
    $interest     = trim($_POST['interest'] ?? '');
    $neighborhood = trim($_POST['neighborhood'] ?? '');

    if ($contact === '' || $budget <= 0 || $interest === '' || $neighborhood === '') {
        echo json_encode(["success" => false, "error" => "Please fill out every field before saving."]);
        exit;
    }

    if (!preg_match('/^0\d{10}$/', $contact)) {
        echo json_encode(["success" => false, "error" => "Phone number must be 11 digits and start with 0."]);
        exit;
    }

    $contactEsc      = $conn->real_escape_string($contact);
    $interestEsc     = $conn->real_escape_string($interest);
    $neighborhoodEsc = $conn->real_escape_string($neighborhood);

    $stmt = $conn->prepare("
    UPDATE lead_buyers
    SET contact = ?,
        budget = ?,
        interest = ?,
        neighborhood = ?
    WHERE email = ?
");

$stmt->bind_param(
    "sdsss",
    $contact,
    $budget,
    $interest,
    $neighborhood,
    $buyerEmail
);

$ok = $stmt->execute();

if (!$ok) {
    echo json_encode([
        "success" => false,
        "error" => $stmt->error
    ]);
    exit;
}

    if (!$ok) {
        echo json_encode(["success" => false, "error" => $conn->error]);
        exit;
    }

    echo json_encode(["success" => true]);
    exit;
}

// ── SUBMIT AN OFFER (blocked server-side until profile is complete) ───────
if ($method === "buyerOffer") {

    $propertyID = intval($_POST['property'] ?? 0);
    $amount     = floatval($_POST['amount'] ?? 0);
    $note       = $conn->real_escape_string(trim($_POST['note'] ?? ''));
    if (!$propertyID || !$amount) {
        echo json_encode(["success" => false, "error" => "Missing fields"]);
        exit;
    }

    // Confirm the property exists, isn't trashed, and is still available
    $propRes = $conn->query("SELECT status, deleted_at FROM property_listings WHERE id = $propertyID LIMIT 1");
    if (!$propRes || $propRes->num_rows === 0) {
        echo json_encode(["success" => false, "error" => "Property not found"]);
        exit;
    }
    $propRow = $propRes->fetch_assoc();
    if ($propRow['deleted_at'] !== null) {
        echo json_encode(["success" => false, "error" => "This property is no longer listed"]);
        exit;
    }
    if ($propRow['status'] !== 'Available') {
        echo json_encode(["success" => false, "error" => "Property is " . $propRow['status']]);
        exit;
    }

    $buyerRow = buyerProfileRow($conn, $buyerEmail);

    if (!$buyerRow) {
        echo json_encode(["success" => false, "error" => "Buyer account not found."]);
        exit;
    }

    // Server-side gate: the client also disables the button, but that's
    // trivially bypassable, so the real check has to live here.
    if (!isProfileComplete($buyerRow)) {
        echo json_encode(["success" => false, "error" => "Please complete your profile before making an offer."]);
        exit;
    }

    $emailEsc        = $conn->real_escape_string($buyerEmail);
    $firstNameEsc     = $conn->real_escape_string($buyerRow['firstName']);
    $lastNameEsc     = $conn->real_escape_string($buyerRow['lastName']);
    $buyerName       = trim($buyerRow['firstName'] . ' ' . $buyerRow['lastName']);
    $interestEsc     = $conn->real_escape_string($buyerRow['interest']);
    $neighborhoodEsc = $conn->real_escape_string($buyerRow['neighborhood']);
    $budget          = (float)$buyerRow['budget'];

    // get or create lead, now seeded with the buyer's real profile data
    // instead of placeholder zeros/blanks
    $leadRes = $conn->query("SELECT id FROM lead_buyers WHERE email = '$emailEsc' LIMIT 1");

    if ($leadRes && $leadRes->num_rows > 0) {
        $leadID = $leadRes->fetch_assoc()['id'];
    } else {
        $conn->query("
            INSERT INTO lead_buyers (email, budget, interest, neighborhood)
            VALUES ('$emailEsc', $budget, '$interestEsc', '$neighborhoodEsc')
        ");
        $leadID = $conn->insert_id;
    }

    if (!$leadID) {
        echo json_encode(["success" => false, "error" => "Lead creation failed"]);
        exit;
    }

    $ok = $conn->query("
        INSERT INTO offers (propertyID, leadID, amount, status, note)
        VALUES ($propertyID, $leadID, $amount, 'Negotiating', '$note')
    ");

    if (!$ok) {
        echo json_encode(["success" => false, "error" => $conn->error]);
        exit;
    }

    echo json_encode(["success" => true]);
    exit;
}

if ($tab === "properties") {

    $q      = trim($_GET['q']      ?? '');
    $filter = trim($_GET['filter'] ?? '');

    $where = "WHERE status != 'Sold' AND deleted_at IS NULL";

    if ($filter !== '' && $filter !== 'all') {
        $filterEsc = $conn->real_escape_string($filter);
        $where .= " AND status = '$filterEsc'";
    }

    if ($q !== '') {
        $qEsc = $conn->real_escape_string($q);
        $where .= " AND (address LIKE '%$qEsc%' OR location LIKE '%$qEsc%' OR specs LIKE '%$qEsc%' OR status LIKE '%$qEsc%')";
    }

    $totalRow = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM property_listings $where"));
    $total    = $totalRow ? (int)$totalRow['c'] : 0;

    $result = mysqli_query($conn, "SELECT * FROM property_listings $where ORDER BY id ASC LIMIT $limit OFFSET $offset");

    if (!$result) {
        echo json_encode(["error" => mysqli_error($conn)]);
        exit;
    }

    $data = [];

while ($row = mysqli_fetch_assoc($result)) {

    if (!empty($row['photos'])) {
        $photos = json_decode($row['photos'], true);

        // first photo becomes the card thumbnail
        $row['image'] = $photos[0] ?? "";
    } else {
        $row['image'] = "";
    }

    $data[] = $row;
}

echo json_encode([
    "data" => $data,
    "total" => $total,
    "page" => $page,
    "limit" => $limit
]);
    exit;
}

// ── LIGHTWEIGHT LIST OF ALL AVAILABLE PROPERTIES (for the offer dropdown) ──
if ($tab === "availableList") {
    $result = mysqli_query($conn, "SELECT id, address FROM property_listings WHERE status = 'Available' AND deleted_at IS NULL ORDER BY address ASC");

    if (!$result) {
        echo json_encode(["error" => mysqli_error($conn)]);
        exit;
    }

    $data = [];
    while ($row = mysqli_fetch_assoc($result)) $data[] = $row;

    echo json_encode(["data" => $data]);
    exit;
}

// ── MY OFFERS (paginated, searchable, scoped to the logged-in buyer) ──────
if ($tab === "offers") {

    $emailEsc = $conn->real_escape_string($buyerEmail);
    $leadRow  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM lead_buyers WHERE email = '$emailEsc' LIMIT 1"));

    if (!$leadRow) {
        // Buyer has no lead record yet, meaning no offers have ever been submitted
        echo json_encode(["data" => [], "total" => 0, "page" => $page, "limit" => $limit]);
        exit;
    }

    $leadID = (int)$leadRow['id'];
    $q      = trim($_GET['q'] ?? '');

    $where = "WHERE o.leadID = $leadID";
    if ($q !== '') {
        $qEsc = $conn->real_escape_string($q);
        $where .= " AND (pl.address LIKE '%$qEsc%' OR o.status LIKE '%$qEsc%')";
    }

    $totalRow = mysqli_fetch_assoc(mysqli_query($conn, "
        SELECT COUNT(*) AS c
        FROM offers o
        LEFT JOIN property_listings pl ON o.propertyID = pl.id
        $where
    "));
    $total = $totalRow ? (int)$totalRow['c'] : 0;

    $result = mysqli_query($conn, "
        SELECT o.id, o.amount, o.status, o.propertyID, o.note, pl.address AS property
        FROM offers o
        LEFT JOIN property_listings pl ON o.propertyID = pl.id
        $where
        ORDER BY o.id ASC
        LIMIT $limit OFFSET $offset
    ");

    if (!$result) {
        echo json_encode(["error" => mysqli_error($conn)]);
        exit;
    }

    $data = [];
    while ($row = mysqli_fetch_assoc($result)) $data[] = $row;

    echo json_encode(["data" => $data, "total" => $total, "page" => $page, "limit" => $limit]);
    exit;
}

// ── MY VIEWINGS (paginated, searchable, scoped to the logged-in buyer) ────
if ($tab === "viewings") {

    $emailEsc = $conn->real_escape_string($buyerEmail);
    $leadRow  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id FROM lead_buyers WHERE email = '$emailEsc' LIMIT 1"));

    if (!$leadRow) {
        // Buyer has no lead record yet, meaning no viewings have ever been scheduled
        echo json_encode(["data" => [], "total" => 0, "page" => $page, "limit" => $limit]);
        exit;
    }

    $leadID = (int)$leadRow['id'];
    $q      = trim($_GET['q'] ?? '');

    $where = "WHERE v.leadID = $leadID";
    if ($q !== '') {
        $qEsc = $conn->real_escape_string($q);
        $where .= " AND (pl.address LIKE '%$qEsc%' OR v.status LIKE '%$qEsc%')";
    }

    $totalRow = mysqli_fetch_assoc(mysqli_query($conn, "
        SELECT COUNT(*) AS c
        FROM sched_viewings v
        LEFT JOIN property_listings pl ON v.propertyID = pl.id
        $where
    "));
    $total = $totalRow ? (int)$totalRow['c'] : 0;

    $result = mysqli_query($conn, "
        SELECT v.id, v.datetime, v.status, v.propertyID, pl.address AS property, pl.location,
               CONCAT(a.firstName, ' ', a.lastName) AS agentName, a.phone AS agentContact
        FROM sched_viewings v
        LEFT JOIN property_listings pl ON v.propertyID = pl.id
        LEFT JOIN agents a ON v.agentID = a.agentID
        $where
        ORDER BY v.datetime ASC
        LIMIT $limit OFFSET $offset
    ");

    if (!$result) {
        echo json_encode(["error" => mysqli_error($conn)]);
        exit;
    }

    $data = [];
    while ($row = mysqli_fetch_assoc($result)) $data[] = $row;

    echo json_encode(["data" => $data, "total" => $total, "page" => $page, "limit" => $limit]);
    exit;
}

echo json_encode(["error" => "Invalid tab"]);