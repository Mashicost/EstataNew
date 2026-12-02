<?php
session_start();

$error = isset($_GET['error']) ? htmlspecialchars($_GET['error']) : '';
$mode  = isset($_GET['mode'])  ? $_GET['mode']  : 'signin';

$oldSignin = $_SESSION['old_signin'] ?? [];
$oldSignup = $_SESSION['old_signup'] ?? [];
unset($_SESSION['old_signin'], $_SESSION['old_signup']);

$signinEmail  = htmlspecialchars($oldSignin['email'] ?? '');
$signupRole   = ($oldSignup['role'] ?? 'buyer') === 'agent' ? 'agent' : 'buyer';
$firstNameVal = htmlspecialchars($oldSignup['firstName'] ?? '');
$lastNameVal  = htmlspecialchars($oldSignup['lastName'] ?? '');
$signupEmail  = htmlspecialchars($oldSignup['email'] ?? '');
$licenseVal   = htmlspecialchars($oldSignup['license'] ?? '');
$expiryVal    = htmlspecialchars($oldSignup['licenseExpiry'] ?? '');
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estata — Sign In</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=DM+Sans:wght@300;400;500&display=swap" rel="stylesheet">
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link rel="stylesheet" href="loginstyle.css">
    <script src="loginpages.js" defer></script>
</head>
<body>

    <!-- LEFT PANEL -->
    <div class="left-panel">
        <a href = "homepage.php" style="text-decoration: none; color: inherit;cursor: pointer;" class="brand-mark">
            <div class="monogram" style = "font-family: 'Playfair Display', serif;">E</div>
            <span class="brand-name">ESTATA</span>
