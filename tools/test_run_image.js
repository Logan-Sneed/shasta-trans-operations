// Render docs/test-results.txt as the Q01 exhibit.  node tools/test_run_image.js
const fs = require("node:fs");
const path = require("node:path");
const { chromium } = require("playwright");
const root = path.resolve(__dirname, "..");

(async () => {
  const raw = fs.readFileSync(path.join(root, "docs", "test-results.txt"), "utf8");
  const ran = /Ran (\d+) tests/.exec(raw);
  if (!ran || !/^OK$/m.test(raw)) throw Error("test-results.txt is not a passing run");
  const text = raw.replace(/ \(tests\.[^)]*\)/g, "").trim().replace(/&/g, "&amp;").replace(/</g, "&lt;");
  const browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
  const page = await browser.newPage({ viewport: { width: 1100, height: 600 } });
  await page.setContent(`<body style="margin:0;background:#0b1f38;color:#e8f0f8;font:11.5px/1.5 monospace;padding:20px 28px">
    <h1 style="font:600 19px Arial;color:#ffb345">Rendered from docs/test-results.txt · ${ran[1]} tests passed (test names shortened)</h1>
    <div style="columns:2;column-gap:28px;white-space:pre-wrap;overflow-wrap:anywhere">${text}</div>`);
  await page.screenshot({ path: path.join(root, "gallery", "Q01-test-run.png"), fullPage: true });
  await browser.close();
})();
