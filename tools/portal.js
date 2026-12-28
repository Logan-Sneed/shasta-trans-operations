// Capture tools consume the child process's short-lived local credentials without writing them.
const {spawn} = require("node:child_process");
const path = require("node:path");
const {createInterface} = require("node:readline");

function launch(port) {
  const url = "http://127.0.0.1:"+port;
  const server = spawn(process.env.PYTHON || "python3", ["-u","run.py","--port",String(port),"--as-of","2030-06-08"],
    { cwd: path.resolve(__dirname, ".."), stdio: ["ignore","pipe","inherit"] });
  const keys = new Map();
  const ready = new Promise((resolve,reject)=>{
    server.on("error",reject);
    server.once("exit",()=>reject(new Error("Local instance stopped during startup")));
    const input=createInterface({input:server.stdout});
    input.on("line",line=>{
      if(line.includes(url)) resolve();
      const match = /^([a-z]+)\s+([a-zA-Z0-9_-]{16})$/.exec(line.trim());
      if(match)keys.set(match[1],match[2]);
    });
  });

  async function login(page, user, portal="employee") {
    await ready;
    const password=keys.get(user);
    if(!password)throw new Error("Missing startup identity: "+user);
    page.setDefaultTimeout(40000);
    await page.goto(url+"/"+portal+"-login.html");
    await page.fill("[name=username]", user);
    await page.fill("[name=password]", password);
    await page.locator("#login button").click({noWaitAfter:true});
    await page.waitForURL(url+(portal==="employee"?"/operations":"/customer"));
    await page.waitForSelector(portal==="employee"?".kpi":".shipment");
    await page.evaluate(()=>document.fonts.ready);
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
  return {server,url,login,switchRole,ready};
}
module.exports={launch};
