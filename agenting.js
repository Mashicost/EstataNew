function fmt(n) { return "₱" + Number(n).toLocaleString("en-PH"); }

const tagMap = {
    Available: "tag-green", Confirmed: "tag-green", Accepted: "tag-green",
    Hot: "tag-gold", Received: "tag-gold", Negotiating: "tag-gold",
    New: "tag-blue", Reserved: "tag-blue", Pending: "tag-blue", Rescheduled: "tag-blue",
    Sold: "tag-neutral", Cold: "tag-neutral", Cancelled: "tag-neutral", Completed: "tag-neutral",
    Rejected: "tag-red"
};

function tag(v, tab, id) {
    if (tab && id) {
        return `
        <span 
            class="tag ${tagMap[v] || 'tag-neutral'} clickable-tag"
            onclick="changeStatus('${tab}', ${id}, '${v}')">
            ${v}
        </span>`;
    }

    return `<span class="tag ${tagMap[v] || 'tag-neutral'}">${v}</span>`;
}

function statusSelect(tab, id, current, options) {

    return `
    <select 
        class="status-select ${tagMap[current] || 'tag-neutral'}"
        onchange="updateStatus(${id}, this.value, this, '${tab}')">

        ${options.map(opt => `
            <option value="${opt}" ${opt === current ? "selected" : ""}>
                ${opt}
            </option>
        `).join("")}

    </select>`;
}

let lightboxIndex = 0;

function renderLightbox() {
    const photos = window._currentPhotos || [];
    if (!photos.length) return;
    document.getElementById("lightboxImg").src = photos[lightboxIndex];
    document.getElementById("lightboxCounter").textContent = `${lightboxIndex + 1} / ${photos.length}`;
    document.getElementById("lightboxPrev").style.visibility = lightboxIndex > 0 ? "visible" : "hidden";
    document.getElementById("lightboxNext").style.visibility = lightboxIndex < photos.length - 1 ? "visible" : "hidden";
}

window.openLightbox = function (idx) {
    const photos = window._currentPhotos || [];
    if (!photos.length) return;
    lightboxIndex = idx;
    renderLightbox();
    document.getElementById("lightboxOverlay").classList.add("open");
};

window.closeLightbox = function () {
    document.getElementById("lightboxOverlay").classList.remove("open");
};

document.addEventListener("DOMContentLoaded", () => {
    const overlay = document.getElementById("lightboxOverlay");
    document.getElementById("lightboxClose").onclick = closeLightbox;
    overlay.addEventListener("click", e => {
        if (e.target === overlay) closeLightbox();
    });
    document.getElementById("lightboxPrev").onclick = () => {
        if (lightboxIndex > 0) { lightboxIndex--; renderLightbox(); }
    };
    document.getElementById("lightboxNext").onclick = () => {
        const photos = window._currentPhotos || [];
        if (lightboxIndex < photos.length - 1) { lightboxIndex++; renderLightbox(); }
    };
    document.addEventListener("keydown", e => {
        if (!overlay.classList.contains("open")) return;
        if (e.key === "Escape") closeLightbox();
        if (e.key === "ArrowLeft") document.getElementById("lightboxPrev").click();
        if (e.key === "ArrowRight") document.getElementById("lightboxNext").click();
    });
});

function toast(msg) {
    const el = document.getElementById("toast");
    document.getElementById("toastMsg").textContent = msg;
    el.classList.add("show");
    setTimeout(() => el.classList.remove("show"), 2800);
}

const PAGE_SIZE = 10;
const pages = { properties: 1, leads: 1, showings: 1, offers: 1 };
const searchTerms = { properties: "", leads: "", showings: "", offers: "" };

function getPage(arr, view) {
    const p     = pages[view];
    const start = (p - 1) * PAGE_SIZE;
    return arr.slice(start, start + PAGE_SIZE);
}

function renderPager(containerId, total, view, onPageChange) {
    const container = document.getElementById(containerId);
    if (!container) return;

    const totalPages = Math.max(1, Math.ceil(total / PAGE_SIZE));
    const current    = pages[view];

    const old = container.querySelector(".agent-pager");
    if (old) old.remove();

    if (totalPages <= 1) return;

    const bar = document.createElement("div");
    bar.className = "agent-pager";

    const prev = document.createElement("button");
    prev.className   = "pg-btn";
    prev.textContent = "← Prev";
    prev.disabled    = current === 1;
    prev.onclick     = () => { pages[view] = current - 1; onPageChange(); };

    const info = document.createElement("span");
    info.className   = "pg-info";
    info.textContent = `Page ${current} of ${totalPages}`;

    const next = document.createElement("button");
    next.className   = "pg-btn";
    next.textContent = "Next →";
    next.disabled    = current === totalPages;
    next.onclick     = () => { pages[view] = current + 1; onPageChange(); };

    bar.appendChild(prev);
    bar.appendChild(info);
    bar.appendChild(next);
    container.appendChild(bar);
}

const db = { properties: [], leads: [], showings: [], offers: [] };

