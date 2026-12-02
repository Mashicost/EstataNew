<?php
session_start();

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: loginpage.php");
    exit();
}

if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    header("Location: loginpage.php");
    exit();
}

$buyerName = trim($_SESSION['firstName'] . ' ' . $_SESSION['lastName']);
$buyerEmail = $_SESSION['email'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Estata — Buyer Portal</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="BuyerCSS.css">
<script>
    const buyerName = <?= json_encode($buyerName) ?>;
    const buyerEmail = <?= json_encode($buyerEmail) ?>;
</script>
<script src = "buyer.js"defer></script>
<style>
    .drawer-photo-strip {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 16px;
        background: var(--parchment, #f6f3ee);
        border-bottom: 1px solid rgba(0,0,0,0.06);
    }
    .strip-thumbnails {
        flex: 1;
        display: flex;
        gap: 8px;
        overflow-x: auto;
        scrollbar-width: thin;
    }
    .strip-thumb {
        width: 56px;
        height: 56px;
        object-fit: cover;
        border-radius: 6px;
        cursor: pointer;
        flex-shrink: 0;
        opacity: 0.6;
        border: 2px solid transparent;
        transition: opacity 0.15s, border-color 0.15s;
    }
    .strip-thumb:hover { opacity: 0.85; }
    .strip-thumb.active {
        opacity: 1;
        border-color: var(--charcoal, #2b2b2b);
    }
    .strip-nav {
        flex-shrink: 0;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        border: none;
        background: white;
        cursor: pointer;
        font-size: 1rem;
        line-height: 1;
        box-shadow: 0 1px 3px rgba(0,0,0,0.15);
    }
    .strip-nav:hover { background: var(--charcoal, #2b2b2b); color: white; }
</style>
</head>
<body>

<aside class="sidebar">
    <div class="sidebar-top">
        <a href = "homepage.php" class="brand" style="text-decoration: none; color: inherit;cursor: pointer;">
            <div class="monogram">E</div>
            <span class="brand-name">ESTATA</span>
</a>
        <div class="buyer-badge">Buyer Portal</div>
        <nav class="nav-menu">
            <div class="nav-label">My Workspace</div>
            <ul>
                <li class="nav-item active" data-view="listings">
                    <span class="nav-icon">⊞</span><span>Listings</span>
                </li>
                <li class="nav-item" data-view="my-offers">
                    <span class="nav-icon">◈</span><span>My Offers</span>
                </li>
                <li class="nav-item" data-view="viewings">
                    <span class="nav-icon">◷</span><span>Viewings</span>
                </li>
                <li class="nav-item" data-view="profile">
                    <span class="nav-icon">✎</span><span>Profile</span>
                </li>
            </ul>
        </nav>
    </div>
    <div class="sidebar-footer">
        <div class="buyer-card">

            <div class="buyer-info">
                <span class="buyer-name"><?= htmlspecialchars($buyerName) ?></span>
                <span class="buyer-role">Registered Buyer</span>
            </div>
        </div>
        <a href="buyerView.php?logout=1" class="logout-link">Sign out →</a>
    </div>
</aside>

<main class="main">
    <header class="topbar">
        <div>
            <p class="breadcrumb">Buyer Portal / <span id="breadcrumbSpan">Listings</span></p>
            <h1 class="page-title" id="pageTitle">Available Listings</h1>
        </div>
        <div class="topbar-right">
            <div class="search-wrap">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <input type="text" id="mainSearch" placeholder="Search listings…">
            </div>
        </div>
    </header>

    <div class="workspace">

        <!-- LISTINGS VIEW -->
        <div class="view active" id="view-listings">
            <div class="profile-banner" id="listingsProfileBanner" style="display:none;">
                <span>⚠</span>
                <p>Your profile is incomplete. <a href="#" id="listingsProfileLink">Complete it</a> to start making offers.</p>
            </div>
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">Available Properties</span>
                    <span class="section-count" id="listingCount">0 properties</span>
                </div>
                <div class="filter-tabs">
                    <button class="ftab active" data-filter="all">All</button>
                    <button class="ftab" data-filter="Available">Available</button>
                    <button class="ftab" data-filter="Under Renovation">Under Renovation</button>
                </div>
            </div>
            <div class="property-grid" id="propertyGrid"></div>
        </div>

        <!-- MY OFFERS VIEW -->
        <div class="view" id="view-my-offers">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">My Submitted Offers</span>
                    <span class="section-count" id="offerCount">0 offers</span>
                </div>
            </div>
            <div class="offers-list" id="myOffersList"></div>
        </div>

        <!-- VIEWINGS VIEW -->
        <div class="view" id="view-viewings">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">My Scheduled Viewings</span>
                    <span class="section-count" id="viewingCount">0 viewings</span>
                </div>
            </div>
            <div class="offers-list" id="myViewingsList"></div>
        </div>

        <!-- PROFILE VIEW -->
        <div class="view" id="view-profile">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">My Profile</span>
                </div>
            </div>

            <div class="profile-banner" id="profileBanner" style="display:none;">
                <span>⚠</span>
                <p>Fill out every field below and save to unlock the ability to make offers.</p>
            </div>

            <div class="profile-card">
                <div class="form-grid">
                    <div class="form-field">
                        <label>First Name</label>
                        <input type="text" id="p-firstName" disabled>
                    </div>
                    <div class="form-field">
                        <label>Last Name</label>
                        <input type="text" id="p-lastName" disabled>
                    </div>
                    <div class="form-field full">
                        <label>Email</label>
                        <input type="text" id="p-email" disabled>
                    </div>
                    <div class="form-field">
                        <label>Phone / Contact Number</label>
                        <input type="text" id="p-contact" placeholder="e.g. 0917-------" maxlength="11" inputmode="numeric" pattern="0\d{10}">
                    </div>
                    <div class="form-field">
                        <label>Budget (₱)</label>
                        <input type="number" id="p-budget" placeholder="0">
                    </div>
                    <div class="form-field full">
                        <label>Property Interest</label>
                        <input type="text" id="p-interest" placeholder="e.g. Condo, House &amp; Lot, Lot Only">
                    </div>
                    <div class="form-field">
                        <label>Preferred Neighborhood</label>
                        <select id="p-neighborhood">
                            <option value="">Select a city or municipality</option>
                            <option value="Consolacion">Consolacion</option>
                            <option value="Liloan">Liloan</option>
                            <option value="Compostela">Compostela</option>
                            <option value="Mandaue City">Mandaue City</option>
                            <option value="Cebu City">Cebu City</option>
                            <option value="Talisay City">Talisay City</option>
                        </select>
                    </div>
                </div>
                <div class="profile-actions">
                    <button class="btn-primary" id="saveProfile">Save Profile</button>
                </div>
            </div>
        </div>

    </div>
</main>

<!-- PROPERTY DETAIL DRAWER -->
<div class="detail-panel" id="detailPanel">
    <div class="detail-drawer" id="detailDrawer">
        <div class="drawer-photo" id="drawerPhoto">
            <span>🏠</span>
            <button class="drawer-close" id="drawerClose">✕</button>
        </div>

        <div class="drawer-photo-strip" id="drawerPhotoStrip" style="display:none;">
            <button class="strip-nav" id="stripPrev">‹</button>
            <div class="strip-thumbnails" id="stripThumbs"></div>
            <button class="strip-nav" id="stripNext">›</button>
        </div>

        <div class="drawer-body">
            <div class="drawer-price" id="drawerPrice"></div>
            <div class="drawer-address" id="drawerAddress"></div>
            <div class="drawer-specs" id="drawerSpecs"></div>
        </div>
        <div class="drawer-actions">
            <button class="btn-full dark" id="drawerOffer">Submit an Offer</button>
        </div>
    </div>
</div>

<!-- OFFER DETAIL DRAWER -->
<div class="detail-panel" id="offerDetailPanel">
    <div class="detail-drawer">
        <div class="drawer-photo" style="background:var(--parchment);justify-content:center;flex-direction:column;gap:8px;">
            <button class="drawer-close" onclick="closeOfferDetail()" style="position:absolute;top:12px;right:12px;">✕</button>
            <div style="font-size:2rem;opacity:0.25;">◈</div>
            <div id="offerDetailStatus"></div>
        </div>
        <div class="drawer-body">
            <div class="drawer-price" id="offerDetailAmount"></div>
            <div class="drawer-address" id="offerDetailProp"></div>
            <div style="margin-top:20px;">
                <div style="font-size:0.65rem;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:var(--text-muted);margin-bottom:8px;">Message to Agent</div>
                <p id="offerDetailNote" style="font-size:0.88rem;line-height:1.65;color:var(--text);"></p>
            </div>
        </div>
        <div class="drawer-actions">
            <button class="btn-full dark" onclick="closeOfferDetail()">Close</button>
        </div>
    </div>
</div>

<!-- MODAL: Submit Offer -->
<div class="modal-overlay" id="offerModal">
    <div class="modal">
        <div class="modal-head">
            <div><div class="gold-rule"></div><h3>Submit an Offer</h3></div>
            <button class="close-btn" data-close="offerModal">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-grid">
                <div class="form-field full">
                    <label>Property</label>
                    <select id="o-property"></select>
                </div>
                <div class="form-field full">
                    <label>Offer Amount (₱)</label>
                    <input type="number" id="o-amount" placeholder="0">
                </div>
                <div class="form-field full">
                    <label>Message to Agent <span style="font-weight:400;color:var(--text-muted)">(optional)</span></label>
                    <textarea id="o-note" rows="3" placeholder="Any notes or conditions…"></textarea>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn-ghost" data-close="offerModal">Cancel</button>
            <button class="btn-primary" id="saveOffer">Submit Offer</button>
        </div>
    </div>
</div>

<!-- TOAST -->
<div class="toast" id="toast">
    <div class="toast-dot"></div>
    <span id="toastMsg"></span>
</div>
</body>
</html>