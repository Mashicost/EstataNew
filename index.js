const tagMap = {
    Available: "tag-green", Confirmed: "tag-green", Accepted: "tag-green",
    Hot: "tag-gold", Received: "tag-gold",
    New: "tag-blue", Reserved: "tag-blue", Negotiating: "tag-blue", Rescheduled: "tag-blue",
    Pending: "tag-neutral", Sold: "tag-neutral", Cold: "tag-neutral", Closed: "tag-neutral",
    Cancelled: "tag-neutral", Completed: "tag-neutral", Withdrawn: "tag-neutral",
    "Under Renovation": "tag-neutral", Rejected: "tag-red",
    "On Leave": "tag-gold", Inactive: "tag-neutral"
};

const agentStatusTag = { pending: "tag-neutral", active: "tag-green", disabled: "tag-red" };

let currentTab    = "properties";
let isEditing     = false;
let editIndex     = null;
let pendingPhotos = [];
let pendingPhotoFiles = [];
let lbPhotos      = [];
let lbIndex       = 0;
let activeFilter  = null;
let cachedData    = [];
let currentPage = 1;

const gridHeader   = document.getElementById("gridHeader");
const gridBody     = document.getElementById("gridBody");
const pageTitle    = document.getElementById("pageTitle");
const breadCrumb   = document.getElementById("breadcrumbCurrent");
const modalOverlay = document.getElementById("modalOverlay");
const emptyState   = document.getElementById("emptyState");
const filterBar    = document.getElementById("filterBar");

function tag(value) {
    const cls = tagMap[value] || "tag-neutral";
    return `<span class="tag ${cls}">${value}</span>`;
}

function fmt(num) {
    return "₱" + Number(num).toLocaleString();
}

function loadTable(view, page = 1) {
    currentPage = page;
    
    // Capture filter values
    const searchTerm = document.getElementById("mainSearch") ? encodeURIComponent(document.getElementById("mainSearch").value.trim()) : "";
    const minPrice   = document.getElementById("filterMin").value || 0;
    const maxPrice   = document.getElementById("filterMax").value || 9999999999;

    let url = `getData.php?tab=${view}&page=${page}&minPrice=${minPrice}&maxPrice=${maxPrice}`;

    if (searchTerm) {
        url += `&search=${searchTerm}`;
    }

    fetch(url)
        .then(res => res.json())
        .then(res => {
            if (currentTab !== view) return;

            const rows      = Array.isArray(res) ? res : (res.data ?? []);
            const total     = res.total ?? rows.length; // Ensure this is the total from the server
            const limit     = res.limit ?? 10;
            const resPage   = res.page  ?? page;

            cachedData = rows.map(r => ({ ...r, _tab: view }));
            renderTable(rows);
            renderPagination(total, limit, resPage); // This now uses the server-calculated total
        })
        .catch(err => console.error("Load error:", err));
}

function switchView(view, triggerLoad = true) {
    currentTab = view;
    activeFilter = null;
    cachedData   = [];

    document.getElementById("filterMin").value  = "";
    document.getElementById("filterMax").value  = "";

    const overviewPanel = document.getElementById("overviewPanel");
    const tableWrap     = document.querySelector(".table-wrap");
    const openAddModal  = document.getElementById("openAddModal");

    if (view === "overview") {
        overviewPanel.style.display = "block";
        tableWrap.style.display     = "none";
        filterBar.style.display     = "none";
        
        if (openAddModal) openAddModal.style.display = "none";

        const paginationBar = document.getElementById("paginationBar");
        if (paginationBar) {
            paginationBar.style.setProperty("display", "none", "important");
        }

        pageTitle.textContent  = "Overview";
        breadCrumb.textContent = "Overview";

        loadOverview();
        return;
    }

    overviewPanel.style.display = "none";
    tableWrap.style.display     = "";
    
    if (openAddModal) {
        if (view === "properties") {
            openAddModal.style.setProperty("display", "none", "important");
        } else {
            openAddModal.style.display = "";
        }
    }

    const paginationBar = document.getElementById("paginationBar");
    if (paginationBar) {
        paginationBar.style.display = "";
    }

    filterBar.style.display =
        (view === "properties" || view === "leads" || view === "offers")
            ? "flex"
            : "none";

    const titles = {
        properties: "Property Listings",
        leads:      "Buyer Leads",
        showings:   "Scheduled Viewings",
        offers:     "Offer Tracking",
        agents:     "Agent Roster",
        trash: "Trashed Properties",
        audit: "Audit Log",
    };

    pageTitle.textContent  = titles[view];
    breadCrumb.textContent = titles[view];

    if (triggerLoad) {
        document.getElementById("mainSearch").value = "";
        loadTable(view, 1);
    }
}

