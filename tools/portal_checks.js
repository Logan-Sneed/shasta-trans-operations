// Run with Node, Chrome and Playwright. --capture also replaces the portal exhibits.
const {chromium} = require("playwright");
const assert = require("node:assert/strict");
const path = require("node:path");
const {launch, pages} = require("./portal");
const save = process.argv.includes("--capture");

(async()=>{
  const {server,url,ready,login}=launch();
  const browser=await chromium.launch({channel:process.env.CHANNEL||"chrome"});
  const errors=[];
  function checkPage(page){
    page.setDefaultTimeout(23000);
    page.on("pageerror",error=>errors.push(error.message));
    page.on("request",r=>{if(new URL(r.url()).origin!==url)errors.push("non-local request")});
    page.on("response",res=>{if(res.status()>=400 && !res.url().endsWith("/shasta/v1/login"))errors.push(res.status()+" "+res.url())});
  }
  async function fit(page,label){
    await page.evaluate(()=>document.fonts.ready);
    const excess=await page.evaluate(()=>document.documentElement.scrollWidth - innerWidth);
    assert.ok(excess<=0,label+" extends by "+excess);
  }
  async function shot(page,key){
    await fit(page,key);
    if(save)await page.screenshot({path:path.join("gallery",key+".png"),fullPage:true});
  }
  try {
    await ready;
    const client=await browser.newPage({viewport:{width:1360,height:885},deviceScaleFactor:1.5});
    const staff=await browser.newPage({viewport:{width:1360,height:885},deviceScaleFactor:1.5});
    checkPage(client);
    checkPage(staff);
    for(const [p,who] of [[client,"customer"],[staff,"employee"]]){
      await p.goto(url+"/"+who+"-login/");
      await shot(p,who==="customer"?"P01-customer-login":"P02-employee-login");
    }
    // P06 and P07 are opening-state exhibits: capture them before anything is delivered.
    const phone=await browser.newPage({viewport:{width:390,height:844},deviceScaleFactor:2});
    checkPage(phone);
    await login(phone,"harbor","customer");
    assert.equal(await phone.locator('.shipment:has(.DISPATCHED)').count(),1);
    assert.equal(await phone.getByText("INV-0008").count(),0);
    await shot(phone,"P06-phone-tracking");
    const fleet=await browser.newPage({viewport:{width:1360,height:855},deviceScaleFactor:1.5});
    checkPage(fleet);
    await login(fleet,"fleet");
    await fleet.click("[data-tab=compliance]");
    await fleet.waitForSelector("[data-renew=vehicle]");
    await shot(fleet,"P07-fleet-register");
    await login(client,"harbor","customer");
    assert.equal(await client.locator("h1").innerText(),"Shipment Tracking");
    await shot(client,"P03-shipment-register");
    const choice = client.locator('.shipment:has(.INVOICED)').first();
    await choice.click();
    await client.waitForSelector("#details .bill");
    await shot(client,"P04-proof-and-invoice");
    await login(staff,"billing");
    assert.equal(await staff.locator("h1").innerText(),"Dispatch Dashboard");
    await staff.click('[data-tab=loads]');
    await staff.waitForSelector('[data-load]');
    await staff.click('[data-f=Delivered]');
    await staff.waitForSelector('[data-action=invoice]');
    assert.equal(await staff.locator("h1").innerText(),"Invoice Management");
    await staff.setViewportSize({width:1360,height:540});
    await shot(staff,"P08-billing-queue");
    await staff.setViewportSize({width:1360,height:885});
    await staff.click('[data-tab=dashboard]');
    await staff.waitForSelector('.kpi');
    const before=await client.locator(".shipment").count();
    await client.locator('.shipment:has(.DISPATCHED)').click();
    const heading=await client.locator("#details h2").textContent();
    const id=Number(heading.split("-")[1]);
    await staff.click("#logout");
    await staff.waitForURL(url+"/");
    await login(staff,"manager");
    // Signed-in REST calls carry the nonce printed on the portal page.
    const api = url+"/wp-json/shasta/v1";
    const nonce = (page) => page.evaluate(()=>document.body.dataset.nonce);
    const staffNonce = await nonce(staff);
    for(const [action,body] of [["deliver",{pod_ref:"POD-RECEIVED"}],["invoice",{}]]){
      const response=await staff.request.post(api+"/loads/"+id+"/"+action,{data:body,headers:{"X-WP-Nonce":staffNonce}});
      assert.equal(response.status(),200);
      await client.click("#refresh");
      await client.waitForFunction(text=>document.querySelector("#details").textContent.includes(text),
         action==="deliver"?"POD-RECEIVED":"INV-0008");
    }
    await client.click("#logout");
    await client.waitForURL(url+"/");
    assert.equal((await client.request.get(api+"/shipments")).status(),401);
    await login(client,"cedar","customer");
    assert.equal(await client.locator('[data-ref="'+heading+'"]').count(),0);
    assert.equal((await client.request.get(api+"/shipments/"+heading,{headers:{"X-WP-Nonce":await nonce(client)}})).status(),404);
    console.log("Browser: independent accounts, role session, live proof and invoice, logout, foreign reference refused. Harbor shipments:",before);
    await staff.click("#logout");
    await staff.waitForURL(url+"/");
    await phone.reload();
    await phone.waitForSelector(".shipment");
    const compact=await browser.newPage({viewport:{width:390,height:844}});
    checkPage(compact);
    await compact.goto(url+"/");
    await compact.click(".menu");
    await compact.click("nav .login");
    await compact.waitForSelector('nav .portal a');
    await fit(compact,"portal menu on phone");
    await compact.click("nav .portal a[href$='/customer-login/']");
    await compact.waitForSelector("#login");
    await shot(compact,"P09-phone-login");
    await compact.goto(url+"/employee-login/");
    await shot(compact,"P10-phone-employee");
    await login(compact,"dispatch");
    for(const width of [1360,980,820,414,390,375,320]){
      await compact.setViewportSize({width,height:810});
      await fit(compact,"operations "+width);
    }
    console.log("PASS: employee portal at 7 widths, mobile login route and tabs");
    await login(compact,"fleet");
    if(await compact.locator("#menu").isVisible())await compact.click("#menu");
    await compact.click("[data-tab=compliance]");
    await compact.waitForSelector("[data-renew=vehicle]");
    assert.equal(await compact.locator("[data-renew=driver]").count(),0);
    await compact.setViewportSize({width:1360,height:855});
    await fit(compact,"Fleet controls");
    const desktop=await browser.newPage();
    checkPage(desktop);
    let checked=0;
    for(const width of [1440,1024,981,980,768,390,320]){
      await desktop.setViewportSize({width,height:860});
      for(const slug of pages){
        const file = slug || "home";
        await desktop.goto(url+"/"+(slug ? slug+"/" : ""));
        await fit(desktop,file+" "+width);
        if(width<=980)await desktop.click(".menu");
        await desktop.evaluate(()=>document.fonts.ready);
        
        await desktop.locator("nav .login").click();
        if(!await desktop.locator("nav .portal a").first().isVisible())
          throw new Error(await desktop.evaluate(()=>JSON.stringify([...document.querySelectorAll("header button,header nav,#logins")].map(x=>[x.tagName,x.className,x.ariaExpanded,getComputedStyle(x).display]))));
        await desktop.waitForSelector("nav .portal a");
        await fit(desktop,file+" dropdown "+width);
        await desktop.keyboard.press("Escape");
        if(width<=980)await desktop.click(".menu");
        await desktop.locator("nav .sub").click();
        await desktop.waitForSelector("nav .has ul a");
        await fit(desktop,file+" services "+width);
        const targets=await desktop.evaluate(()=>[...document.querySelectorAll('a, img, script[src], link[rel=stylesheet], link[rel=icon]')].map(a=>(a.href||a.src)));
        for(const href of new Set(targets)){
          assert.equal(new URL(href).origin,url);
          if(width===1440){
            const res=await desktop.request.get(href);
            assert.equal(res.status(),200,href);
            if(href.includes("#"))assert.ok((await res.text()).includes('id="'+new URL(href).hash.slice(1)+'"'),href);
            checked++;
          }
        }
      }
      await phone.setViewportSize({width,height:880});
      await fit(phone,"tracking "+width);
    }
    assert.deepEqual(errors,[]);
    console.log("PASS:",pages.length,"pages × 7 widths, both menus,",checked,"targets and fragments, 7 tracking widths");
  }finally{server.kill();await browser.close()}
})().catch(error=>{console.error(error);process.exitCode=1});
