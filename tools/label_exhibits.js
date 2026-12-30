// Append a provenance band under each captured exhibit. The capture itself is not edited.
// Run once after the capture tools:  node tools/label_exhibits.js
// Name prefixes limit the run to freshly captured files:  node tools/label_exhibits.js W P01
const fs = require("node:fs");
const path = require("node:path");
const { chromium } = require("playwright");

const dir = path.resolve(__dirname, "..", "gallery");
const DATA = "TEST DATA · planning date 2030-06-08";
const OPEN = "State A: opening queue, before any action";
const AFTER = "State B: after the LD-0010 exercise";
const STATES = {
  S01: OPEN, M01: OPEN, P03: OPEN, P04: OPEN, P06: OPEN, P07: OPEN, P08: OPEN,
  S02: "Quote intake, before submit", S03: "Pricing queue", S04: "LD-0010: both records expired",
  S05: "LD-0010: both findings open", S06: "Before either renewal", S11: "LD-0010: driver renewed, truck not",
  S09: "LD-0010: both renewed, assigned", S12: "LD-0010: delivered", S10: "LD-0010: invoiced",
  S07: AFTER, S08: AFTER, S13: AFTER, M02: AFTER, M03: AFTER,
};

function label(file) {
  const id = file.slice(0, 3);
  if (id.startsWith("W")) return ["Demonstration website made in 2026", "Not the original WordPress site"];
  if (["P01", "P02", "P09", "P10"].includes(id)) return ["Demonstration portal made in 2026", "Local test sign-in"];
  if (STATES[id]) return [DATA, STATES[id]];
  return null; // O01 to O03 are preserved captures and stay untouched.
}

(async () => {
  const browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
  const page = await browser.newPage();
  let done = 0;
  for (const file of fs.readdirSync(dir).filter((f) => f.endsWith(".png") && (process.argv.length < 3 || process.argv.slice(2).some((p) => f.startsWith(p)))).sort()) {
    const text = label(file);
    if (!text) continue;
    const data = fs.readFileSync(path.join(dir, file));
    const width = data.readUInt32BE(16), height = data.readUInt32BE(20);
    const size = Math.max(13, Math.min(30, Math.round(width / 70)));
    const band = Math.round(size * (width < 900 ? 3.6 : 2.4));
    await page.setViewportSize({ width, height: height + band });
    await page.setContent(`<body style="margin:0"><img style="display:block" width="${width}" height="${height}"
      src="data:image/png;base64,${data.toString("base64")}"><div style="height:${band}px;background:#082b50;color:#fff;
      font:600 ${size}px/1.4 Arial,sans-serif;display:flex;flex-direction:${width < 900 ? "column" : "row"};justify-content:center;
      gap:0 ${size * 2}px;align-items:center;text-align:center"><span style="color:#ffb345">${text[0]}</span><span>${text[1]}</span></div>`);
    await page.locator("img").evaluate((i) => i.decode());
    await page.screenshot({ path: path.join(dir, file) });
    done++;
  }
  await browser.close();
  console.log("labelled", done, "exhibits");
})();
