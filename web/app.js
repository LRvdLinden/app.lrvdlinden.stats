// LRvdLinden Stats (stats.lrvdlinden.app): dashboard voor al je apps op de eigen API in /api (zelfde server).
// Routes: #  = alle apps, #<app>/<onderdeel> (overview, appstore, android, website, updates, feedback, reviews, testflight, report, status),
// #report = weekoverzicht van alle apps. Elk beheer-verzoek over één app krijgt ?app=<id> (zie CONTRACT.md).
const API = (/^(localhost|127\.)/.test(location.hostname) && new URLSearchParams(location.search).get("api")) || "/api";
const EN = !/^nl\b/i.test(navigator.language || "nl");

// Teksten: Nederlands is de sleutel, Engels als het apparaat niet Nederlands is.
const T_EN = {
  "Cijfers van al je apps": "Numbers for all your apps", "Alle apps": "All apps", "Dashboard": "Dashboard", "App Store": "App Store",
  "Android": "Android", "Website": "Website", "Status": "Status", "Apps": "Apps", "Sterren": "Rating", "Live": "Live",
  "Downloads 7 d": "Downloads 7 d", "Downloads 30 d": "Downloads 30 d", "Weekoverzicht van alle apps": "Weekly summary of all apps",
  "Nog niet gevonden in App Store Connect": "Not found in App Store Connect yet", "Site": "Site", "App Store-pagina": "App Store page",
  "Alles ophalen": "Fetch everything", "Gebruikersnaam": "Username", "Wachtwoord": "Password", "Inloggen": "Sign in",
  "LRvdLinden Stats": "LRvdLinden Stats", "Update-meldingen": "Update notifications", "Uitloggen": "Sign out", "Vernieuwen": "Refresh",
  "Downloads (App Store)": "Downloads (App Store)", "Android-kliks": "Android clicks", "Android actief": "Android active",
  "Apparaten met update-melding": "Devices with update alerts", "Downloads per platform": "Downloads per platform",
  "Downloads per dag": "Downloads per day", "Eerste downloads uit App Store Connect; Android = downloadkliks op de website":
  "First-time downloads from App Store Connect; Android = download clicks on the website", "Live in de App Store": "Live in the App Store",
  "Huidige Android-versie": "Current Android version", "Per versie": "Per version", "Versie": "Version", "Downloads": "Downloads",
  "Updates": "Updates", "Opnieuw gedownload": "Redownloads", "Landen": "Countries", "Land": "Country", "Actieve installaties per dag": "Active installs per day",
  "Installaties per versie": "Installs per version", "Actief 7 d": "Active 7 d", "Actief 30 d": "Active 30 d", "Totaal": "Total",
  "Android-versie instellen": "Set Android version", "Opslaan": "Save", "Volg android.json": "Follow android.json", "Bron": "Source",
  "Notities (NL)": "Notes (NL)", "Notities (EN)": "Notes (EN)", "Downloadkliks per dag": "Download clicks per day", "Pagina": "Page", "Taal": "Language",
  "Kliks": "Clicks", "Platform": "Platform", "Automatisch versturen": "Send automatically", "Nu controleren": "Check now",
  "Versturen naar": "Send to", "Testmelding": "Test notification", "Apparaten": "Devices", "Laatst gezien": "Last seen", "Meldingen": "Notifications",
  "Ontvangers": "Recipients", "Gelukt": "Delivered", "Mislukt": "Failed", "Soort": "Kind", "Server": "Server", "Database": "Database",
  "Nooit": "Never", "nog niet": "not yet", "Nu ophalen": "Fetch now", "Opgeslagen": "Saved", "Verstuurd": "Sent", "Klaar": "Done",
  "Geen gegevens in deze periode.": "No data in this period.", "Laatste dag uit App Store Connect": "Last day from App Store Connect",
  "Gemeld": "Notified", "Tijd": "Time", "Wacht op versturen": "Waiting to be sent", "Omgeving": "Environment", "Antwoord van Apple": "Apple's response",
  "TestFlight-feedback": "TestFlight feedback", "Reviews": "Reviews", "TestFlight": "TestFlight", "Weekoverzicht": "Weekly summary",
  "Open feedback": "Open feedback", "Reviews zonder antwoord": "Unanswered reviews", "Op de nieuwste versie": "On the latest version",
  "Overstap naar de nieuwste versie": "Moving to the latest version", "Actieve Apple-apparaten per versie": "Active Apple devices per version",
  "Aflevering van update-meldingen": "Delivery of update notifications", "Opgeruimd": "Cleaned up", "Uitgeschakeld": "Disabled", "Reden": "Reason",
  "Afgehandeld": "Handled", "Openen": "Open", "Crashlog": "Crash log", "Antwoorden": "Reply", "Antwoord": "Response", "Verwijderen": "Delete",
  "Sterren per land": "Ratings per country", "Gemiddeld": "Average", "Aantal": "Count", "Testers": "Testers", "Groepen": "Groups", "Verloopt": "Expires",
  "Openbare link": "Public link", "Paginaweergaven": "Page views", "Weergaven per dag": "Views per day", "Verwijzers": "Referrers", "Direct": "Direct",
  "Conversie": "Conversion", "Minimumversie": "Minimum version", "Dringende tekst (NL)": "Urgent text (NL)", "Dringende tekst (EN)": "Urgent text (EN)",
  "Notities voor deze versie": "Notes for this version", "Exporteren (CSV)": "Export (CSV)", "Deze week": "This week", "Vorige week": "Previous week",
  "Nu versturen": "Send now", "Eerdere weken": "Earlier weeks", "Meldingen aan beheerder": "Notifications to the admin", "Alles": "All",
};
const t = (s) => (EN && T_EN[s]) || s;
document.querySelectorAll("[data-t]").forEach((el) => (el.textContent = t(el.textContent.trim())));
document.querySelectorAll("[data-ph]").forEach((el) => (el.placeholder = t(el.dataset.ph)));
if (EN) document.documentElement.lang = "en";

const PF = {
  ios: ["iPhone", "#E8352F"], ipados: ["iPad", "#F59E0B"], macos: ["Mac", "#3B82F6"], watchos: ["Apple Watch", "#16A34A"],
  android: ["Android", "#14B8A6"], other: [EN ? "Other" : "Overig", "#9CA3AF"],
};
const VERSION_COLORS = ["#E8352F", "#3B82F6", "#F59E0B", "#14B8A6", "#8B5CF6", "#9CA3AF"];

const $ = (id) => document.getElementById(id);
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const nf = new Intl.NumberFormat(EN ? "en-GB" : "nl-NL");
const num = (n) => nf.format(n || 0);
const store = {
  get: (k) => { try { return localStorage.getItem(k); } catch { return null; } },
  set: (k, v) => { try { v == null ? localStorage.removeItem(k) : localStorage.setItem(k, v); } catch {} },
};
let token = store.get("stats.token");
let cache = {};          // per app: {overview, days}
let apps = null;         // GET /beheer/apps
let cur = { app: "", view: "" };
const GLOBAL_PATHS = ["/beheer/login", "/beheer/apps", "/beheer/push/register", "/beheer/push/test", "/beheer/report/send"];
const appInfo = (id = cur.app) => (apps?.apps || []).find((a) => a.id === id);
const host = (u) => { try { return new URL(u).host.replace(/^www\./, ""); } catch { return ""; } };
const siteName = () => host(appInfo()?.site || "") || t("Website");

