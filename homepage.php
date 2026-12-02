<?php
session_start();
include("connectDatabase.php");

$result = mysqli_query($conn,
    "SELECT * FROM property_listings WHERE status = 'Available' ORDER BY id DESC LIMIT 6"
);

// Real, server-side login check — replaces the old sessionStorage trick.
$isLoggedIn = isset($_SESSION['userId']);

// Where a logged-in user's buttons should actually take them.
$viewLink = '#';
if ($isLoggedIn) {
    switch ($_SESSION['role'] ?? '') {
        case 'buyer': $viewLink = 'buyerView.php'; break;
        case 'agent': $viewLink = 'agentView.php'; break;
        case 'admin': $viewLink = 'index.php';     break;
    }
}

$gateError = isset($_GET['error']) ? htmlspecialchars($_GET['error']) : '';
$forceGate = isset($_GET['gate']); // set by register.php when a homepage login attempt fails
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Estata — Luxury Real Estate</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="homepage.css">
</head>
<body<?= ($forceGate && !$isLoggedIn) ? ' class="scroll-lock"' : '' ?>>

<!-- NAV -->
<nav id="mainNav">
    <a class="nav-brand" href="#">
        <div class="monogram">E</div>
        <span class="brand-name">Estata</span>
    </a>
    <div class="nav-links">
    <a href="#features">Features</a>
    <a href="#listings">Listings</a>
    <?php if (!$isLoggedIn): ?>
        <a href="#" onclick="showGate(event)">Sign In</a>
        <a href="buyerView.php" class="nav-cta nav-cta-buyer">Make a Listing</a>
    <?php else: ?>
        <a href="<?= htmlspecialchars($viewLink) ?>" class="nav-cta nav-cta-buyer">
            Welcome, <?= htmlspecialchars($_SESSION['firstName'] ?? '') ?>
        </a>
    <?php endif; ?>
</div>
</nav>

<!-- HERO -->
<section class="hero" id="top">
    <div class="hero-bg"></div>
    <div class="hero-accent"></div>
    <div class="hero-accent-2"></div>
    <div class="hero-content">
        <div class="hero-eyebrow">Premium Real Estate</div>
        <h1>Find your place<br>in the <em>finest</em><br>addresses.</h1>
        <p class="hero-sub">
            Estata connects discerning buyers with exceptional properties across the Philippines. Curated listings with expert agents.
        </p>
        <div class="hero-actions">
            <a href="#listings" class="btn-primary">Browse Listings</a>
        </div>
        <div class="hero-stats">
            <div>
                <div class="stat-val">340+</div>
                <div class="stat-label">Active Listings</div>
            </div>
            <div>
                <div class="stat-val">92</div>
                <div class="stat-label">Expert Agents</div>
            </div>
            <div>
                <div class="stat-val">₱18B+</div>
                <div class="stat-label">Total Portfolio</div>
            </div>
        </div>
    </div>
</section>

<!-- LISTINGS PREVIEW -->
<section class="listings-section" id="listings" style="padding-top:80px;">
    <div class="listings-header">
        <div>
            <div class="section-eyebrow">Featured Listings</div>
            <h2 class="section-title">Handpicked properties<br>this month.</h2>
        </div>
        <a href="<?= $isLoggedIn ? htmlspecialchars($viewLink) : '#' ?>" class="btn-ghost"<?= $isLoggedIn ? '' : ' onclick="triggerGate(event)"' ?>>View all listings →</a>
    </div>
    <div class="listings-grid">

        <?php while ($row = mysqli_fetch_assoc($result)) {

            // `photos` is stored as a JSON-encoded array of image paths
            // (same format used in agentView.php / buyerView.php), e.g.
            // ["uploads/abc.jpg","uploads/def.jpg"] — so it must be
            // decoded before use, not dumped straight into an <img src>.
            $photoList = [];
            if (!empty($row['photos'])) {
                $decoded = json_decode($row['photos'], true);
                if (is_array($decoded)) {
                    $photoList = $decoded;
                } else {
                    // Fallback in case an older row stored a plain path
                    // instead of a JSON array.
                    $photoList = [$row['photos']];
                }
            }
            $coverPhoto = $photoList[0] ?? null;
        ?>
        <div class="listing-card" onclick="<?= $isLoggedIn ? "window.location.href='" . htmlspecialchars($viewLink) . "'" : 'triggerGate(event)' ?>">
            <div class="listing-photo">
                <?php if ($coverPhoto) { ?>
                    <img src="<?php echo htmlspecialchars($coverPhoto); ?>" alt="Property photo" style="width:100%;height:100%;object-fit:cover;position:absolute;inset:0;">
                <?php } ?>
                <span class="listing-badge gold">Featured</span>
            </div>
            <div class="listing-body">
                <div class="listing-price">₱<?php echo number_format($row['price']); ?></div>
                <div class="listing-address"><?php echo htmlspecialchars($row['address']); ?></div>
                <div class="listing-specs">
                    <span class="listing-spec"><strong><?php echo htmlspecialchars($row['specs']); ?></strong></span>
                    <span class="listing-spec"><?php echo htmlspecialchars($row['location']); ?></span>
                </div>
            </div>
        </div>
        <?php } ?>

    </div>
