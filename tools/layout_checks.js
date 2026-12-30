// Alignment and responsive checks for every screen that carries row or card actions.
//   node tools/layout_checks.js
const {chromium} = require("playwright");
const assert = require("node:assert/strict");
const {launch} = require("./portal");

const WIDTHS = [1440, 1366, 1360, 1351, 1322, 1310, 1280, 1265, 1263, 1242, 1100, 1024, 980, 821, 820, 768, 560, 414, 390, 375, 320];
const SCREENS = [
  ["manager", "loads", "[data-load]"], ["dispatch", "loads", "[data-load]"], ["billing", "loads", "[data-load]"],
  ["compliance", "loads", "[data-load]"], ["fleet", "loads", "[data-load]"],
  ["compliance", "compliance", ".renew"], ["fleet", "compliance", ".renew"], ["manager", "compliance", ".renew"],
  ["manager", "exceptions", ".respond"], ["compliance", "exceptions", ".respond"],
];

function measure() {
  const box = (n) => n.getBoundingClientRect();
  const problems = [];
  const fail = (text) => problems.push(text);
  if (document.documentElement.scrollWidth > innerWidth) fail("page scrolls sideways");
  for (const s of document.querySelectorAll(".scroll"))
    if (s.scrollWidth > s.clientWidth) fail("table scrolls sideways by " + (s.scrollWidth - s.clientWidth));
  const controls = [...document.querySelectorAll(".row-actions button,.row-actions select,.row-actions input,.renew button,.renew input,.respond button,.respond input")];
  for (const c of controls) {
    const b = box(c);
    if (b.left < 0 || b.right > innerWidth + 0.5) fail("control outside the page: " + c.textContent);
    if (c.tagName === "BUTTON" && c.scrollWidth > c.clientWidth) fail("clipped label: " + c.textContent);
  }
  // A hint that does not fit its box is cut off without any scroll or overflow signal.
  const ruler = document.createElement("canvas").getContext("2d");
  for (const c of controls.filter((n) => n.tagName === "INPUT" && n.placeholder)) {
    const style = getComputedStyle(c);
    ruler.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
    const room = c.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    if (ruler.measureText(c.placeholder).width > room) fail("cut-off hint: " + c.placeholder);
  }
  const spread = (values) => (values.length ? Math.max(...values) - Math.min(...values) : 0);
  let buttons = 0;
  for (const kind of [".row-actions", ".renew", ".respond"]) {
    const found = [...document.querySelectorAll(kind + " button")];
    buttons += found.length;
    if (spread(found.map((b) => box(b).height)) > 0.5) fail(kind + " button heights differ");
    if (spread(found.map((b) => box(b).width)) > 0.5) fail(kind + " button widths differ");
    // Renewal cards sit in two columns, so each is compared with its own right edge below.
    if (kind !== ".renew" && spread(found.map((b) => box(b).right)) > 0.5) fail(kind + " buttons do not share a right edge");
  }
  for (const b of document.querySelectorAll(".renew button"))
    if (Math.abs(box(b).right - box(b.parentElement).right) > 0.5) fail("renew button not right aligned");
  for (const row of document.querySelectorAll(".row-actions")) {
    const button = row.querySelector("button");
    const fields = [...row.querySelectorAll("select,input")];
    const middle = (nodes) => (Math.min(...nodes.map((n) => box(n).top)) + Math.max(...nodes.map((n) => box(n).bottom))) / 2;
    const commands = [...row.querySelector(".action-buttons").children];
    const sideBySide = fields.length && commands.length && box(commands[0]).left >= box(fields[0]).right;
    if (sideBySide && Math.abs(middle(fields) - middle(commands)) > 1) fail(row.dataset.load + " buttons are not centred on the inputs");
    if (spread(fields.map((f) => box(f).width)) > 0.5) fail(row.dataset.load + " input widths differ");
    for (const n of commands) if (Math.abs(box(n).right - box(row).right) > 0.5) fail(row.dataset.load + " action is not right aligned");
    for (const field of (button ? fields : [])) {
      const gap = box(button).left - box(field).right;
      const stacked = box(button).top >= box(field).bottom;
      if (!stacked && Math.abs(gap - 8) > 0.5) fail(row.dataset.load + " input is " + gap + "px from its button");
    }
  }
  const head = document.querySelector("table.board thead");
  const tableMode = Boolean(head && getComputedStyle(head).display !== "none");
  if (tableMode && spread([...document.querySelectorAll("table.board tbody tr")].map((r) => box(r).height)) > 1)
    fail("row heights differ: " + [...document.querySelectorAll("table.board tbody tr")].map((r) => r.cells[0].innerText.split("\n")[0] + "=" + Math.round(box(r).height)).join(" "));
  const column = [...document.querySelectorAll(".row-actions")].map((n) => Math.round(box(n).right * 2) + ":" + Math.round(box(n).width * 2));
  const columns = tableMode ? [...document.querySelectorAll("table.board th")].map((n) => Math.round(box(n).width)).join(",") : "";
  const states = [...document.querySelectorAll(".row-actions")].map((n) => [...n.querySelectorAll("button,.action-buttons span")].map((b) => b.textContent.replace(/INV-\d+/, "invoice number")).join("+"));
  return { problems, buttons, tableMode, column: [...new Set(column)].join(" "), columns, states };
}

