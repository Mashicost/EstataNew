let properties    = [];   // current page of listings, from server
let myOffers      = [];   // current page of offers, from server
let myViewings    = [];   // current page of viewings, from server
let activeDetail  = null; // index into `properties`
let activeOffer   = null; // index into `myOffers`
let activeFilter  = "all";
let listingsQuery = "";
let offersQuery   = "";
let viewingsQuery = "";
let listingsPage  = 1;
let offersPage    = 1;
let viewingsPage  = 1;

let profileComplete  = false; // gates the entire offer flow, client side
let lastListingsTotal = 0;
let lastListingsLimit = 8;

// Set of keys ("id:<propertyId>" / "addr:<address>") for every property the
// buyer already has an offer on, across ALL pages of their offers — used to
// block duplicate offers on the same property (one offer per property).
let offeredPropertyKeys = new Set();

const ENDPOINT_GET = "buyerData.php";
const ENDPOINT_ADD = "buyerData.php";

// ── FORMAT ───────────────────────────────────────────────────
const fmt = n => "₱" + Number(n).toLocaleString("en-PH");

// Pulls every page of this buyer's offers (not just the current page shown
// in the UI) and builds a lookup set so duplicate-offer checks are accurate
// no matter where the property/offer happens to be paginated.
async function fetchAllOfferedKeys() {
    const keys = new Set();
    let page = 1;
    let totalPages = 1;

    do {
        const params = new URLSearchParams({ tab: "offers", page, email: buyerEmail });
        let json;
        try {
            json = await fetchJSON(`${ENDPOINT_GET}?${params.toString()}`);
        } catch (e) {
            break;
        }
        if (json.error) break;

        (json.data || []).forEach(o => {
            const pid = o.propertyId ?? o.property_id ?? o.propId ?? o.id;
            if (pid !== undefined && pid !== null) keys.add("id:" + String(pid));
            if (o.property) keys.add("addr:" + String(o.property).trim().toLowerCase());
        });

        const limit = json.limit || 6;
        totalPages = Math.max(1, Math.ceil((json.total || 0) / limit));
        page++;
    } while (page <= totalPages && page <= 200); // safety cap

    return keys;
}

// Refreshes offeredPropertyKeys from the server, then re-renders anything
// on screen that depends on it (listing cards, offer dropdown).
async function refreshOfferedKeys() {
    offeredPropertyKeys = await fetchAllOfferedKeys();
    renderListings(lastListingsTotal, listingsPage, lastListingsLimit);
    populateOfferSelect();
}

// True if the buyer already has an offer logged against this property.
function propertyHasOffer(p) {
    if (!p) return false;
    if (p.id !== undefined && p.id !== null && offeredPropertyKeys.has("id:" + String(p.id))) return true;
    if (p.address && offeredPropertyKeys.has("addr:" + String(p.address).trim().toLowerCase())) return true;
    return false;
}

async function fetchJSON(url, opts = {}) {
    const res = await fetch(url, opts);

    const text = await res.text();

    console.log("========== FETCH ==========");
    console.log("URL:", url);
    console.log("Status:", res.status);
    console.log("Response:");
    console.log(text);

    if (!res.ok) {
        throw new Error(`HTTP ${res.status}\n${text}`);
    }

    try {
        return JSON.parse(text);
    } catch (e) {
        throw new Error("Invalid JSON:\n" + text);
    }
}

// ── INITIAL LOAD ───────────────────────────────────────────────
function loadAll() {
    fetchProfile();
    fetchListings();
    fetchOffers();
    fetchViewings();
    refreshOfferedKeys();
}

// ── VIEWING STATUS TAG ──────────────────────────────────────────
function viewingStatusTag(s) {
    const map = { Pending:"tag-neutral", Confirmed:"tag-green", Rescheduled:"tag-blue", Cancelled:"tag-danger" };
    return `<span class="tag ${map[s] ?? "tag-neutral"}">${s ?? "Pending"}</span>`;
}

// ── FORMAT DATETIME ─────────────────────────────────────────────
function fmtDateTime(dt) {
    if (!dt) return "Time to be confirmed";
    const d = new Date(dt.replace(" ", "T"));
    if (isNaN(d)) return dt;
    return d.toLocaleString("en-PH", { dateStyle: "medium", timeStyle: "short" });
}