</section>

<!-- FEATURES -->
<section class="features-section" id="features">
    <div class="section-eyebrow">Why Estata</div>
    <h2 class="section-title">Built for the way<br>premium deals move.</h2>
    <div class="features-grid">
        <div class="feature-card">
            <div class="feature-icon">⊞</div>
            <div class="feature-title">Curated Property Grid</div>
            <div class="feature-body">Every listing is photographed and recorded. Filter by status, price band, dimensions, or location using the search bar in seconds.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon">◎</div>
            <div class="feature-title">Buyer Lead Matching</div>
            <div class="feature-body">Smart matching surfaces the right buyers for each listing based on budget.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon">◷</div>
            <div class="feature-title">Scheduling Viewings</div>
            <div class="feature-body">Confirm scheduled viewings from the agent with built-in conflict prevention. No past-date scheduling, no double-booking.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon">◈</div>
            <div class="feature-title">Offer Tracking</div>
            <div class="feature-body">Log, compare, and negotiate offers within one dashboard. Status updates flow in real time for all parties.</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon">◑</div>
            <div class="feature-title">Analytics & Reports</div>
            <div class="feature-body">Live charts on property status, offer conversion, and lead priority</div>
        </div>
        <div class="feature-card">
            <div class="feature-icon">◉</div>
            <div class="feature-title">User Portals</div>
            <div class="feature-body">Dedicated workspace for all 3 types of users with full access to properties, leads for agents, showings, offers, and performance data.</div>
        </div>
    </div>
</section>

<!-- TESTIMONIALS -->
<section class="testimonials-section">
    <div class="section-eyebrow">Client Stories</div>
    <h2 class="section-title">Trusted by buyers<br>across the Philippines.</h2>
    <div class="testimonials-grid">
        <div class="testimonial">
            <div class="testimonial-quote">"Our agent found us the perfect unit in BGC within two weeks. The platform made every step — viewings, offers, paperwork — completely transparent."</div>
            <div class="testimonial-author">
                <div class="t-avatar">MR</div>
                <div>
                    <div class="t-name">Miguel Reyes</div>
                    <div class="t-role">Buyer, Taguig</div>
                </div>
            </div>
        </div>
        <div class="testimonial">
            <div class="testimonial-quote">"I've worked with other platforms, but nothing compares to the quality of listings and agent responsiveness here. Closed in 3 weeks flat."</div>
            <div class="testimonial-author">
                <div class="t-avatar">AL</div>
                <div>
                    <div class="t-name">Andrea Lim</div>
                    <div class="t-role">Buyer, Makati</div>
                </div>
            </div>
        </div>
        <div class="testimonial">
            <div class="testimonial-quote">"The analytics dashboard alone saved us hours every week. Our entire team uses Estata now — it's become indispensable."</div>
            <div class="testimonial-author">
                <div class="t-avatar">JC</div>
                <div>
                    <div class="t-name">Jonas Cruz</div>
                    <div class="t-role">Senior Agent, Quezon City</div>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="cta-strip" id="contact">
    <h2>Ready to find your next <em>exceptional</em> address?</h2>
    <a href="<?= $isLoggedIn ? htmlspecialchars($viewLink) : '#' ?>" class="btn-primary"<?= $isLoggedIn ? '' : ' onclick="triggerGate(event)"' ?> style="white-space:nowrap;flex-shrink:0;">Get Started Today</a>
</div>