function toast(text) {
  const el = $("toast"); el.textContent = text; el.hidden = false;
  clearTimeout(toast.timer); toast.timer = setTimeout(() => (el.hidden = true), 2600);
}
/** Verzoek naar de API; beheer-verzoeken over één app krijgen automatisch &app=<id>. */
function withApp(path) {
  if (!cur.app || !path.startsWith("/beheer/") || GLOBAL_PATHS.includes(path.split("?")[0]) || /[?&]app=/.test(path)) return path;
  return path + (path.includes("?") ? "&" : "?") + "app=" + encodeURIComponent(cur.app);
}
async function api(method, path, body) {
  path = withApp(path);
  const res = await fetch(API + path, {
    method,
    headers: { ...(token ? { authorization: `Bearer ${token}` } : {}), ...(body !== undefined ? { "content-type": "application/json" } : {}) },
    body: body !== undefined ? JSON.stringify(body) : undefined,
  });
  let data = null;
  try { data = await res.json(); } catch {}
  if (res.status === 401 && !path.startsWith("/beheer/login")) { logout(); throw new Error(data?.error || "Niet ingelogd"); }
  if (!res.ok) throw new Error(data?.error || `HTTP ${res.status}`);
  return data;
}
const when = (sec) => {
  if (!sec) return t("Nooit");
  const s = Math.round(Date.now() / 1000 - sec);
  if (s < 60) return EN ? "just now" : "zojuist";
  if (s < 3600) return `${Math.floor(s / 60)} min`;
  if (s < 86400) return `${Math.floor(s / 3600)} ${EN ? "h ago" : "uur geleden"}`;
  const d = Math.floor(s / 86400);
  return EN ? `${d} day${d === 1 ? "" : "s"} ago` : `${d} ${d === 1 ? "dag" : "dagen"} geleden`;
};
const dayLabel = (d) => new Date(d + "T12:00:00").toLocaleDateString(EN ? "en-GB" : "nl-NL", { day: "numeric", month: "short" });

// ------------------------------------------------------------------ grafieken (SVG, geen externe bibliotheken)

/** Gestapelde staven per dag. series: [{key,label,color}] */
function barChart(rows, series, { height = 200 } = {}) {
  const W = 760, H = height, pad = { l: 34, r: 6, t: 8, b: 22 };
  const tot = rows.map((r) => series.reduce((s, x) => s + (r[x.key] || 0), 0));
  const max = Math.max(1, ...tot);
  const step = niceStep(max);
  const top = Math.ceil(max / step) * step;
  const bw = (W - pad.l - pad.r) / rows.length;
  const y = (v) => pad.t + (H - pad.t - pad.b) * (1 - v / top);
  let g = "";
  for (let v = 0; v <= top; v += step) g += `<line class="grid-line" x1="${pad.l}" x2="${W - pad.r}" y1="${y(v)}" y2="${y(v)}"/><text class="axis" x="${pad.l - 6}" y="${y(v) + 3}" text-anchor="end">${num(v)}</text>`;
  const every = Math.ceil(rows.length / 8);
  rows.forEach((r, i) => {
    let acc = 0;
    const x = pad.l + i * bw + Math.max(0.5, bw * 0.12);
    const w = Math.max(1, bw * 0.76);
    const tip = `${dayLabel(r.day)}: ` + series.map((s) => `${s.label} ${num(r[s.key] || 0)}`).join(", ");
    series.forEach((s) => {
      const v = r[s.key] || 0;
      if (!v) return;
      g += `<rect x="${x}" y="${y(acc + v)}" width="${w}" height="${Math.max(0, y(acc) - y(acc + v))}" fill="${s.color}" rx="1.5"><title>${esc(tip)}</title></rect>`;
      acc += v;
    });
    if (i % every === 0) g += `<text class="axis" x="${x + w / 2}" y="${H - 6}" text-anchor="middle">${esc(dayLabel(r.day))}</text>`;
  });
  const legend = series.map((s) => `<span><i style="background:${s.color}"></i>${esc(s.label)}</span>`).join("");
  const empty = tot.every((v) => !v) ? `<p class="muted">${t("Geen gegevens in deze periode.")}</p>` : "";
  return `<div class="chart">${empty}<svg viewBox="0 0 ${W} ${H}" role="img">${g}</svg><div class="legend">${legend}</div></div>`;
}
function niceStep(max) {
  const raw = max / 4, p = Math.pow(10, Math.floor(Math.log10(raw)));
  return Math.max(1, [1, 2, 5, 10].map((m) => m * p).find((s) => s >= raw));
}
const tile = (label, value, note = "", color) =>
  `<div class="card tile"><div class="label">${color ? `<span class="dot" style="background:${color}"></span>` : ""}${esc(t(label))}</div><div class="value">${num(value)}</div><div class="note">${note}</div></div>`;
const table = (head, rows) => `<table><thead><tr>${head.map((h) => `<th class="${h[1] || ""}">${esc(t(h[0]))}</th>`).join("")}</tr></thead><tbody>${rows.join("") || `<tr><td colspan="${head.length}" class="muted">${t("Geen gegevens in deze periode.")}</td></tr>`}</tbody></table>`;
const barCell = (v, max) => `<div class="bar-cell"><span style="width:${Math.round((v / Math.max(1, max)) * 120)}px"></span>${num(v)}</div>`;


const ratingNote = (r) => (r && r.length ? r.filter((x) => x.count).map((x) => `${x.country} ★${x.average.toFixed(1)}`).join(" · ") : "") || "–";
function adoptionBars(a) {
  const rows = [["ios", "iPhone / iPad"], ["macos", "Mac"], ["android", "Android"]].filter(([k]) => k !== "android" || appInfo()?.android).map(([k, label]) => {
    const x = a[k] || {};
    const pct = x.share ?? 0;
    return `<div class="adopt"><div class="adopt-head"><b>${label}</b><span class="muted">${x.latest ? esc(x.latest) + (x.build ? ` (${x.build})` : "") : t("nog niet")}</span>
      <span>${x.share == null ? "–" : pct + "%"} <span class="muted">${num(x.onLatest)} / ${num(x.active)}</span></span></div>
      <div class="adopt-bar"><span style="width:${pct}%;background:${PF[k === "macos" ? "macos" : k === "android" ? "android" : "ios"][1]}"></span></div></div>`;
  });
  return rows.join("");
}
const fmtDate = (sec) => (sec ? new Date(sec * 1000).toLocaleString(EN ? "en-GB" : "nl-NL", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }) : "–");

// ------------------------------------------------------------------ login en routing

function showLogin() { $("login").hidden = false; $("app").hidden = true; $("user").focus(); }
function showApp() { $("login").hidden = true; $("app").hidden = false; $("whoami").textContent = store.get("stats.user") || ""; route(); }
function logout() { token = null; apps = null; store.set("stats.token", null); showLogin(); }
$("loginForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  $("loginBtn").disabled = true; $("loginError").hidden = true;
  try {
    const r = await api("POST", "/beheer/login", { user: $("user").value.trim(), password: $("password").value });
    token = r.token; store.set("stats.token", r.token); store.set("stats.user", r.user);
    $("password").value = ""; showApp();
  } catch (err) { $("loginError").textContent = err.message; $("loginError").hidden = false; }
  finally { $("loginBtn").disabled = false; }
});
$("logout").addEventListener("click", logout);
$("refresh").addEventListener("click", () => { cache = {}; apps = null; route(); });
$("range").value = store.get("stats.days") || "30";
for (const o of $("range").options) o.textContent = `${o.value} ${EN ? "days" : "dagen"}`;
$("range").addEventListener("change", () => { store.set("stats.days", $("range").value); cache = {}; route(); });
window.addEventListener("hashchange", route);

// Onderdelen per app (sleutel = deel van de hash, zie CONTRACT.md). Oude Weekdot-namen blijven werken.
const SECTIONS = [
  ["overview", "Dashboard"], ["appstore", "App Store"], ["android", "Android"], ["website", "Website"], ["updates", "Update-meldingen"],
  ["feedback", "TestFlight-feedback"], ["reviews", "Reviews"], ["testflight", "TestFlight"], ["report", "Weekoverzicht"], ["status", "Status"],
];
const ALIAS = { dashboard: "overview", apple: "appstore" };
const VIEWS = { overview: viewDashboard, appstore: viewApple, android: viewAndroid, website: viewWebsite, updates: viewUpdates, status: viewStatus,
  feedback: viewFeedback, reviews: viewReviews, testflight: viewTestflight, report: viewReport };