// ── STATUS TAG ────────────────────────────────────────────────
function statusTag(s) {
    const map = { Available:"tag-green", Reserved:"tag-blue", Sold:"tag-neutral" };
    return `<span class="tag ${map[s] ?? "tag-neutral"}">${s}</span>`;
}

// ── PAGINATION HELPER ─────────────────────────────────────────
function pagination(current, total, which) {
    if (total <= 1) return "";
    const prevClick = which === "L" ? `fetchListings(${current-1})` : (which === "V" ? `fetchViewings(${current-1})` : `fetchOffers(${current-1})`);
    const nextClick = which === "L" ? `fetchListings(${current+1})` : (which === "V" ? `fetchViewings(${current+1})` : `fetchOffers(${current+1})`);
    const prev = current > 1     ? `<button class="pg-btn" onclick="${prevClick}">‹ Prev</button>` : `<button class="pg-btn" disabled>‹ Prev</button>`;
    const next = current < total ? `<button class="pg-btn" onclick="${nextClick}">Next ›</button>` : `<button class="pg-btn" disabled>Next ›</button>`;
    return `<div class="pagination">${prev}<span class="pg-info">Page ${current} of ${total}</span>${next}</div>`;
}

// ── FETCH + RENDER LISTINGS ────────────────────────────────────
async function fetchListings(page = 1) {
    listingsPage = Math.max(1, page);

    const params = new URLSearchParams({ tab: "properties", page: listingsPage });
    if (activeFilter !== "all") params.set("filter", activeFilter);
    if (listingsQuery) params.set("q", listingsQuery);

    let json;
    try {
        json = await fetchJSON(`${ENDPOINT_GET}?${params.toString()}`);
    } catch (e) {
        toast("Failed to load listings.");
        return;
    }
    if (json.error) { toast("Error: " + json.error); return; }

    properties = json.data || [];
    lastListingsTotal = json.total || 0;
    lastListingsLimit = json.limit || 8;
    renderListings(lastListingsTotal, json.page || listingsPage, lastListingsLimit);
}

function renderListings(total, page, limit) {
console.log(properties);
    const grid = document.getElementById("propertyGrid");
    const totalPages = Math.max(1, Math.ceil(total / limit));

    document.getElementById("listingCount").textContent = total + " propert" + (total === 1 ? "y" : "ies");

    if (!total) {
        grid.innerHTML = `<div class="empty-state"><span>⊞</span><p>No listings found</p></div>`;
        return;
    }

    grid.innerHTML = properties.map((p, idx) => {
        const isAvail  = p.status === "Available";
        const alreadyOffered = propertyHasOffer(p);
        const canOffer = isAvail && profileComplete && !alreadyOffered;
        const blockedReason = alreadyOffered
            ? "You already submitted an offer for this property"
            : (!isAvail ? `Property is ${p.status}` : "Complete your profile to make an offer");
        return `
        <div class="prop-card">
            <div class="prop-photo" onclick="openDetail(${idx})">
            ${(() => {
    let img = "";

    if (p.image) {
        img = p.image;
    } else if (p.photos) {
        try {
            img = JSON.parse(p.photos)?.[0] || "";
        } catch (e) {}
    }

    return img ? `<img src="${img}">` : "🏠";
})()}
            ${statusTag(p.status)}
        </div>
            <div class="prop-body" onclick="openDetail(${idx})">
                <div class="prop-price">${fmt(p.price)}</div>
                <div class="prop-address">${p.address}</div>
                <div class="prop-location">${p.location}</div>
                <div class="prop-specs">
                    <span class="prop-spec">${p.dimensions}</span>
                    <span class="prop-spec">${p.specs}</span>
                </div>
            </div>
            <div class="prop-footer">
                <button class="btn-sm" onclick="openDetail(${idx})">View Details</button>
                <button class="btn-sm primary ${!canOffer ? "btn-disabled" : ""}"
                    ${!canOffer ? `disabled title="${blockedReason}"` : `onclick="openOfferModal(${idx})"`}>
                    ${alreadyOffered ? "Offer Submitted" : "Make Offer"}
                </button>
            </div>
        </div>`;
    }).join("") + `<div class="pg-full-row">${pagination(page, totalPages, "L")}</div>`;
}

