"use strict";
// All values are inserted as text nodes, never as HTML.
const $ = (selector) => document.querySelector(selector);
function h(tag, attrs = {}, ...children) {
  const node = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs)) {
    if (key.startsWith("on")) node.addEventListener(key.slice(2), value);
    else if (value !== false && value != null) node.setAttribute(key, value === true ? "" : value);
  }
  node.append(...children.flat().filter((c) => c != null && c !== false).map((c) => (c.nodeType ? c : String(c))));
  return node;
}

const ICONS = {
  dashboard: "M3 3h8v8H3zM13 3h8v5h-8zM13 10h8v11h-8zM3 13h8v8H3z",
  intake: "M6 2h9l5 5v15H6zM14 2v6h6M9 14h8M13 10v8",
  loads: "M1 6h13v11H1zM14 10h5l4 4v3h-9zM6 20a2 2 0 1 0 0-.1M18 20a2 2 0 1 0 0-.1",
  compliance: "M12 2l8 3v6c0 5-3.500 9-8 11-4.500-2-8-6-8-11V5zM8.500 12l2.500 2.500 4.500-5",
  exceptions: "M12 3l10 18H2zM12 10v5M12 18v.100",
  audit: "M4 4h16v16H4zM8 9h8M8 13h8M8 17h5",
  integrations: "M8 8H6a4 4 0 0 0 0 8h2M16 8h2a4 4 0 0 1 0 8h-2M8 12h8",
  clock: "M12 3a9 9 0 1 0 .100 0M12 7v5l3 2",
  money: "M12 2v20M17 6H9.500a3.500 3.500 0 0 0 0 7h5a3.500 3.500 0 0 1 0 7H6",
  check: "M5 13l4 4L19 7",
};
function icon(name) {
  const ns = "http://www.w3.org/2000/svg";
  const svg = document.createElementNS(ns, "svg");
  svg.setAttribute("viewBox", "0 0 24 24");
  svg.setAttribute("class", "icon");
  svg.setAttribute("aria-hidden", "true");
  const path = document.createElementNS(ns, "path");
  path.setAttribute("d", ICONS[name]);
  svg.append(path);
  return svg;
}

const PAGES = [
  ["dashboard", "Dashboard", "Dispatch Dashboard"],
  ["intake", "Quote intake", "Quote Intake"],
  ["loads", "Dispatch", "Dispatch Management"],
  ["compliance", "Compliance", "Compliance Controls"],
  ["exceptions", "Exceptions", "Exception Management"],
  ["audit", "Audit trail", "Audit Trail"],
  ["integrations", "Integrations", "Integration Events"],
];

const money = (n, digits = 0) => (n == null ? "" : "$" + Number(n).toLocaleString("en-US", { minimumFractionDigits: digits, maximumFractionDigits: digits }));
const number = (n) => Number(n).toLocaleString("en-US");
const brief = text => String(text ?? "").replace(/\b\d{4}-\d{2}-\d{2}\b/g, s => day(s));
const day = (iso) => !iso ? "" : new Date(iso + "T00:00:00").toLocaleDateString("en-US", { month: "short", day: "numeric" });
const dated = text => String(text ?? "").replace(/\b\d{4}-\d{2}-\d{2}\b/g, s => new Date(s + "T00:00:00").toLocaleDateString("en-US", { month: "short", day: "numeric", year: "numeric" }));
const words = (s) => s.toLowerCase().replaceAll("_", " ").replace(/^./, (c) => c.toUpperCase());
const badge = (text, tone = "") => h("span", { class: `badge ${tone}` }, text);
const sub = (main, small) => [h("strong", {}, main), h("span", { class: "sub" }, small)];
const card = (title, ...body) => h("section", { class: "card" }, title && h("h2", {}, title), ...body);
// `numeric` lists column indexes that are right aligned. Cells carry labels for the mobile layout.
const table = (heads, rows, numeric = [], rowAttrs = [], kind = "") =>
  rows.length
    ? h("div", { class: `scroll ${kind && kind + "-wrap"}` }, h("table", { class: `stack ${kind}` },
        h("thead", {}, h("tr", {}, heads.map((t, i) => h("th", { class: numeric.includes(i) ? "num" : "" }, t)))),
        h("tbody", {}, rows.map((r, n) => h("tr", rowAttrs[n] || {},
          r.map((c, i) => h("td", { "data-label": heads[i], class: numeric.includes(i) ? "num" : "" }, h("div", {}, c))))))))
    : h("p", { class: "muted" }, "Nothing to show.");