let chartInstances = {};

function loadOverview() {
    fetch("getChartData.php")
        .then(res => res.json())
        .then(data => renderOverview(data))
        .catch(err => console.error("Overview error:", err));
}

function renderOverview(data) {
    const el = document.getElementById("overviewPanel");
    const t  = data.totals;

    function barRow(label, count, total, color) {
        const pct = total > 0 ? Math.round((count / total) * 100) : 0;
        return `
            <div class="rpt-bar-row">
                <span class="rpt-bar-label">${label}</span>
                <div class="rpt-bar-track">
                    <div class="rpt-bar-fill" style="width:${pct}%;background:${color}"></div>
                </div>
                <span class="rpt-bar-val">${count} <span class="rpt-bar-pct">(${pct}%)</span></span>
            </div>`;
    }

    // Build bar rows from the grouped objects returned by getChartData.php
    function barsFromObj(obj, total, colorMap) {
        return Object.entries(obj).map(([label, count]) =>
            barRow(label, count, total, colorMap[label] || "var(--text-muted)")
        ).join("") || `<p class="rpt-empty">No data yet</p>`;
    }

    const propColors = {
        Available:          "var(--success-text)",
        Reserved:           "var(--blue-text)",
        Sold:               "var(--text-muted)",
        "Under Renovation": "#c8830f",
        Withdrawn:          "var(--text-muted)"
    };

    const leadColors = {
        Hot:         "#c8830f",
        New:         "var(--blue-text)",
        Cold:        "var(--text-muted)",
        Negotiating: "var(--blue-text)",
        Closed:      "var(--text-muted)"
    };

    const offerColors = {
        Received:    "#c8830f",
        Negotiating: "var(--blue-text)",
        Accepted:    "var(--success-text)",
        Rejected:    "var(--danger)"
    };

    const showingColors = {
        Pending:   "#c8830f",
        Confirmed: "var(--success-text)",
        Completed: "var(--text-muted)",
        Cancelled: "var(--danger)",
        Rescheduled: "var(--blue-text)"
    };

    el.innerHTML = `
        <!-- KPI row -->
        <div class="rpt-kpi-row" style="grid-template-columns:repeat(5,1fr)">
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${t.properties}</div>
                <div class="rpt-kpi-label">Properties</div>
                <div class="rpt-kpi-sub">${data.properties.Available || 0} available</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${t.leads}</div>
                <div class="rpt-kpi-label">Leads</div>
                <div class="rpt-kpi-sub">${data.leads.Hot || 0} hot leads</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${t.showings}</div>
                <div class="rpt-kpi-label">Viewings</div>
                <div class="rpt-kpi-sub">${data.showings.Confirmed || 0} confirmed</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${t.offers}</div>
                <div class="rpt-kpi-label">Offers</div>
                <div class="rpt-kpi-sub">${data.offers.Accepted || 0} accepted</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${t.agents}</div>
                <div class="rpt-kpi-label">Agents</div>
                <div class="rpt-kpi-sub">on roster</div>
            </div>
        </div>

        <!-- Bar chart grid -->
        <div class="rpt-grid">
            <div class="rpt-card">
                <div class="rpt-card-title">Properties by Status</div>
                ${barsFromObj(data.properties, t.properties, propColors)}
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Leads by Priority</div>
                ${barsFromObj(data.leads, t.leads, leadColors)}
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Offers by Status</div>
                ${barsFromObj(data.offers, t.offers, offerColors)}
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Viewings by Status</div>
                ${barsFromObj(data.showings, t.showings, showingColors)}
            </div>
        </div>`;
}

