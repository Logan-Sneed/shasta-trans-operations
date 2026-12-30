// Visual regression for the Dispatch table: compare fresh renders with approved images.
//   node tools/visual_checks.js            compare
//   node tools/visual_checks.js --update   replace the approved images after a reviewed change
const {chromium} = require("playwright");
const fs = require("node:fs");
const path = require("node:path");
const {launch} = require("./portal");

const dir = path.resolve(__dirname, "..", "docs", "visual-baseline");
const update = process.argv.includes("--update");

(async () => {
  const {server, login, ready} = launch(8857);
  const browser = await chromium.launch({channel: process.env.CHANNEL || "chrome"});
  const changed = [];
  let count = 0;
  try {
    await ready;
    fs.mkdirSync(dir, {recursive: true});
    const page = await browser.newPage({viewport: {width: 1360, height: 860}});
    await login(page, "dispatch");
    const judge = await browser.newPage(); // a blank page: the portal policy refuses data: images
    await page.click("nav button[data-tab=loads]");
    await page.waitForSelector("[data-load]");
    for (const [width, height] of [[1360, 860], [820, 1000], [390, 844]]) {
      for (const [view, search] of [["all", ""], ["one-load", "LD-0010"]]) {
        await page.setViewportSize({width, height});
        await page.fill("input[type=search]", search);
        await page.locator("input[type=search]").blur();
        await page.evaluate(() => document.fonts.ready);
        await page.waitForTimeout(200);
        const name = `dispatch-${width}-${view}.png`;
        const fresh = await page.screenshot();
        const file = path.join(dir, name);
        count++;
        if (update) { fs.writeFileSync(file, fresh); continue; }
        const different = await judge.evaluate(async ([a, b]) => {
          const load = async (data) => { const i = new Image(); i.src = "data:image/png;base64," + data; await i.decode(); return i; };
          const [x, y] = [await load(a), await load(b)];
          if (x.width !== y.width || x.height !== y.height) return -1;
          const pixels = (image) => { const c = new OffscreenCanvas(image.width, image.height).getContext("2d");
            c.drawImage(image, 0, 0); return c.getImageData(0, 0, image.width, image.height).data; };
          const [p, q] = [pixels(x), pixels(y)];
          let n = 0;
          for (let i = 0; i < p.length; i += 4)
            if (Math.abs(p[i] - q[i]) + Math.abs(p[i + 1] - q[i + 1]) + Math.abs(p[i + 2] - q[i + 2]) > 30) n++;
          return n;
        }, [fs.readFileSync(file).toString("base64"), fresh.toString("base64")]).catch((error) => error.message);
        if (different !== 0) changed.push(`${name}: ${different} pixels differ`);
      }
    }
  } finally {
    server.kill();
    await browser.close();
  }
  console.log(update ? `${count} approved images written` : `visual checks: ${count - changed.length} of ${count} images match`);
  if (changed.length) console.log(changed);
  process.exitCode = changed.length ? 1 : 0;
})().catch((error) => { console.error(error.message); process.exitCode = 1; });