const STATUSES = ["REQUESTED", "QUOTED", "BOOKED", "ASSIGNED", "DISPATCHED", "DELIVERED", "INVOICED", "CANCELLED"];
const STATUS_TONE = { REQUESTED: "", QUOTED: "", BOOKED: "warn", ASSIGNED: "info", DISPATCHED: "info", DELIVERED: "warn", INVOICED: "good", CANCELLED: "" };
const severity = (s) => badge(s === "BLOCK" ? "Hard stop" : "Warning", s === "BLOCK" ? "stop" : "warn");

const attempts = new Map();
let identity, resources;
let current = "dashboard";
let loadFilter = "All";
let loadSearch = "";
let exceptionFilter = "Open";

function say(text, findings = [], error = false) {
  const box = $("#message");
  box.className = error ? "error" : "";
  box.replaceChildren();
  if (!text) return;
  box.append(h("strong", {}, brief(text)));
  if (findings.length)
    box.append(h("ul", {}, findings.map((f) => h("li", {}, severity(f.severity), ` ${f.code} `, brief(f.message)))));
}

async function api(path, body) {
  const options = body === undefined ? {} : {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(body),
  };
  const response = await request(path, options);
  if (response.status === 401) return expireSession();
  const data = await response.json();
  if (!response.ok) throw Object.assign(new Error(data.error || data.message), { findings: data.findings || [] });
  return data;
}

async function run(action, done) {
  try {
    const result = await action();
    say(typeof done === "function" ? done(result) : done);
  } catch (error) {
    say(error.message, error.findings, true);
    // Keep what was typed: redrawing the intake form would replace it with the defaults.
    if (current === "intake") return window.scrollTo(0, 0);
  }
  await render();
  window.scrollTo(0, 0);
}

function go(page) {
  current = page;
  $("#tabs").classList.remove("open");
  $("#menu").setAttribute("aria-expanded", "false");
  say("");
  render();
  window.scrollTo(0, 0);
}

function loadActions(load) {
  if (!["Operations Manager", "Dispatch"].includes(identity.role) &&
      !(identity.role === "Billing" && load.status === "DELIVERED"))
    return [h("span", {class:"muted"}, load.invoice || "View only")];
  if (identity.role === "Dispatch" && load.status === "DELIVERED")
    return [h("span", {class:"muted"}, "Awaiting Billing")];
  const act = (name, body) => run(() => api(`/loads/${load.id}/${name}`, body).catch((error) => {
    throw Object.assign(error, { message: `${load.ref}: ${error.message}` });
  }), result => {
    const notes = {
      quote: "Quote saved.", book: "Booking confirmed.", assign: "Assignment confirmed.",
      dispatch: "Dispatch confirmed for " + day(result.pickup_on) + ".",
      deliver: "Delivery confirmed on " + day(result.delivered_on) + ".",
      invoice: result.invoice + " issued on " + day(result.billed_on) + "."
    };
    return load.ref + ": " + notes[name];
  });
  const button = (label, fn, primary = true) => h("button", { class: primary ? "primary" : "", onclick: fn, "data-action": label.toLowerCase() }, label);
  const value = (input) => Number(input.value);
  switch (load.status) {
    case "REQUESTED": {
      const rate = h("input", { type: "number", min: "1", value: Math.round(load.miles * 2.5), "aria-label": "Rate in dollars" });
      return [rate, button("Quote", () => act("quote", { rate_usd: value(rate) }))];
    }
    case "QUOTED": return [button("Book", () => act("book", {}))];
    case "BOOKED":
    case "ASSIGNED": {
      const driver = h("select", { "aria-label": "Driver" }, resources.drivers.map((d) => h("option", { value: d.id, selected: load.driver ? d.name === load.driver : attempts.get(load.ref)?.driver_id === d.id }, d.name)));
      const truck = h("select", { "aria-label": "Truck" }, resources.vehicles.map((v) => h("option", { value: v.id, selected: load.vehicle ? v.unit === load.vehicle : attempts.get(load.ref)?.vehicle_id === v.id }, v.unit)));
      const assigned = load.status === "ASSIGNED";
      const assign = () => {
        const pair = { driver_id: value(driver), vehicle_id: value(truck) };
        attempts.set(load.ref, pair);
        return act("assign", pair);
      };
      return [driver, truck,
        button(assigned ? "Reassign" : "Assign", assign, !assigned),
        assigned && button("Dispatch", () => act("dispatch", {}))];
    }
    case "DISPATCHED": {
      const pod = h("input", { placeholder: "Proof ref", "aria-label": "Proof of delivery reference" });
      return [pod, button("Deliver", () => act("deliver", { pod_ref: pod.value }))];
    }
    case "DELIVERED": return [button("Invoice", () => act("invoice", {}))];
    default: return [h("span", { class: "muted" }, load.invoice || "")];
  }
}