function renderPagination(total, limit, page) {
    let el = document.getElementById("paginationBar");

    if (!el) {
        el = document.createElement("div");
        el.id = "paginationBar";
        el.className = "pagination-bar";
        document.querySelector(".table-wrap").after(el);
    }

    // The pagination bar lives outside .table-wrap, so it isn't hidden for
    // free when the Overview panel is showing — never render it there.
   if (currentTab === "overview") {
    const paginationEl = document.getElementById("paginationBar");
    if (el) {
        el.style.display = "none";
        el.innerHTML = "";
    }
    return;
}

    const totalPages = Math.ceil(total / limit);

    if (totalPages <= 1) {
        el.style.display = "none";
        el.innerHTML = "";
        return;
    }

    el.style.display = "";

    let html = `<span class="page-info">Page ${page} of ${totalPages}</span>`;
    html += `<button class="page-btn" ${page === 1 ? "disabled" : ""} onclick="loadTable(currentTab, ${page - 1})">← Prev</button>`;

    for (let i = 1; i <= totalPages; i++) {
        html += `<button class="page-btn ${i === page ? "active" : ""}" onclick="loadTable(currentTab, ${i})">${i}</button>`;
    }

    html += `<button class="page-btn" ${page === totalPages ? "disabled" : ""} onclick="loadTable(currentTab, ${page + 1})">Next →</button>`;

    el.innerHTML = html;
}