async function fetchTab(tab) {
    try {
        const res  = await fetch(`getData.php?tab=${tab}&page=1&limit=9999`);
        const json = await res.json();
        const rows = Array.isArray(json) ? json : (json.data ?? []);
        // Deduplicate by id before storing
        const seen = new Set();
        db[tab] = rows.filter(r => {
            if (seen.has(r.id)) return false;
            seen.add(r.id);
            return true;
        });
        return db[tab];
    } catch (err) {
        console.error(`Failed to load ${tab}:`, err);
        return [];
    }
}

async function loadAll() {
    await Promise.all([
        fetchTab("properties"),
        fetchTab("leads"),
        fetchTab("showings"),
        fetchTab("offers")
    ]);
}

function getMatchingLeads(prop) {
    const seen = new Set();

    return db.leads.filter(l => {
        const id = String(l.id);
        if (seen.has(id)) return false;
        seen.add(id);

        return Number(l.budget) >= Number(prop.price) * 0.90;
    });
}

function getMatchingProperties(lead) {
    const seen = new Set();

    return db.properties.filter(p => {
        const id = String(p.id);
        if (seen.has(id)) return false;
        seen.add(id);

        return Number(lead.budget) >= Number(p.price) * 0.90 &&
               p.status === "Available";
    });
}
let currentView = "properties";

document.querySelectorAll(".nav-item").forEach(item => {
    item.addEventListener("click", () => {
        document.querySelectorAll(".nav-item").forEach(n => n.classList.remove("active"));
        item.classList.add("active");
        const view = item.dataset.view;
        currentView = view;
        document.querySelectorAll(".view").forEach(v => v.classList.remove("active"));
        document.getElementById("view-" + view).classList.add("active");

        const titles = {
            properties: "Available Properties",
            leads:      "Leads",
            showings:   "Showings",
            offers:     "Offers",
            reports:    "Reports & Analytics"
        };
        document.getElementById("pageTitle").textContent      = titles[view];
        document.getElementById("breadcrumbSpan").textContent = titles[view];
        document.getElementById("mainSearch").value = "";
        searchTerms[view] = "";
        pages[view] = 1;

        if (view === "leads")    refreshLeads();
        if (view === "showings") refreshShowings();
        if (view === "offers")   refreshOffers();
        if (view === "reports")  renderReports();
    });
});

document.getElementById("mainSearch").addEventListener("input", e => {
    const term = e.target.value.toLowerCase();
    searchTerms[currentView] = term;
    pages[currentView] = 1;

    if (currentView === "properties") {
        renderProperties(term);
    } else if (currentView === "leads") {
        renderLeads(term);
    } else if (currentView === "showings") {
        renderShowings(term);
    } else if (currentView === "offers") {
        renderOffers(term);
    }
});

let propFilter = "all";

document.querySelectorAll(".ftab[data-filter]").forEach(btn => {
    btn.addEventListener("click", () => {
        document.querySelectorAll(".ftab[data-filter]").forEach(b => b.classList.remove("active"));
        btn.classList.add("active");
        propFilter = btn.dataset.filter;
        pages.properties = 1;
        renderProperties();
    });
});

function renderProperties(search = "") {
    const grid = document.getElementById("propertyGrid");
    grid.innerHTML = "";

    let full = db.properties;
    if (propFilter !== "all") full = full.filter(p => p.status === propFilter);
    if (search) full = full.filter(p =>
        (p.address + p.location + p.specs + p.status).toLowerCase().includes(search)
    );

    document.getElementById("propCount").textContent =
        full.length + " propert" + (full.length === 1 ? "y" : "ies");

    if (full.length === 0) {
        grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1"><div class="empty-icon">◫</div><p>No properties found</p></div>`;
        return;
    }

    const pageSlice = getPage(full, "properties");

    pageSlice.forEach(prop => {
        const realIndex = db.properties.findIndex(x => String(x.id) === String(prop.id));
        const matches     = getMatchingLeads(prop);
        const photos      = prop.photos ? JSON.parse(prop.photos) : [];
        const statusClass = {
    "Available": "tag-green",
    "Under Renovation": "tag-gold",
    "Sold": "tag-neutral",
    "Withdrawn": "tag-red"
}[prop.status] || "tag-neutral";

        const isBookable  = prop.status === "Available";

        const card = document.createElement("div");
        card.className = "prop-card";
        card.innerHTML = `
            <div class="prop-photo">
                ${photos.length ? `<img src="${photos[0]}" alt="photo">` : "🏠"}
                <span class="prop-status-badge tag ${statusClass}">${prop.status}</span>
            </div>
            <div class="prop-body">
                <div class="prop-address">${prop.address}</div>
                <div class="prop-location">${prop.location}</div>
                <div class="prop-price">${fmt(prop.price)}</div>
                <div class="prop-specs">
                    <span class="prop-spec">${prop.dimensions}</span>
                    <span class="prop-spec">${prop.specs}</span>
                    ${matches.length > 0 ? `<span class="match-badge">⬡ ${matches.length} buyer${matches.length > 1 ? "s" : ""}</span>` : ""}
                </div>
            </div>
            <div class="prop-footer">
    <button class="btn-sm" onclick="openDetail(${prop.id})">
        View Details
    </button>

    <button class="btn-sm primary ${!isBookable ? 'btn-disabled' : ''}"
        ${!isBookable ? 
            `disabled title="Cannot schedule a viewing — property is ${prop.status}"` :
            `onclick="openShowingModal(${realIndex})"`}>
        Schedule Viewing
    </button>
    </div>
    <div class="prop-footer prop-footer-secondary">
        <button class="btn-sm" onclick="editProperty(${prop.id})">
            Edit
        </button>
        <button class="btn-sm danger" onclick="removeProperty(${prop.id})">
            Remove
        </button>
    </div>`;

        grid.appendChild(card);
    });

    renderPager("view-properties", full.length, "properties", () => renderProperties(search));
}

