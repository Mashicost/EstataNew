<?php

session_start();
include("connectDatabase.php");

// ─── SIGN IN ──────────────────────────────────────────────────────────────────
if (isset($_POST['signIn'])) {

    $email    = $conn->real_escape_string(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? ''; // raw value needed for password_verify(); never interpolated into SQL
    $_SESSION['old_signin'] = [
        'email' => trim($_POST['email'] ?? ''),
    ];

    $returnTo   = ($_POST['returnTo'] ?? '') === 'homepage' ? 'homepage' : 'login';
    $failTarget = $returnTo === 'homepage'
        ? "homepage.php?gate=1&error="
        : "loginpage.php?mode=signin&error=";

    if (empty($email) || empty($password)) {
        header("Location: " . $failTarget . urlencode("Please enter both email and password."));
        exit();
    }

    // Check buyer table
    $result = $conn->query("SELECT * FROM lead_buyers WHERE email = '$email'");
    if ($result && $result->num_rows > 0 && password_verify($password, $result->fetch_assoc()['pass'] ?? '')) {
        $result->data_seek(0);
        $buyer = $result->fetch_assoc();

        $_SESSION['userId']    = $buyer['id'] ?? null;
        $_SESSION['firstName'] = $buyer['firstName'];
        $_SESSION['lastName']  = $buyer['lastName'];
        $_SESSION['email']     = $buyer['email'];
        $_SESSION['role']      = 'buyer';
        unset($_SESSION['old_signin'], $_SESSION['old_signup']);

        header("Location: " . ($returnTo === 'homepage' ? "homepage.php" : "buyerView.php"));
        exit();
    }

    // Check agents table
    $result = $conn->query("SELECT * FROM agents WHERE email = '$email'");
    if ($result && $result->num_rows > 0 && password_verify($password, $result->fetch_assoc()['pass'] ?? '')) {
        $result->data_seek(0);
        $agent = $result->fetch_assoc();

        // Agent matched on email+password, but must also be marked active
        // by an admin before they're allowed into the dashboard. Pending or
        // rejected agents get bounced back with an explanatory message.
        if (($agent['status'] ?? '') !== 'active') {
            header("Location: " . $failTarget . urlencode("Your agent account is not active yet. Please wait for approval."));
            exit();
        }

        $_SESSION['userId']    = $agent['agentID'] ?? null;
        $_SESSION['firstName'] = $agent['firstName'];
        $_SESSION['lastName']  = $agent['lastName'];
        $_SESSION['email']     = $agent['email'];
        $_SESSION['role']      = 'agent';
        unset($_SESSION['old_signin'], $_SESSION['old_signup']);

        header("Location: " . ($returnTo === 'homepage' ? "homepage.php" : "agentView.php"));
        exit();
    }

    // ─── CHECK ADMIN ─────────────────────────────
    $result = $conn->query("SELECT * FROM admins WHERE emailAdd = '$email'");

    if ($result && $result->num_rows > 0 && password_verify($password, $result->fetch_assoc()['pass'] ?? '')) {
        $result->data_seek(0);
        $admin = $result->fetch_assoc();

        $_SESSION['userId'] = $admin['adminID'];
        $_SESSION['email']   = $admin['emailAdd'];
        $_SESSION['firstName'] = $admin['firstName'];
        $_SESSION['lastName']  = $admin['lastName'];
        $_SESSION['role']      = 'admin';
        unset($_SESSION['old_signin'], $_SESSION['old_signup']);

        header("Location: " . ($returnTo === 'homepage' ? "homepage.php" : "index.php"));
        exit();
    }

    // No match in either table
    header("Location: " . $failTarget . urlencode("Incorrect email or password."));
    exit();
}

// ─── SIGN UP ──────────────────────────────────────────────────────────────────
if (isset($_POST['signUp'])) {

    // Inside your signUp block in register.php
    $password = $_POST['password'] ?? '';

    // Save non-password fields so a failed validation/insert doesn't wipe them
    $_SESSION['old_signup'] = [
        'role'          => $_POST['role'] ?? 'buyer',
        'firstName'     => trim($_POST['firstName'] ?? ''),
        'lastName'      => trim($_POST['lastName'] ?? ''),
        'email'         => trim($_POST['email'] ?? ''),
        'license'       => trim($_POST['license'] ?? ''),
        'licenseExpiry' => trim($_POST['licenseExpiry'] ?? ''),
    ];

    // Regex: Requires 1 uppercase, 1 special char, 8 chars min
    $uppercase = preg_match('@[A-Z]@', $password);
    $special   = preg_match('@[^\w]@', $password); // [^\w] matches any non-word char (special)
    $length    = strlen($password) >= 8;

    if (!$uppercase || !$special || !$length) {
        header("Location: loginpage.php?mode=signup&error=" . 
            urlencode("Password must be at least 8 characters long, contain an uppercase letter, and a special character."));
        exit();
    }
    $firstName = $conn->real_escape_string(trim($_POST['firstName']));
    $lastName  = $conn->real_escape_string(trim($_POST['lastName']));
    $email     = $conn->real_escape_string(trim($_POST['email']));
    
    // Hash with bcrypt (via PASSWORD_DEFAULT) — never store the plaintext.
    // password_hash() output is safe to interpolate as-is (it's [./A-Za-z0-9$]
    // only), but we still escape it for consistency with the rest of the file.
    $password  = $conn->real_escape_string(password_hash($_POST['password'], PASSWORD_DEFAULT));
    $role      = $_POST['role'] ?? 'buyer';

    // =========================
    // BUYER REGISTRATION
    // =========================
    if ($role === 'buyer') {

        if (empty($email) || empty($password)) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("Missing required fields."));
            exit();
        }

        $check = $conn->query("SELECT 1 FROM lead_buyers WHERE email = '$email'");
        if ($check && $check->num_rows > 0) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("Email already exists."));
            exit();
        }

        $insert = "INSERT INTO lead_buyers (firstName,lastName,email,pass)
                VALUES ('$firstName','$lastName','$email','$password')";
    }

    // =========================
    // AGENT REGISTRATION
    // =========================
    else if ($role === 'agent') {

        // Escape these before they ever touch a query — they were previously
        // interpolated raw, which is a SQL injection hole.
        $licenseNo     = $conn->real_escape_string(trim($_POST['license'] ?? ''));
        $licenseExpiry = $conn->real_escape_string(trim($_POST['licenseExpiry'] ?? ''));

        if (empty($licenseNo) || empty($licenseExpiry)) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("All agent fields are required."));
            exit();
        }

        // HARD REQUIRE FILE
        if (!isset($_FILES['requirement'])) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("Requirement file is required."));
            exit();
        }

        if ($_FILES['requirement']['error'] !== UPLOAD_ERR_OK) {
            // Surface the real PHP upload error instead of a generic
            // "required" message — these get conflated otherwise, which
            // makes the actual cause (e.g. a size limit) invisible.
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => "File exceeds the server's upload size limit (upload_max_filesize).",
                UPLOAD_ERR_FORM_SIZE  => "File exceeds the form's MAX_FILE_SIZE limit.",
                UPLOAD_ERR_PARTIAL    => "File was only partially uploaded. Please try again.",
                UPLOAD_ERR_NO_FILE    => "Requirement file is required.",
                UPLOAD_ERR_NO_TMP_DIR => "Server is missing a temporary upload folder.",
                UPLOAD_ERR_CANT_WRITE => "Server failed to write the uploaded file to disk.",
                UPLOAD_ERR_EXTENSION  => "A server extension blocked the file upload.",
            ];
            $msg = $uploadErrors[$_FILES['requirement']['error']] ?? "Unknown upload error.";
            header("Location: loginpage.php?mode=signup&error=" . urlencode($msg));
            exit();
        }

        $ext = strtolower(pathinfo($_FILES['requirement']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','pdf'];

        if (!in_array($ext, $allowed)) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("Invalid file type."));
            exit();
        }

        $uploadDir = "uploads/agents/";
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $filename = uniqid("agent_") . "." . $ext;
        $dest = $uploadDir . $filename;

        if (!move_uploaded_file($_FILES['requirement']['tmp_name'], $dest)) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("File upload failed."));
            exit();
        }

        $requirementFile = $dest;

        $check = $conn->query("SELECT 1 FROM agents WHERE email = '$email'");
        if ($check && $check->num_rows > 0) {
            header("Location: loginpage.php?mode=signup&error=" . urlencode("Email already exists."));
            exit();
        }

        // New agent accounts start as 'pending' — they only flip to
        // 'active' once an admin reviews the uploaded license/requirement
        // file. Sign-in checks this column before granting access.
        $insert = "INSERT INTO agents
        (firstName,lastName,email,pass,licenseNo,licenseExpiry,requirementFile,status)
        VALUES
        ('$firstName','$lastName','$email','$password','$licenseNo','$licenseExpiry','$requirementFile','pending')";
    }

    // =========================
    // ANY OTHER ROLE — REJECTED
    // =========================
    // Admins are provisioned directly in the database, not through public
    // sign-up. Without this, posting role=admin (or any typo'd/forged role)
    // straight to this endpoint — bypassing the HTML form entirely — would
    // silently fall through and create an admin account with no validation.
    else {
        header("Location: loginpage.php?mode=signup&error=" . urlencode("Invalid account type."));
        exit();
    }

    if ($conn->query($insert)) {
        unset($_SESSION['old_signup']);
        if ($role === 'agent') {
            header("Location: loginpage.php?mode=signin&error=" . urlencode("Account created. Your agent profile is pending approval before you can sign in."));
        } else {
            header("Location: loginpage.php?mode=signin");
        }
        exit();
    }

    header("Location: loginpage.php?mode=signup&error=" . urlencode("Registration failed."));
    exit();
}

// Fallback
header("Location: loginpage.php");
exit();
?>