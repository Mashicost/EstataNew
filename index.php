<?php
session_start();
include("connectDatabase.php");


if (!isset($_SESSION['email']) || !isset($_SESSION['role'])) {
    header("Location: loginpage.php");
    exit();
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: loginpage.php");
    exit();
}

error_reporting(0);
ini_set('display_errors', 0);

$tab = $_GET['tab'] ?? 'overview';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Estata — Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;1,400&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="index.css">
    <script src="chart.umd.js"></script>
    <script src="index.js" defer></script>
</head>
<body data-current-view="<?php echo htmlspecialchars($tab); ?>">

<div class="shell">

    <aside class="sidebar">
        <div class="sidebar-top">
            <a href="homepage.php" style="text-decoration: none; color: inherit;cursor: pointer;" class="brand">
            <div class="monogram">E</div>
            <span class="brand-name">ESTATA</span>
        </a>
            <nav class="nav-menu">
                <div class="nav-label">Workspace</div>
                <ul>
                    <li class="nav-item" data-view="overview"><span class="nav-icon">◈</span><span>Overview</span></li>
                    <li class="nav-item active" data-view="properties"><span class="nav-icon">⊞</span><span>Properties</span></li>
                    <li class="nav-item" data-view="leads"><span class="nav-icon">◎</span><span>Buyer Leads</span></li>
                    <li class="nav-item" data-view="showings"><span class="nav-icon">◷</span><span>Viewings</span></li>
                    <li class="nav-item" data-view="offers"><span class="nav-icon">◈</span><span>Offers</span></li>
                </ul>
                <div class="nav-label" style="margin-top:28px;">Management</div>
                <ul>
                    <li class="nav-item" data-view="agents"><span class="nav-icon">◉</span><span>Agents</span></li>
                    <li class="nav-item" data-view="trash"><span class="nav-icon">🗑</span><span>Trash</span></li>
                    <li class="nav-item" data-view="audit"><span class="nav-icon">☰</span><span>Audit Log</span></li>
                </ul>
            </nav>
        </div>
        <div class="sidebar-footer">
            <div class="user-card">
                <div class="avatar">AD</div>
                <div class="user-info">
                    <span class="user-name">System Admin</span>
                    <span class="user-role">Administrator</span>
                </div>
            </div>
            <a href="logout.php" class="logout-link">Sign out →</a>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <div class="page-title-block">
                <p class="breadcrumb">Dashboard / <span id="breadcrumbCurrent">Properties</span></p>
                <h1 id="pageTitle">Property Listings</h1>
            </div>
            <div class="topbar-actions">
                <div class="search-wrap">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                    <input type="text" id="mainSearch" placeholder="Search…">
                </div>
                <div id="filterBar" class="filter-bar" style="display:none;">
                    <input type="number" id="filterMin" placeholder="Min ₱">
                    <span class="filter-sep">—</span>
                    <input type="number" id="filterMax" placeholder="Max ₱">
                    <button id="applyFilter" class="btn-filter">Filter</button>
                    <button id="clearFilter" class="btn-filter-clear">✕</button>
                </div>
            </div>
        </header>

        <div class="content">
            <div id="overviewPanel" style="display:none;">
        <div class="overview-metrics" id="overviewMetrics"></div>
        <div class="overview-charts">
            <div class="overview-chart-card">
                <div class="overview-chart-title">Properties by status</div>
                <div class="overview-legend" id="legendProps"></div>
                <div style="position:relative;height:220px">
                    <canvas id="chartProps" role="img" aria-label="Properties by status"></canvas>
                </div>
            </div>
            <div class="overview-chart-card">
                <div class="overview-chart-title">Leads by priority</div>
                <div class="overview-legend" id="legendLeads"></div>
                <div style="position:relative;height:220px">
                    <canvas id="chartLeads" role="img" aria-label="Leads by priority"></canvas>
                </div>
            </div>
            <div class="overview-chart-card">
                <div class="overview-chart-title">Offers by status</div>
                <div class="overview-legend" id="legendOffers"></div>
                <div style="position:relative;height:220px">
                    <canvas id="chartOffers" role="img" aria-label="Offers by status"></canvas>
                </div>
            </div>
            <div class="overview-chart-card">
                <div class="overview-chart-title">Showings by status</div>
                <div class="overview-legend" id="legendShowings"></div>
                <div style="position:relative;height:220px">
                    <canvas id="chartShowings" role="img" aria-label="Showings by status"></canvas>
                </div>
            </div>
        </div>
    </div>
            <div class="table-wrap">
                <table id="mainDataGrid">
                    <thead id="gridHeader"></thead>
                    <tbody id="gridBody"></tbody>
                </table>
                <div id="emptyState" class="empty-state" style="display:none;">
                    <div class="empty-icon">◫</div>
                    <p>No records found</p>
                </div>
            </div>
        </div>
    </main>
</div>

<div id="modalOverlay" class="modal-overlay">
    <div class="modal" id="mainModal">
        <div class="modal-head">
            <div>
                <div class="gold-rule"></div>
                <h3 id="modalTitle">New Entry</h3>
            </div>
            <button id="closeModal" class="close-btn">✕</button>
        </div>
        <div class="modal-body" id="modalBody"></div>
        <div class="modal-foot">
            <button id="cancelBtn" class="btn-ghost">Discard</button>
            <button id="saveBtn" class="btn-primary">Save Record</button>
        </div>
    </div>
</div>

<div id="lightboxOverlay" class="lightbox-overlay" style="display:none;">
    <button id="lbClose" class="lb-close">✕</button>
    <div class="lb-stage">
        <button id="lbPrev" class="lb-nav">‹</button>
        <img id="lbImage" class="lb-image" src="" alt="Property photo">
        <button id="lbNext" class="lb-nav">›</button>
    </div>
    <div class="lb-footer">
        <span id="lbCounter" class="lb-counter">1 / 1</span>
        <div id="lbStrip" class="lb-strip"></div>
    </div>
</div>
</body>
</html>