window.removeProperty = async function(id) {

    if (!confirm("Remove this property listing?")) return;

    await deleteEntry("properties", id);

    await fetchTab("properties");

    renderProperties();

    toast("Property removed.");
};

// ==========================================================================
// PROPERTY PHOTO STATE — lives at module scope (not inside a DOMContentLoaded
// closure) so both editProperty() and the Add flow can read/write it.
// ==========================================================================
let pendingPhotos = [];       // data URLs for newly-added files (this edit/add session)
let pendingPhotoFiles = [];   // matching File objects, synced into the hidden input
let existingPhotoPaths = [];  // server-side paths already saved on this listing (edit only)

function processFiles(files) {
    const imgs = files.filter(f => f.type.startsWith("image/"));
    const remaining = 8 - (existingPhotoPaths.length + pendingPhotos.length);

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
    const grid = document.getElementById("filePreview");
    if (!grid) return;
    grid.innerHTML = "";

    const combined = [
        ...existingPhotoPaths.map((src, i) => ({ src, type: "existing", i })),
        ...pendingPhotos.map((src, i) => ({ src, type: "new", i }))
    ];

    combined.forEach((item, idx) => {
        const wrap = document.createElement("div");
        wrap.className = "preview-item";
        wrap.style.position = "relative";
        wrap.innerHTML = `
            <img src="${item.src}" alt="preview">
            ${idx === 0 ? '<span class="preview-badge">Cover</span>' : ""}
            <button type="button" class="preview-remove" onclick="removePreviewPhoto('${item.type}', ${item.i})">✕</button>
        `;
        grid.appendChild(wrap);
    });

    const total = combined.length;
    const countEl = document.getElementById("fileStatus");
    if (countEl) {
        countEl.textContent = total > 0
            ? `${total} / 8 photo${total > 1 ? "s" : ""}`
            : "No photos yet";
    }

    const zone = document.getElementById("uploadZone");
    if (zone) zone.style.display = total >= 8 ? "none" : "flex";

    syncFilesToInput();
}

window.removePreviewPhoto = function(type, i) {
    if (type === "existing") {
        existingPhotoPaths.splice(i, 1);
    } else {
        pendingPhotos.splice(i, 1);
        pendingPhotoFiles.splice(i, 1);
    }
    renderPhotoPreview();
};

function syncFilesToInput() {
    const input = document.getElementById("photoInput");
    if (!input) return;

    const dt = new DataTransfer();
    pendingPhotoFiles.forEach(file => dt.items.add(file));
    input.files = dt.files;
}

function bindPhotoUpload() {
    const input = document.getElementById("photoInput");
    const zone  = document.getElementById("uploadZone");

    if (!input || !zone) return;

    // Clone the input to clean off old listener stacks
    const freshInput = input.cloneNode(true);
    input.replaceWith(freshInput);

    zone.addEventListener("click", () => freshInput.click());
    zone.addEventListener("dragover", e => {
        e.preventDefault();
        zone.classList.add("drag-over");
    });
    zone.addEventListener("dragleave", () => zone.classList.remove("drag-over"));
    zone.addEventListener("drop", e => {
        e.preventDefault();
        zone.classList.remove("drag-over");
        processFiles(Array.from(e.dataTransfer.files));
    });

    freshInput.addEventListener("change", e => {
        processFiles(Array.from(e.target.files));
        e.target.value = ""; // Reset value so the same file can be re-uploaded if deleted
    });

    renderPhotoPreview();
}

// Resets the Add/Edit Property modal back to a blank "Add New" state
function resetPropertyForm() {
    const propForm = document.getElementById("propertyForm");
    if (!propForm) return;

    propForm.reset();
    delete propForm.dataset.editId;

    existingPhotoPaths = [];
    pendingPhotos = [];
    pendingPhotoFiles = [];
    renderPhotoPreview();

    const title = document.getElementById("propertyModalTitle");
    if (title) title.textContent = "Add New Property Listing";

    const submitBtn = document.getElementById("propertySubmitBtn");
    if (submitBtn) submitBtn.textContent = "Save Property";
}

window.editProperty = function(id){
    const prop = db.properties.find(
        p => String(p.id) === String(id)
    );

    if(!prop) return;

    document.getElementById("propertyModal").style.display="flex";

    document.querySelector("[name='address']").value = prop.address;
    document.querySelector("[name='location']").value = prop.location;
    document.querySelector("[name='price']").value = prop.price;
    document.querySelector("[name='dimensions']").value = prop.dimensions;
    document.querySelector("[name='specs']").value = prop.specs;
    document.querySelector("[name='status']").value = prop.status;

    // Preload the photos already saved on this listing; new uploads get
    // appended alongside them (capped at 8 total) and either can be removed.
    existingPhotoPaths = prop.photos ? JSON.parse(prop.photos) : [];
    pendingPhotos = [];
    pendingPhotoFiles = [];
    renderPhotoPreview();

    const title = document.getElementById("propertyModalTitle");
    if (title) title.textContent = "Edit Property Listing";

    const submitBtn = document.getElementById("propertySubmitBtn");
    if (submitBtn) submitBtn.textContent = "Update Property";

    document.getElementById("propertyForm").dataset.editId = prop.id;
};

