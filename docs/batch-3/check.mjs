// Use a seeded signed-in Playwright session and go(name) as in tools/screenshots.mjs.
export async function checkPhone({page,viewport,go,fs,OUT}) {
const paths = {"reports":"/reports/summary","customers":"/customers","users":"/users","sales":"/sales","invoices":"/invoices","activity":"/activity","inventory":"/inventory","payroll":"/payroll","ledger":"/ledger?account=d:2","openings":"/openings","home":"/dashboard","reps":"/medical-reps","distributors":"/distributors","board":"/work-board","closing":"/month-end","products":"/inventory/products","imports":"/imports","roles":"/users?tab=roles","editor":"/invoices?new=1","company":"/company","matching":"/distributors/name-matching","receipts":"/inventory/receipts"};
const log=[];
for(const name of [...Object.keys(paths),...['sales','accounts','incentive','months','invoices','bonus','taxes','aging','stock'].map(t=>'/reports/'+t)]){
 await go(name);
 await page.locator('.card-details').evaluateAll(toggles=>toggles.forEach(btn=>btn.click()));
 const result=await page.evaluate(()=>{
   const visible=el=>!!el.getClientRects().length && el.offsetWidth;
   const tables=[...document.querySelectorAll('#main .table-wrap')].filter(visible);
   const width=Math.min(document.documentElement.clientWidth,document.documentElement.getBoundingClientRect().width);
   const hiddenActions=tables.flatMap(t=>[...t.querySelectorAll('a,button,select,input')].filter(visible).filter(a=>{
        const r=a.getBoundingClientRect(), tr=t.getBoundingClientRect();
        return r.left<Math.max(0,tr.left)-1 || r.right>Math.min(width,tr.right)+1
   }).map(a=>a.id||a.textContent.slice(0,18)));
   const short=[...document.querySelectorAll('#main :is(a,button,input[type=checkbox],summary),.workspace-bar :is(a,button)')].filter(visible).filter(el=>el.getBoundingClientRect().height<39.9&&!el.matches('.sr-only')).map(el=>el.id||el.textContent.trim().slice(0,15));
   return [Math.max(0, document.documentElement.scrollWidth-width),Math.round(document.querySelector('#main h1')?.getBoundingClientRect().top??-1),hiddenActions.length,short.length,tables.filter(el=>el.scrollWidth>el.clientWidth+1).length];
 });
 log.push([name,...result]);
 if(result[0]||result[1]<0||result[1]>150||result[2]||result[3]||result[4])console.log(name,result);
 fs.writeFileSync(OUT+'/mobile.json',JSON.stringify(log));
}
console.log('checked',log.length);
}
