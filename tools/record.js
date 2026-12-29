// Record a time-compressed run in Chrome using Playwright and MediaRecorder.
const { chromium } = require('playwright');
const {launch} = require('./portal');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const port = process.argv.includes('--site') ? 8778 : 8777;
const url = 'http://127.0.0.1:'+port;
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

async function record() {
  const {server,login,switchRole,ready} = launch(port);
  const browser = await chromium.launch({channel:'chrome'});
  const errors = [];
  try {
    await ready;
    const page = await browser.newPage({viewport:{width:1360,height:800}});
    page.on('pageerror', e => errors.push(String(e)));
    page.setDefaultTimeout(28000);
    await page.goto(url);
    const frames = [];
    async function capture(label) {
      await page.evaluate(() => document.fonts.ready);
      await page.waitForTimeout(350);
      const text = await page.locator('body').innerText();
      if (/local demonstration|fictional freight records|sample data|demo date|printed at startup/i.test(text))
        throw Error("Unexpected environment label in recording");
      if (await page.locator('input[type=password]').count() && await page.inputValue('input[type=password]'))
        throw Error("Sign-in fields must be empty when recording");
      frames.push({label, image:(await page.screenshot()).toString('base64')});
    }
    const tab = async name => {
      await page.click('[data-tab='+name+']');
      await page.waitForSelector('[data-tab='+name+'].active');
      await page.waitForTimeout(350);
    };
    const row = '[data-load="LD-0016"]';
    const message = str => page.waitForSelector('#message:has-text("'+str+'")');
    const step = async name => {
      await page.click(row+' [data-action='+name+']');
      await message(({quote:'Quote saved',book:'Booking confirmed',assign:'Assignment confirmed',dispatch:'Dispatch confirmed',deliver:'Delivery confirmed',invoice:'INV-0016 issued'})[name]);
    };
    if (process.argv.includes('--site')) {
      
      await capture("A shipper chooses a freight service and opens a quote request.");
      await page.click(".hero a[href='quote.html']");
      await capture("Check the pickup and delivery locations and the shipper’s contact details.");
      await page.locator("#send").scrollIntoViewIfNeeded();
      await capture("Check the weight and pallet count before continuing.");
      await page.click("#send");
      await page.waitForSelector("#result:has-text('ready for review')");
      await capture("Review the shipping details. The form does not send a booking.");
      await page.goto(url+"/customer-login.html");
      await capture("Sign in to the Customer Portal to review booked shipments.");
      await login(page,'harbor','customer');
      await capture("Select a shipment to check pickup, delivery and billing milestones.");
      await page.click(".shipment:has(.INVOICED)");
      await capture("Open an invoiced shipment to compare delivery proof with the invoice.");
    } else {
      await page.goto(url+'/employee-login.html');
      await capture('Dispatch signs in to review the load queue.');
      await login(page,'dispatch');
      await capture('The Dispatch Dashboard flags blocked loads, renewals and unpaid invoices.');
      await tab('intake');
      await page.fill('[name=pickup_on]', '2030-06-08');
      await page.fill('[name=due_on]', '2030-06-10');
      await capture('Check the lane, weight and dates before quoting 850 miles.');
      await page.click('form.fields button[type=submit]');
      await message('created');
      await tab('loads');
      await page.fill('input[type=search]','LD-0016');
      await capture('LD-0016 enters Dispatch. The suggested rate is $2,125.');
      await step('quote');
      await capture('Dispatch saves the quote. Booking can now proceed.');
      await step('book');
      await page.selectOption(row+' [aria-label=Driver]',{label:'Maya Ortiz'});
      await page.selectOption(row+' [aria-label=Truck]',{label:'Tractor 103'});
      await capture('Book the load and try Maya Ortiz with Tractor 103.');
      const attempt = async () => {
        await page.click(row+' [data-action=assign]');
        await page.waitForSelector('#message.error');
      };
      await attempt();
      await message('R07');
      await capture('R03 and R07 stop assignment. The load stays booked.');
      await tab('exceptions');
      await page.locator('.exception:has-text("LD-0016")').first().waitFor();
      await capture('Compliance owns the certificate. Fleet owns the inspection.');
      await tab('compliance');
      await switchRole(page,'Compliance','LD-0016');
      await capture('Compliance enters the new expiry after checking the replacement certificate.');
      const renew = async kind => {
        await page.click('[data-renew='+kind+']');
        await page.waitForSelector('[data-renew='+kind+']',{state:'detached'});
      };
      await renew('driver');
      await capture('The certificate is current. Fleet still owns the open inspection.');
      await switchRole(page,'Dispatch','LD-0016');
      await tab('loads');
      await page.selectOption(row+' [aria-label=Driver]',{label:'Maya Ortiz'});
      await page.selectOption(row+' [aria-label=Truck]',{label:'Tractor 103'});
      await attempt();
      await message('R07');
      await capture('R03 clears. R07 still blocks this truck pending its annual inspection.');
      await tab('compliance');
      await switchRole(page,'Fleet','LD-0016');
      await capture('Fleet enters the renewed inspection expiry for Tractor 103.');
      await renew('vehicle');
      await capture('Fleet saves the inspection. Dispatch must retry the original pairing.');
      await switchRole(page,'Dispatch','LD-0016');
      await tab('loads');
      await page.selectOption(row+' [aria-label=Driver]',{label:'Maya Ortiz'});
      await page.selectOption(row+' [aria-label=Truck]',{label:'Tractor 103'});
      await step('assign');
      await capture('Dispatch assigns the same driver and truck after both checks pass.');
      await step('dispatch');
      await page.fill(row+' input','POD-0016');
      await capture('Dispatch rechecks both records at pickup on June 8. Enter proof on arrival.');
      await step('deliver');
      await capture('Delivery is confirmed on June 9, the second driving day. Proof is on file.');
      await switchRole(page,'Billing','LD-0016');
      await step('invoice');
      await capture('Billing issues the invoice against the agreed rate and proof of delivery.');
      await login(page,'manager');
      await tab('audit');
      await page.waitForSelector('.integrity');
      await capture('The event history records both refusals, both renewals and the release.');
      await login(page,'cedar','customer');
      await page.click(".shipment[data-ref='LD-0016']");
      await page.waitForSelector("#details .bill");
      await capture("The customer opens LD-0016 to confirm delivery proof and the invoice.");
    }
    if (errors.length) throw Error(errors.join(', '));
    const recorder = await browser.newPage();
    const video = await recorder.evaluate(async ({frames,site}) => {
      const canvas = document.createElement('canvas');
      canvas.width = 1360;
      canvas.height = 880;
      const ctx = canvas.getContext('2d');
      const stream = canvas.captureStream(10);
      const rec = new MediaRecorder(stream,{mimeType:'video/mp4;codecs=avc1.42001f',videoBitsPerSecond:2450000});
      const parts = [];
      rec.ondataavailable = e => parts.push(e.data);
      const ready = new Promise(resolve => rec.onstop = resolve);
      rec.start();
      for (const [i, frame] of frames.entries()) {
        const image = new Image();
        image.src = 'data:image/png;base64,'+frame.image;
        await image.decode();
        ctx.drawImage(image,0,0);
        ctx.fillStyle='#082b50';
        ctx.fillRect(0,800,1360,80);
        ctx.fillStyle='#ffb345';
        ctx.fillRect(0,800,1360*(i+1)/frames.length,4);
        ctx.font='bold 21px Arial';
        ctx.fillText((site ? 'QUOTE    /    ' : 'LD-0016    /    ')+String(i+1).padStart(2,'0'),26,851);
        ctx.fillStyle='white';
        ctx.font='24px Arial';
        if (ctx.measureText(frame.label).width>1100) throw new Error(frame.label);
        ctx.fillText(frame.label,234,851,1098);
        for (let j=0;j<33;j++) {
          ctx.fillRect(1358,878,1,1);
          await new Promise(r=>setTimeout(r,100));
        }
      }
      rec.stop();
      await ready;
      const reader = new FileReader();
      reader.readAsDataURL(new Blob(parts));
      return await new Promise(resolve=>reader.onload=()=>resolve(reader.result.split(',')[1]));
    }, {frames,site:process.argv.includes("--site")});
    fs.writeFileSync(path.join(root,'gallery',process.argv.includes('--site') ? 'V02-quote-walkthrough.mp4' : 'V01-walkthrough.mp4'),Buffer.from(video,'base64'));
    console.log(frames.length,'checkpoints recorded with no errors');
  } finally {
    server.kill();
    await browser.close();
  }
}
record().catch(error=>{console.error(error);process.exitCode=1});