let activeDetailIndex = null;

window.openDetail = function(id) {
    activeDetailIndex = id;
    const prop = db.properties.find(p => String(p.id) === String(id));
    const matches = getMatchingLeads(prop);
    const photos  = prop.photos ? JSON.parse(prop.photos) : [];

    document.getElementById("drawerPrice").textContent   = fmt(prop.price);
    document.getElementById("drawerAddress").textContent = `${prop.address} · ${prop.location}`;

    document.getElementById("drawerSpecs").innerHTML = [prop.dimensions, prop.specs, prop.status]
        .map(s => `<span class="drawer-spec-pill">${s}</span>`).join("");

    let drawerPhotoIndex = 0;
    window._currentPhotos = photos;

    function renderDrawerPhoto() {
        const photoEl = document.getElementById("drawerPhoto");
        const strip   = document.getElementById("drawerPhotoStrip");
        const thumbs  = document.getElementById("stripThumbs");

        if (photos.length === 0) {
            photoEl.innerHTML = `<span>🏠</span><button class="drawer-close" id="drawerClose">✕</button>`;
            strip.style.display = "none";
        } else {
            photoEl.innerHTML = `
                <img src="${photos[drawerPhotoIndex]}" alt="photo" onclick="openLightbox(${drawerPhotoIndex})">
                <button class="drawer-close" id="drawerClose">✕</button>
                ${photos.length > 1 ? `<span class="drawer-photo-counter">${drawerPhotoIndex + 1} / ${photos.length}</span>` : ""}`;
            strip.style.display = photos.length > 1 ? "flex" : "none";

            thumbs.innerHTML = photos.map((src, ti) => `
                <img src="${src}"
                     class="strip-thumb ${ti === drawerPhotoIndex ? "active" : ""}"
                     onclick="jumpDrawerPhoto(${ti})">`
            ).join("");
        }

        document.getElementById("drawerClose").onclick = closeDetail;
    }

    window.jumpDrawerPhoto = function(idx) {
        drawerPhotoIndex = idx;
        renderDrawerPhoto();
    };

    document.getElementById("stripPrev").onclick = () => {
        if (drawerPhotoIndex > 0) { drawerPhotoIndex--; renderDrawerPhoto(); }
    };
    document.getElementById("stripNext").onclick = () => {
        if (drawerPhotoIndex < photos.length - 1) { drawerPhotoIndex++; renderDrawerPhoto(); }
    };

    renderDrawerPhoto();

    const matchEl = document.getElementById("matchingLeads");
    if (matches.length === 0) {
        matchEl.innerHTML = `<p class="no-match">No leads currently match this price range.</p>`;
    } else {
        matchEl.innerHTML = matches.map(l => `
            <div class="matching-lead-row">
                <div>
                    <div class="ml-name">${l.name}</div>
                    <div style="font-size:0.73rem;color:var(--text-muted)">${l.interest} · ${l.neighborhood}</div>
                </div>
                <div class="ml-budget">Budget: ${fmt(l.budget)}</div>
            </div>`).join("");
    }

    document.getElementById("detailActions").innerHTML = `
        <button class="btn-full outline" onclick="closeDetail(); editProperty(${prop.id});">Edit Listing</button>
        <button class="btn-full outline" style="color:var(--danger);border-color:var(--danger);" onclick="removeProperty(${prop.id})">Remove Listing</button>`;

    document.getElementById("detailPanel").classList.add("open");
};

function closeDetail() {
    document.getElementById("detailPanel").classList.remove("open");
    activeDetailIndex = null;
}

document.getElementById("detailPanel").addEventListener("click", e => {
    if (e.target === document.getElementById("detailPanel")) closeDetail();
});

document.getElementById("drawerSchedule").addEventListener("click", () => {
    const prop = db.properties.find(
    p => String(p.id) === String(activeDetailIndex)
);
    if (!prop || prop.status !== "Available") {
        toast(`Cannot schedule — property is ${prop?.status || "unavailable"}.`);
        return;
    }
    const idx = activeDetailIndex;
    closeDetail();
    openShowingModal(idx);
});

document.getElementById("drawerOffer").addEventListener("click", () => {
    const idx = activeDetailIndex;
    closeDetail();
    openOfferModal(idx);
});

async function refreshLeads() {
    await fetchTab("leads");
    pages.leads = 1;
    renderLeads();
}

