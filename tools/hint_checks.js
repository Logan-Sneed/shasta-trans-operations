// No input hint (placeholder) may be cut off, anywhere, at any width.
//   node tools/hint_checks.js
// Every website page and every portal tab for every role: each width from 320 to 1460, then every 10 to 1920.
const {chromium} = require("playwright");
const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const {pathToFileURL} = require("node:url");
const {launch} = require("./portal");

const WIDTHS = [];
for (let w = 320; w <= 1460; w++) WIDTHS.push(w);
for (let w = 1470; w <= 1920; w += 10) WIDTHS.push(w);
const site = path.resolve(__dirname, "..", "website");

function cutOff() {
  const ruler = document.createElement("canvas").getContext("2d");
  const found = {inputs: 0, hints: [], cut: []};
  for (const input of document.querySelectorAll("input,textarea")) {
    if (!input.getClientRects().length) continue;
    found.inputs++;
    if (!input.placeholder) continue;
    found.hints.push(input.placeholder);
    const style = getComputedStyle(input);
    ruler.font = `${style.fontStyle} ${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
    const room = input.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
    if (ruler.measureText(input.placeholder).width > room) found.cut.push(`${input.placeholder} (has ${Math.floor(room)}px)`);
  }
  return found;
}

(async () => {
  const {server, login, ready} = launch(8865);
  const browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
  const hints = new Set(), problems = new Map();
  let screens = 0, measured = 0;
  const sweep = async (page, name) => {
    screens++;
    for (const width of WIDTHS) {
      await page.setViewportSize({ width, height: 860 });
      const result = await page.evaluate(cutOff);
      measured += result.inputs;
      result.hints.forEach((h) => hints.add(h));
      for (const text of result.cut) {
        const key = `${name}: ${text.split(" (")[0]}`;
        problems.set(key, [...(problems.get(key) || []), width]);
      }
    }
  };
  try {
    await ready;
    const page = await browser.newPage();
    for (const file of fs.readdirSync(site).filter((f) => f.endsWith(".html")).sort()) {
      await page.goto(pathToFileURL(path.join(site, file)).href);
      await page.evaluate(() => document.fonts.ready);
      await sweep(page, "website " + file);
    }
    for (const user of ["manager", "dispatch", "billing", "compliance", "fleet"]) {
      const portal = await browser.newPage({ viewport: { width: 1360, height: 860 } });
      await login(portal, user);
      const tabs = await portal.locator("nav button[data-tab]").evaluateAll((all) => all.map((b) => b.dataset.tab));
      for (const tab of tabs) {
        await portal.setViewportSize({ width: 1360, height: 860 });
        await portal.click(`nav button[data-tab=${tab}]`);
        await portal.waitForLoadState("networkidle");
        await portal.waitForTimeout(300);
        await sweep(portal, `${user} ${tab}`);
      }
      await portal.close();
    }
    const customer = await browser.newPage();
    await login(customer, "harbor", "customer");
    await sweep(customer, "customer tracking");
  } finally {
    server.kill();
    await browser.close();
  }
  for (const [key, widths] of problems) console.log("CUT", key, `${widths.length} widths, ${widths[0]} to ${widths.at(-1)}`);
  console.log("hints checked:", [...hints].sort().join(" | "));
  console.log(`hint checks: ${screens} screens, ${WIDTHS.length} widths each, ${measured} input measurements, ${problems.size} cut off`);
  assert.equal(problems.size, 0);
})().catch((error) => { console.error(error.message); process.exitCode = 1; });
