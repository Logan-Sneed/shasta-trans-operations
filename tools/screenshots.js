// Regenerate the operations exhibits with Playwright and Chrome.
//   node tools/screenshots.js
const {launch} = require('./portal');
const path = require("node:path");
const { chromium } = require("playwright");

const root = path.resolve(__dirname, "..");
const out = (name) => path.join(root, "gallery", name);
const port = 8765;
const url = `http://127.0.0.1:${port}`;

(async () => {
  const {server,login,switchRole,ready} = launch(port);
  const errors = [];
  const overflow = [];
  let browser;
  try {
    await ready;
    browser = await chromium.launch({ channel: process.env.CHANNEL || "chrome" });
    const page = await browser.newPage({ viewport: { width: 1360, height: 860 }, deviceScaleFactor: 2 });
    page.on("pageerror", (e) => errors.push(String(e)));
    page.setDefaultTimeout(18000);
    await login(page,'manager');
    await page.waitForSelector(".kpi");
    const shot = async (name, fullPage = false) => {
      await page.evaluate(() => document.fonts.ready);
      await page.waitForTimeout(250);
      const extra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      if (extra > 0) overflow.push(`${name}: ${extra}px`);
      // Dispatch exhibits end just below the load card, however tall its rows are.
      if (/^S(03|04|09|10|11|12)/.test(name)) {
        const height = await page.locator("#view .card").first().evaluate(n => Math.ceil(n.getBoundingClientRect().bottom + scrollY) + 16);
        await page.screenshot({ path: out(name), fullPage: true, clip: {x:0,y:0,width:1360,height} });
      } else await page.screenshot({ path: out(name), fullPage });
    };
    const tab = async (name, ready) => {
      if (await page.isVisible("#menu")) await page.click("#menu");
      await page.click(`nav button[data-tab=${name}]`);
      await page.waitForSelector(ready);
    };

    await page.waitForFunction(() => document.querySelector(".kpi") && document.querySelector("#logo").naturalWidth > 0);
    await shot("S01-dashboard.png", true);
    // M01 is the same moment as S01, on a phone, so their numbers agree.
    await page.setViewportSize({ width: 390, height: 900 });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(250);
    const todoEnd = await page.locator(".todo").locator("..").evaluate(n => Math.ceil(n.getBoundingClientRect().bottom));
    await page.screenshot({ path: out("M01-dashboard.png"), fullPage: true, clip: { x:0, y:0, width:390, height: todoEnd + 4 } });
    await page.setViewportSize({ width: 1360, height: 860 });
    await page.getByRole('button',{name:/Loads to assign/}).click();
    await page.waitForSelector('[data-f=Booked].on');
    await page.click('.brand');
    await page.waitForSelector('.kpi');
    await tab("intake", "form.fields");
    await shot("S02-quote-intake.png");
    await page.click("form.fields button[type=submit]");
    await page.waitForSelector("#message:has-text('created')");
    await tab("loads", "[data-load]");
    await page.click(".filters button[data-f=Pricing]");
    await shot("S03-dispatch.png");
    // Dispatch makes the first attempt, so S04 and the audit trail name Dispatch.
    await login(page,'dispatch');
    await tab("loads", "[data-load]");
    await page.click(".filters button[data-f=All]");
    await page.fill("input[type=search]", "LD-0010");
    const row = "[data-load='LD-0010']";
    await page.selectOption(`${row} [aria-label=Driver]`, { label: "Maya Ortiz" });
    await page.selectOption(`${row} [aria-label=Truck]`, { label: "Tractor 103" });
    await page.click(`${row} [data-action=assign]`);
    await page.waitForSelector("#message.error");
    await shot("S04-blocked-assignment.png");
    await login(page,'manager');
    await tab("exceptions", "text=Run daily compliance check");
    await page.waitForSelector('.exception:has-text("LD-0010")');
    await shot("S05-exceptions.png", true);
    await tab("compliance", "text=Driver documents");
    await shot("S06-compliance-controls.png");
    for (const [kind, role] of [["driver", "Compliance"], ["vehicle", "Fleet"]]) {
      await switchRole(page,role,'LD-0010');
      await page.click(`[data-renew=${kind}]`);
      await page.waitForSelector(`[data-renew=${kind}]`, {state:"detached"});
      if (kind === "driver") {
        await switchRole(page,"Dispatch",'LD-0010');
        await tab("loads", "[data-load]");
        await page.selectOption(`${row} [aria-label=Driver]`, { label: "Maya Ortiz" });
        await page.selectOption(`${row} [aria-label=Truck]`, { label: "Tractor 103" });
        await page.click(row + " [data-action=assign]");
        await page.waitForSelector("#message.error:has-text('R07')");
        if (await page.locator("#message").innerText().then(t => t.includes("R03"))) throw Error("Driver renewal failed");
        await page.fill('input[type="search"]', "LD-0010");
        await shot("S11-recheck.png");
        await tab("compliance", "table");
      }
    }
    await switchRole(page,"Dispatch",'LD-0010');
    await tab("loads", "[data-load]");
        await page.selectOption(`${row} [aria-label=Driver]`, { label: "Maya Ortiz" });
        await page.selectOption(`${row} [aria-label=Truck]`, { label: "Tractor 103" });
    for (const step of ["assign","dispatch","deliver","invoice"]) {
      if (step === "deliver") await page.fill(row + " input", "POD-0010");
      if (step === "invoice") await switchRole(page,"Billing",'LD-0010');
      await page.click(row + " [data-action=" + step + "]");
      await page.waitForSelector(`#message:not(.error):has-text('LD-0010:')`);
      await page.waitForSelector(`#message:has-text('${({assign:"Assignment confirmed",dispatch:"Dispatch confirmed",deliver:"Delivery confirmed",invoice:"INV-0010 issued"})[step]}')`);
      if (step === "assign" || step === "deliver") {
        await page.fill('input[type="search"]', "LD-0010");
        await shot(step === "assign" ? "S09-cleared.png" : "S12-delivered.png");
      }
      if (step === "invoice") {
        await page.fill('input[type="search"]', 'LD-0010');
        await page.locator('input[type="search"]').blur();
        await page.waitForSelector('[data-load="LD-0010"]');
        await shot("S10-invoiced.png");
      }
    }
    await switchRole(page,'Operations Manager','LD-0010');
    console.log("Blocked pair > renew both > assign > dispatch > deliver > invoice: ok");
    await tab("dashboard", ".kpi");
    await shot("S13-dashboard-after.png", true);
    await tab("audit", "text=Hash chain intact");
    // The two refusals of this run are Dispatch's. The seeded history also holds an earlier one.
    const rows = (await page.locator("tr", {hasText:"load.assign.blocked"}).filter({hasText:"LD-0010"}).allInnerTexts()).slice(0,2);
    if (rows.length < 2 || rows.some(t => !/\sdispatch\s/.test(t))) throw Error("Refusals not made by Dispatch: " + rows);
    await shot("S07-audit-trail.png");
    await tab("integrations", "text=Webhook deliveries");
    await shot("S08-integration-events.png");

    await page.setViewportSize({ width: 390, height: 900 });
    await tab("dashboard", ".todo");
    const phone = async (name, end) => {
      await page.evaluate(() => document.fonts.ready);
      await page.waitForTimeout(250);
      const height = await end.evaluate(n => Math.ceil(n.getBoundingClientRect().bottom)) + (name.startsWith("M03") ? 0 : 4);
      await page.screenshot({ path: out(name), clip: { x:0,y:0,width:390,height } });
    };
    await page.click("#menu");
    await page.click("#menu");
    await tab("loads", "[data-load]");


    await page.fill("input[type=search]", "");
    await page.click(".filters button[data-f=Booked]");
    await page.fill("input[type=search]", "LD-0012");
    await phone("M02-dispatch.png", page.locator("[data-load]").first().locator("xpath=ancestor::tr"));
    await page.fill("input[type=search]", "");
    await tab("exceptions", "text=Run daily compliance check");

    await page.waitForSelector(".exception");
    await page.click(".filters [data-f='Hard stops']");
    await page.evaluate(() => window.scrollTo(0, document.querySelector(".exception").getBoundingClientRect().top+scrollY-85));
    await page.waitForTimeout(250);
    await phone("M03-exception.png", page.locator(".exception").nth(1));
    await tab("intake", "form.fields");
    for (const name of ["compliance", "audit", "integrations"]) {
      await tab(name, "#view .card");
      const extra = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      if (extra > 0) overflow.push(`mobile ${name}: ${extra}px`);
    }

    await page.setViewportSize({width:320,height:740});
    for (const tabId of ["compliance", "dashboard", "intake", "loads", "exceptions", "audit", "integrations"]) {
      await tab(tabId, "#view .card");
      if (await page.evaluate(() => document.documentElement.scrollWidth > innerWidth)) overflow.push("320 " + tabId);
    }
    // Full happy path through the UI for one load.
    await page.setViewportSize({ width: 1360, height: 860 });
    await login(page,"dispatch");
    await tab("loads", "[data-load]");
    await page.click(".filters button[data-f=All]");
    const act = async (ref, action) => {
      await page.click(`[data-load='${ref}'] [data-action=${action}]`);
      await page.waitForSelector(`#message:has-text('${ref}: ${({dispatch:"Dispatch confirmed",deliver:"Delivery confirmed",invoice:"INV-0009 issued"})[action]}')`);
    };
    await act("LD-0009", "dispatch");
    await page.fill("[data-load='LD-0009'] [aria-label='Proof of delivery reference']", "POD-UI");
    await act("LD-0009", "deliver");
    await switchRole(page,"Billing",'LD-0009');
    await act("LD-0009", "invoice");
    console.log("UI dispatch > deliver > invoice: ok");
  } finally {
    if (browser) await browser.close();
    server.kill();
  }
  console.log("horizontal overflow:", overflow.length ? overflow : "none");
  console.log("page errors:", errors.length ? errors : "none");
  process.exitCode = errors.length || overflow.length ? 1 : 0;
})();