async function loadApps(force = false) {
  if (!apps || force) apps = await api("GET", "/beheer/apps");
  return apps;
}
/** Hash → {app, view}. "#" of "#report"/"#status" zonder app = alle apps. */
function parseHash() {
  const parts = decodeURIComponent(location.hash.slice(1)).split("?")[0].split("/").filter(Boolean);
  const ids = (apps?.apps || []).map((a) => a.id);
  if (parts[0] && ids.includes(parts[0])) {
    let view = ALIAS[parts[1]] || parts[1] || "overview";
    if (!VIEWS[view]) view = "overview";
    if (view === "android" && !appInfo(parts[0])?.android) view = "overview";
    return { app: parts[0], view };
  }
  return { app: "", view: parts[0] === "report" ? "report" : "all" };
}
function renderNav() {
  const list = apps?.apps || [];
  $("apps").innerHTML = `<a href="#" class="${cur.app ? "" : "on"}"><img class="appicon" src="img/icon.png" alt="" width="22" height="22">${esc(t("Alle apps"))}</a>` +
    list.map((a) => `<a href="#${esc(a.id)}" class="${a.id === cur.app ? "on" : ""}" style="--c:${esc(a.color)}"><img class="appicon" src="img/apps/${esc(a.id)}.png?v=20261214b" alt="" width="22" height="22">${esc(a.name)}
      ${(a.counts?.openFeedback || 0) + (a.counts?.unansweredReviews || 0) ? `<em>${num((a.counts.openFeedback || 0) + (a.counts.unansweredReviews || 0))}</em>` : ""}</a>`).join("");
  const a = appInfo();
  $("nav").hidden = !a;
  $("navTitle").hidden = !a;
  if (a) {
    $("navTitle").textContent = a.name;
    $("nav").innerHTML = SECTIONS.filter(([k]) => k !== "android" || a.android)
      .map(([k, label]) => `<a href="#${esc(a.id)}/${k}" class="${k === cur.view ? "on" : ""}">${esc(t(label))}</a>`).join("");
  }
  document.documentElement.style.setProperty("--brand", a?.color || "#6366F1");
  const sel = $("appSelect");
  sel.innerHTML = `<option value="">${esc(t("Alle apps"))}</option>` + list.map((x) => `<option value="${esc(x.id)}" ${x.id === cur.app ? "selected" : ""}>${esc(x.name)}</option>`).join("");
}
$("appSelect").addEventListener("change", (e) => { location.hash = e.target.value ? "#" + e.target.value : "#"; });

async function route() {
  $("error").hidden = true;
  try {
    await loadApps();
    cur = parseHash();
    renderNav();
    const a = appInfo();
    const label = a ? `${a.name} · ${t((SECTIONS.find(([k]) => k === cur.view) || [, "Dashboard"])[1])}` : cur.view === "report" ? t("Weekoverzicht van alle apps") : t("Alle apps");
    $("title").textContent = label;
    document.title = `${label} · LRvdLinden Stats`;
    if (!a) await viewAll();
    else await VIEWS[cur.view]();
    $("updated").textContent = new Date().toLocaleTimeString(EN ? "en-GB" : "nl-NL", { hour: "2-digit", minute: "2-digit" });
  } catch (err) { $("error").textContent = err.message; $("error").hidden = false; }
}
async function overview() {
  const days = $("range").value;
  const c = (cache[cur.app] ||= {});
  if (!c.overview || c.days !== days) { c.overview = await api("GET", `/beheer/overview?days=${days}`); c.days = days; }
  return c.overview;
}
const ov = () => cache[cur.app]?.overview;

// ------------------------------------------------------------------ alle apps

async function viewAll() {
  const list = apps.apps || [];
  const liveTxt = (l) => (l?.version ? `${esc(l.version)}${l.build ? ` <span class="muted">(${l.build})</span>` : ""}` : "–");
  const avg = (r) => { const x = (r || []).filter((y) => y.count); if (!x.length) return "–";
    const n = x.reduce((s, y) => s + y.count, 0); return "★ " + (x.reduce((s, y) => s + y.average * y.count, 0) / n).toFixed(1) + ` <span class="muted">(${num(n)})</span>`; };
  const sum = (k) => list.reduce((s, a) => s + (a[k] || 0), 0);
  const st = apps.status || {};
  $("view").innerHTML = `
    ${st.appStoreConnect === false ? `<div class="banner">App Store Connect ${EN ? "is not configured yet" : "is nog niet ingesteld"} (KEY_ID_APPSTORE_CONNECT · ISSUER_ID_APPSTORE_CONNECT · APPSTORE_CONNECT_P8 · VENDOR_APPSTORE_CONNECT)</div>` : ""}
    <div class="grid">
      ${tile("Downloads 7 d", sum("downloads7"), "App Store Connect")}
      ${tile("Downloads 30 d", sum("downloads30"), "App Store Connect")}
      ${tile("Open feedback", list.reduce((s, a) => s + (a.counts?.openFeedback || 0), 0), "TestFlight")}
      ${tile("Reviews zonder antwoord", list.reduce((s, a) => s + (a.counts?.unansweredReviews || 0), 0), "App Store")}
    </div>
    <div class="apps-grid">${list.map((a) => `<a class="card app-card" href="#${esc(a.id)}" style="--c:${esc(a.color)}">
      <div class="app-head"><img class="appicon big" src="img/apps/${esc(a.id)}.png?v=20261214b" alt="" width="32" height="32"><b>${esc(a.name)}</b>
        ${a.appleId ? "" : `<span class="pill warn">${t("Nog niet gevonden in App Store Connect")}</span>`}</div>
      <div class="app-nums"><div><span class="muted">${t("Downloads 7 d")}</span><b>${num(a.downloads7)}</b></div>
        <div><span class="muted">${t("Downloads 30 d")}</span><b>${num(a.downloads30)}</b></div></div>
      <dl class="kv">
        <dt>iPhone / iPad</dt><dd>${liveTxt(a.live?.ios)}</dd>
        <dt>Mac</dt><dd>${liveTxt(a.live?.macos)}</dd>
        <dt>${t("Sterren")}</dt><dd>${avg(a.ratings)}</dd>
        <dt>${t("Open feedback")}</dt><dd>${a.counts?.openFeedback ? `<span class="pill warn">${num(a.counts.openFeedback)}</span>` : "0"}</dd>
        <dt>${t("Reviews zonder antwoord")}</dt><dd>${a.counts?.unansweredReviews ? `<span class="pill warn">${num(a.counts.unansweredReviews)}</span>` : "0"}</dd>
      </dl></a>`).join("")}</div>
    <div class="card"><h2>${t("Weekoverzicht van alle apps")}</h2>
      <p class="muted" style="margin-top:0">${EN ? "Every Monday from 08:00 one notification in LRbeheer with all apps (and by email if REPORT_EMAIL is set)." : "Elke maandag vanaf 8:00 één melding in LRbeheer met alle apps (en per e-mail als REPORT_EMAIL is ingesteld)."}</p>
      <div class="row"><button class="btn primary" id="repAll">${t("Nu versturen")}</button><button class="btn" id="syncAll">${t("Alles ophalen")}</button>
        <span class="muted">Sales &amp; Trends: ${when(st.lastSalesSync)} · ${t("Laatste dag uit App Store Connect")}: ${esc(st.salesLastDay || t("nog niet"))}</span></div></div>
    <div class="card"><h2>${t("Meldingen aan beheerder")}<small>LRbeheer</small></h2><div id="notices" class="muted">…</div></div>`;
  $("repAll").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/report/send", {}); toast(t("Verstuurd")); } catch (err) { toast(err.message); } e.target.disabled = false; });
  $("syncAll").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/sync", {}); toast(t("Klaar")); } catch (err) { toast(err.message); } cache = {}; apps = null; route(); });
  try {
    const n = await api("GET", "/beheer/push/notices");
    const name = (id) => appInfo(id)?.name || "–";
    $("notices").outerHTML = table([["Tijd"], ["Apps"], ["Soort"], ["Meldingen"], ["Gelukt", "num"]],
      n.notices.map((x) => `<tr><td>${when(x.at)}</td><td>${esc(x.app ? name(x.app) : t("Alle apps"))}</td><td>${esc(x.kind)}</td><td><b>${esc(x.title)}</b><br><span class="muted">${esc(x.body || "")}</span></td><td class="num">${num(x.sent)}${x.failed ? ` <span class="bad">/ ${num(x.failed)}</span>` : ""}</td></tr>`));
  } catch (err) { $("notices").textContent = err.message; }
}