function renderTable(data) {
    gridBody.innerHTML = "";
    emptyState.style.display = data.length === 0 ? "block" : "none";

    if (currentTab === "properties") {
        
        gridHeader.innerHTML = `<tr><th></th><th>Address</th>
        <th>Location</th>
        <th>Price</th>
        <th>Dimensions</th>
        <th>Specs</th>
        <th>Status</th><th></th></tr>`;
        data.forEach((item, i) => {
            const photos = item.photos ? JSON.parse(item.photos) : [];
            const thumbCell = photos.length > 0
    ? `<td class="thumb-cell">
        <div class="thumb-stack" onclick="openLightbox(${i})">
            ${photos.slice(0, 3).map((src, ti) =>
                `<img src="${src}" class="thumb-img thumb-img--${ti}">`
            ).join("")}
            ${photos.length > 3 ? `<span class="thumb-count">+${photos.length - 3}</span>` : ""}
        </div>
       </td>`
    : `<td class="thumb-cell">
            <div class="thumb-empty" title="No photos">
                —
            </div>
       </td>`;
            const row = document.createElement("tr");
            row.innerHTML = `${thumbCell}<td>${item.address}</td><td>${item.location}</td><td>${fmt(item.price)}</td>
            <td>${item.dimensions}</td><td>${item.specs}</td>
                <td>
                  ${tag(item.status)}
                </td>
                <td><button class="btn-delete" onclick="deleteEntry(${item.id})">Remove</button></div></td>`;
            gridBody.appendChild(row);
        });
    }

    if (currentTab === "leads") {
        gridHeader.innerHTML = `<tr><th>Name</th><th>Contact</th><th>Budget</th><th>Interest</th><th>Neighborhood</th><th>Priority</th><th></th></tr>`;
        data.forEach((item, i) => {
            const row = document.createElement("tr");
            row.innerHTML = `<td>${item.name}</td><td>${item.contact}</td><td>${fmt(item.budget)}</td><td>${item.interest}</td><td>${item.neighborhood}</td>
            <td>${tag(item.priority)}</td><td><div class="action-cell">`;
            gridBody.appendChild(row);
        });
    }

    if (currentTab === "showings") {
        gridHeader.innerHTML = `<tr><th>Property</th><th>Lead</th><th>Date & Time</th><th>Status</th><th></th></tr>`;
        data.forEach((item, i) => {
            const row = document.createElement("tr");
            const dt = item.datetime ? new Date(item.datetime).toLocaleString("en-PH", { dateStyle: "medium", timeStyle: "short" }) : "—";
            row.innerHTML = `<td>${item.property}</td><td>${item.lead}</td><td>${dt}</td><td>${tag(item.status)}</td><td><div class="action-cell"><button class="btn-modify" onclick="openModal(true,${i})">Edit</button><button class="btn-delete" onclick="deleteEntry(${item.id})">Remove</button></div></td>`;
            gridBody.appendChild(row);
        });
    }

    if (currentTab === "offers") {
        gridHeader.innerHTML = `<tr><th>Property</th><th>Buyer</th><th>Offer Amount</th><th>Status</th><th></th></tr>`;
        data.forEach((item, i) => {
            const row = document.createElement("tr");
            row.innerHTML = `<td>${item.property}</td><td>${item.buyer}</td><td>${fmt(item.amount)}</td><td>${tag(item.status)}</td><td><div class="action-cell"><button class="btn-modify" onclick="openModal(true,${i})">Edit</button><button class="btn-delete" onclick="deleteEntry(${item.id})">Remove</button></div></td>`;
            gridBody.appendChild(row);
        });
    }

    if (currentTab === "agents") {
        gridHeader.innerHTML = `<tr><th>Name</th><th>License No.</th><th>License Expiry</th><th>Properties</th><th>Email</th><th>Requirements</th><th>Status</th><th></th></tr>`;
        data.forEach((item, i) => {
            const row = document.createElement("tr");
            const initials = item.name.split(" ").map(n => n[0]).join("").slice(0, 2);
            const fileCell = item.requirementFile
                ? `<a href="${item.requirementFile}" target="_blank" rel="noopener" class="file-link">View file</a>`
                : `<span class="muted-text">—</span>`;
            row.innerHTML = `
                <td><div class="agent-name-cell"><div class="agent-avatar">${initials}</div><span>${item.name}</span></div></td>
                <td class="mono-text">${item.licenseNo}</td>
                <td>${item.licenseExpiry || "—"}</td>
                <td>${item.propertyCount}</td>
                <td class="muted-text">${item.email}</td>
                <td>${fileCell}</td>
                <td>
                    <select class="status-select ${agentStatusTag[item.status] || 'tag-neutral'}"
                        onchange="updateStatus(${item.id}, this.value, this, 'agents')">
                        <option value="pending"  ${item.status === 'pending'  ? 'selected' : ''}>Pending</option>
                        <option value="active"   ${item.status === 'active'   ? 'selected' : ''}>Active</option>
                        <option value="disabled" ${item.status === 'disabled' ? 'selected' : ''}>Disabled</option>
                    </select>
                </td>`;
            gridBody.appendChild(row);
        });
    }

    if(currentTab === "trash") {
        gridHeader.innerHTML = `
        <tr>
            <th>Address</th>
            <th>Location</th>
            <th>Price</th>
            <th>Deleted At</th>
            <th></th>
        </tr>`;
        data.forEach(item=>{

            const row=document.createElement("tr");

            row.innerHTML=`
            <td>${item.address}</td>
            <td>${item.location}</td>
            <td>${fmt(item.price)}</td>
            <td>${item.deleted_at}</td>
            <td>
                <button class="btn-modify"
                onclick="restoreEntry(${item.id})">
                Restore
                </button>
            </td>`;

            gridBody.appendChild(row);
        });
        return;
    }

    if (currentTab === 'audit') {
        gridHeader.innerHTML = `
            <tr>
                <th>Date</th>
                <th>Property</th>
                <th>Action</th>
                <th>Changed Field</th>
                <th>By</th>
            </tr>
        `;
        
        // Map your cachedData (which holds the audit logs)
        gridBody.innerHTML = cachedData.map(log => `
            <tr>
                <td>${log.changedAt}</td>
                <td>${log.address}</td>
                <td><strong>${log.action}</strong></td>
                <td>${log.fieldChanged || '-'}</td>
                <td>${log.changedBy}</td>
            </tr>
        `).join('');

    }


}


