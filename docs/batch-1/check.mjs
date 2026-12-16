// Run inside the demo session loop in tools/screenshots.mjs with viewports of 1366 and 390.
// Supply the logged-in local page and a go(name, suffix) helper that loads the route with period=2026-11.
export async function measureLists({page,context,viewport,theme,go,fs,OUT}) {
if (theme==='dark') return;
const rows=[];
const measure=()=>page.evaluate(()=>{
 const boxes={};
 const selector='form[method=get] :is(select,input:not([type=hidden]),button:not([data-reset-search])), .tabs a, .page-head h1,.page-head > div, .billing-summary, [data-stock-details], .customer-table thead th';
 document.querySelectorAll('#main :is('+selector+')').forEach((node,i)=>{
   if(node.closest('[data-drawer-source],.drawer,.ts-wrapper'))return;
   const el=node.tomselect?.control||node;
   const rect=el.getBoundingClientRect();
   if(!rect.width||!rect.height)return;
   const key=node.id||(node.tagName==='TH'?'column '+node.cellIndex:node.tagName==='BUTTON'?node.textContent.trim():null)||node.getAttribute('name')|| (node.matches('a')?node.textContent.trim().split(' · ')[0].replace(/\s*\d+$/,''):(node.closest('.page-head')?'header':'control')+i);
   boxes[key]=node.tagName==='TH'?[rect.left+scrollX,rect.width]:[rect.left+scrollX,rect.top+scrollY,rect.width,rect.height];
 });
 return {boxes,overflow:Math.max(0,document.documentElement.scrollWidth-document.documentElement.clientWidth)};
});
for(const name of ['reports','customers','users','roles','sales','invoices','activity','inventory','/reports/invoices']){
 await go(name,'&per_page=10&stock_per_page=10'+(name.includes('reports')?'&range=month&product=&account=&rep=':''));
 const base=await measure();
 const tasks=await page.evaluate(()=>{
 const tests=[];
 for(const field of document.querySelectorAll('#main form[method=get] :is(select,input[type=search],input[type=date],#act-from,#act-to)')){
   if(!field.id||field.disabled||!field.offsetWidth) continue;
   if(field.tagName==='SELECT'){
      const options=[...field.options].filter(o=>o.value && !o.selected && o.value!=='custom');
      if(options.length) tests.push([field.id,options[0].value]);
      else tests.push([field.id,'','open']);
   }else tests.push([field.id,field.type==='search'?'a':field.id==='act-from'?'2026-11-01':'2026-11-30']);
 }
 for(const a of document.querySelectorAll('#main .tabs a,#main [data-pager] a[aria-label^="Show"],#main [data-pager] a[rel=next], #main a[href*="sort="]')){
   if(!a.offsetWidth||a.getAttribute('aria-current')) continue;
   tests.push([a.getAttribute('aria-label')||a.innerText,a.href,'link']);
 }
 return tests;
 });
 const record=async(label,old=base)=>{
    const now=await measure();let delta=0;let culprit='';
    for(const [key,box] of Object.entries(old.boxes)){
      if(!now.boxes[key])continue;
      const change=Math.max(...box.map((v,i)=>Math.abs(v-now.boxes[key][i])));
      if(change>delta){delta=change;culprit=key;}
    }
    const row=[viewport.width,name,label.replaceAll('\n',' '),+delta.toFixed(2),now.overflow,delta>2?culprit:''];
    if(delta>2||now.overflow)console.log(...row);
    rows.push(row);
 };
 await record('initial');
 const ten = page.locator('[data-pager] [aria-current=true]').filter({hasText:/^10$/});
 if(await ten.count()){
   await page.locator('[data-pager] a[aria-label^="Show 25"]').first().click();
   const tenLink=page.locator('[data-pager] a[aria-label^="Show 10"]').first();
   await tenLink.click({timeout:12000});
   await ten.first().waitFor({timeout:12000});
   await record('Show 10 rows per page');
 }
 if(name==='reports'){
    await page.selectOption('#rp-range','custom');
    await record('Custom dates');
    for(const id of ['rp-from','rp-to']){
       await page.locator('#'+id).click();
       await record(id+' open');
       await page.locator('#'+id+'-value').evaluate(e=>e._flatpickr.close());
    }
    await go(name,'&range=month');
 }
 const start=await page.evaluate(()=>history.state?.fetch||location.href);
 const reload=async()=>{await page.goto(start);await page.evaluate(()=>document.fonts.ready)};
 const changed=async f=>{
    const old=await page.locator('#main > *').first().elementHandle();
    await f();
    await page.waitForFunction(el=>!el.isConnected,old,{timeout:12000});
    await page.evaluate(()=>document.fonts.ready);
 };
 for(const [id,val,kind] of tasks){
   try{
    if(kind==='link'){
       const url=new URL(val);
       const pager=/Show |Next/.test(id);
       if(pager){
         await changed(()=>page.evaluate(h=>[...document.querySelectorAll('[data-pager] a')].find(a=>a.href===h).click(),val));
       }else {await page.goto(val);await page.evaluate(()=>document.fonts.ready)}
       await record(id);
       if(id.includes('Next')){
         await changed(()=>page.locator('[data-pager] a[rel=prev]').first().click());
         await record('Previous');
       }
    }else {
       const input=page.locator('#'+id);
       const type=await input.evaluate(e=>e.type);
       if(type==='select-one'){
          await input.click();
          await page.waitForTimeout(80);
          await record(id+' open');
          await page.keyboard.press('Escape');
          if(kind==='open') continue;
       }
       await changed(()=>input.evaluate((el,v)=>{
           if(el.previousElementSibling?._flatpickr)el.previousElementSibling._flatpickr.setDate(v,true);
           else if(el.tomselect)el.tomselect.setValue(v);
           else {el.value=v;el.dispatchEvent(new Event(el.type==='search'?'input':'change',{bubbles:true}))}
       },val));
       await record(id);
       const reset=page.locator('[aria-label^="Remove filter"],[data-reset-search]:visible,#main a:text-is("Clear filters")').first();
       if(await reset.count()){
          await changed(()=>reset.click());
          await record(id+' clear');
       }
    }
   }catch(err){console.log(name,id,err.message.split('\n')[0]);rows.push([viewport.width,name,id,'ERROR',0,'']);}
   finally{await reload()}
 }
 console.log(name,viewport.width,tasks.length);
 fs.writeFileSync(OUT+'/shifts-'+viewport.width+'.json',JSON.stringify(rows,null,1));
}
}
export async function measureCombined({page,context,viewport,theme,go,fs,OUT}) {
if (theme==='dark') return;
const rows=[];
const measure=()=>page.evaluate(()=>{
 const boxes={};
 const selector='form[method=get] :is(select,input:not([type=hidden]),button:not([data-reset-search])), .tabs a, .page-head h1,.page-head > div, .billing-summary, [data-stock-details], .customer-table thead th';
 document.querySelectorAll('#main :is('+selector+')').forEach((node,i)=>{
   if(node.closest('[data-drawer-source],.drawer,.ts-wrapper'))return;
   const el=node.tomselect?.control||node;
   const rect=el.getBoundingClientRect();
   if(!rect.width||!rect.height)return;
   const key=node.id||(node.tagName==='TH'?'column '+node.cellIndex:node.tagName==='BUTTON'?node.textContent.trim():null)||node.getAttribute('name')|| (node.matches('a')?node.textContent.trim().split(' · ')[0].replace(/\s*\d+$/,''):(node.closest('.page-head')?'header':'control')+i);
   boxes[key]=node.tagName==='TH'?[rect.left+scrollX,rect.width]:[rect.left+scrollX,rect.top+scrollY,rect.width,rect.height];
 });
 return {boxes,overflow:Math.max(0,document.documentElement.scrollWidth-document.documentElement.clientWidth)};
});
for(const name of ['customers','sales','reports','inventory']){
 await go(name,'&range=month&account=&product=&rep=');
 const base=await measure();
 const record=async(label,old=base)=>{
    const now=await measure();let delta=0;let culprit='';
    for(const [key,box] of Object.entries(old.boxes)){
      if(!now.boxes[key])continue;
      const change=Math.max(...box.map((v,i)=>Math.abs(v-now.boxes[key][i])));
      if(change>delta){delta=change;culprit=key;}
    }
    const row=[viewport.width,name,label.replaceAll('\n',' '),+delta.toFixed(2),now.overflow,delta>2?culprit:''];
    if(delta>2||now.overflow)console.log(...row);
    rows.push(row);
 };

 if(name==='inventory'){
  const toggle=page.locator('[data-stock-details]').first();
  if(await toggle.count()){await toggle.evaluate(e=>e.click());await record('Stock details')}
 }else{
    const url=new URL(await page.evaluate(()=>history.state.fetch));
    for(const [field,value] of await page.locator('.list-filters select').evaluateAll(ss=>ss.map(s=>[s.name,s.options[1]?.value]))){
        if(value)url.searchParams.set(field,value);
    }
    await page.goto(url.href);await page.evaluate(()=>document.fonts.ready);await record('All filters');
    const clear=page.locator('.list-filters a:text-is("Clear all")');
    if(await clear.count()){
        await clear.click();await clear.waitFor({state:'detached'});await record('Clear all');
    }
    if(name==='customers'||name==='sales'){
        await page.locator('.tabs a').last().click();
        await page.waitForTimeout(700);
        await page.locator('.tabs a').first().click();
        await page.waitForTimeout(700);
        await record('First tab again');
    }
 }
}
fs.writeFileSync(OUT+'/more-'+viewport.width+'.json',JSON.stringify(rows));console.log(rows.length);
}