// ------------------------------------------------------------------ dashboard

async function viewDashboard() {
  const o = await overview();
  const tt = o.totals;
  const live = (pf) => o.live[pf]?.live?.version ? `${o.live[pf].live.version} (${o.live[pf].live.build ?? "?"})` : t("nog niet");
  const a = o.android;
  $("view").innerHTML = `
    <div class="grid">
      ${tile("Downloads (App Store)", tt.appleDownloads, `${num(tt.appleUpdates)} ${t("Updates").toLowerCase()} · ${num(tt.appleRedownloads)} ${t("Opnieuw gedownload").toLowerCase()}`)}
      ${o.app?.android ?? appInfo()?.android ? `${tile("Android-kliks", tt.androidClicks, esc(siteName()), PF.android[1])}
      ${tile("Android actief", tt.androidActive30, `${num(tt.androidActive7)} · 7 d · ${num(tt.androidInstalls)} ${t("Totaal").toLowerCase()}`, PF.android[1])}` : ""}
      ${tile("Apparaten met update-melding", tt.appleDevices, "iPhone · iPad · Mac")}
      ${tile("Open feedback", o.counts.openFeedback, `<a href="#${esc(cur.app)}/feedback">TestFlight</a>`)}
      ${tile("Reviews zonder antwoord", o.counts.unansweredReviews, `<a href="#${esc(cur.app)}/reviews">${ratingNote(o.counts.ratings)}</a>`)}
      ${tile("Paginaweergaven", o.website.views, esc(siteName()))}
    </div>
    ${appInfo()?.appleId ? "" : `<div class="banner">${t("Nog niet gevonden in App Store Connect")}</div>`}
    <div class="card"><h2>${t("Overstap naar de nieuwste versie")}<small>${EN ? "active in the last 30 days" : "actief in de laatste 30 dagen"}</small></h2>${adoptionBars(o.adoption)}</div>
    <div class="card"><h2>${t("Downloads per platform")}<small>${o.days} ${EN ? "days" : "dagen"}</small></h2>
      <div class="grid" style="margin:0">${o.platforms.filter((p) => p.platform !== "android" || appInfo()?.android).map((p) => tile(PF[p.platform][0], p.downloads, p.source === "website" ? (EN ? "download clicks" : "downloadkliks") : "App Store Connect", PF[p.platform][1])).join("")}</div>
    </div>
    <div class="card"><h2>${t("Downloads per dag")}<small>${t(appInfo()?.android ? "Eerste downloads uit App Store Connect; Android = downloadkliks op de website" : "Eerste downloads uit App Store Connect")}</small></h2>
      ${barChart(o.perDay, [["ios"], ["ipados"], ["macos"], ["watchos"], ["other"]].map(([k]) => ({ key: k, label: PF[k][0], color: PF[k][1] }))
        .concat(appInfo()?.android ? [{ key: "androidClicks", label: "Android", color: PF.android[1] }] : []))}
    </div>
    <div class="cols">
      <div class="card"><h2>${t("Live in de App Store")}</h2><dl class="kv">
        <dt>iPhone / iPad</dt><dd>${esc(live("ios"))}</dd><dt>Mac</dt><dd>${esc(live("macos"))}</dd>
        ${appInfo()?.storeUrl ? `<dt>${t("App Store-pagina")}</dt><dd><a href="${esc(appInfo().storeUrl)}" target="_blank" rel="noopener">${esc(host(appInfo().storeUrl))}</a></dd>` : ""}
        ${appInfo()?.site ? `<dt>${t("Site")}</dt><dd><a href="${esc(appInfo().site)}" target="_blank" rel="noopener">${esc(siteName())}</a></dd>` : ""}</dl></div>
      ${appInfo()?.android ? `<div class="card"><h2>${t("Huidige Android-versie")}</h2><dl class="kv">
        <dt>${t("Versie")}</dt><dd>${a?.versionCode ? `${esc(a.versionName)} (${a.versionCode})` : t("nog niet")}</dd>
        <dt>${t("Bron")}</dt><dd>${esc(a?.source || "–")}</dd></dl></div>` : ""}
    </div>`;
}

// ------------------------------------------------------------------ App Store

async function viewApple() {
  const o = await overview();
  const maxV = Math.max(1, ...o.appleVersions.map((v) => v.downloads + v.updates));
  const maxC = Math.max(1, ...o.countries.map((c) => c.downloads));
  $("view").innerHTML = `
    <div class="grid">
      ${tile("Downloads", o.totals.appleDownloads, "App Store Connect")}
      ${tile("Updates", o.totals.appleUpdates)}
      ${tile("Opnieuw gedownload", o.totals.appleRedownloads)}
    </div>
    <div class="card"><h2>${t("Downloads per dag")}<small>${t("Laatste dag uit App Store Connect")}: ${esc(o.status.salesLastDay || t("nog niet"))}</small></h2>
      ${barChart(o.perDay, ["ios", "ipados", "macos", "watchos", "other"].map((k) => ({ key: k, label: PF[k][0], color: PF[k][1] })))}
    </div>
    <div class="card"><h2>${t("Updates")}</h2>${barChart(o.perDay, [{ key: "updates", label: t("Updates"), color: "#8B5CF6" }], { height: 140 })}</div>
    <div class="cols">
      <div class="card"><h2>${t("Per versie")}</h2>${table([["Versie"], ["Downloads", "num"], ["Updates", "num"]],
        o.appleVersions.map((v) => `<tr><td>${esc(v.version)}</td><td class="num">${barCell(v.downloads, maxV)}</td><td class="num">${num(v.updates)}</td></tr>`))}</div>
      <div class="card"><h2>${t("Landen")}</h2>${table([["Land"], ["Downloads", "num"]],
        o.countries.map((c) => `<tr><td>${esc(c.country)}</td><td class="num">${barCell(c.downloads, maxC)}</td></tr>`))}</div>
    </div>
    <div class="card"><h2>${t("Actieve Apple-apparaten per versie")}<small>${EN ? "devices that registered for update notifications" : "apparaten die zich voor update-meldingen aanmeldden"}</small></h2>
      ${table([["Platform"], ["Versie"], ["Actief 7 d", "num"], ["Actief 30 d", "num"]],
        ["ios", "macos"].flatMap((pf) => (o.adoption[pf]?.versions || []).map((v) => `<tr><td>${pf === "ios" ? "iPhone / iPad" : "Mac"}</td>
          <td>${esc(v.version || "?")} <span class="muted">(${v.build ?? "?"})</span>${o.adoption[pf].build && v.build >= o.adoption[pf].build ? ' <span class="pill on">✓</span>' : ""}</td>
          <td class="num">${num(v.active7)}</td><td class="num">${num(v.active30)}</td></tr>`)))}</div>`;
}

// ------------------------------------------------------------------ Android