window.updateStatus = function(id, newStatus, selectEl, tab = "properties") {
    const formData = new FormData();
    formData.append("tab",    tab);
    formData.append("id",     id);
    formData.append("status", newStatus);

    const colorMap = tab === "agents" ? agentStatusTag : tagMap;
    selectEl.className = `status-select ${colorMap[newStatus] || 'tag-neutral'}`;

    fetch("updateStatus.php", { method: "POST", body: formData })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                alert("Status update failed.");
                loadTable(currentTab, currentPage); 
            }
        });
};

async function buildModalBody() {
    const body = document.getElementById("modalBody");
    body.innerHTML = "";

    if (currentTab === "leads") {
        body.innerHTML = `
            <div class="form-grid">
                <div class="form-field full"><label>Full Name</label><input type="text" id="f-name" placeholder="Client name…"></div>
                <div class="form-field"><label>Contact Number</label><input type="text" id="f-contact" placeholder="09XX XXX XXXX"></div>
                <div class="form-field"><label>Budget (₱)</label><input type="number" id="f-budget" placeholder="0"></div>
                <div class="form-field"><label>Property Interest</label><input type="text" id="f-interest" placeholder="e.g. Condo, House & Lot"></div>
                <div class="form-field"><label>Preferred Neighborhood</label><input type="text" id="f-neighborhood" placeholder="e.g. BGC, Makati"></div>
                <div class="form-field"><label>Priority</label>
                    <select id="f-priority">
                        <option>New</option><option>Hot</option><option>Cold</option><option>Negotiating</option><option>Closed</option>
                    </select>
                </div>
            </div>`;
        return;
    }

    if (currentTab === "showings") {
         const [propsRes, leadsRes] = await Promise.all([
        fetch("getData.php?tab=properties&page=1&limit=9999"),
        fetch("getData.php?tab=leads&page=1&limit=9999")
    ]);
    const propsJson = await propsRes.json();
    const leadsJson = await leadsRes.json();

    const propsData = Array.isArray(propsJson) ? propsJson : (propsJson.data ?? []);
    const leadsData = Array.isArray(leadsJson) ? leadsJson : (leadsJson.data ?? []);

    const propOptions = propsData.map(p => `<option value="${p.id}">${p.address}</option>`).join("");
    const leadOptions = leadsData.map(l => `<option value="${l.id}">${l.name}</option>`).join("");


        body.innerHTML = `
            <div class="form-grid">
                <div class="form-field full"><label>Property</label>
                    <select id="f-property">${propOptions || "<option>No properties</option>"}</select>
                </div>
                <div class="form-field full"><label>Lead / Client</label>
                    <select id="f-lead">${leadOptions || "<option>No leads</option>"}</select>
                </div>
                <div class="form-field full"><label>Date & Time</label>
                    <input type="datetime-local" id="f-datetime">
                </div>
                <div class="form-field full"><label>Status</label>
                    <select id="f-status">
                        <option>Pending</option><option>Confirmed</option><option>Rescheduled</option><option>Cancelled</option><option>Completed</option>
                    </select>
                </div>
            </div>`;
        return;
    }

    if (currentTab === "offers") {
        const [propsRes, leadsRes] = await Promise.all([
            fetch("getData.php?tab=properties&page=1&limit=9999"),
            fetch("getData.php?tab=leads&page=1&limit=9999")
        ]);
        const propsJson = await propsRes.json();
        const leadsJson = await leadsRes.json();

        const propsData = Array.isArray(propsJson) ? propsJson : (propsJson.data ?? []);
        const leadsData = Array.isArray(leadsJson) ? leadsJson : (leadsJson.data ?? []);

        const propOptions = propsData.map(p => `<option value="${p.id}">${p.address}</option>`).join("");
        const leadOptions = leadsData.map(l => `<option value="${l.id}">${l.name}</option>`).join("");

    body.innerHTML = `
        <div class="form-grid">
            <div class="form-field full"><label>Property</label>
                <select id="f-property">${propOptions || "<option>No properties</option>"}</select>
            </div>
            <div class="form-field full"><label>Buyer / Lead</label>
                <select id="f-lead">${leadOptions || "<option>No leads</option>"}</select>
            </div>
            <div class="form-field full"><label>Offer Amount (₱)</label>
                <input type="number" id="f-amount" placeholder="0">
            </div>
            <div class="form-field full"><label>Status</label>
                <select id="f-status">
                    <option>Received</option><option>Negotiating</option><option>Accepted</option><option>Rejected</option>
                </select>
            </div>
        </div>`;
    return;
    }
}

