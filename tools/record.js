// Record the two captioned walkthroughs from the running application and encode them with ffmpeg.
//   node tools/record.js          internal operations portal
//   node tools/record.js --site   public website, quote and customer portal
// Scene captions are in tools/walkthrough_script.json. The website footer's demonstration line is hidden
// while recording; the README and case study carry that disclosure.
const path=require('path'),os=require('os');
const R=path.resolve(__dirname,'..');
const {chromium}=require('playwright');const {launch}=require('./portal');
const fs=require('fs'),{execFileSync}=require('child_process');
const site=process.argv.includes('--site'),id=site?'V01':'V02',port=site?8778:8777,url='http://127.0.0.1:'+port;
const d=fs.mkdtempSync(path.join(os.tmpdir(),'rec-'));
const W=1280,H=720;
const CURSOR=`(()=>{const add=()=>{if(document.getElementById('_cur'))return;const s=document.createElement('style');s.textContent='.legal span:nth-child(2){display:none!important} #_cur{position:fixed;z-index:2147483647;pointer-events:none;width:22px;height:22px;margin:-11px 0 0 -11px;border-radius:50%;background:rgba(255,160,40,.55);border:2px solid #c96a00;left:-50px;top:-50px;transition:transform .15s} #_cur.down{transform:scale(1.9)}';document.head.append(s);const c=document.createElement('div');c.id='_cur';document.body.append(c);const p=JSON.parse(sessionStorage.getItem('_p')||'null');if(p){c.style.left=p[0]+'px';c.style.top=p[1]+'px'}};
addEventListener('DOMContentLoaded',add);addEventListener('mousemove',e=>{add();const c=document.getElementById('_cur');c.style.left=e.clientX+'px';c.style.top=e.clientY+'px';sessionStorage.setItem('_p',JSON.stringify([e.clientX,e.clientY]))},true);
addEventListener('mousedown',()=>document.getElementById('_cur')?.classList.add('down'),true);addEventListener('mouseup',()=>setTimeout(()=>document.getElementById('_cur')?.classList.remove('down'),180),true);})()`;
(async()=>{
 const {server,login,switchRole,ready}=launch(port);
 const browser=await chromium.launch({channel:process.env.CHANNEL||'chrome',args:['--force-device-scale-factor=1.5']});
 const errors=[],frames=[],scenes=[];
 try{await ready;
 const ctx=await browser.newContext({viewport:null});const page=await ctx.newPage();
 page.on('pageerror',e=>errors.push(String(e)));page.setDefaultTimeout(30000);
 await ctx.addInitScript(CURSOR);
 const cdp=await ctx.newCDPSession(page);
 const size=async(w,h)=>cdp.send('Emulation.setDeviceMetricsOverride',{width:w,height:h,deviceScaleFactor:1.5,mobile:false});
 await size(W,H);
 cdp.on('Page.screencastFrame',f=>{const n=d+'/r'+String(frames.length).padStart(5,'0')+'.jpg';fs.writeFileSync(n,Buffer.from(f.data,'base64'));frames.push({n,t:f.metadata.timestamp});cdp.send('Page.screencastFrameAck',{sessionId:f.sessionId}).catch(()=>{})});
 const wait=ms=>page.waitForTimeout(ms);
 const move=async sel=>{const l=page.locator(sel).first();await l.scrollIntoViewIfNeeded();const b=await l.boundingBox();await page.mouse.move(b.x+b.width/2,b.y+b.height/2,{steps:28});await wait(250)};
 const click=async sel=>{await move(sel);await page.mouse.down();await wait(120);await page.mouse.up();await wait(350)};
 const scroll=async(sel,gap=90)=>{await page.locator(sel).first().evaluate((n,g)=>window.scrollTo({top:n.getBoundingClientRect().top+scrollY-g,behavior:'smooth'}),gap);await wait(900)};
 const type=async(sel,v)=>{await click(sel);await page.fill(sel,'');await page.locator(sel).first().pressSequentially(v,{delay:55});await wait(250)};
 let cur;const close=async()=>{if(!cur)return;const left=cur.sec*1000-(Date.now()-cur.at);await wait(Math.max(left,2500));await page.screenshot({path:d+'/scene'+(scenes.length-1)+'.png'});cur=null};
 // A scene stays up long enough to read its note slowly, plus a two second pause.
 const scene=async note=>{await close();const sec=Math.max(6,Math.ceil(note.split(/\s+/).length/3)+1);cur={note,sec,at:Date.now()};scenes.push({note,sec,at:Date.now()/1000});await wait(500);console.log(scenes.length,sec,note.slice(0,40))};
 const start=()=>cdp.send('Page.startScreencast',{format:'jpeg',quality:92,everyNthFrame:1});
 const S=JSON.parse(fs.readFileSync(path.join(__dirname,'walkthrough_script.json'),'utf8'))[id];let k=0;const say=()=>scene(S[k++]);
 if(site){
  const fill=async(set,i,v)=>type('fieldset:nth-of-type('+set+') input >> nth='+i,v);
  await page.goto(url);await page.evaluate(()=>document.fonts.ready);await start();
  await say();await move('.hero .actions');
  await say();await click('nav .login');await move('#logins');await wait(2500);await page.keyboard.press('Escape');
  await say();await page.goto(url+'/quote.html');await scroll('#quote',20);await fill(1,0,'63101');await fill(1,1,'80202');await fill(2,0,'Nora Bennett');await fill(2,1,'Cedar Bend Foods');
  await say();await page.locator('#send').evaluate(n=>n.scrollIntoView({block:'end',behavior:'smooth'}));await wait(900);await fill(3,0,'4');await fill(3,1,'3200');
   await scroll('fieldset >> nth=1',120);await fill(2,2,'nora@');await click('#send');await wait(2200);
   if(await page.locator('#result').innerText())throw Error('bad email accepted');
   await fill(2,2,'nora@example.com');await click('#send');await page.waitForSelector("#result:has-text('ready for review')");await page.locator('#result').evaluate(n=>n.scrollIntoView({block:'center',behavior:'smooth'}));await wait(900);
  await say();await move('#result');
  await say();await login(page,'dispatch');await click('nav [data-tab=intake]');await page.waitForSelector('[name=pickup_on]');
   await page.fill('[name=pickup_on]','2030-06-10');await page.fill('[name=due_on]','2030-06-08');await page.fill('[name=weight_lb]','3200');await move('[name=due_on]');await click('form.fields button[type=submit]');await page.waitForSelector('#message.error');await wait(2500);
   await page.fill('[name=pickup_on]','2030-06-08');await page.fill('[name=due_on]','2030-06-10');await move('[name=due_on]');await wait(1200);
  await say();await click('form.fields button[type=submit]');await page.waitForSelector('#message:has-text("created")');
   await click('nav [data-tab=loads]');await page.waitForSelector('[data-load]');await page.fill('input[type=search]','LD-0016');
   await click('[data-load="LD-0016"] [data-action=quote]');await page.waitForSelector('#message:has-text("Quote saved")');
   await click('[data-load="LD-0016"] [data-action=book]');await page.waitForSelector('#message:has-text("Booking confirmed")');
   await login(page,'cedar','customer');await move('text=LD-0016');
  await say();await move('text=LD-0016');await wait(2500);await login(page,'harbor','customer');await wait(3000);
   if(await page.locator('text=LD-0016').count())throw Error('other customer sees load');
   const r=await page.request.get(url+'/api/shipments/LD-0016');if(r.status()!==404)throw Error('expected 404');await move('h1');
  await say();await login(page,'billing');await click('nav [data-tab=loads]');await page.waitForSelector('[data-load], tr');await wait(3000);
   await login(page,'fleet');await click('nav [data-tab=compliance]');await page.waitForSelector('table');
  await say();await login(page,'cedar','customer');await move('text=LD-0016');
 }else{
  const row='[data-load="LD-0016"]',line='tr:has([data-load="LD-0016"])';
  const tab=async n=>{await page.evaluate(()=>window.scrollTo({top:0,behavior:'smooth'}));await wait(800);await click('nav [data-tab='+n+']');await page.waitForSelector('[data-tab='+n+'].active');await wait(400)};
  const message=s=>page.waitForSelector('#message:has-text("'+s+'")');
  const find=async()=>{await tab('loads');await page.fill('input[type=search]','LD-0016');await page.locator('input[type=search]').blur();await wait(400)};
  const step=async(n,done)=>{await click(row+' [data-action='+n+']');await message(done)};
  const pick=async()=>{await move(row+' [aria-label=Driver]');await page.selectOption(row+' [aria-label=Driver]',{label:'Maya Ortiz'});await wait(500);await move(row+' [aria-label=Truck]');await page.selectOption(row+' [aria-label=Truck]',{label:'Tractor 103'});await wait(500)};
  const refuse=async()=>{await click(row+' [data-action=assign]');await page.waitForSelector('#message.error');await message('R07')};
  const renew=async kind=>{await click('[data-renew='+kind+']');await page.waitForSelector('[data-renew='+kind+']',{state:'detached'})};
  const role=async r=>{await switchRole(page,r,'LD-0016');await wait(500)};
  await login(page,'dispatch');await start();
  await say();await move('.kpis');
  await say();await move('.todo');
  await say();await tab('intake');await page.fill('[name=pickup_on]','2030-06-08');await page.fill('[name=due_on]','2030-06-10');await move('[name=customer]');await move('[name=due_on]');await move('form.fields button[type=submit]');
  await say();await click('form.fields button[type=submit]');await message('created');await find();await type(row+' input','1650');await step('quote','Quote saved');await move('#message');
  await say();await step('book','Booking confirmed');
  await say();await pick();await refuse();await move('#message li:has-text("R03")');await move('#message li:has-text("R07")');
  await say();await tab('exceptions');await scroll('.exception:has-text("LD-0016")');await move('.exception:has-text("LD-0016"):has-text("R03")');await move('.exception:has-text("LD-0016"):has-text("R07")');
  await say();await tab('compliance');await role('Compliance');await move('[data-renew=driver]');await wait(1200);await renew('driver');
  await say();await role('Dispatch');await find();await pick();await refuse();await move('#message li:has-text("R07")');
  await say();await tab('compliance');await role('Fleet');await move('[data-renew=vehicle]');await wait(1200);await renew('vehicle');
  await say();await role('Dispatch');await find();await pick();await step('assign','Assignment confirmed');
  await say();await step('dispatch','Dispatch confirmed');await type(row+' input','POD-0016');
  await say();await step('deliver','Delivery confirmed');
  await say();await role('Billing');await move(row+' [data-action=invoice]');await wait(1500);await step('invoice','INV-0016 issued');
  await say();await login(page,'manager');await tab('audit');await scroll('tr:has-text("load.invoice"):has-text("LD-0016")',120);await move('tr:has-text("load.assign.blocked"):has-text("LD-0016") >> nth=1');await move('tr:has-text("document.renewed") >> nth=1');
 }
 await close();const end=Date.now()/1000;await cdp.send('Page.stopScreencast');
 if(k!==S.length)throw Error('script length '+k+' '+S.length);if(errors.length)throw Error(errors.join());
 // Real timestamps drive the frame durations, so the picture matches the scene timing.
 const t0=scenes[0].at;let list='';const use=frames.filter(f=>f.t<=end);
 let first=0;while(first+1<use.length&&use[first+1].t<=t0)first++;
 for(let i=first;i<use.length;i++){const a=Math.max(use[i].t,t0),b=i+1<use.length?use[i+1].t:end;if(b<=a)continue;list+=`file '${use[i].n}'\nduration ${(b-a).toFixed(4)}\n`}
 list+=`file '${use[use.length-1].n}'\n`;fs.writeFileSync(d+'/list.txt',list);
 scenes.forEach((s,i)=>{s.start=+(s.at-t0).toFixed(2)});scenes.forEach((s,i)=>s.end=+((i+1<scenes.length?scenes[i+1].start:end-t0)).toFixed(2));
 const total=scenes.at(-1).end;fs.writeFileSync(d+'/scenes.json',JSON.stringify(scenes));
 const clean=d+'/clean.mp4';
 execFileSync('ffmpeg',['-v','error','-y','-f','concat','-safe','0','-i',d+'/list.txt','-vf','scale=1920:1080:force_original_aspect_ratio=decrease:eval=frame,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:0xdfe7ef:eval=frame,fps=30,format=yuv420p','-t',String(total),'-c:v','libx264','-crf','21','-movflags','+faststart',clean]);
 const p2=await browser.newPage(),S2=scenes;
 const inputs=['-i',clean];let f='[0:v]pad=1920:1260:0:180:0x082b50[b0]';
 for(const [i,s] of S2.entries()){
  const png=await p2.evaluate(note=>{const c=document.createElement('canvas');c.width=1920;c.height=180;const x=c.getContext('2d');x.fillStyle='white';x.font='40px Arial';
   const o=[''];for(const q of note.split(' ')){const n=(o.at(-1)+' '+q).trim();if(x.measureText(n).width>1800&&o.at(-1))o.push(q);else o[o.length-1]=n}
   if(o.length>3)throw Error('caption too long: '+note);x.textAlign='center';const top=90-(o.length-1)*26+14;o.forEach((l,j)=>x.fillText(l,960,top+52*j));return c.toDataURL().split(',')[1]},s.note);
  fs.writeFileSync(d+'/cap'+i+'.png',Buffer.from(png,'base64'));inputs.push('-i',d+'/cap'+i+'.png');
  f+=`;[b${i}][${i+1}:v]overlay=0:0:enable='gte(t,${s.start})*lt(t,${s.end})'[b${i+1}]`;
 }
 fs.writeFileSync(d+'/filter.txt',f);
 execFileSync('ffmpeg',['-v','error','-y',...inputs,'-filter_complex_script',d+'/filter.txt','-map',`[b${S2.length}]`,'-t',String(total),'-r','30','-c:v','libx264','-crf','23','-pix_fmt','yuv420p','-movflags','+faststart',path.join(R,'gallery',site?'V01-website-walkthrough.mp4':'V02-operations-walkthrough.mp4')]);
 fs.rmSync(d,{recursive:true,force:true});
 console.log(scenes.length,'scenes,',total,'seconds, no errors');
 }finally{server.kill();await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