async function viewAndroid() {
  const [o, adm] = await Promise.all([overview(), api("GET", "/beheer/android")]);
  const versions = [...new Set(o.androidVersionDays.map((r) => r.versionName))].slice(-6);
  const days = o.perDay.map((d) => {
    const row = { day: d.day };
    o.androidVersionDays.filter((r) => r.day === d.day).forEach((r) => (row["v:" + r.versionName] = r.n));
    return row;
  });
  const c = adm.current;
  const ov = adm.override || {};
  const val = (k) => esc(ov[k] ?? c[k] ?? "");
  $("view").innerHTML = `
    <div class="grid">
      ${tile("Android-kliks", o.totals.androidClicks, esc(siteName()), PF.android[1])}
      ${tile("Android actief", o.totals.androidActive7, "7 d")}
      ${tile("Actief 30 d", o.totals.androidActive30)}
      ${tile("Totaal", o.totals.androidInstalls, EN ? "installs that pinged" : "installaties die zich meldden")}
    </div>
    <div class="card"><h2>${t("Actieve installaties per dag")}</h2>
      ${barChart(days, versions.map((v, i) => ({ key: "v:" + v, label: v, color: VERSION_COLORS[i % VERSION_COLORS.length] })))}</div>
    <div class="card"><h2>${t("Downloadkliks per dag")}</h2>${barChart(o.perDay, [{ key: "androidClicks", label: "Android", color: PF.android[1] }], { height: 140 })}</div>
    <div class="card"><h2>${t("Installaties per versie")}</h2>${table([["Versie"], ["Actief 7 d", "num"], ["Actief 30 d", "num"], ["Totaal", "num"]],
      o.androidVersions.map((v) => `<tr><td>${esc(v.versionName)} <span class="muted">(${v.versionCode ?? "?"})</span></td><td class="num">${num(v.active7)}</td><td class="num">${num(v.active30)}</td><td class="num">${num(v.installs)}</td></tr>`))}</div>
    <div class="card"><h2>${t("Android-versie instellen")}<small>GET /api/android/latest · ${t("Bron")}: ${esc(c.source)}</small></h2>
      <p class="muted" style="margin-top:0">${EN
        ? "The current Android version (GET /api/android/latest?app=…). If the app's android.json has a higher versionCode, that one wins."
        : "De huidige Android-versie (GET /api/android/latest?app=…). Heeft android.json van de app een hogere versionCode, dan wint die."}</p>
      <form id="andForm" class="form">
        <label>versionName<input name="versionName" value="${val("versionName")}" required pattern="[0-9][0-9A-Za-z.\\-]*"></label>
        <label>versionCode<input name="versionCode" type="number" min="1" value="${val("versionCode")}" required></label>
        <label class="wide">URL<input name="url" value="${val("url")}" placeholder="https://…/app.apk" required></label>
        <label>size (bytes)<input name="size" type="number" min="0" value="${val("size")}"></label>
        <label>sha256<input name="sha256" value="${val("sha256")}"></label>
        <label class="wide">${t("Notities (NL)")}<textarea name="nl">${esc((ov.notes || c.notes || {}).nl || "")}</textarea></label>
        <label class="wide">${t("Notities (EN)")}<textarea name="en">${esc((ov.notes || c.notes || {}).en || "")}</textarea></label>
        <div class="row wide"><button class="btn primary" type="submit">${t("Opslaan")}</button>
          <button class="btn" type="button" id="andReset">${t("Volg android.json")}</button>
          <span class="muted">android.json: ${adm.manifest ? "" : (EN ? "none configured · " : "niet ingesteld · ")}${adm.remote ? `${esc(adm.remote.versionName)} (${adm.remote.versionCode})` : t("nog niet")}</span></div>
      </form></div>
    <div class="card"><h2>${t("Minimumversie")}<small>${EN ? "below this, users get an urgent update notification" : "daaronder krijgen gebruikers een dringende update-melding"}</small></h2>
      <form id="minForm" class="form">
        <label>minVersionCode<input name="min" type="number" min="0" value="${adm.extra?.minVersionCode || 0}"></label>
        <label class="wide">${t("Dringende tekst (NL)")}<input name="unl" value="${esc(adm.extra?.urgent?.nl || "")}" placeholder="Deze versie werkt binnenkort niet meer. Werk ${esc(appInfo()?.name || "de app")} bij."></label>
        <label class="wide">${t("Dringende tekst (EN)")}<input name="uen" value="${esc(adm.extra?.urgent?.en || "")}" placeholder="This version will stop working soon. Please update ${esc(appInfo()?.name || "the app")}."></label>
        <label class="wide">${t("Notities voor deze versie")} (NL · ${c.versionCode || "?"})<textarea name="nnl">${esc(adm.extra?.notes?.versionCode === c.versionCode ? adm.extra.notes.nl : "")}</textarea></label>
        <label class="wide">${t("Notities voor deze versie")} (EN · ${c.versionCode || "?"})<textarea name="nen">${esc(adm.extra?.notes?.versionCode === c.versionCode ? adm.extra.notes.en : "")}</textarea></label>
        <div class="row wide"><button class="btn primary" type="submit">${t("Opslaan")}</button></div>
      </form></div>`;
  $("minForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      await api("POST", "/beheer/android", { minVersionCode: Number(f.get("min")) || 0, urgent: { nl: f.get("unl"), en: f.get("uen") },
        notesFor: { versionCode: c.versionCode, nl: f.get("nnl"), en: f.get("nen") } });
      toast(t("Opgeslagen")); cache = {}; viewAndroid();
    } catch (err) { toast(err.message); }
  });
  $("andForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      await api("POST", "/beheer/android", { versionName: f.get("versionName"), versionCode: Number(f.get("versionCode")), url: f.get("url"),
        size: Number(f.get("size")) || undefined, sha256: f.get("sha256") || undefined, notes: { nl: f.get("nl"), en: f.get("en") } });
      toast(t("Opgeslagen")); cache = {}; viewAndroid();
    } catch (err) { toast(err.message); }
  });
  $("andReset").addEventListener("click", async () => { await api("POST", "/beheer/android", { reset: true }); toast(t("Klaar")); cache = {}; viewAndroid(); });
}

// ------------------------------------------------------------------ website

async function viewWebsite() {
  const o = await overview();
  const c = o.clicks, w = o.website;
  const max = Math.max(1, ...c.perPage.map((p) => p.n));
  const maxP = Math.max(1, ...w.pages.map((p) => p.views));
  const maxR = Math.max(1, ...w.referrers.map((p) => p.views));
  $("view").innerHTML = `
    <div class="grid">${tile("Paginaweergaven", w.views, esc(siteName()))}${Object.entries(c.perPlatform).map(([pf, n]) => tile(PF[pf]?.[0] || pf, n, t("Kliks"), PF[pf]?.[1])).join("")}</div>
    <div class="card"><h2>${t("Weergaven per dag")}</h2>${barChart(w.perDay, [{ key: "views", label: t("Paginaweergaven"), color: "#6366F1" }])}</div>
    ${appInfo()?.android ? `<div class="card"><h2>${t("Downloadkliks per dag")}</h2>${barChart(o.perDay, [{ key: "androidClicks", label: "Android", color: PF.android[1] }], { height: 140 })}</div>` : ""}
    <div class="cols">
      <div class="card"><h2>${t("Pagina")}</h2>${table([["Pagina"], ["Paginaweergaven", "num"], ["Kliks", "num"], ["Conversie", "num"]],
        w.pages.map((p) => `<tr><td><code>${esc(p.page)}</code></td><td class="num">${barCell(p.views, maxP)}</td><td class="num">${num(p.clicks)}</td><td class="num">${p.rate}%</td></tr>`))}</div>
      <div class="card"><h2>${t("Verwijzers")}</h2>${table([["Bron"], ["Paginaweergaven", "num"]],
        w.referrers.map((r) => `<tr><td>${esc(r.ref || t("Direct"))}</td><td class="num">${barCell(r.views, maxR)}</td></tr>`))}
        <p class="muted">${w.languages.map((l) => `${esc(l.lang)}: ${num(l.views)}`).join(" · ")}</p></div>
      ${(w.devices || []).length ? `<div class="card"><h2>${EN ? "Type of device" : "Soort toestel"}</h2>${table([[EN ? "Device" : "Toestel"], ["Paginaweergaven", "num"]],
        w.devices.map((d) => `<tr><td>${esc(d.device === "Overig" && EN ? "Other" : d.device)}</td><td class="num">${barCell(d.views, Math.max(1, ...w.devices.map((x) => x.views)))}</td></tr>`))}
        <p class="muted">${EN ? "An iPad often reports itself as a Mac." : "Een iPad meldt zich vaak als Mac."}</p></div>` : ""}
    </div>
    <div class="card"><h2>${t("Kliks")}</h2>${table([["Pagina"], ["Taal"], ["Platform"], ["Kliks", "num"]],
      c.perPage.map((p) => `<tr><td><code>${esc(p.page)}</code></td><td>${esc(p.lang)}</td><td>${esc(PF[p.platform]?.[0] || p.platform)}</td><td class="num">${barCell(p.n, max)}</td></tr>`))}
      <p class="muted">POST /api/track?app=${esc(cur.app)} · ${EN ? "no cookies, no IP addresses; referrer = host only" : "geen cookies, geen IP-adressen; verwijzer = alleen de site"}</p></div>`;
}