function fillModalForEdit(item) {

    if (currentTab === "leads") {
        document.getElementById("f-name").value         = item.name         || "";
        document.getElementById("f-contact").value      = item.contact      || "";
        document.getElementById("f-budget").value       = item.budget       || "";
        document.getElementById("f-interest").value     = item.interest     || "";
        document.getElementById("f-neighborhood").value = item.neighborhood || "";
        document.getElementById("f-priority").value     = item.priority     || "";
    }
    if (currentTab === "showings") {
        document.getElementById("f-property").value = item.propertyID || "";
        document.getElementById("f-lead").value     = item.leadID     || "";
        document.getElementById("f-datetime").value = item.datetime   || "";
        document.getElementById("f-status").value   = item.status     || "";
    }

    if (currentTab === "offers") {
    document.getElementById("f-property").value = item.propertyID || "";
    document.getElementById("f-lead").value     = item.leadID     || "";
    document.getElementById("f-amount").value   = item.amount     || "";
    document.getElementById("f-status").value   = item.status     || "";
    }

    if (currentTab === "agents") {
        document.getElementById("f-firstName").value     = item.firstName     || "";
        document.getElementById("f-lastName").value       = item.lastName      || "";
        document.getElementById("f-license").value        = item.licenseNo     || "";
        document.getElementById("f-licenseExpiry").value  = item.licenseExpiry || "";
        document.getElementById("f-contact").value         = item.contact       || "";
        document.getElementById("f-email").value           = item.email         || "";
        document.getElementById("f-status").value           = item.status       || "pending";
    }
}

window.openModal = async function(edit = false, index = null) {
    isEditing         = edit;
    editIndex         = index;
    pendingPhotos     = [];
    pendingPhotoFiles = [];

    document.getElementById("modalTitle").textContent = edit ? "Update Record" : "New Entry";

    await buildModalBody();

    if (edit && cachedData[editIndex]) {
    const item = cachedData[editIndex];
    fillModalForEdit(item);
}

    modalOverlay.style.display = "flex";
}
window.restoreEntry = async function(id) {
    const formData = new FormData();
    formData.append("id", id);
    const res = await fetch("restore.php", { method: "POST", body: formData });
    const data = await res.json();
    if (data.success) loadTable(currentTab); else alert("Restore failed");
};