(async () => {
  const {server, login, ready} = launch(8851);
  const browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
  let checks = 0, failed = 0;
  const states = new Set();
  try {
    await ready;
    for (const [user, tab, wait] of SCREENS) {
      const page = await browser.newPage({ viewport: { width: 1360, height: 860 } });
      await login(page, user);
      await page.click(`nav button[data-tab=${tab}]`);
      await page.waitForSelector(wait);
      const seen = [];
      const chips = tab === "loads" ? await page.locator(".filters button").evaluateAll((all) => all.map((b) => b.dataset.f)) : [null];
      // "one" searches for a single load, the filtered case that used to break.
      const views = tab === "loads" ? [...chips, "one"] : chips;
      for (const width of WIDTHS) {
        await page.setViewportSize({ width, height: 860 });
        const positions = new Set(), widths = new Set();
        for (const view of views) {
          if (view === "one") { await page.click('.filters [data-f="All"]'); await page.fill("input[type=search]", "LD-0012"); }
          else if (view) { await page.fill("input[type=search]", ""); await page.click(`.filters [data-f="${view}"]`); }
          await page.waitForTimeout(40);
          const result = await page.evaluate(measure);
          checks++;
          // Laptop windows (1366 x 768, or 1080p at 150%), scrollbar included, must get the table.
          if (tab === "loads" && width >= 1263 && !result.tableMode && result.states.length) result.problems.push("cards instead of the table");
          if (result.problems.length) { failed++; console.log(user, tab, width, view || "", result.problems); }
          if (result.column) positions.add(result.column);
          if (result.columns) widths.add(result.columns);
          result.states.forEach((s) => states.add(s));
          seen.push({ ...result, width });
        }
        if (positions.size > 1 || widths.size > 1) {
          failed++;
          console.log(user, tab, width, "columns move between filters", [...positions], [...widths]);
        }
      }
      console.log(`${user} ${tab}: ${seen[0].buttons} action buttons, ${WIDTHS.length} widths, ${views.length} view(s) each` +
        (tab === "loads" ? `, table layout at ${[...new Set(seen.filter((r) => r.tableMode).map((r) => r.width))].join(" ")}` : ""));
      await page.close();
    }
  } finally {
    server.kill();
    await browser.close();
  }
  console.log("action states seen:", [...states].sort().join(", "));
  console.log(`layout checks: ${checks} screen, width and filter combinations, ${failed} failures`);
  for (const state of ["Quote", "Book", "Assign", "Reassign+Dispatch", "Deliver", "Invoice", "Awaiting Billing", "View only", "invoice number"])
    assert.ok(states.has(state), "action state never checked: " + state);
  assert.equal(failed, 0);
})().catch((error) => { console.error(error.message); process.exitCode = 1; });