function renderLeads(search = "") {
    const grid = document.getElementById("leadsGrid");
    grid.innerHTML = "";

    let full = db.leads;
    if (search) full = full.filter(l =>
        (l.name + l.neighborhood + l.interest).toLowerCase().includes(search)
    );

    document.getElementById("leadCount").textContent =
        full.length + " lead" + (full.length !== 1 ? "s" : "");

    if (full.length === 0) {
        grid.innerHTML = `<div class="empty-state" style="grid-column:1/-1"><div class="empty-icon">◎</div><p>No leads found</p></div>`;
        return;
    }

    const pageSlice = getPage(full, "leads");

    pageSlice.forEach((lead) => {
        const i        = db.leads.indexOf(lead);
        const matches  = getMatchingProperties(lead);
        const initials = lead.name.split(" ").map(n => n[0]).join("").slice(0, 2).toUpperCase();

        const card = document.createElement("div");
        card.className = `lead-card ${matches.length > 0 ? "has-match" : ""}`;
        card.dataset.searchable = lead.name + lead.neighborhood + lead.interest;
        card.innerHTML = `
            <div class="lead-top">
                <div class="lead-identity">
                    <div class="lead-avatar">${initials}</div>
                    <div>
                        <div class="lead-name">${lead.name}</div>
                        <div class="lead-contact">${lead.contact}</div>
                    </div>
                </div>
                ${tag(lead.priority)}
            </div>
            <div class="lead-meta">
                <div class="lead-field">
                    <div class="lead-field-label">Budget</div>
                    <div class="lead-budget">${fmt(lead.budget)}</div>
                </div>
                <div class="lead-field">
                    <div class="lead-field-label">Interest</div>
                    <div class="lead-field-value">${lead.interest}</div>
                </div>
                <div class="lead-field" style="grid-column:span 2">
                    <div class="lead-field-label">Preferred Area</div>
                    <div class="lead-field-value">${lead.neighborhood}</div>
                </div>
            </div>
            ${matches.length > 0 ? `
            <div class="matches-section">
                <div class="matches-label">⬡ ${matches.length} matching propert${matches.length > 1 ? "ies" : "y"}</div>
                <div class="match-list">
                    ${matches.map(p => `
                    <div class="match-item" onclick="openDetail(${p.id})">
                        <span class="match-item-addr">${p.address}</span>
                        <span class="match-item-price">${fmt(p.price)}</span>
                    </div>`).join("")}
                </div>
            </div>` : ""}
            <div class="lead-actions">
                <button class="btn-sm primary" onclick="openShowingForLead(${i})">Schedule Viewing</button>
            </div>`;
        grid.appendChild(card);
    });

    renderPager("leadsGrid", full.length, "leads", () => renderLeads(searchTerms.leads));
}

async function refreshShowings() {
    await fetchTab("showings");
    pages.showings = 1;
    renderShowings();
}

function renderShowings(search = "") {
    const list = document.getElementById("showingsList");
    list.innerHTML = "";

    let full = db.showings;
    if (search) full = full.filter(s =>
        ((s.property || "") + (s.lead || "")).toLowerCase().includes(search)
    );

    document.getElementById("showingCount").textContent =
        full.length + " viewing" + (full.length !== 1 ? "s" : "");

    if (full.length === 0) {
        list.innerHTML = `<div class="empty-state"><div class="empty-icon">◷</div><p>No viewings found</p></div>`;
        return;
    }

    const pageSlice = getPage(full, "showings");

    pageSlice.forEach(s => {
        const dt    = s.datetime ? new Date(s.datetime) : null;
        const day   = dt ? dt.getDate() : "—";
        const month = dt ? dt.toLocaleString("en-PH", { month: "short" }).toUpperCase() : "";
        const time  = dt ? dt.toLocaleString("en-PH", { hour: "numeric", minute: "2-digit", hour12: true }) : "—";

        const row = document.createElement("div");
        row.className = "showing-row";
        row.dataset.searchable = (s.property || "") + (s.lead || "");
        row.innerHTML = `
            <div class="showing-date">
                <div class="showing-day">${day}</div>
                <div class="showing-month">${month}</div>
            </div>
            <div class="showing-info">
                <div class="showing-property">${s.property}</div>
                <div class="showing-lead">with ${s.lead}</div>
            </div>
            <div class="showing-time">${time}</div>
            ${statusSelect(
                    "showings",
                    s.id,
                    s.status,
                    ["Pending", "Confirmed", "Completed", "Cancelled"]
                )}
            <button class="btn-sm" style="flex:0;padding:0 14px;" onclick="removeShowing(${s.id})">Remove</button>`;
        list.appendChild(row);
    });

    renderPager("showingsList", full.length, "showings", () => renderShowings(searchTerms.showings));
}

window.removeShowing = async function(id) {
    if (!confirm("Remove this showing?")) return;
    await deleteEntry("showings", id);
    await refreshShowings();
    toast("Viewing removed.");
};

async function refreshOffers() {
    await fetchTab("offers");
    pages.offers = 1;
    renderOffers();
}