document.getElementById("saveBtn").onclick = async () => {
    const formData = new FormData();
    formData.append("tab", currentTab);

    if (isEditing && cachedData[editIndex]) {
        formData.append("id", cachedData[editIndex].id);
    }

    if (currentTab === "leads") {
        const name = document.getElementById("f-name").value.trim();
        if (!name) { alert("Name is required."); return; }

        formData.append("name",         name);
        formData.append("contact",      document.getElementById("f-contact").value);
        formData.append("budget",       document.getElementById("f-budget").value);
        formData.append("interest",     document.getElementById("f-interest").value);
        formData.append("neighborhood", document.getElementById("f-neighborhood").value);
        formData.append("priority",     document.getElementById("f-priority").value);
    }

    if (currentTab === "showings") {
        const datetime = document.getElementById("f-datetime").value;
        if (!datetime) { alert("Date & Time is required."); return; }

        formData.append("property", document.getElementById("f-property").value);
        formData.append("lead",     document.getElementById("f-lead").value);
        formData.append("datetime", datetime);
        formData.append("status",   document.getElementById("f-status").value);
    }

    if (currentTab === "offers") {
        const lead   = document.getElementById("f-lead").value;
        const amount = document.getElementById("f-amount").value.trim();
        if (!lead || !amount) { alert("Lead and Amount are required."); return; }

        formData.append("property", document.getElementById("f-property").value);
        formData.append("lead",     lead);
        formData.append("amount",   amount);
        formData.append("status",   document.getElementById("f-status").value);
    }

    const endpoint = isEditing ? "update.php" : "addTo.php";
    const res  = await fetch(endpoint, { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
        modalOverlay.style.display = "none";
        loadTable(currentTab);
    } else {
        alert("Save failed");
    }
};

window.deleteEntry = async function(id) {
    if (!confirm("Remove this entry?")) return;

    const formData = new FormData();
    formData.append("tab", currentTab);
    formData.append("id", id);

    const res  = await fetch("delete.php", { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
        loadTable(currentTab);
    } else {
        alert("Delete failed");
    }
};

function bindPhotoUpload() {
    const input = document.getElementById("photoInput");
    const zone  = document.getElementById("uploadZone");

    // Clone the input to remove any previously attached listeners
    const freshInput = input.cloneNode(true);
    input.replaceWith(freshInput);

    zone.addEventListener("click", () => freshInput.click());
    zone.addEventListener("dragover", e => { e.preventDefault(); zone.classList.add("drag-over"); });
    zone.addEventListener("dragleave", () => zone.classList.remove("drag-over"));
    zone.addEventListener("drop", e => {
        e.preventDefault();
        zone.classList.remove("drag-over");
        processFiles(Array.from(e.dataTransfer.files));
    });

    freshInput.addEventListener("change", e => {
        processFiles(Array.from(e.target.files));
        e.target.value = "";
    });

    renderPhotoPreview();
}

function processFiles(files) {
    const imgs      = files.filter(f => f.type.startsWith("image/"));
    const remaining = 8 - pendingPhotos.length; // ✅ based on current count, not 8
    
    imgs.slice(0, remaining).forEach(file => {
        pendingPhotoFiles.push(file);
        const reader = new FileReader();
        reader.onload = ev => {
            pendingPhotos.push(ev.target.result);
            renderPhotoPreview();
        };
        reader.readAsDataURL(file);
    });
}

function renderPhotoPreview() {
    const grid = document.getElementById("photoPreviewGrid");
    if (!grid) return;
    grid.innerHTML = "";

    pendingPhotos.forEach((src, i) => {
        const wrap = document.createElement("div");
        wrap.className = "preview-item";
        wrap.innerHTML = `<img src="${src}" alt="preview">${i === 0 ? '<span class="preview-badge">Cover</span>' : ""}<button class="preview-remove" onclick="removePhoto(${i})">✕</button>`;
        grid.appendChild(wrap);
    });

    const countEl = document.getElementById("photoCount");
    if (countEl) countEl.textContent = pendingPhotos.length > 0
        ? `${pendingPhotos.length} / 8 photo${pendingPhotos.length > 1 ? "s" : ""}`
        : "No photos yet";

    const zone = document.getElementById("uploadZone");
    if (zone) zone.style.display = pendingPhotos.length >= 8 ? "none" : "flex";
}

window.removePhoto = function(i) {
    pendingPhotos.splice(i, 1);
    pendingPhotoFiles.splice(i, 1);
    renderPhotoPreview();
};

window.openLightbox = function(index) {
    const item = cachedData[index];
    lbPhotos = item.photos ? JSON.parse(item.photos) : [];
    if (!lbPhotos.length) return;
    lbIndex = 0;
    renderLightbox();
    document.getElementById("lightboxOverlay").style.display = "flex";
    document.body.style.overflow = "hidden";
};

function renderLightbox() {
    const img = document.getElementById("lbImage");
    img.style.opacity = "0";
    img.src = lbPhotos[lbIndex];
    img.onload = () => { img.style.opacity = "1"; };
    document.getElementById("lbCounter").textContent = `${lbIndex + 1} / ${lbPhotos.length}`;
    document.getElementById("lbPrev").style.opacity = lbIndex === 0 ? "0.25" : "1";
    document.getElementById("lbNext").style.opacity = lbIndex === lbPhotos.length - 1 ? "0.25" : "1";

    const strip = document.getElementById("lbStrip");
    strip.innerHTML = "";
    lbPhotos.forEach((src, i) => {
        const t = document.createElement("img");
        t.src       = src;
        t.className = "lb-thumb" + (i === lbIndex ? " active" : "");
        t.onclick   = () => { lbIndex = i; renderLightbox(); };
        strip.appendChild(t);
    });

    const active = strip.querySelector(".active");
    if (active) active.scrollIntoView({ behavior: "smooth", inline: "center", block: "nearest" });
}

document.getElementById("applyFilter").onclick = () => {
    const min = parseFloat(document.getElementById("filterMin").value) || 0;
    const max = parseFloat(document.getElementById("filterMax").value) || Infinity;

    let filtered;
    if (currentTab === "properties") {
        filtered = cachedData.filter(p => p.price >= min && p.price <= max);
    } else if (currentTab === "leads") {
        filtered = cachedData.filter(l => l.budget >= min && l.budget <= max);
    } else if (currentTab === "offers") {
        filtered = cachedData.filter(o => o.amount >= min && o.amount <= max);
    } else {
        filtered = cachedData;
    }
    renderTable(filtered);
};

document.getElementById("clearFilter").onclick = () => {
    document.getElementById("filterMin").value = "";
    document.getElementById("filterMax").value = "";
    renderTable(cachedData);
};

const searchInput = document.getElementById("mainSearch");

if (searchInput) {
    let debounceTimer;
    searchInput.addEventListener("input", () => {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(() => {
            loadTable(currentTab, 1);
        }, 300);
    });
}

function applyUrlSearch() {
    const urlParams = new URLSearchParams(window.location.search);
    const query = urlParams.get('search');
    
    if (query && searchInput) {
        searchInput.value = query;
    }
}

document.querySelectorAll(".nav-item").forEach(btn => {
    btn.addEventListener("click", (e) => {
        const item = e.target.closest(".nav-item");
        if (!item) return;

        document.querySelectorAll(".nav-item")
            .forEach(b => b.classList.remove("active"));

        item.classList.add("active");

        const view = item.getAttribute("data-view");
        switchView(view);
    });
});

document.getElementById("closeModal").onclick   = () => modalOverlay.style.display = "none";
document.getElementById("cancelBtn").onclick    = () => modalOverlay.style.display = "none";
modalOverlay.addEventListener("click", e => {
    if (e.target === modalOverlay) modalOverlay.style.display = "none";
});

document.getElementById("lbPrev").onclick  = () => { if (lbIndex > 0) { lbIndex--; renderLightbox(); } };
document.getElementById("lbNext").onclick  = () => { if (lbIndex < lbPhotos.length - 1) { lbIndex++; renderLightbox(); } };
document.getElementById("lbClose").onclick = closeLightbox;
document.getElementById("lightboxOverlay").addEventListener("click", e => {
    if (e.target === document.getElementById("lightboxOverlay")) closeLightbox();
});

function closeLightbox() {
    document.getElementById("lightboxOverlay").style.display = "none";
    document.body.style.overflow = "";
}

document.addEventListener("keydown", e => {
    const lb = document.getElementById("lightboxOverlay");
    if (lb.style.display === "flex") {
        if (e.key === "ArrowLeft"  && lbIndex > 0)                   { lbIndex--; renderLightbox(); }
        if (e.key === "ArrowRight" && lbIndex < lbPhotos.length - 1) { lbIndex++; renderLightbox(); }
        if (e.key === "Escape") closeLightbox();
    } else if (e.key === "Escape") {
        modalOverlay.style.display = "none";
    }
});

window.onload = () => {
    const urlParams = new URLSearchParams(window.location.search);
    const hasSearch = urlParams.has('search');

    switchView("properties", !hasSearch);

    if (hasSearch) {
        applyUrlSearch();
        loadTable("properties", 1);
    }
};