// Inputs sit in one column and buttons in the next, so every row's button shares a right edge.
function actionCell(load) {
  const parts = loadActions(load).filter(Boolean);
  const field = (n) => n.matches("input, select");
  return h("div", { class: "actions row-actions", "data-load": load.ref },
    h("div", { class: "action-fields" }, parts.filter(field)),
    h("div", { class: "action-buttons" }, parts.filter((n) => !field(n))));
}

function kpi(name, label, value, note, alert = false) {
  return h("div", { class: `card kpi${alert ? " alert" : ""}` }, h("div", { class: "badge-icon" }, icon(name)),
    h("span", {}, label), h("b", {}, value), h("small", {}, note));
}

const expiry = (days) => (days == null ? badge("No expiry")
  : days < 0 ? badge(`Expired ${-days} d ago`, "bad") : days <= 30 ? badge(`Due in ${days} d`, "warn") : badge("Valid", "good"));

const views = {
  async dashboard() {
    const [d, exceptions] = await Promise.all([api("/dashboard"), api("/exceptions")]);
    const count = (status) => (d.loads_by_status.find((r) => r.status === status) || { loads: 0 }).loads;
    const open = exceptions.filter((e) => e.status === "OPEN");
    const stops = open.filter((e) => e.severity === "BLOCK").length;
    const revenue = d.customer_revenue.reduce((n, r) => n + r.revenue_usd, 0);
    const miles = d.customer_revenue.reduce((n, r) => n + r.miles, 0);
    const on = d.on_time[0];
    const most = Math.max(1, ...d.loads_by_status.map((r) => r.loads));
    const overdue = d.receivables.filter((r) => r.days_overdue > 0);
    const sum = (rows) => rows.reduce((n, r) => n + r.amount_usd, 0);
    const todo = (n, title, note, page, tone = "") => n > 0 && h("li", {}, h("button", { class: tone, onclick: () => {
        if (page === "loads") {
          loadFilter = title === "Loads to assign" ? "Booked" : "Delivered";
          loadSearch = "";
        }
        go(page);
      } },
      h("b", {}, n), h("span", {}, title, h("small", {}, note))));
    const expired = d.documents_due.filter((r) => r.days_left < 0).length;
    return [
      h("div", { class: "kpis" },
        kpi("check", "On-time delivery", `${on.on_time_pct ?? 0}%`, `${on.on_time ?? 0} of ${on.delivered} delivered`),
        kpi("loads", "Loads in motion", count("ASSIGNED") + count("DISPATCHED"), `${count("DISPATCHED")} on the road, ${count("ASSIGNED")} assigned`),
        kpi("exceptions", "Open exceptions", open.length, `${stops} hard stops, ${open.length - stops} warnings`, stops > 0),
        kpi("money", "Delivered revenue", money(revenue), `${money(miles ? revenue / miles : 0, 2)} per mile`)),
      card("Needs action", h("ul", { class: "todo" },
        todo(stops, "Hard stops", "Correct records or reassign", "exceptions", "bad"),
        todo(expired, "Expired documents", "Driver or truck held", "compliance", "bad"),
        todo(count("BOOKED"), "Loads to assign", "Booked, no driver yet", "loads"),
        todo(count("DELIVERED"), "Ready to invoice", "Delivered loads", "loads", "info"),
        todo(overdue.length, "Overdue invoices", money(sum(overdue)), "dashboard"))),
      h("div", { class: "grid" },
        card("Load status", STATUSES.filter(count).map((s) => h("div", { class: "bar-row" }, h("span", {}, words(s)),
          h("div", { class: "track" }, h("div", { class: "bar", "data-w": (100 * count(s)) / most })), h("strong", {}, count(s))))),
        card("Compliance expiry, next 60 days", table(["Driver / truck", "Document", "Expires", "Status"],
          d.documents_due.map((r) => [r.owner, words(r.doc_type), day(r.expires_on), expiry(r.days_left)])))),
      h("div", { class: "grid" },
        card("Revenue by customer", table(["Customer", "Loads", "Revenue", "Per mile"],
          d.customer_revenue.map((r) => [r.customer, r.loads, money(r.revenue_usd), money(r.rate_per_mile, 2)]), [1, 2, 3])),
        card("Driver activity", table(["Driver", "Loads", "Miles", "Late"],
          d.driver_activity.map((r) => [r.driver, r.loads, number(r.miles), r.late]), [1, 2, 3]))),
      card(`Receivables: ${money(sum(d.receivables))} invoiced`, table(["Invoice", "Customer", "Amount", "Due", "Status"],
        d.receivables.map((r) => [r.number, r.customer, money(r.amount_usd), day(r.due_on),
          r.days_overdue > 0 ? badge(`${r.days_overdue} d overdue`, "bad") : badge("Not yet due", "good")]), [2])),
    ];
  },

  async intake() {
    const p = resources.policy;
    const plus = (n) => new Date(Date.parse(resources.as_of) + n * 86400000).toISOString().slice(0, 10);
    const field = (name, label, type, value) => h("label", {}, label, h("input", { name, type, value, required: true }));
    const group = (title, ...fields) => h("div", {}, h("fieldset", {}, h("legend", {}, title), ...fields));
    const summary = h("div", {});
    const form = h("form", { class: "fields", oninput: () => update(), onsubmit: (event) => {
      event.preventDefault();
      const data = Object.fromEntries(new FormData(form));
      data.miles = Number(data.miles);
      data.weight_lb = Number(data.weight_lb);
      run(() => api("/loads", data), (load) => `${load.ref} created for ${load.customer}. Next: price it in Dispatch.`);
    } },
      group("Customer and lane", field("customer", "Customer", "text", "Cedar Bend Foods"), field("miles", "Miles", "number", "850"),
        field("origin", "Origin", "text", "St. Louis, MO"), field("destination", "Destination", "text", "Denver, CO")),
      group("Cargo", field("commodity", "Commodity", "text", "Packaged dry goods"), field("weight_lb", "Weight (lb)", "number", "36000")),
      group("Schedule", field("pickup_on", "Pickup date", "date", plus(12)), field("due_on", "Delivery due", "date", plus(14))),
      h("div", {}, h("button", { class: "primary", type: "submit" }, "Submit quote request")));
    function update() {
      const v = Object.fromEntries(new FormData(form));
      const miles = Number(v.miles) || 0;
      const weight = Number(v.weight_lb) || 0;
      const needed = Math.max(1, Math.ceil(miles / p.average_mph / p.drive_hours_per_day));
      const allowed = Math.round((Date.parse(v.due_on) - Date.parse(v.pickup_on)) / 86400000) + 1;
      const row = (k, val) => [h("dt", {}, k), h("dd", {}, val)];
      summary.replaceChildren(h("dl", {},
        row("Lane", `${v.origin} → ${v.destination}`),
        row("Planned driving", `${(miles / p.average_mph).toFixed(1)} h`),
        row("Driving days", allowed > 0 ? badge(`${needed} of ${allowed}`, needed <= allowed ? "good" : "bad") : badge("Check dates", "bad")),
        row("Payload", badge(weight <= p.max_payload_lb ? "Within policy" : "Over policy", weight <= p.max_payload_lb ? "good" : "bad")),
        row("Rate at floor", money(miles * p.rate_floor)),
        row("Suggested at $2.50/mi", money(miles * 2.5))));
    }
    queueMicrotask(update);
    const flow = ["Quote request", "Price", "Book", "Compliance gate and assign", "Dispatch", "Deliver", "Invoice"];
    return [h("div", { class: "split" }, card("Shipment details", form),
      h("div", { class: "grid", "data-single": true }, card("Quote summary", h("div", { class: "summary" }, summary,
        h("ol", { class: "steps" }, flow.map((s, i) => h("li", { class: i === 0 ? "now" : "" }, s)))))))];
  },

  async loads() {
    const loads = await api("/loads");
    const groups = { All: STATUSES, Pricing: ["REQUESTED", "QUOTED"], Booked: ["BOOKED"], Assigned: ["ASSIGNED"], "On the road": ["DISPATCHED"], Delivered: ["DELIVERED"], Invoiced: ["INVOICED"] };
    if (loads.some(l => l.status === "CANCELLED")) groups.Cancelled = ["CANCELLED"];
    const list = h("div", {});
    const chips = h("div", { class: "filters" });
    function draw() {
      chips.querySelectorAll("button").forEach((b) => b.classList.toggle("on", b.dataset.f === loadFilter));
      const shown = loads.filter((l) => groups[loadFilter].includes(l.status) &&
        `${l.ref} ${l.customer} ${l.origin} ${l.destination} ${l.driver || ""}`.toLowerCase().includes(loadSearch.toLowerCase()));
      list.replaceChildren(table(["Load", "Route", "Schedule", "Rate", "Status", "Driver / truck", "Next action"],
        shown.map((l) => [
          sub(l.ref, l.customer), sub(`${l.origin} → ${l.destination}`, `${number(l.miles)} mi · ${number(l.weight_lb)} lb`),
          sub(`Pickup ${day(l.pickup_on)}`, l.delivered_on ? `Delivered ${day(l.delivered_on)}` : `Due ${day(l.due_on)}`), l.rate_usd ? sub(money(l.rate_usd), `${money(l.rate_usd / l.miles, 2)}/mi`) : "", badge(words(l.status), STATUS_TONE[l.status]),
          l.driver ? sub(l.driver, l.vehicle) : h("span", { class: "muted" }, "Unassigned"),
          actionCell(l),
        ]), [3], [], "board"));
    }
    chips.append(...Object.keys(groups).map((f) => h("button", { "data-f": f, onclick: () => { loadFilter = f; draw(); } },
      `${f} ${loads.filter((l) => groups[f].includes(l.status)).length}`)),
      h("input", { type: "search", placeholder: "Search load, customer, city", value: loadSearch, "aria-label": "Search loads",
        oninput: (e) => { loadSearch = e.target.value; draw(); } }));
    draw();
    return [card(null, chips, list)];
  },

  async compliance() {
    const c = await api("/compliance");
    const renew = (r, who) => {
      const kind = who === "Driver" ? "driver" : "vehicle";
      const role = kind === "driver" ? "Compliance" : "Fleet";
      if (role !== identity.role) return h("div", {class:"actions renew"}, expiry(r.days_left), h("span", {class:"owner"}, "Owner: " + role));
      const date = h("input", { type: "date", "aria-label": "New expiry",
        value: new Date(Date.parse(resources.as_of) + 365 * 86400000).toISOString().slice(0, 10) });
      return h("div", { class: "actions renew" }, expiry(r.days_left), date,
        h("button", { "data-renew": kind, onclick: () =>
          run(() => api(`/documents/${kind}/${r.id}/renew`, { expires_on: date.value }),
            `${r.owner}: renewal saved. Retry the pairing in Dispatch.`) }, `Renew · ${role}`));
    };
    const documents = (rows, who) => table([who, "Document", "Issued", "Expires", "Status"],
      rows.map((r) => [r.owner, words(r.doc_type), day(r.issued_on), day(r.expires_on) || "n/a", expiry(r.days_left)]));
    const catalogue = (kind) => table(["Rule", "Control", "Type", "Owner"],
      c.rules.filter((r) => r.severity === kind).map((r) => [r.code, r.control, severity(r.severity), r.owner]));
    return [
      [...c.driver_documents, ...c.vehicle_documents].some(r => r.days_left != null && r.days_left < 0) ? card("Renew a document", h("p", {}, "Compliance records driver renewals and Fleet records inspections. Enter the new expiry, then retry the same assignment in Dispatch."),
        h("div", { class: "grid" }, ...[...c.driver_documents, ...c.vehicle_documents]
          .filter(r => r.days_left != null && r.days_left < 0)
          .map(r => h("div", {}, h("strong", {}, r.owner, " · ", words(r.doc_type)), renew(r, c.driver_documents.includes(r) ? "Driver" : "Truck"))))) : card("Renewals", "No expired documents. Dispatch still checks coverage through the delivery date."),
      h("div", { class: "grid" }, card("Hard stops: cannot be waived", catalogue("BLOCK")), h("div", { class: "grid", "data-single": true },
        card("Warnings: owner resolves or accepts", catalogue("WARN")),
        card("Truck documents", documents(c.vehicle_documents, "Truck")))),
      card("Driver documents", documents(c.driver_documents, "Driver")),
    ];
  },

  async exceptions() {
    const rows = await api("/exceptions");
    const open = rows.filter((e) => e.status === "OPEN");
    if (["Compliance","Operations Manager"].includes(identity.role)) $("#actions").append(h("button", { class: "primary", onclick: () => run(() => api("/sweep", {}), (r) =>
      `Daily check: ${r.documents_flagged} new document alerts and ${r.exceptions_escalated} escalations.`) }, "Run daily compliance check"));
    const tests = { Open: (e) => e.status === "OPEN", "Hard stops": (e) => e.status === "OPEN" && e.severity === "BLOCK",
      Warnings: (e) => e.status === "OPEN" && e.severity === "WARN", Closed: (e) => e.status !== "OPEN" };
    const list = h("div", {});
    const chips = h("div", { class: "filters" });
    function draw() {
      chips.querySelectorAll("button").forEach((b) => b.classList.toggle("on", b.dataset.f === exceptionFilter));
      list.replaceChildren(...rows.filter(tests[exceptionFilter]).map((e) => {
        const note = h("input", { placeholder: "What was done", "aria-label": "Resolution note" });
        return h("section", { class: `card exception ${e.severity}` },
          h("div", {}, severity(e.severity), " ", e.escalation_level ? badge("Escalated to Operations Manager", "bad") : null,
            h("h3", {}, `${e.ref || "Fleet"} · ${e.rule_code} ${e.control}`), h("p", {}, brief(e.message)),
            h("p", {}, h("strong", {}, "Corrective action: "), e.action),
            h("div", { class: "meta" }, h("span", {}, "Owner ", h("b", {}, e.owner_role)), h("span", {}, "Due ", h("b", {}, day(e.due_on))),
              h("span", {}, "Status ", h("b", {}, words(e.status))))),
          e.status === "OPEN" && ![e.owner_role,"Operations Manager"].includes(identity.role) ? h("small", {}, "Resolution belongs to " + e.owner_role) : e.status === "OPEN"
            ? h("div", { class: "respond" }, note, h("button", { onclick: () =>
                run(() => api(`/exceptions/${e.id}/resolve`, { resolution: note.value }), "Exception closed.") },
                e.severity === "WARN" ? "Accept risk" : "Record resolution"),
              e.severity === "BLOCK" && h("small", { class: "muted" }, "Does not lift the block. Dispatch rechecks the records."))
            : h("div", { class: "respond" }, h("p", {}, e.resolution), h("small", { class: "muted" }, `${e.closed_by}, ${day(e.closed_on)}`)));
      }));
      if (!list.children.length) list.append(h("p", { class: "muted" }, "Nothing to show."));
    }
    chips.append(...Object.keys(tests).map((f) => h("button", { "data-f": f, onclick: () => { exceptionFilter = f; draw(); } }, `${f} ${rows.filter(tests[f]).length}`)));
    draw();
    return [
      h("div", { class: "kpis" },
        kpi("exceptions", "Open hard stops", open.filter((e) => e.severity === "BLOCK").length, "Due within 1 day", true),
        kpi("clock", "Open warnings", open.filter((e) => e.severity === "WARN").length, "Due within 7 days"),
        kpi("compliance", "Escalated", open.filter((e) => e.escalation_level).length, "Past their due date")),
      h("div", {}, chips, list),
    ];
  },

  async audit() {
    const a = await api("/audit");
    const tone = (action) => (action.endsWith("blocked") || action.includes("escalated") ? "bad" : action.startsWith("exception") ? "warn" : "info");
    return [
      h("section", { class: `card integrity${a.chain_intact ? "" : " broken"}` }, h("div", { class: "badge-icon" }, icon("check")),
        h("div", {}, h("b", {}, a.chain_intact ? "Integrity check passed" : "Integrity check failed"),
          h("span", {}, a.chain_intact ? `Hash chain intact: ${a.events_checked} events checked. Entries cannot be edited or deleted in the app.` : "Hash chain broken."))),
      card("Event history", table(["Time", "Actor", "Event", "Load", "Detail"],
        a.events.map((e) => [h("span", { class: "nowrap" }, `${day(e.at.slice(0, 10))} ${e.at.slice(11, 16)}`), e.actor, badge(e.action, tone(e.action)), e.ref || "", dated(e.detail)]))),
    ];
  },

  async integrations() {
    const [notes, hooks] = await Promise.all([api("/notifications"), api("/webhooks")]);
    const received = new Map(hooks.received.map((r) => [String(r.delivery), r]));
    const summary = (p) => [p.ref, p.rule && `rule ${p.rule}`, p.severity && words(p.severity), p.load_id && !p.ref && `load #${p.load_id}`].filter(Boolean).join(" · ");
    const state = { DELIVERED: "good", PENDING: "warn", FAILED: "bad" };
    return [
      h("div", { class: "kpis" },
        kpi("check", "Delivered", hooks.totals.DELIVERED || 0, "Receiver confirmed"),
        kpi("clock", "Pending", hooks.totals.PENDING || 0, "Up to 3 attempts"),
        kpi("exceptions", "Failed", hooks.totals.FAILED || 0, "Attempts used up", Boolean(hooks.totals.FAILED)),
        kpi("compliance", "Signatures verified", hooks.received.filter((r) => r.signature_verified).length, "HMAC-SHA256, this session")),
      card("Webhook deliveries", table(["#", "Event", "Detail", "Status", "Attempts", "Signature"],
        hooks.outbox.map((w) => [w.id, h("code", {}, w.event), summary(w.payload), badge(words(w.status), state[w.status]), w.attempts,
          received.has(String(w.id)) ? badge("Verified", "good") : h("span", { class: "muted" }, "Not in this session")]), [0, 4])),
      card("Team notifications", table(["Time", "For", "Message"], notes.map((n) => [h("span", { class: "nowrap" }, day(n.at.slice(0, 10))), n.role, brief(n.message)]))),
    ];
  },
};

