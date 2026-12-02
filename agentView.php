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

$agentName = trim($_SESSION['firstName'] . ' ' . $_SESSION['lastName']);
$agentEmail = $_SESSION['email'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estata — Agent Portal</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="agent.css">
    <script src="agenting.js" defer></script>
</head>
<body>


<aside class="sidebar">
    <div class="sidebar-top">
        <a href = "homepage.php" style="text-decoration: none; color: inherit;cursor: pointer;" class="brand">
            <div class="monogram">E</div>
            <span class="brand-name">ESTATA</span>
        </a>
        <div class="agent-badge">Agent Portal</div>
        <nav class="nav-menu">
            <div class="nav-label">My Workspace</div>
            <ul>
                <li class="nav-item" data-view="reports">
                    <span class="nav-icon">◑</span><span>Reports</span>
                </li>
                <li class="nav-item active" data-view="properties">
                    <span class="nav-icon">⊞</span><span>Properties</span>
                </li>
                <li class="nav-item" data-view="leads">
                    <span class="nav-icon">◎</span><span>Leads</span>
                </li>
                <li class="nav-item" data-view="showings">
                    <span class="nav-icon">◷</span><span>Viewings</span>
                </li>
                <li class="nav-item" data-view="offers">
                    <span class="nav-icon">◈</span><span>Offers</span>
                </li>
            </ul>
        </nav>
    </div>
    <div class="sidebar-footer">
        <div class="agent-card">
            <div class="agent-avatar">RM</div>
            <div class="agent-info">
                <span class="agent-name"></span>
                <span class="agent-role">Licensed Agent</span>
            </div>
        </div>
        <a href="logout.php" class="logout-link">Sign out →</a>
    </div>
</aside>


<main class="main">
    <header class="topbar">
        <div>
            <p class="breadcrumb">Agent Portal / <span id="breadcrumbSpan">Properties</span></p>
            <h1 class="page-title" id="pageTitle">Available Properties</h1>
        </div>
        <div class="topbar-right">
            <div class="search-wrap">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                <input type="text" id="mainSearch" placeholder="Search…">
            </div>
        </div>
    </header>

    <div class="workspace">

        
        <div class="view active" id="view-properties">
            <div class="view-header">
    <h2>My Properties</h2>
    <button class="btn-primary" id="addPropertyBtn">+ Add New Property</button>
</div>
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">Listings</span>
                    <span class="section-count" id="propCount">0 properties</span>
                </div>
                <div class="filter-tabs">
                    <button class="ftab active" data-filter="all">All</button>
                    <button class="ftab" data-filter="Available">Available</button>
                    <button class="ftab" data-filter="Under Renovation">Under Renovation</button>
                </div>
            </div>
            <div class="property-grid" id="propertyGrid"></div>
        </div>

        
        <div class="view" id="view-leads">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">Buyer Leads</span>
                    <span class="section-count" id="leadCount">0 leads</span>
                </div>
            
            </div>
            <div class="leads-layout" id="leadsGrid"></div>
        </div>

        <div class="view" id="view-showings">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">Scheduled Viewings</span>
                    <span class="section-count" id="showingCount">0 viewings</span>
                </div>
                <button class="ftab" id="openAddShowingBtn" style="background:var(--charcoal);color:white;border-color:var(--charcoal);">+ Schedule Viewing</button>
            </div>
            <div class="showings-list" id="showingsList"></div>
        </div>
      
        <div class="view" id="view-offers">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">Submitted Offers</span>
                    <span class="section-count" id="offerCount">0 offers</span>
                </div>
            </div>
            <div class="offers-list" id="offersList"></div>
        </div>

        
        <div class="view" id="view-reports">
            <div class="section-header">
                <div style="display:flex;align-items:center;gap:12px;">
                    <span class="section-title">Reports & Analytics</span>
                </div>
            </div>
            <div id="reportsView"></div>
        </div>

    </div>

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
            <div class="drawer-section-title">Matching Buyers</div>
            <div class="matching-leads-list" id="matchingLeads"></div>
        </div>
        <div class="drawer-actions">
            <button class="btn-full dark" id="drawerSchedule">Schedule a Viewing</button>
            <button class="btn-full outline" id="drawerOffer">Log an Offer</button>
            <div id="detailActions"></div>
        </div>
    </div>
</div>


<div class="modal-overlay" id="showingModal">
    <div class="modal">
        <div class="modal-head">
            <div><div class="gold-rule"></div><h3>Schedule a Viewing</h3></div>
            <button class="close-btn" data-close="showingModal">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-grid">
                <div class="form-field full">
                    <label>Property</label>
                    <select id="s-property"></select>
                </div>
                <div class="form-field full">
                    <label>Lead / Client</label>
                    <select id="s-lead"></select>
                </div>
                <div class="form-field full">
                    <label>Date & Time</label>
                    <input type="datetime-local" id="s-datetime">
                </div>
                <div class="form-field full">
                    <label>Status</label>
                    <select id="s-status">
                        <option>Pending</option>
                        <option>Confirmed</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn-ghost" data-close="showingModal">Cancel</button>
            <button class="btn-primary" id="saveShowing">Save Viewing</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="offerModal">
    <div class="modal">
        <div class="modal-head">
            <div><div class="gold-rule"></div><h3>Log an Offer</h3></div>
            <button class="close-btn" data-close="offerModal">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-grid">
                <div class="form-field full">
                    <label>Property</label>
                    <select id="o-property"></select>
                </div>
                <div class="form-field full">
                    <label>Buyer Name</label>
                    <select id="o-buyer"></select>
                </div>
                <div class="form-field full">
                    <label>Offer Amount (₱)</label>
                    <input type="number" id="o-amount" placeholder="0">
                </div>
                <div class="form-field full">
                    <label>Status</label>
                    <select id="o-status">
                        <option>Received</option>
                        <option>Negotiating</option>
                        <option>Accepted</option>
                        <option>Rejected</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn-ghost" data-close="offerModal">Cancel</button>
            <button class="btn-primary" id="saveOffer">Save Offer</button>
        </div>
    </div>
</div>

<div class="modal-overlay" id="propertyModal">
    <div class="modal">
        <div class="modal-head">
            <div>
                <div class="gold-rule"></div>
                <h3 id="propertyModalTitle">Add New Property Listing</h3>
            </div>
            <button class="close-btn" data-close="propertyModal">✕</button>
        </div>
        <form id="propertyForm" enctype="multipart/form-data">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-field">
                        <label>Address</label>
                        <input type="text" name="address" required placeholder="e.g. Unit 402, Tower A">
                    </div>
                    <div class="form-field">
                    <label>Location / City</label>
                    <select name="location" required>
                        <option value="">Select a city or municipality</option>
                        <option value="Consolacion">Consolacion</option>
                        <option value="Liloan">Liloan</option>
                        <option value="Compostela">Compostela</option>
                        <option value="Mandaue City">Mandaue City</option>
                        <option value="Cebu City">Cebu City</option>
                        <option value="Talisay City">Talisay City</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label>Price (₱)</label>
                        <input type="number" name="price" required placeholder="0.00">
                    </div>
                    <div class="form-field">
                        <label>Dimensions</label>
                        <input type="text" name="dimensions" required placeholder="e.g. 85 sqm">
                    </div>
                    <div class="form-field">
                        <label>Specs (Beds/Baths)</label>
                        <input type="text" name="specs" required placeholder="e.g. 2 BR, 2 BA">
                    </div>
                  <div class="form-field">
                    <label>Status</label>
                    <select name="status">
                        <option value="Available">Available</option>
                        <option value="Under Renovation">Under Renovation</option>
                        <option value="Sold">Sold</option>
                        <option value="Withdrawn">Withdrawn</option>
                    </select>
                </div>
                    <div class="form-field form-span2">
                <label>Property Photos</label>
                <span id="fileStatus" class="photo-count-label">No file selected</span>

                <div id="filePreview" class="photo-preview-grid"></div>

                <label id="uploadZone" class="upload-zone">
                    <input type="file" id="photoInput" name="photos[]" accept=".jpg,.jpeg,.png,.webp" multiple hidden="">

                    <div class="upload-icon">
                        <i class="bx bx-upload"></i>
                    </div>

                    <p class="upload-text">
                        Drag &amp; drop or
                        <span class="upload-link">browse files</span>
                    </p>

                    <p class="upload-hint">
                        JPG, PNG or WEBP (Select multiple)
                    </p>
                </label>
            </div>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn-ghost" data-close="propertyModal">Cancel</button>
                <button type="submit" class="btn-primary" id="propertySubmitBtn">Save Property</button>
            </div>
        </form>
    </div>
</div>


<div class="toast" id="toast">
    <div class="toast-dot"></div>
    <span id="toastMsg"></span>
</div>

<div class="lightbox-overlay" id="lightboxOverlay">
    <button class="lightbox-close" id="lightboxClose">✕</button>
    <button class="lightbox-nav lightbox-prev" id="lightboxPrev">‹</button>
    <img id="lightboxImg" src="" alt="Property photo">
    <button class="lightbox-nav lightbox-next" id="lightboxNext">›</button>
    <span class="lightbox-counter" id="lightboxCounter"></span>
</div>
</body>
</html>