function renderOffers(search = "") {
    const list = document.getElementById("offersList");
    list.innerHTML = "";

    let full = db.offers;
    if (search) full = full.filter(o =>
        ((o.property || o.propertyID || "") + (o.buyer || "")).toLowerCase().includes(search)
    );

    document.getElementById("offerCount").textContent =
        full.length + " offer" + (full.length !== 1 ? "s" : "");

    if (full.length === 0) {
        list.innerHTML = `<div class="empty-state"><div class="empty-icon">◈</div><p>No offers found</p></div>`;
        return;
    }

    const pageSlice = getPage(full, "offers");

    pageSlice.forEach(o => {
        const propLabel = o.property || o.propertyID || "—";
        const row = document.createElement("div");
        row.className = "offer-row";
        row.dataset.searchable = propLabel + o.buyer;
        
        // Remove the button code entirely
        row.innerHTML = `
            <div class="offer-prop">
                <div class="offer-address">${propLabel}</div>
                <div class="offer-buyer">${o.buyer}</div>
            </div>
            <div class="offer-amount">${fmt(o.amount)}</div>
            ${statusSelect(
                    "offers",
                    o.id,
                    o.status,
                    ["Received", "Negotiating", "Accepted", "Rejected"]
                )}
        `;
        list.appendChild(row);
    });

    renderPager("offersList", full.length, "offers", () => renderOffers(searchTerms.offers));
}



window.removeOffer = async function(id) {
    if (!confirm("Remove this offer?")) return;
    await deleteEntry("offers", id);
    await refreshOffers();
    toast("Offer removed.");
};

async function deleteEntry(tab, id) {
    try {
        const body = new FormData();
        body.append("tab", tab);
        body.append("id",  id);
        await fetch("delete.php", { method: "POST", body });
    } catch (err) {
        console.error("Delete failed:", err);
    }
}

window.updateStatus = async function(id, status, select, tab) {

    const body = new FormData();
    body.append("tab", tab);
    body.append("id", id);
    body.append("status", status);

    try {
        const res = await fetch("updateStatus.php", {
            method: "POST",
            body
        });

        const result = await res.json();

        if (result.success) {
            toast("Status updated.");

            if (tab === "offers") {
                await refreshOffers();
            }

            if (tab === "showings") {
                await refreshShowings();
            }

        } else {
            toast("Failed to update status.");
            select.value = select.dataset.old;
        }

    } catch (err) {
        console.error(err);
        toast("Update failed.");
        select.value = select.dataset.old;
    }
};

function populateSelects() {
    const allPropOpts = db.properties.map(p => `<option value="${p.id}">${p.address}</option>`).join("");
    const showingPropOpts = db.properties
        .filter(p => p.status === "Available")
        .map(p => `<option value="${p.id}">${p.address}</option>`).join("");
    const leadOpts = db.leads.map(l => `<option value="${l.id}">${l.name}</option>`).join("");

    const sProp = document.getElementById("s-property");
    if (sProp) sProp.innerHTML = showingPropOpts || "<option>No available properties</option>";

    const oProp = document.getElementById("o-property");
    if (oProp) oProp.innerHTML = allPropOpts || "<option>No properties</option>";

    const sLead = document.getElementById("s-lead");
    if (sLead) sLead.innerHTML = leadOpts || "<option>No leads</option>";
    const oBuyer = document.getElementById("o-buyer");
    if (oBuyer) oBuyer.innerHTML = leadOpts || "<option>No leads</option>";
}

function openModal(id) {
    populateSelects();
    if (id === "showingModal") {
        const dtInput = document.getElementById("s-datetime");
        const now = new Date();
        const pad = n => String(n).padStart(2, "0");
        const minVal = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
        dtInput.min = minVal;
        if (dtInput.value && dtInput.value < minVal) dtInput.value = "";
    }
    document.getElementById(id).classList.add("open");
}

function closeModal(id) {
    document.getElementById(id).classList.remove("open");
}

document.querySelectorAll("[data-close]").forEach(btn => {
    btn.addEventListener("click", () => closeModal(btn.dataset.close));
});

["showingModal"].forEach(id => {
    const modal = document.getElementById(id);

    if (modal) {
        modal.addEventListener("click", e => {
            if (e.target === modal) closeModal(id);
        });
    }
});

window.openShowingModal = function(propIndex) {
    openModal("showingModal");
    if (propIndex != null) {
        setTimeout(() => {
            document.getElementById("s-property").value = db.properties[propIndex]?.id || "";
        }, 10);
    }
};

window.openOfferModal = function(propIndex) {
    openModal("offerModal");
    if (propIndex != null) {
        setTimeout(() => {
            document.getElementById("o-property").value = db.properties[propIndex]?.id || "";
        }, 10);
    }
};

window.openShowingForLead = function(leadIndex) {
    openModal("showingModal");
    setTimeout(() => {
        document.getElementById("s-lead").value = db.leads[leadIndex]?.id || "";
    }, 10);
};

document.getElementById("openAddShowingBtn").addEventListener("click", () => openModal("showingModal"));