// ── FETCH + RENDER MY OFFERS ──────────────────────────────────
async function fetchOffers(page = 1) {
    offersPage = Math.max(1, page);

    const params = new URLSearchParams({ tab: "offers", page: offersPage, email: buyerEmail });
    if (offersQuery) params.set("q", offersQuery);

    let json;
    try {
        json = await fetchJSON(`${ENDPOINT_GET}?${params.toString()}`);
    } catch (e) {
        toast("Failed to load offers.");
        return;
    }
    if (json.error) { toast("Error: " + json.error); return; }

    myOffers = json.data || [];
    renderMyOffers(json.total || 0, json.page || offersPage, json.limit || 6);
}

function renderMyOffers(total, page, limit) {
    const container = document.getElementById("myOffersList");
    const totalPages = Math.max(1, Math.ceil(total / limit));

    document.getElementById("offerCount").textContent = total + " offer" + (total !== 1 ? "s" : "");

    if (!total) {
        container.innerHTML = `<div class="empty-state"><span>◈</span><p>You haven't submitted any offers yet</p></div>`;
        return;
    }

    const sc = { Received:"tag-neutral", Negotiating:"tag-blue", Accepted:"tag-green", Rejected:"tag-danger" };

    container.innerHTML = myOffers.map((o, idx) => `
        <div class="offer-row" onclick="openOfferDetail(${idx})">
            <div class="offer-prop">
                <div class="offer-address">${o.property ?? "—"}</div>
                <div class="offer-sub">Tap to view details</div>
            </div>
            <div class="offer-amount">${fmt(o.amount)}</div>
            <div><span class="tag ${sc[o.status] ?? "tag-neutral"}">${o.status ?? "Received"}</span></div>
            <div class="offer-note">${o.note ? `"${o.note}"` : ""}</div>
        </div>`
    ).join("") + pagination(page, totalPages, "O");
}

// ── FETCH + RENDER MY VIEWINGS ──────────────────────────────────
async function fetchViewings(page = 1) {
    viewingsPage = Math.max(1, page);

    const params = new URLSearchParams({ tab: "viewings", page: viewingsPage, email: buyerEmail });
    if (viewingsQuery) params.set("q", viewingsQuery);

    let json;
    try {
        json = await fetchJSON(`${ENDPOINT_GET}?${params.toString()}`);
    } catch (e) {
        toast("Failed to load viewings.");
        return;
    }
    if (json.error) { toast("Error: " + json.error); return; }

    myViewings = json.data || [];
    renderMyViewings(json.total || 0, json.page || viewingsPage, json.limit || 8);
}

function renderMyViewings(total, page, limit) {
    const container = document.getElementById("myViewingsList");
    const totalPages = Math.max(1, Math.ceil(total / limit));

    document.getElementById("viewingCount").textContent = total + " viewing" + (total !== 1 ? "s" : "");

    if (!total) {
        container.innerHTML = `<div class="empty-state"><span>◷</span><p>No viewings scheduled yet</p></div>`;
        return;
    }

    container.innerHTML = myViewings.map(v => {
        const agentName = (v.agentName || "").trim();
        return `
        <div class="offer-row">
            <div class="offer-prop">
                <div class="offer-address">${v.property ?? "—"}</div>
                <div class="offer-sub">${agentName ? `Agent: ${agentName}` : (v.location ?? "")}</div>
            </div>
            <div class="offer-amount">${fmtDateTime(v.datetime)}</div>
            <div>${viewingStatusTag(v.status)}</div>
            <div class="offer-note">${v.agentContact ? v.agentContact : ""}</div>
        </div>`;
    }).join("") + pagination(page, totalPages, "V");
}

// ── DETAIL DRAWER ─────────────────────────────────────────────
let activePhotos = [];   // photos for the currently open property
let activePhotoIdx = 0;  // which photo is currently shown as the main image

