/* SPDX-License-Identifier: GPL-3.0-or-later */
// One-click workflow in actual Chromium; controlled Moodle AJAX, no external AI/TTS calls.
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
const data=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const plugin=path.resolve(__dirname,'..'), results=[];
let browser,context;
async function setup(options={}) {
 const page=await context.newPage(); const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.setViewportSize(options.mobile?{width:390,height:844}:{width:1280,height:900});
 const html=fs.readFileSync(process.env.CUBEREADER_AUTOMATION_HTML,'utf8');
 await page.setContent(html);await page.addStyleTag({content:fs.readFileSync(plugin+'/styles.css','utf8')});
 await page.route('**/automatic-package.zip',route=>route.fulfill({status:200,headers:{'Content-Disposition':'attachment; filename="automatic-package.zip"','Content-Type':'application/zip'},body:Buffer.from('controlled test download')}));
 await page.evaluate(({fixture,strings,options})=>{
  window.M={cfg:{wwwroot:'https://moodle.invalid'}};window.calls=[];window.saved=new Set(options.cached||[]);
  window.pending=options.pending||0;window.fail=Boolean(options.fail);window.changeSource=false;window.deny=Boolean(options.deny);
  window.settingsWrites=0;window.readyEvents=0;window.frames=[];
  document.addEventListener('cubereader:package-ready',()=>window.readyEvents++);
  const config=document.getElementById('cr-config-17');config.textContent=JSON.stringify({cmid:17,strings});
  if(options.strict)document.getElementById('cr-auto-publish').checked=false;
  window.define=(name,deps,factory)=>{
   if(typeof name!=='string'){factory=deps;deps=name;}
   window.automation=factory({call:requests=>requests.map(async r=>{
    window.calls.push(r);await new Promise(resolve=>setTimeout(resolve,35));
    if(window.deny)throw new Error('Permission denied');
    if(r.methodname==='local_cubereader_preparation'){
     if(r.args.action==='finish'){
      if(window.changeSource)throw new Error('Text changed');
      if(window.saved.size!==fixture.manifest.tokens.length)throw new Error('Incomplete');
      if(r.args.automated)window.settingsWrites++;
      return {payload:JSON.stringify({downloadurl:'https://moodle.invalid/automatic-package.zip'})};
     }
     const missing=fixture.manifest.tokens.map(t=>t.id).filter(i=>!window.saved.has(i));
     return {payload:JSON.stringify({manifest:fixture.manifest,missing,total:fixture.manifest.tokens.length,prepared:window.saved.size})};
    }
    if(window.fail)throw new Error('Quota reached');
    if(window.pending-->0)return {status:'pending'};
    window.saved.add(r.args.start);return {status:'ready',requestid:r.args.requestid,payload:'{}'};
   })});
  };
 },{fixture:data.fixtures.explicit,strings:data.strings,options});
 await page.addScriptTag({content:fs.readFileSync(plugin+'/amd/'+(options.source?'src/automation_runtime_030.js':'build/automation_runtime_030.min.js'),'utf8')});
 await page.evaluate(async()=>{await window.automation.init(17);await window.automation.init(17);});
 return {page,errors};
}
async function complete(page){await page.waitForFunction(()=>window.readyEvents>0,null,{timeout:7000});}
async function test(name,fn){try{await fn();results.push({name,status:'PASS'});}catch(e){results.push({name,status:'FAIL',reason:e.message});}}
(async()=>{
 browser=await chromium.launch({headless:true,executablePath:process.env.CUBEREADER_CHROMIUM,args:['--no-sandbox','--single-process','--no-zygote','--disable-gpu']});context=await browser.newContext();
 for(const source of [false,true]){
 await test((source?'source':'packaged')+': one click prepares missing cards and triggers one download',async()=>{
  const {page,errors}=await setup({source,cached:[0,1],pending:1});const download=page.waitForEvent('download');
  await page.locator('#cr-auto-start').click();await complete(page);assert.equal((await download).suggestedFilename(),'automatic-package.zip');
  assert.equal(await page.evaluate(()=>window.settingsWrites),1);assert.equal(await page.evaluate(()=>window.readyEvents),1);
  assert.equal(await page.locator('#cr-auto-progress').evaluate(p=>p.value),data.fixtures.explicit.manifest.tokens.length);
  assert.ok(await page.locator('#cr-auto-download').isVisible());
  assert.equal(await page.evaluate(()=>window.calls.filter(r=>r.methodname==='local_cubereader_lookup'&&r.args.start<2).length),0);
  assert.deepEqual(errors,[]);await page.close();
 });}
 await test('all cards cached: no AI lookups, one package',async()=>{
  const {page,errors}=await setup({cached:data.fixtures.explicit.manifest.tokens.map(t=>t.id)});await page.locator('#cr-auto-start').click();await complete(page);
  assert.equal(await page.evaluate(()=>window.calls.filter(r=>r.methodname==='local_cubereader_lookup').length),0);assert.deepEqual(errors,[]);await page.close();
 });
 await test('stop and resume: no partial download and saved cards are skipped',async()=>{
  const {page,errors}=await setup();await page.locator('#cr-auto-start').click();
  await page.waitForFunction(()=>window.calls.some(r=>r.methodname==='local_cubereader_lookup'));await page.locator('#cr-auto-stop').click();
  await page.waitForFunction(()=>!document.getElementById('cr-auto-start').disabled);
  assert.equal(await page.evaluate(()=>window.readyEvents),0);assert.equal(await page.locator('#cr-auto-download').isVisible(),false);
  const saved=await page.evaluate(()=>Array.from(window.saved));assert.ok(saved.length>0);
  await page.evaluate(()=>{window.calls=[];});await page.locator('#cr-auto-start').click();await complete(page);
  const looked=await page.evaluate(()=>window.calls.filter(r=>r.methodname==='local_cubereader_lookup').map(r=>r.args.start));
  assert.ok(saved.every(i=>!looked.includes(i)));assert.deepEqual(errors,[]);await page.close();
 });
 await test('quota failure: visible error, no partial download, successful resume',async()=>{
  const {page,errors}=await setup({fail:true});await page.locator('#cr-auto-start').click();await page.waitForSelector('#cr-auto-status.cr-status-error');
  assert.equal(await page.evaluate(()=>window.readyEvents),0);await page.evaluate(()=>{window.fail=false;});await page.locator('#cr-auto-start').click();await complete(page);
  assert.deepEqual(errors,[]);await page.close();
 });
 await test('opt out of automatic publication preserves strict mode while exporting all words',async()=>{
  const {page,errors}=await setup({strict:true});await page.locator('#cr-auto-start').click();await complete(page);
  assert.equal(await page.evaluate(()=>window.settingsWrites),0);assert.deepEqual(errors,[]);await page.close();
 });
 await test('source changed during preparation: finish rejects and no download is offered',async()=>{
  const {page,errors}=await setup();await page.evaluate(()=>{window.changeSource=true;});await page.locator('#cr-auto-start').click();await page.waitForSelector('#cr-auto-status.cr-status-error');
  assert.equal(await page.evaluate(()=>window.readyEvents),0);assert.equal(await page.locator('#cr-auto-download').isVisible(),false);assert.deepEqual(errors,[]);await page.close();
 });
 await test('teacher permission failure cannot publish or download',async()=>{
  const {page,errors}=await setup({deny:true});await page.locator('#cr-auto-start').click();await page.waitForSelector('#cr-auto-status.cr-status-error');
  assert.equal(await page.evaluate(()=>window.settingsWrites),0);assert.equal(await page.evaluate(()=>window.readyEvents),0);assert.deepEqual(errors,[]);await page.close();
 });
 await test('mobile: one clear action without horizontal overflow',async()=>{
  const {page,errors}=await setup({mobile:true});await page.locator('#cr-auto-start').click();await complete(page);
  assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
  if(process.env.CUBEREADER_SCREENSHOTS)await page.screenshot({path:process.env.CUBEREADER_SCREENSHOTS+'/automation-mobile.png',fullPage:true});await page.close();
 });
 await browser.close();console.log(JSON.stringify({results},null,2));if(results.some(r=>r.status!=='PASS'))process.exitCode=1;
})().catch(async e=>{console.error(e);if(browser)await browser.close();process.exitCode=1;});