document.getElementById("saveShowing").addEventListener("click", async () => {

    const dt = document.getElementById("s-datetime").value;

    if (!dt) { 
        alert("Please select a date and time."); 
        return; 
    }

    const startTime = new Date(dt);
    const endTime = new Date(startTime.getTime() + 60 * 60 * 1000); // +1 hour


    if (startTime < new Date()) {
        alert("Please select a future date and time.");
        return;
    }


    const propId = document.getElementById("s-property").value;
    const leadId = document.getElementById("s-lead").value;


    // Check existing conflicts
    const conflict = db.showings.some(s => {

        if (String(s.propertyID) !== String(propId)) {
            return false;
        }

        const existingStart = new Date(s.datetime);
        const existingEnd = new Date(
            existingStart.getTime() + 60 * 60 * 1000
        );


        // overlapping time check
        return startTime < existingEnd && endTime > existingStart;

    });


    if (conflict) {
        alert(
            "This property already has a viewing scheduled during this time."
        );
        return;
    }



    const body = new FormData();

    body.append("tab", "showings");
    body.append("property", propId);
    body.append("lead", leadId);
    body.append("datetime", dt);
    body.append(
        "status",
        document.getElementById("s-status").value
    );


    const res = await fetch("addTo.php", {
        method:"POST",
        body
    });


    const result = await res.json();


    if(result.success){

        closeModal("showingModal");
        await refreshShowings();

        toast("Viewing scheduled successfully.");

        document
        .querySelector('[data-view="showings"]')
        .click();

    }
    else{
        alert(result.error || "Failed to schedule viewing.");
    }

});

document.getElementById("saveOffer").addEventListener("click", async () => {
    const amount = document.getElementById("o-amount").value;
    if (!amount) { alert("Please enter an offer amount."); return; }

    const body = new FormData();
    body.append("tab",      "offers");
    body.append("property", document.getElementById("o-property").value);
    body.append("buyer",    document.getElementById("o-buyer").value);
    body.append("amount",   amount);
    body.append("status",   document.getElementById("o-status").value);

    await fetch("addTo.php", { method: "POST", body });
    closeModal("offerModal");
    await refreshOffers();
    toast("Offer logged successfully.");
    document.querySelector('[data-view="offers"]').click();
});

function renderReports() {
    const el = document.getElementById("reportsView");
    if (!el) return;

    const props    = db.properties;
    const leads    = db.leads;
    const showings = db.showings;
    const offers   = db.offers;

    const totalProps     = props.length;
    const available = props.filter(p => p.status === "Available").length;
    const renovation = props.filter(p => p.status === "Under Renovation").length;
    const sold = props.filter(p => p.status === "Sold").length;
    const withdrawn = props.filter(p => p.status === "Withdrawn").length;
    const totalLeads     = leads.length;
    const hotLeads       = leads.filter(l => l.priority === "Hot").length;
    const totalShowings  = showings.length;
    const confirmedS     = showings.filter(s => s.status === "Confirmed").length;
    const totalOffers    = offers.length;
    const acceptedOffers = offers.filter(o => o.status === "Accepted").length;
    const totalOfferVal  = offers.reduce((s, o) => s + Number(o.amount || 0), 0);
    const convRate       = totalShowings > 0 ? Math.round((totalOffers / totalShowings) * 100) : 0;

    function barRow(label, count, total, color) {
        const pct = total > 0 ? Math.round((count / total) * 100) : 0;
        return `<div class="rpt-bar-row">
            <span class="rpt-bar-label">${label}</span>
            <div class="rpt-bar-track"><div class="rpt-bar-fill" style="width:${pct}%;background:${color}"></div></div>
            <span class="rpt-bar-val">${count} <span class="rpt-bar-pct">(${pct}%)</span></span>
        </div>`;
    }

    const topOffers = [...offers]
        .sort((a, b) => Number(b.amount) - Number(a.amount))
        .slice(0, 5);

    const offerRows = topOffers.length === 0
        ? `<tr><td colspan="3" style="text-align:center;color:var(--text-muted);padding:18px">No offers logged yet</td></tr>`
        : topOffers.map(o => `
            <tr>
                <td>${o.property || "—"}</td>
                <td>${o.buyer || "—"}</td>
                <td class="rpt-amount">${fmt(o.amount)}</td>
                <td>${tag(o.status)}</td>
            </tr>`).join("");

    const hotC  = leads.filter(l => l.priority === "Hot").length;
    const newC  = leads.filter(l => l.priority === "New").length;
    const coldC = leads.filter(l => l.priority === "Cold").length;

    const now  = new Date();
    const week = new Date(now.getTime() + 7 * 24 * 3600 * 1000);
    const upcoming = showings
        .filter(s => { const d = new Date(s.datetime); return d >= now && d <= week; })
        .sort((a, b) => new Date(a.datetime) - new Date(b.datetime))
        .slice(0, 5);

    const upcomingRows = upcoming.length === 0
        ? `<div class="rpt-empty">No viewings in the next 7 days</div>`
        : upcoming.map(s => {
            const d = new Date(s.datetime);
            const label = d.toLocaleString("en-PH", { month: "short", day: "numeric", hour: "numeric", minute: "2-digit", hour12: true });
            return `<div class="rpt-upcoming-row">
                <div class="rpt-upcoming-time">${label}</div>
                <div class="rpt-upcoming-prop">${s.property || "—"}</div>
                <div class="rpt-upcoming-lead">with ${s.lead || "—"}</div>
                ${tag(s.status)}
            </div>`;
        }).join("");

    el.innerHTML = `
        <div class="rpt-kpi-row">
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${totalProps}</div>
                <div class="rpt-kpi-label">Total Properties</div>
                <div class="rpt-kpi-sub">${available} available · ${renovation} under renovation · ${sold} sold · ${withdrawn} withdrawn</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${totalLeads}</div>
                <div class="rpt-kpi-label">Total Leads</div>
                <div class="rpt-kpi-sub">${hotLeads} hot lead${hotLeads !== 1 ? "s" : ""}</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${totalShowings}</div>
                <div class="rpt-kpi-label">Total Viewings</div>
                <div class="rpt-kpi-sub">${confirmedS} confirmed</div>
            </div>
            <div class="rpt-kpi">
                <div class="rpt-kpi-val">${convRate}%</div>
                <div class="rpt-kpi-label">Offer Conversion</div>
                <div class="rpt-kpi-sub">${acceptedOffers} accepted of ${totalOffers}</div>
            </div>
        </div>
        <div class="rpt-grid">
            <div class="rpt-card">
                <div class="rpt-card-title">Property Status</div>
                ${barRow("Available", available, totalProps, "var(--green-text)")}
                ${barRow("Under Renovation", renovation, totalProps, "var(--gold-text)")}
                ${barRow("Sold", sold, totalProps, "var(--text-muted)")}
                ${barRow("Withdrawn", withdrawn, totalProps, "var(--danger)")}
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Lead Priority</div>
                ${barRow("Hot",  hotC,  totalLeads, "#c8830f")}
                ${barRow("New",  newC,  totalLeads, "var(--blue-text)")}
                ${barRow("Cold", coldC, totalLeads, "var(--text-muted)")}
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Offer Value Summary</div>
                <div class="rpt-stat-block">
                    <div class="rpt-stat">
                        <div class="rpt-stat-val">${fmt(totalOfferVal)}</div>
                        <div class="rpt-stat-label">Total Offer Value</div>
                    </div>
                    <div class="rpt-stat">
                        <div class="rpt-stat-val">${fmt(totalOffers > 0 ? Math.round(totalOfferVal / totalOffers) : 0)}</div>
                        <div class="rpt-stat-label">Avg. Offer Amount</div>
                    </div>
                </div>
                <div style="margin-top:12px">
                    ${barRow("Accepted",    offers.filter(o=>o.status==="Accepted").length,    totalOffers, "var(--green-text)")}
                    ${barRow("Negotiating", offers.filter(o=>o.status==="Negotiating").length,  totalOffers, "#c8830f")}
                    ${barRow("Rejected",    offers.filter(o=>o.status==="Rejected").length,     totalOffers, "var(--danger)")}
                </div>
            </div>
            <div class="rpt-card">
                <div class="rpt-card-title">Viewing Status</div>
                ${barRow("Confirmed", confirmedS, totalShowings, "var(--green-text)")}
                ${barRow("Pending",   showings.filter(s=>s.status==="Pending").length,    totalShowings, "#c8830f")}
                ${barRow("Completed", showings.filter(s=>s.status==="Completed").length,  totalShowings, "var(--text-muted)")}
            </div>
            <div class="rpt-card rpt-span2">
                <div class="rpt-card-title">Top 5 Offers by Amount</div>
                <table class="rpt-table">
                    <thead><tr><th>Property</th><th>Buyer</th><th>Amount</th><th>Status</th></tr></thead>
                    <tbody>${offerRows}</tbody>
                </table>
            </div>
            <div class="rpt-card rpt-span2">
                <div class="rpt-card-title">Upcoming Viewings — Next 7 Days</div>
                <div class="rpt-upcoming-list">${upcomingRows}</div>
            </div>
        </div>`;
}