function openDetail(idx) {

    activeDetail = idx;

    const p = properties[idx];
    let photos = [];
    try {
        photos = p.photos ? JSON.parse(p.photos) : [];
    } catch (e) {
        photos = [];
    }
    if (!photos.length && p.image) photos = [p.image];

    activePhotos = photos;
    activePhotoIdx = 0;

    document.getElementById("drawerPrice").textContent = fmt(p.price);

    document.getElementById("drawerAddress").textContent =
        `${p.address} · ${p.location}`;

    document.getElementById("drawerSpecs").innerHTML =
        `<span>${p.dimensions}</span>
         <span>${p.specs}</span>
         ${statusTag(p.status)}`;

    renderDrawerPhoto();
    renderPhotoStrip();

    const offerBtn = document.getElementById("drawerOffer");
    const alreadyOffered = propertyHasOffer(p);
    const canOffer = (p.status === "Available") && profileComplete && !alreadyOffered;

    offerBtn.disabled = !canOffer;

    offerBtn.classList.toggle(
        "btn-disabled",
        !canOffer
    );

    offerBtn.textContent = alreadyOffered ? "Offer Already Submitted" : "Submit an Offer";

    offerBtn.title = !canOffer
        ? (alreadyOffered
            ? "You already submitted an offer for this property"
            : (p.status !== "Available" ? `Property is ${p.status}` : "Complete your profile to make an offer"))
        : "";

    document.getElementById("detailPanel").classList.add("open");
}

// Renders whichever photo is currently selected as the big drawer image.
function renderDrawerPhoto() {
    const drawerPhoto = document.getElementById("drawerPhoto");

    if (activePhotos.length) {
        drawerPhoto.innerHTML = `
            <img src="${activePhotos[activePhotoIdx]}" alt="photo">
            <button class="drawer-close" id="drawerClose">✕</button>
        `;
    } else {
        drawerPhoto.innerHTML = `
            <span>🏠</span>
            <button class="drawer-close" id="drawerClose">✕</button>
        `;
    }

    document.getElementById("drawerClose").onclick = closeDetail;
}

// Renders the row of clickable thumbnails beneath the main photo, plus
// prev/next arrows, so buyers can browse every photo for a listing.
function renderPhotoStrip() {
    const strip  = document.getElementById("drawerPhotoStrip");
    const thumbs = document.getElementById("stripThumbs");

    if (activePhotos.length <= 1) {
        strip.style.display = "none";
        thumbs.innerHTML = "";
        return;
    }

    strip.style.display = "flex";
    thumbs.innerHTML = activePhotos.map((src, i) => `
        <img src="${src}"
             class="strip-thumb ${i === activePhotoIdx ? "active" : ""}"
             onclick="selectPhoto(${i})"
             alt="photo ${i + 1}">
    `).join("");
}

function selectPhoto(i) {
    if (!activePhotos.length) return;
    activePhotoIdx = ((i % activePhotos.length) + activePhotos.length) % activePhotos.length;
    renderDrawerPhoto();
    renderPhotoStrip();
}

document.getElementById("stripPrev").addEventListener("click", () => selectPhoto(activePhotoIdx - 1));
document.getElementById("stripNext").addEventListener("click", () => selectPhoto(activePhotoIdx + 1));

document.getElementById("detailPanel")
.addEventListener("click", e => {

    if (e.target === document.getElementById("detailPanel")) {
        closeDetail();
    }

});

function closeDetail() {
    document.getElementById("detailPanel").classList.remove("open");
    activeDetail = null;
    activePhotos = [];
    activePhotoIdx = 0;
}

document.getElementById("drawerOffer").addEventListener("click", () => {
    if (activeDetail === null) return;
    const idx = activeDetail;
    closeDetail();
    openOfferModal(idx);
});

// ── OFFER DETAIL DRAWER ───────────────────────────────────────
function openOfferDetail(idx) {
    activeOffer = idx;
    const o = myOffers[idx];
    const sc = { Received:"tag-neutral", Negotiating:"tag-blue", Accepted:"tag-green", Rejected:"tag-danger" };
    document.getElementById("offerDetailAmount").textContent   = fmt(o.amount);
    document.getElementById("offerDetailProp").textContent     = o.property ?? "—";
    document.getElementById("offerDetailStatus").innerHTML     = `<span class="tag ${sc[o.status] ?? "tag-neutral"}">${o.status ?? "Received"}</span>`;
    document.getElementById("offerDetailNote").textContent     = o.note || "No message attached.";
    document.getElementById("offerDetailNote").style.color     = o.note ? "var(--text)" : "var(--text-muted)";
    document.getElementById("offerDetailPanel").classList.add("open");
}

function closeOfferDetail() {
    document.getElementById("offerDetailPanel").classList.remove("open");
    activeOffer = null;
}