<!-- FOOTER -->
<footer>
    <div class="footer-col">
        <div class="footer-brand">
            <div class="monogram">E</div>
            <span class="brand-name">ESTATA</span>
            </div>
            <p>Premium real estate brokerage connecting discerning buyers with the finest properties across the Philippines. Curated listings with expert agents.</p>
    </div>

    <div class="footer-col">
        <h4>Contact</h4>
        <p>670 Capital Mitras<br>Mamanuca Islands, Fiji</p>
        <p>+63 966 832 8675</p>
        <p>estata.contact@gmail.com</p>
    </div>

    <div class="footer-col">
        <h4>Navigation</h4>
        <div class="footer-links">
            <a href="#features">Features</a>
            <a href="#listings">Listings</a>
        </div>
    </div>

    <div class="footer-col">
        <h4>Account</h4>
        <div class="footer-links">
            <a href="<?= $isLoggedIn ? htmlspecialchars($viewLink) : 'loginpage.php' ?>">
                <?= $isLoggedIn ? 'My Dashboard' : 'Agent Portal' ?>
            </a>
            <a href="#">Privacy Policy</a>
            <a href="#">Terms of Service</a>
        </div>
    </div>

    <div class="footer-copy">
        © 2026 Estata Real Estate Group. All rights reserved.
    </div>
</footer>

<?php if (!$isLoggedIn): ?>
<!-- LOGIN GATE — last in DOM so overlay covers everything above -->
<div class="login-gate<?= $forceGate ? ' visible' : '' ?>" id="loginGate">
    <div class="login-card">
        <button class="close-gate" onclick="closeGate(event)" title="Close">✕</button>
        <div class="login-monogram">E</div>
        <div class="gold-rule"></div>
        <h2>Sign in to continue</h2>
        <p>Full listing details and property data are available to registered members and agents.</p>

        <?php if ($gateError): ?>
            <div id="gate-error" style="display:block;background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c;font-size:.84rem;padding:9px 12px;border-radius:3px;margin-bottom:14px;text-align:left;font-family:'DM Sans',sans-serif;"><?= $gateError ?></div>
        <?php else: ?>
            <div id="gate-error" style="display:none;background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c;font-size:.84rem;padding:9px 12px;border-radius:3px;margin-bottom:14px;text-align:left;font-family:'DM Sans',sans-serif;"></div>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <input type="hidden" name="returnTo" value="homepage">
            <div class="form-field">
                <label for="gate-email">Email Address</label>
                <input type="email" id="gate-email" name="email"
                       placeholder="name@estata.com"
                       autocomplete="email" required>
            </div>
            <div class="form-field">
                <label for="gate-password">Password</label>
                <input type="password" id="gate-password" name="password"
                       placeholder="Enter your password"
                       autocomplete="current-password" required>
            </div>
            <button type="submit" name="signIn" class="login-btn" id="gate-submit-btn">Sign In</button>
        </form>

        <div class="login-footer">
            Don't have an account? <a href="loginpage.php" style="color:var(--gold);text-decoration:none;font-weight:500;">Sign Up</a>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
// ── State ──
// isLoggedIn comes straight from PHP's real session check, not a
// client-side flag that anyone could fake by setting sessionStorage.
let gateShown    = <?= ($forceGate && !$isLoggedIn) ? 'true' : 'false' ?>;
const isLoggedIn = <?= $isLoggedIn ? 'true' : 'false' ?>;

// ── Nav scroll shadow only — no more scroll-triggered gate ──
const nav = document.getElementById("mainNav");
window.addEventListener("scroll", () => {
    nav.classList.toggle("scrolled", window.scrollY > 20);
});

// ── Show gate modal — only called from explicit button/link clicks ──
function showGate(e) {
    if (e) e.preventDefault();
    if (isLoggedIn) return;
    gateShown = true;
    const gate = document.getElementById("loginGate");
    gate.classList.add("visible");
    document.body.classList.add("scroll-lock");
}

function triggerGate(e) {
    showGate(e);
}

function closeGate(e) {
    if (e) e.preventDefault();
    gateShown = false;
    const gate = document.getElementById("loginGate");
    gate.classList.remove("visible");
    document.body.classList.remove("scroll-lock");
}

document.addEventListener("keydown", e => {
    if (e.key === "Escape" && gateShown && !isLoggedIn) closeGate();
});
</script>
</body>
</html>