document.addEventListener("DOMContentLoaded", () => {
    const propModal = document.getElementById("propertyModal");
    const addPropBtn = document.getElementById("addPropertyBtn");
    
    if (addPropBtn) {
        addPropBtn.onclick = () => {
            resetPropertyForm();
            propModal.style.display = "flex";
        };
    }

    // Close buttons handling
    document.querySelectorAll('[data-close="propertyModal"]').forEach(btn => {
        btn.onclick = (e) => {
            e.preventDefault();
            propModal.style.display = "none";
            resetPropertyForm();
        };
    });

    // Handle Form Submit
    const propForm = document.getElementById("propertyForm");
    if (propForm) {
        propForm.onsubmit = async (e) => {
            e.preventDefault();
            
            const formData = new FormData(propForm);
            formData.append("tab", "properties");
            const editId = propForm.dataset.editId;

            let endpoint = "addTo.php";
            if (editId) {
                formData.append("id", editId);
                // Photos already on the listing that weren't removed in the
                // modal — update.php merges these with any newly uploaded files.
                formData.append("existingPhotos", JSON.stringify(existingPhotoPaths));
                endpoint = "update.php";
            }

            try {
                const res = await fetch(endpoint, {
                    method: "POST",
                    body: formData
                });
                const result = await res.json();

                if (result.success) {
                    toast(editId ? "Property updated!" : "Property successfully listed!");
                    propModal.style.display = "none";
                    resetPropertyForm();
                    await fetchTab("properties");
                    renderProperties();
                } else {
                    toast(result.error || "Something went wrong.");
                }
            } catch (err) {
                console.error(err);
                toast("Network communication failure.");
            }
        };
    }

// ==========================================================================
// PORTED FROM INDEX.JS — PREMIUM WORKSPACE PHOTO DRAG-AND-DROP & PREVIEWS
// (state + helpers now live at module scope above, shared by Add and Edit)
// ==========================================================================

// Initialize the premium upload engine
bindPhotoUpload();
});

loadAll().then(() => renderProperties());