// ── OFFER MODAL ───────────────────────────────────────────────
// Pulls the FULL list of available properties (not just the current listings
// page) so the dropdown always has every option a buyer could pick.
async function populateOfferSelect() {
    let json;
    try {
        json = await fetchJSON(`${ENDPOINT_GET}?tab=availableList`);
    } catch (e) {
        return;
    }
    if (json.error) return;

    document.getElementById("o-property").innerHTML = (json.data || [])
        .filter(p => !propertyHasOffer(p))
        .map(p => `<option value="${p.id}">${p.address}</option>`).join("");
}

function openOfferModal(idx) {
    if (!profileComplete) {
        toast("Please complete your profile before making an offer.");
        document.querySelector('[data-view="profile"]').click();
        return;
    }
    if (idx !== null && properties[idx] && propertyHasOffer(properties[idx])) {
        toast("You already submitted an offer for this property.");
        return;
    }
    populateOfferSelect().then(() => {
        if (idx !== null && properties[idx]) {
            const p = properties[idx];
            [...document.getElementById("o-property").options].forEach(opt => {
                if (String(opt.value) === String(p.id)) opt.selected = true;
            });
        }
    });
    document.getElementById("offerModal").classList.add("open");
}

document.getElementById("saveOffer").addEventListener("click", async () => {
    const propId = document.getElementById("o-property").value;
    const amount = document.getElementById("o-amount").value;
    const note   = document.getElementById("o-note").value.trim();

    if (!propId) { alert("Please select a property."); return; }
    if (!amount || Number(amount) <= 0) { alert("Please enter a valid offer amount."); return; }

    const saveBtn = document.getElementById("saveOffer");
    saveBtn.disabled = true;
    saveBtn.textContent = "Submitting…";

    const formData = new FormData();
    formData.append("tab", "buyerOffer");
    formData.append("property", propId);
    formData.append("amount", amount);
    formData.append("note", note);
    formData.append("buyerName", buyerName);
    formData.append("buyerEmail", buyerEmail);

    let json;
    try {
        json = await fetchJSON(ENDPOINT_ADD, { method: "POST", body: formData });
    }  catch (e) {
    console.error(e);
    alert(e.message);
    toast("Network error submitting offer.");
    saveBtn.disabled = false;
    saveBtn.textContent = "Submit Offer";
    return;
}

    saveBtn.disabled = false;
    saveBtn.textContent = "Submit Offer";

    if (!json.success) {
        toast(json.error || "Failed to submit offer.");
        return;
    }

    closeModal("offerModal");
    document.getElementById("o-amount").value = "";
    document.getElementById("o-note").value   = "";

    await fetchOffers(1);
    await fetchListings(listingsPage);
    await refreshOfferedKeys();
    toast("Offer submitted successfully.");
    document.querySelector('[data-view="my-offers"]').click();
});

// ── PROFILE ──────────────────────────────────────────────────
async function fetchProfile() {
    let json;
    try {
        json = await fetchJSON(`${ENDPOINT_GET}?tab=profile&email=${encodeURIComponent(buyerEmail)}`);
    } catch (e) {
        toast("Failed to load profile.");
        return;
    }
    if (json.error) { toast("Error: " + json.error); return; }

    const p = json.data;
    document.getElementById("p-firstName").value   = p.firstName ?? "";
    document.getElementById("p-lastName").value    = p.lastName ?? "";
    document.getElementById("p-email").value       = p.email ?? "";
    document.getElementById("p-contact").value      = p.contact ?? "";
    document.getElementById("p-budget").value       = Number(p.budget) > 0 ? p.budget : "";
    document.getElementById("p-interest").value     = p.interest ?? "";
    document.getElementById("p-neighborhood").value = p.neighborhood ?? "";

    profileComplete = !!p.complete;
    applyProfileGating();
}

// Re-renders whatever's currently showing so Make Offer buttons and the
// incomplete-profile banners reflect the latest profileComplete state.
function applyProfileGating() {
    document.getElementById("profileBanner").style.display         = profileComplete ? "none" : "flex";
    document.getElementById("listingsProfileBanner").style.display = profileComplete ? "none" : "flex";
    renderListings(lastListingsTotal, listingsPage, lastListingsLimit);
}

document.getElementById("listingsProfileLink").addEventListener("click", e => {
    e.preventDefault();
    document.querySelector('[data-view="profile"]').click();
});

