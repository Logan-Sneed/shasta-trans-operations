// Check local links in the documents and open every exhibit in the offline viewer.
//   node tools/check_gallery.js
const fs = require("node:fs");
const path = require("node:path");
const { pathToFileURL } = require("node:url");
const { chromium } = require("playwright");
const root = path.resolve(__dirname, "..");

const slug = (h) => h.trim().toLowerCase().replace(/[^\p{L}\p{N} _-]/gu, "").replace(/ /g, "-");
const docs = ["README.md", "ASSETS.md", "gallery/README.md", ...fs.readdirSync(path.join(root, "docs")).filter((f) => f.endsWith(".md")).map((f) => "docs/" + f)];
let links = 0;
const broken = [];
for (const doc of docs) {
  const text = fs.readFileSync(path.join(root, doc), "utf8").replace(/~~~[\s\S]*?~~~|```[\s\S]*?```/g, "");
  for (const m of text.matchAll(/\]\(([^)\s]+)\)|(?:href|src)="([^"]+)"/g)) {
    const target = m[1] || m[2];
    if (/^https?:/.test(target)) continue; // local demo addresses and regulatory references
    links++;
    const [file, anchor] = target.split("#");
    const full = file ? path.resolve(root, path.dirname(doc), file) : path.join(root, doc);
    if (!fs.existsSync(full)) broken.push(doc + " -> " + target);
    else if (anchor && full.endsWith(".md")) {
      const heads = [...fs.readFileSync(full, "utf8").matchAll(/^#+ (.+)$/gm)].map((h) => slug(h[1]));
      if (!heads.includes(anchor)) broken.push(doc + " -> " + target);
    }
  }
}

(async () => {
  const browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
  try {
    for (const width of [1360, 375, 320]) {
      const page = await browser.newPage({ viewport: { width, height: 800 } });
      page.on("pageerror", (e) => broken.push(String(e)));
      await page.goto(pathToFileURL(path.join(root, "index.html")).href);
      await page.click("[data-p=all]");
      const ids = await page.$$eval("select option", (o) => o.map((x) => x.value));
      for (const id of ids) {
        await page.selectOption("select", id);
        const ok = await page.locator("figure > *").evaluate((el) => new Promise((done) => {
          if (el.tagName === "VIDEO") {
            if (el.readyState >= 1) return done(el.duration > 0);
            el.onloadedmetadata = () => done(el.duration > 0);
          } else el.decode().then(() => done(el.naturalWidth > 0), () => done(false));
          el.onerror = () => done(false);
        }));
        if (!ok) broken.push(`viewer ${width}px ${id}`);
      }
      if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) broken.push("viewer overflow " + width);
      console.log(`viewer ${width}px: ${ids.length} exhibits opened`);
      await page.close();
    }
  } finally {
    await browser.close();
  }
  console.log(`documents: ${links} local links checked`);
  console.log("problems:", broken.length ? broken : "none");
  process.exitCode = broken.length ? 1 : 0;
})();
