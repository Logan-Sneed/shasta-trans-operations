// Screenshots of the sanitized static website:  node tools/website_capture.js
// Needs Playwright and Chrome. Every request is checked: the site may only load local files.
// Run node tools/record.js --site to record the quote interaction.
const fs = require("node:fs");
const os = require("node:os");
const path = require("node:path");
const { pathToFileURL } = require("node:url");
const { chromium } = require("playwright");

const root = path.resolve(__dirname, "..");
const page_url = (name) => pathToFileURL(path.join(root, "website", name)).href;
const out = (name) => path.join(root, "gallery", name);
const pause = (ms) => new Promise((r) => setTimeout(r, ms));

(async () => {
  const problems = [];
  const tmp = fs.mkdtempSync(path.join(os.tmpdir(), "site-"));
  const browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
  const watch = (page) => {
    page.on("pageerror", (e) => problems.push(String(e)));
    page.on("request", (r) => { if (!r.url().startsWith("file:")) problems.push(`request ${r.url()}`); });
  };
  const overflow = async (page, name) => {
    const extra = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    if (extra > 0) problems.push(`${name}: ${extra}px sideways scroll`);
  };
  try {
    const desktop = await browser.newPage({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 2 });
    watch(desktop);
    await desktop.goto(page_url("index.html"));
    await overflow(desktop, "W01");
    await desktop.screenshot({path:out("W01-home.png"),fullPage:true});
    await desktop.goto(page_url("services.html"));
    await overflow(desktop,"W02");
    await desktop.screenshot({path:out("W02-services.png"),fullPage:true});
    await desktop.goto(page_url("about.html"));
    await overflow(desktop,"W06");
    await desktop.screenshot({path:out("W06-about-contact.png"),fullPage:true});
    await desktop.goto(page_url("quote.html"));
    await desktop.click("#send");
    await desktop.waitForSelector('#result:has-text("3200")');
    await desktop.evaluate(() => window.scrollTo(0, 0));
    await overflow(desktop, "W03");
    await desktop.screenshot({ path: out("W03-quote-review.png"), fullPage: true });
    const phone = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
    watch(phone);
    await phone.goto(page_url("index.html"));
    await phone.screenshot({path:out("W04-phone-home.png"),fullPage:true});

    await overflow(phone,"W04");
    await phone.goto(page_url("services.html"));
    await overflow(phone, "W05");
    await phone.screenshot({path:out("W05-phone-services.png"), fullPage:true});
    for (const [exhibit,file] of [["W07-phone-contact","about"],["W08-phone-quote","quote"]]){
      await phone.goto(page_url(file+".html"));
      if (file==="quote") {
        await phone.click("#send");
        await phone.waitForSelector("#result:has-text('3200')");
        await phone.evaluate(()=>window.scrollTo(0,0));
      }
      await overflow(phone,exhibit);
      await phone.screenshot({path:out(exhibit+".png"),fullPage:true});
    }
    await phone.goto(page_url("index.html"));
    await phone.click(".menu");
    await phone.click("nav .login");
    await phone.waitForSelector("nav .portal a");
    await phone.screenshot({path:out("W09-login-menu.png")});
    if (problems.length) throw new Error(problems.join(", "));
  } finally {
    await browser.close();
    fs.rmSync(tmp, { recursive: true, force: true });
  }
  console.log("website problems:", problems.length ? problems : "none");
  process.exitCode = problems.length ? 1 : 0;
})();
