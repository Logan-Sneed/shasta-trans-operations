// Serves a local test WordPress for the capture and check tools.
// Set SHASTA_WP to its folder. Its demonstration data is reset on every run.
const {spawn, execFileSync} = require("node:child_process");
const path = require("node:path");
const net = require("node:net");

const root = path.resolve(__dirname, "..");
const pages = ["", "about", "services", "interstate-dry-freight", "full-truckload", "less-than-truckload", "quote", "customer-login", "employee-login"];

function launch() {
  const wp = process.env.SHASTA_WP;
  if (!wp) throw new Error("Set SHASTA_WP to a local test WordPress folder (see docs/setup.md)");
  const php = process.env.PHP || "php";
  const demo = JSON.parse(execFileSync(php, [path.join(__dirname, "demo.php"), wp], {encoding: "utf8"}));
  const url = demo.url;
  const {hostname, port} = new URL(url);
  const server = spawn(php, ["-S", `${hostname}:${port || 80}`, "-t", wp, path.join(root, "wordpress", "tests", "router.php")],
    {stdio: "ignore", env: {...process.env, PHP_CLI_SERVER_WORKERS: "4"}});
  const ready = new Promise((resolve, reject) => {
    server.once("exit", () => reject(new Error("Local server stopped during startup")));
    const attempt = () => {
      const socket = net.connect(Number(port || 80), hostname, () => { socket.end(); resolve(); });
      socket.on("error", () => setTimeout(attempt, 100));
    };
    attempt();
  });

  async function login(page, user, portal = "employee") {
    await ready;
    const password = demo.passwords["demo-" + user];
    if (!password) throw new Error("Missing demonstration account: " + user);
    const target = url + (portal === "employee" ? "/operations/" : "/shipments/");
    page.setDefaultTimeout(40000);
    await page.goto(url + "/" + portal + "-login/");
    await page.fill("[name=username]", "demo-" + user);
    await page.fill("[name=password]", password);
    await page.locator("#login button[type=submit]").click({noWaitAfter: true});
    await page.waitForURL((current) => current.href.split("#")[0] === target);
    await page.waitForSelector(portal === "employee" ? ".kpi" : ".shipment");
    await page.evaluate(() => document.fonts.ready);
  }

  async function switchRole(page,label,load){
    const role = label==="Operations Manager"?"manager":label.toLowerCase();
    const tab = await page.locator("nav button.active").getAttribute("data-tab");
    const old = tab==="loads" ? await page.locator('input[type=search]').first().inputValue() : "";
    await login(page,role);
    if(tab==="dashboard" || (tab==="intake" && role!=="dispatch" && role!=="manager"))return;
    const menu=page.locator("#menu");
    if(await menu.isVisible())await menu.click();
    await page.click("nav [data-tab="+tab+"]");
    if(tab==="compliance")await page.waitForSelector("table");
    if(tab!=="loads")return;
    await page.waitForSelector("[data-load]");
    await page.click('[data-f=All]');
    if(old)await page.fill("input[type=search]",old);
    const row=page.locator("[data-load='"+load+"']");
    if(role==="dispatch" && await row.locator("select").count()){
      if (await row.locator("[aria-label=Driver]").count()===0)return;
      await row.locator("[aria-label=Driver]").selectOption("3");
      await row.locator("[aria-label=Truck]").selectOption("3");
    }
  }
  return {server, url, login, switchRole, ready};
}
module.exports = {launch, pages};