// ------------------------------------------------------------------ update-meldingen (Apple)

async function viewUpdates() {
  const [a] = await Promise.all([api("GET", "/beheer/apple"), overview()]);
  const name = { ios: "iPhone / iPad", macos: "Mac" };
  const box = (pf) => {
    const l = a.live[pf] || {};
    const v = l.live?.version ? `${l.live.version} (${l.live.build ?? "?"})` : t("nog niet");
    const states = (l.live?.states || []).map((s) => `${esc(s.version)}: ${esc(s.state)}`).join(" · ");
    return `<div class="card"><h2>${name[pf]}</h2><dl class="kv">
      <dt>${t("Live in de App Store")}</dt><dd><b>${esc(v)}</b></dd>
      <dt>${t("Gemeld")}</dt><dd>${esc(l.pushed || "–")}</dd>
      ${l.pending ? `<dt>${t("Wacht op versturen")}</dt><dd><span class="pill warn">${esc(l.pending)}</span></dd>` : ""}
      <dt>App Store Connect</dt><dd class="muted">${states || "–"}</dd></dl>
      <div class="row" style="margin-top:12px"><button class="btn" data-send="${pf}">${t("Versturen naar")} ${name[pf]}</button></div></div>`;
  };
  const counts = a.counts.map((c) => `${PF[c.platform]?.[0] || c.platform} (${c.env}): ${num(c.n)}`).join(" · ") || "–";
  $("view").innerHTML = `
    <div class="card"><h2>${EN ? "How it works" : "Zo werkt het"}</h2>
      <p class="muted" style="margin:0 0 10px">${EN
        ? "Every 15 minutes the server asks App Store Connect for the live version of iOS and macOS separately. You get a notification in LRbeheer when a new version is live. Devices that registered with stats.lrvdlinden.app (needs a new app version) on an older build get one notification that opens the App Store."
        : "Elke 15 minuten vraagt de server App Store Connect naar de live versie van iOS en macOS, elk apart. Je krijgt een melding in LRbeheer zodra een nieuwe versie live staat. Apparaten die zich bij stats.lrvdlinden.app aanmeldden (vraagt een nieuwe app-versie) met een oudere build krijgen één melding die de App Store opent."}</p>
      <div class="row"><label class="row"><input type="checkbox" id="auto" ${a.autoPush ? "checked" : ""}> ${t("Automatisch versturen")}</label>
        <span class="pill ${a.apns ? "on" : "warn"}">APNs ${a.apns ? "✓" : "✗"}</span>
        <span class="pill ${a.appStoreConnect ? "on" : "warn"}">App Store Connect ${a.appStoreConnect ? "✓" : "✗"}</span>
        <button class="btn" id="check">${t("Nu controleren")}</button>
        ${a.queued ? `<span class="pill warn">${num(a.queued)} in wachtrij</span>` : ""}</div></div>
    <div class="cols">${box("ios")}${box("macos")}</div>
    <div class="card"><h2>${t("Aflevering van update-meldingen")}<small>90 ${EN ? "days" : "dagen"}</small></h2>
      <div class="grid" style="margin:0">${tile("Gelukt", (ov()?.delivery || a.delivery || {}).ok ?? 0)}${tile("Mislukt", (ov()?.delivery || a.delivery || {}).failed ?? 0)}
      ${tile("Uitgeschakeld", (ov()?.delivery || a.delivery || {}).disabled ?? 0, EN ? "app removed / token invalid" : "app verwijderd / token ongeldig")}
      ${tile("Opgeruimd", (ov()?.delivery || a.delivery || {}).cleaned ?? 0, EN ? "after 30 days" : "na 30 dagen")}</div>
      ${((ov()?.delivery || a.delivery || {}).reasons || []).length ? table([["Reden"], ["Aantal", "num"]], (ov()?.delivery || a.delivery).reasons.map((r) => `<tr><td>${esc(r.reason)}</td><td class="num">${num(r.n)}</td></tr>`)) : ""}</div>
    <div class="card"><h2>${t("Meldingen")}</h2>${table([["Soort"], ["Platform"], ["Versie"], ["Ontvangers", "num"], ["Gelukt", "num"], ["Mislukt", "num"]],
      a.runs.map((r) => `<tr><td>${esc(r.kind)} <span class="muted">${new Date(r.at * 1000).toLocaleString(EN ? "en-GB" : "nl-NL", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" })}</span></td>
        <td>${esc(name[r.platform] || r.platform)}</td><td>${esc(r.version)} ${r.build ? `(${r.build})` : ""}</td><td class="num">${num(r.recipients)}</td><td class="num">${num(r.ok)}</td><td class="num">${num(r.failed)}</td></tr>`))}</div>
    <div class="card"><h2>${t("Apparaten")}<small>${esc(counts)}</small></h2>${table([["Platform"], ["Versie"], ["Omgeving"], ["Taal"], ["Laatst gezien"], [""]],
      a.devices.slice(0, 25).map((d) => `<tr><td>${esc(PF[d.platform]?.[0] || d.platform)} <code class="muted">…${esc(d.tokenEnd)}</code>${d.enabled ? "" : ' <span class="pill">uit</span>'}</td>
        <td>${esc(d.version || "?")} (${d.build ?? "?"})</td><td>${esc(d.env)}</td><td>${esc(d.locale || "")}</td><td>${when(d.lastSeen)}</td>
        <td><button class="btn" data-test="${esc(d.tokenEnd)}">${t("Testmelding")}</button></td></tr>`))}</div>
    <div class="card"><h2>${t("Antwoord van Apple")}</h2>${table([["Platform"], ["Omgeving"], ["Tijd"], ["Status"]],
      a.log.slice(0, 40).map((l) => `<tr><td>${esc(PF[l.platform]?.[0] || l.platform || "")} <code class="muted">…${esc(l.tokenEnd)}</code></td><td>${esc(l.env)}</td><td>${when(Number(l.at))}</td>
        <td class="${l.ok ? "ok" : "bad"}">${esc(l.status)} ${esc(l.reason || "")}</td></tr>`))}</div>`;
  $("auto").addEventListener("change", async (e) => { await api("POST", "/beheer/apple", { autoPush: e.target.checked }); toast(t("Opgeslagen")); });
  $("check").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/apple/check", {}); toast(t("Klaar")); } catch (err) { toast(err.message); } viewUpdates(); });
  document.querySelectorAll("[data-send]").forEach((b) => b.addEventListener("click", async () => {
    if (!confirm(`${t("Versturen naar")} ${name[b.dataset.send]}?`)) return;
    try { const r = await api("POST", "/beheer/apple/send", { platform: b.dataset.send }); toast(`${t("Verstuurd")}: ${r.drain?.ok ?? 0}/${r.run.recipients}`); } catch (err) { toast(err.message); }
    viewUpdates();
  }));
  document.querySelectorAll("[data-test]").forEach((b) => b.addEventListener("click", async () => {
    try { const r = await api("POST", "/beheer/apple/test", { tokenEnd: b.dataset.test }); toast(r.ok ? t("Verstuurd") : `${r.status} ${r.reason || ""}`); } catch (err) { toast(err.message); }
  }));
}

// ------------------------------------------------------------------ status

async function viewStatus() {
  const o = await overview();
  const s = o.status;
  const flag = (b) => `<span class="${b ? "ok" : "bad"}">${b ? "✓" : "✗"}</span>`;
  $("view").innerHTML = `
    <div class="card"><h2>${t("Server")}</h2><dl class="kv">
      <dt>${t("Database")}</dt><dd>${esc(s.db)}</dd>
      <dt>APNs</dt><dd>${flag(s.apns)} <span class="muted">APN_KEY_ID · APN_P8_CERT · TEAM_ID</span></dd>
      <dt>App Store Connect</dt><dd>${flag(s.appStoreConnect)} ${flag(s.vendor)} <span class="muted">KEY_ID_APPSTORE_CONNECT · ISSUER_ID_APPSTORE_CONNECT · APPSTORE_CONNECT_P8 · VENDOR_APPSTORE_CONNECT</span></dd>
      <dt>${EN ? "Background work" : "Achtergrondwerk"}</dt><dd>${when(s.lastTick)} <span class="muted">(${s.cron === "secret" ? "cron" : EN ? "runs along with requests" : "loopt mee met verzoeken"})</span></dd>
      <dt>Sales &amp; Trends</dt><dd>${when(s.lastSalesSync)} · ${t("Laatste dag uit App Store Connect")}: ${esc(s.salesLastDay || t("nog niet"))}
        ${(s.salesErrors || []).length ? `<br><span class="bad">${esc(s.salesErrors.join(", "))}</span>` : ""}</dd>
      <dt>${t("Live in de App Store")}</dt><dd>${when(s.lastAppleCheck)}</dd>
      <dt>${t("Automatisch versturen")}</dt><dd>${flag(s.autoPush)}</dd></dl>
      <div class="row" style="margin-top:12px"><button class="btn" id="sync">${t("Nu ophalen")}</button>
        <a class="btn" href="${API}/health" target="_blank" rel="noopener">/api/health</a></div></div>
    <div class="card"><h2>${t("Meldingen aan beheerder")}<small>LRbeheer</small></h2>${table([["Tijd"], ["Soort"], ["Meldingen"], ["Gelukt", "num"]],
      (await api("GET", "/beheer/push/notices")).notices.map((n) => `<tr><td>${when(n.at)}</td><td>${esc(n.kind)}</td><td><b>${esc(n.title)}</b><br><span class="muted">${esc(n.body || "")}</span></td><td class="num">${num(n.sent)}${n.failed ? ` <span class="bad">/ ${num(n.failed)}</span>` : ""}</td></tr>`))}</div>`;
  $("sync").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/sync", {}); toast(t("Klaar")); } catch (err) { toast(err.message); } cache = {}; viewStatus(); });
}

// ------------------------------------------------------------------ TestFlight-feedback

async function viewFeedback() {
  const f = await api("GET", "/beheer/feedback");
  const filter = store.get("stats.fbfilter") || "open";
  const items = f.items.filter((x) => filter === "all" || !x.handled);
  $("view").innerHTML = `
    <div class="row" style="margin-bottom:14px"><button class="btn ${filter === "open" ? "primary" : ""}" data-f="open">${t("Open feedback")} (${num(f.open)})</button>
      <button class="btn ${filter === "all" ? "primary" : ""}" data-f="all">${t("Alles")} (${num(f.items.length)})</button>
      <button class="btn" id="fbSync">${t("Nu ophalen")}</button><span class="muted">${when(f.lastSync)}</span>
      ${f.error ? `<span class="bad">${esc(f.error)}</span>` : ""}</div>
    ${items.map((x) => `<div class="card fb ${x.handled ? "done" : ""}">
      <div class="fb-head"><span class="pill ${x.kind === "crash" ? "warn" : "on"}">${x.kind === "crash" ? "Crash" : "Feedback"}</span>
        <b>${esc(x.device || "?")}</b><span class="muted">${esc(x.platform || "")} ${esc(x.os || "")} · build ${esc(x.build || "?")} · ${fmtDate(x.created)}</span></div>
      ${x.comment ? `<p class="fb-text">${esc(x.comment)}</p>` : ""}
      ${x.shots.length ? `<div class="shots">${x.shots.map((s) => `<a href="${esc(s.url)}" target="_blank" rel="noopener"><img src="${esc(s.url)}" alt="" loading="lazy"></a>`).join("")}</div>` : ""}
      <div class="row">${x.email ? `<a class="btn" href="mailto:${esc(x.email)}?subject=${encodeURIComponent(appInfo()?.name || "")}">${esc(x.email)}</a>` : ""}
        ${x.kind === "crash" ? `<button class="btn" data-log="${esc(x.id)}">${t("Crashlog")}</button>` : ""}
        <label class="row"><input type="checkbox" data-done="${esc(x.id)}" ${x.handled ? "checked" : ""}> ${t("Afgehandeld")}</label></div>
      <pre class="log" id="log-${esc(x.id)}" hidden></pre></div>`).join("") || `<div class="card muted">${t("Geen gegevens in deze periode.")}</div>`}`;
  document.querySelectorAll("[data-f]").forEach((b) => b.addEventListener("click", () => { store.set("stats.fbfilter", b.dataset.f); viewFeedback(); }));
  $("fbSync").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/feedback/sync", {}); } catch (err) { toast(err.message); } viewFeedback(); });
  document.querySelectorAll("[data-done]").forEach((c) => c.addEventListener("change", async () => {
    try { await api("POST", "/beheer/feedback", { id: c.dataset.done, handled: c.checked }); cache = {}; toast(t("Opgeslagen")); viewFeedback(); } catch (err) { toast(err.message); }
  }));
  document.querySelectorAll("[data-log]").forEach((b) => b.addEventListener("click", async () => {
    const el = $("log-" + b.dataset.log);
    if (!el.hidden) { el.hidden = true; return; }
    try { el.textContent = (await api("GET", `/beheer/feedback/crashlog?id=${encodeURIComponent(b.dataset.log)}`)).log || "–"; el.hidden = false; } catch (err) { toast(err.message); }
  }));
}

// ------------------------------------------------------------------ reviews

async function viewReviews() {
  const r = await api("GET", "/beheer/reviews");
  const total = Object.values(r.distribution).reduce((a, b) => a + b, 0);
  const stars = (n) => "★".repeat(n) + "☆".repeat(5 - n);
  $("view").innerHTML = `
    <div class="cols">
      <div class="card"><h2>${t("Sterren per land")}<small>App Store</small></h2>${table([["Land"], ["Gemiddeld", "num"], ["Aantal", "num"]],
        r.ratings.map((x) => `<tr><td>${esc(x.country)}</td><td class="num">${x.count ? "★ " + x.average.toFixed(1) : "–"}</td><td class="num">${num(x.count)}</td></tr>`))}</div>
      <div class="card"><h2>${t("Reviews")}<small>${num(total)} · ${num(r.unanswered)} ${EN ? "unanswered" : "zonder antwoord"}</small></h2>
        ${[5, 4, 3, 2, 1].map((n) => `<div class="bar-cell"><span class="muted" style="width:70px;background:none">${stars(n)}</span><span style="width:${Math.round(((r.distribution[n] || 0) / Math.max(1, total)) * 160)}px"></span>${num(r.distribution[n] || 0)}</div>`).join("")}
        <div class="row" style="margin-top:12px"><button class="btn" id="rvSync">${t("Nu ophalen")}</button><span class="muted">${when(r.lastSync)}</span></div></div>
    </div>
    ${r.items.map((x) => `<div class="card review">
      <div class="fb-head"><span class="stars">${stars(x.rating)}</span><b>${esc(x.title || "")}</b><span class="muted">${esc(x.nickname || "")} · ${esc(x.territory || "")} · ${fmtDate(x.created)}</span></div>
      <p class="fb-text">${esc(x.body || "")}</p>
      ${x.response ? `<div class="response"><b>${t("Antwoord")}</b> <span class="pill">${esc(x.response.state || "")}</span><p>${esc(x.response.body || "")}</p></div>` : ""}
      <form class="form reply" data-id="${esc(x.id)}"><label class="wide"><textarea name="body" maxlength="5970" placeholder="${t("Antwoorden")}…">${esc(x.response?.body || "")}</textarea></label>
        <div class="row wide"><button class="btn primary" type="submit">${t("Antwoorden")}</button>${x.response ? `<button class="btn" type="button" data-del="${esc(x.id)}">${t("Verwijderen")}</button>` : ""}</div></form>
    </div>`).join("") || `<div class="card muted">${t("Geen gegevens in deze periode.")}</div>`}`;
  $("rvSync").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/reviews/sync", {}); } catch (err) { toast(err.message); } viewReviews(); });
  document.querySelectorAll("form.reply").forEach((f) => f.addEventListener("submit", async (e) => {
    e.preventDefault();
    try { await api("POST", "/beheer/reviews/reply", { id: f.dataset.id, body: new FormData(f).get("body") }); toast(t("Verstuurd")); cache = {}; viewReviews(); } catch (err) { toast(err.message); }
  }));
  document.querySelectorAll("[data-del]").forEach((b) => b.addEventListener("click", async () => {
    if (!confirm(t("Verwijderen") + "?")) return;
    try { await api("POST", "/beheer/reviews/delete", { id: b.dataset.del }); toast(t("Klaar")); viewReviews(); } catch (err) { toast(err.message); }
  }));
}

// ------------------------------------------------------------------ TestFlight

async function viewTestflight() {
  const tf = await api("GET", "/beheer/testflight");
  $("view").innerHTML = `
    ${tf.error ? `<div class="banner">${esc(tf.error)}</div>` : ""}
    <div class="grid">${tile("Testers", tf.testers || 0, "TestFlight")}${tile("Groepen", (tf.groups || []).length)}</div>
    <div class="card"><h2>Builds<small>${when(tf.at)}</small></h2>${table([["Versie"], ["Platform"], ["Status"], ["Verloopt"]],
      (tf.builds || []).map((b) => `<tr><td>${esc(b.version || "?")} <span class="muted">(${esc(b.build || "?")})</span></td><td>${esc(b.platform || "")}</td>
        <td>${esc(b.processing || "")}${b.external ? ` · <span class="muted">${esc(b.external)}</span>` : ""}</td>
        <td class="${b.expired ? "bad" : b.daysLeft != null && b.daysLeft <= 7 ? "bad" : ""}">${b.expired ? (EN ? "expired" : "verlopen") : b.daysLeft != null ? `${b.daysLeft} ${EN ? "days" : "dagen"}` : "–"}</td></tr>`))}</div>
    <div class="card"><h2>${t("Groepen")}</h2>${table([["Groepen"], ["Openbare link"]],
      (tf.groups || []).map((g) => `<tr><td>${esc(g.name)} ${g.internal ? '<span class="pill">intern</span>' : ""}</td><td>${g.publicLink ? `<a href="${esc(g.publicLink)}" target="_blank" rel="noopener">${esc(g.publicLink)}</a>` : "–"}</td></tr>`))}
      <div class="row" style="margin-top:12px"><button class="btn" id="tfSync">${t("Nu ophalen")}</button></div></div>`;
  $("tfSync").addEventListener("click", async (e) => { e.target.disabled = true; await api("GET", "/beheer/testflight?force=1").catch((err) => toast(err.message)); viewTestflight(); });
}

// ------------------------------------------------------------------ weekoverzicht en export

async function viewReport() {
  const r = await api("GET", "/beheer/report");
  const c = r.current.current, p = r.current.previous;
  const row = (label, k) => `<tr><td>${esc(label)}</td><td class="num">${num(c[k])}</td><td class="num muted">${num(p[k])}</td>
    <td class="num ${c[k] > p[k] ? "ok" : c[k] < p[k] ? "bad" : ""}">${c[k] === p[k] ? "–" : (c[k] > p[k] ? "+" : "") + num(c[k] - p[k])}</td></tr>`;
  const days = $("range").value;
  const exp = [["daily", EN ? "Per day" : "Per dag"], ["sales", "App Store Connect"], ...(appInfo()?.android ? [["android", "Android"]] : []), ["pages", t("Paginaweergaven")], ["reviews", t("Reviews")], ["feedback", t("TestFlight-feedback")]];
  $("view").innerHTML = `
    <div class="card"><h2>${t("Weekoverzicht")} ${esc(r.current.week)}<small>${esc(c.from)} – ${esc(c.to)}</small></h2>
      ${table([["Soort"], ["Deze week", "num"], ["Vorige week", "num"], ["", "num"]], [
        row("Downloads (App Store)", "appleDownloads"), row(t("Updates"), "appleUpdates"), ...(appInfo()?.android ? [row(t("Android-kliks"), "androidClicks"),
        row(EN ? "New Android installs" : "Nieuwe Android-installaties", "androidNew")] : []), row(t("Paginaweergaven"), "pageviews"),
        row(t("Reviews"), "reviews"), row(t("TestFlight-feedback"), "feedback")])}
      <p class="muted">${t("Open feedback")}: ${num(r.current.openFeedback)} · ${t("Reviews zonder antwoord")}: ${num(r.current.unanswered)}</p>
      <p class="muted">${EN ? "Every Monday from 08:00 as one notification for all apps in LRbeheer" : "Elke maandag vanaf 8:00 als één melding voor alle apps in LRbeheer"}${r.email ? (EN ? " and by email" : " en per e-mail") : (EN ? " (email: set REPORT_EMAIL)" : " (e-mail: zet REPORT_EMAIL)")}.</p>
      <div class="row"><button class="btn" id="repSend">${t("Nu versturen")}</button><span class="muted">${EN ? "sends the summary of all apps" : "verstuurt het overzicht van alle apps"}</span></div></div>
    <div class="card"><h2>${t("Exporteren (CSV)")}<small>${days} ${EN ? "days" : "dagen"}</small></h2>
      <div class="row">${exp.map(([k, l]) => `<button class="btn" data-exp="${k}">${esc(l)}</button>`).join("")}</div></div>
    ${r.history.length ? `<div class="card"><h2>${t("Eerdere weken")}</h2>${table([["Versie"], ["Downloads (App Store)", "num"], ["Android-kliks", "num"], ["Paginaweergaven", "num"]],
      r.history.map((h) => `<tr><td>${esc(h.week)}</td><td class="num">${num(h.current.appleDownloads)}</td><td class="num">${num(h.current.androidClicks)}</td><td class="num">${num(h.current.pageviews)}</td></tr>`))}</div>` : ""}`;
  $("repSend").addEventListener("click", async (e) => { e.target.disabled = true; try { await api("POST", "/beheer/report/send", {}); toast(t("Verstuurd")); } catch (err) { toast(err.message); } viewReport(); });
  document.querySelectorAll("[data-exp]").forEach((b) => b.addEventListener("click", async () => {
    try {
      const res = await fetch(`${API}/beheer/export?app=${encodeURIComponent(cur.app)}&type=${b.dataset.exp}&days=${days}`, { headers: { authorization: `Bearer ${token}` } });
      if (!res.ok) throw new Error(`HTTP ${res.status}`);
      const blob = await res.blob();
      const name = (res.headers.get("content-disposition") || "").match(/filename="([^"]+)"/)?.[1] || `${cur.app}.csv`;
      const a = document.createElement("a"); a.href = URL.createObjectURL(blob); a.download = name; document.body.append(a); a.click(); a.remove();
      setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    } catch (err) { toast(err.message); }
  }));
}

token ? showApp() : showLogin();