async function render() {
  const tab = current;
  document.querySelectorAll("nav button").forEach((b) => b.classList.toggle("active", b.dataset.tab === tab));
  const actions = h("div", { id: "actions" });
  $("#actions").replaceWith(actions);
  const content = await views[tab]();
  if (tab !== current) return;
  const billing = tab === "loads" && identity.role === "Billing";
  const heading = billing ? "Invoice Management" : PAGES.find((p) => p[0] === tab)[2];
  $("#title").textContent = heading;
  document.title = heading + " | Shasta Trans Operations Portal";
  $("#view").replaceChildren(...content);
  document.querySelectorAll(".bar").forEach((bar) => { bar.style.width = `${bar.dataset.w}%`; });
  document.querySelectorAll("[data-single]").forEach((g) => { g.style.gridTemplateColumns = "minmax(0,1fr)"; });
}

(async function start() {
  const logo = $("#logo");
  const showLogo = () => { logo.hidden = false; };
  if (logo.complete && logo.naturalWidth) showLogo(); else logo.addEventListener("load", showLogo);
  $("#tabs").append(...PAGES.map(([id, label]) => h("button", { "data-tab": id, onclick: () => go(id) }, icon(id), label)));
  $("#menu").addEventListener("click", () => {
    const open = $("#tabs").classList.toggle("open");
    $("#menu").setAttribute("aria-expanded", String(open));
  });
  identity = await activeSession("employee");
  resources = await api("/resources");
  $("#identity").textContent = identity.role;
  if (identity.role === "Billing") {
    const board = document.querySelector('[data-tab="loads"]');
    board.lastChild.textContent = "Invoices";
  }
  if (identity.role !== "Operations Manager") {
    for (const id of ["audit","integrations"]) document.querySelector('[data-tab="'+id+'"]').remove();
  }
  if (!["Operations Manager","Dispatch"].includes(identity.role)) document.querySelector('[data-tab="intake"]').remove();
  $(".brand").addEventListener("click", (event) => { event.preventDefault(); go("dashboard"); });

  await render();
})();