</a>
        <div class="hero-eyebrow">Property Manager</div>
        <h1 class="hero-heading">Every property,<br><em>perfectly</em><br>managed.</h1>
        <p class="hero-body">A unified workspace for listings, buyer leads, and scheduled viewings — built for the modern real estate professional.</p>
    </div>

    <!-- RIGHT PANEL -->
    <div class="right-panel">

        <!-- ─── SIGN IN FORM ─── -->
        <div class="form-wrap" id="signInForm" style="<?php echo ($mode === 'signup') ? 'display:none;' : 'display:flex;'; ?>">
            <div class="form-heading">
                <div class="gold-rule"></div>
                <h2>Welcome back</h2>
                <p>Sign in to access your dashboard</p>
            </div>

            <?php if ($error && $mode === 'signin'): ?>
                <div class="server-error show"><?= $error ?></div>
            <?php endif ?>

            <form method="POST" action="register.php" novalidate>
                <div class="field">
                    <label>Email Address</label>
                    <input type="email" name="email" id="emailInput"
                           placeholder="name@estata.com" autocomplete="email"
                           value="<?= $signinEmail ?>" required>
                    <div class="error-msg" id="emailError">Please enter a valid email address.</div>
                </div>

                <div class="pw-field">
                    <div class="field-row">
                        <label>Password</label>
                        <a href="#" class="forgot-link" onclick="openForgot(event)">Forgot password?</a>
                    </div>
                    <input type="password" name="password" id="passInput"
                           placeholder="••••••••" autocomplete="current-password" required>
                    <div class="error-msg" id="passError">Incorrect email or password.</div>
                </div>

                <div class="remember-row">
                    <input type="checkbox" id="rememberMe">
                    <label for="rememberMe">Keep me signed in</label>
                </div>

                <button type="submit" name="signIn" class="sign-in-btn" id="loginBtn">Sign In</button>
            </form>

            <div class="login-footer">
                <p>No account yet? <button type="button" onclick="showSignUp()">Register</button></p>
            </div>
        </div>

        <!-- ─── SIGN UP FORM ─── -->
        <div class="form-wrap" id="signUpForm" style="<?php echo ($mode === 'signup') ? 'display:flex;' : 'display:none;'; ?>">
            <div class="form-heading">
                <div class="gold-rule"></div>
                <h2>Create Account</h2>
            </div>

            <?php if ($error && $mode === 'signup'): ?>
                <div class="server-error show"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST" action="register.php" enctype="multipart/form-data" novalidate>

                <!-- Role selector -->
                <div class="field">
                    <label>Account Type</label>
                    <div class="role-toggle">
                        <label class="role-option">
                            <input type="radio" name="role" value="buyer" <?= $signupRole === 'buyer' ? 'checked' : '' ?>>
                            <span><i class='bx bxs-shield-alt-2'></i> Buyer</span>
                        </label>
                        
                        <label class="role-option">
                            <input type="radio" name="role" value="agent" <?= $signupRole === 'agent' ? 'checked' : '' ?>>
                            <span><i class='bx bxs-user-badge'></i> Agent</span>
                        </label>
                    </div>
                </div>

                <div id = "buyerField"> 
                <div class="name-row">
                    <div class="field">
                        <label>First Name</label>
                        <input type="text" name="firstName" placeholder="Jane" value="<?= $firstNameVal ?>" required>
                    </div>
                    <div class="field">
                        <label>Last Name</label>
                        <input type="text" name="lastName" placeholder="Doe" value="<?= $lastNameVal ?>" required>
                    </div>
                </div>

                <div class="field">
                    <label>Email Address</label>
                    <input type="email" name="email" placeholder="name@estata.com" value="<?= $signupEmail ?>" required>
                </div>

                <div class="field">
                <label>Password</label>
                <input type="password" name="password" id="signUpPassInput" placeholder="••••••••" required>
                    
                <!-- Add this error container -->
                <div class="error-msg" id="signUpPassError">
                    Password must be at least 8 characters, include an uppercase letter, and a special character.
                </div>
                </div>

                <div class="field">
                <label>Confirm Password</label>
                <input type="password" name="confirmPassword" id="signUpConfirmPassInput" placeholder="••••••••" required>

                <div class="error-msg" id="signUpConfirmPassError">
                    Passwords do not match.
                </div>
                </div>
                </div>

                <div id="agentFields">
                <div class="field" id="licenseField">
                    <label>License No.</label>
                    <input type="text" name="license" id="licenseInput" placeholder="102AA" value="<?= $licenseVal ?>">
                </div>

                <div class="field">
                    <label>License Expiry</label>
                    <input type="date" id="licenseExpiry" name="licenseExpiry" value="<?= $expiryVal ?>">
                </div>

                <div class="photo-section">
                    <div class="field">
                        <label>License Requirement</label>
                        <span id="fileStatus" class="photo-count-label">No file selected</span>
                    </div>

                    <div id="filePreview"></div>

                    <label id="uploadZone" class="upload-zone">
                        <input
                            type="file"
                            id="requirementInput"
                            name="requirement"
                            accept=".jpg,.jpeg,.png,.pdf"
                            required
                            hidden
                        >

                        <div class="upload-icon">
                            <i class='bx bx-upload'></i>
                        </div>

                        <p class="upload-text">
                            Drag & drop or
                            <span class="upload-link">browse files</span>
                        </p>

                        <p class="upload-hint">
                            JPG, PNG or PDF
                        </p>
                    </label>
                </div>
                </div>
                <button type="submit" name="signUp" class="sign-in-btn">Create Account</button>
            </form>

            <div class="login-footer">
                <button type="button" onclick="showSignIn()">← Back to Login</button>
            </div>
        </div>

    </div>

    <div class="modal-overlay" id="forgotOverlay">
    <div class="forgot-modal">
        <div class="form-heading">
            <div class="gold-rule"></div>
            <h2>Reset Password</h2>
            <p>Enter your email to get started</p>
        </div>

        <!-- Step 1: Email -->
        <div id="forgotStep1">
            <div class="field">
                <label>Email Address</label>
                <input type="email" id="forgotEmail" placeholder="name@estata.com">
                <div class="error-msg" id="forgotEmailError">No account found with that email.</div>
            </div>
            <button class="sign-in-btn" onclick="submitForgotEmail()">Continue</button>
        </div>

        <!-- Step 2: Verification -->
        <div id="forgotStep2" style="display:none;">

    <div class="success-banner" id="verifySentMessage">
        Verification code sent to your email.
    </div>

    <div class="field">
        <label>Verification Code</label>
        <input type="text" id="verifyCode" placeholder="Enter 4-digit code">

        <div class="error-msg" id="verifyError">
            Invalid verification code.
        </div>
    </div>

    <button class="sign-in-btn" onclick="verifyCode()">
        Verify
    </button>

</div>


<!-- Step 3: New Password -->
<div id="forgotStep3" style="display:none;">
    <div class="field">
        <label>New Password</label>
        <input type="password" id="forgotNewPass" placeholder="••••••••">
    </div>

    <div class="field">
        <label>Confirm Password</label>
        <input type="password" id="forgotConfirmPass" placeholder="••••••••">

        <div class="error-msg" id="forgotPassError">
            Passwords do not match.
        </div>
    </div>

    <button class="sign-in-btn" onclick="submitNewPassword()">
        Save Password
    </button>
</div>


<!-- Step 4: Success -->
<div id="forgotStep4" style="display:none;">
    <div class="success-banner">
        Password updated. You can now sign in.
    </div>

    <button class="sign-in-btn" onclick="closeForgot()">
        Back to Sign In
    </button>
</div>
    </div>
</div>
</body>
</html>