document.getElementById("saveProfile").addEventListener("click", async () => {
    const contact      = document.getElementById("p-contact").value.trim();
    const budget       = document.getElementById("p-budget").value;
    const interest     = document.getElementById("p-interest").value.trim();
    const neighborhood = document.getElementById("p-neighborhood").value.trim();

    if (!contact || !budget || Number(budget) <= 0 || !interest || !neighborhood) {
        alert("Please fill out every field before saving.");
        return;
    }

    if (!/^0\d{10}$/.test(contact)) {
        alert("Phone number must be 11 digits and start with 0 (e.g. 09171234567).");
        return;
    }

    const btn = document.getElementById("saveProfile");
    btn.disabled = true;
    btn.textContent = "Saving…";

    const formData = new FormData();
    formData.append("tab", "saveProfile");
    formData.append("email", buyerEmail);
    formData.append("contact", contact);
    formData.append("budget", budget);
    formData.append("interest", interest);
    formData.append("neighborhood", neighborhood);

    let json;
    try {
        json = await fetchJSON(ENDPOINT_ADD, { method: "POST", body: formData });
    }  catch (e) {
    console.error(e);
    alert(e.message);
    toast("Network error saving profile.");
    btn.disabled = false;
    btn.textContent = "Save Profile";
    return;
}

    btn.disabled = false;
    btn.textContent = "Save Profile";

    if (!json.success) {
        toast(json.error || "Failed to save profile.");
        return;
    }

    toast("Profile saved.");
    await fetchProfile();
});

// ── NAV ──────────────────────────────────────────────────────
document.querySelectorAll(".nav-item").forEach(item => {
    item.addEventListener("click", () => {
        document.querySelectorAll(".nav-item").forEach(i => i.classList.remove("active"));
        document.querySelectorAll(".view").forEach(v => v.classList.remove("active"));
        item.classList.add("active");
        const view = item.dataset.view;
        document.getElementById("view-" + view).classList.add("active");
        const titles = { listings:"Available Listings", "my-offers":"My Offers", viewings:"My Viewings", profile:"My Profile" };
        document.getElementById("pageTitle").textContent      = titles[view];
        document.getElementById("breadcrumbSpan").textContent = titles[view];
        document.getElementById("mainSearch").value = "";
        listingsQuery = "";
        offersQuery   = "";
        viewingsQuery = "";
        closeDetail();
        closeOfferDetail();
        if (view === "listings")  fetchListings(1);
        if (view === "my-offers") fetchOffers(1);
        if (view === "viewings")  fetchViewings(1);
        if (view === "profile")   fetchProfile();
    });
});

// ── FILTER TABS ───────────────────────────────────────────────
document.querySelectorAll(".ftab[data-filter]").forEach(btn => {
    btn.addEventListener("click", () => {
        document.querySelectorAll(".ftab[data-filter]").forEach(b => b.classList.remove("active"));
        btn.classList.add("active");
        activeFilter = btn.dataset.filter;
        fetchListings(1);
    });
});

// ── SEARCH (debounced) ─────────────────────────────────────────
let searchDebounce = null;
document.getElementById("mainSearch").addEventListener("input", function() {
    const q = this.value.toLowerCase();
    clearTimeout(searchDebounce);
    searchDebounce = setTimeout(() => {
        const view = document.querySelector(".view.active")?.id;
        if (view === "view-listings")  { listingsQuery = q; fetchListings(1); }
        if (view === "view-my-offers") { offersQuery   = q; fetchOffers(1);   }
        if (view === "view-viewings")  { viewingsQuery = q; fetchViewings(1); }
    }, 300);
});

// ── MODAL UTILS ───────────────────────────────────────────────
function closeModal(id) { document.getElementById(id).classList.remove("open"); }

document.querySelectorAll("[data-close]").forEach(btn => {
    btn.addEventListener("click", () => closeModal(btn.dataset.close));
});
document.querySelectorAll(".modal-overlay").forEach(overlay => {
    overlay.addEventListener("click", e => { if (e.target === overlay) closeModal(overlay.id); });
});

// ── TOAST ────────────────────────────────────────────────────
function toast(msg) {
    const t = document.getElementById("toast");
    document.getElementById("toastMsg").textContent = msg;
    t.classList.add("show");
    setTimeout(() => t.classList.remove("show"), 3000);
}

// ── INIT ─────────────────────────────────────────────────────
loadAll();