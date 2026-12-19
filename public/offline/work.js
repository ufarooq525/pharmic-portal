import { unlock, exists, deviceKey } from './vault.js';

const $ = (id, root = document) => root.querySelector(id);
const screen = $('#screen');
const active = 'lotvia-offline-active';
let vault, user, session, editOpen = false, busy = false, timer;
const work = () => vault.data;
const money = n => 'Rs ' + Number(n).toLocaleString('en-US', {minimumFractionDigits:2, maximumFractionDigits:2});
const stamp = ms => new Date(ms).toLocaleString('en-GB', {dateStyle:'medium', timeStyle:'short'});
const shortId = draft => 'Draft ' + draft.id.slice(0,8).toUpperCase();
const accountLabel = a => a.name + (a.area ? ' · ' + a.area : '') + ' (' + a.id + ')';
const current = () => work().catalog;
const findAccount = key => current().accounts.find(a => a.id === key);
const end = () => work().localSync + (current().expires - current().synced);
const valid = () => current() && Date.now() >= work().localSync && Date.now() < end();
const add = (target, tag, text, cls = '') => {
    const node = document.createElement(tag);
    node.textContent = text;
    node.className = cls;
    target.append(node);
    return node;
};
function notice(text = '', bad = false) {
    const box = $('#notice');
    box.textContent = text;
    box.hidden = !text;
    box.className = bad ? 'warn' : '';
    if (text) box.scrollIntoView({block:'nearest'});
}
function view(id) {
    editOpen = false;
    screen.replaceChildren(...(id ? [$('#' + id).content.cloneNode(true)] : []));
    window.scrollTo(0,0);
}
function action(target, label, callback, cls = '') {
    const button = add(target, 'button', label, cls);
    button.onclick = () => run(callback);
    return button;
}
function status(online) {
    if ($('#refresh')) $('#refresh').disabled = !navigator.onLine;
    $('#network').textContent = online ? 'Online' : 'Offline';
    $('#network').classList.toggle('offline', !online);
}
async function run(callback) {
    if (busy) return;
    busy = true;
    screen.inert = true;
    notice();
    try {
        if (vault && current() && !valid()) throw Error('Offline time expired. Lock and reconnect to refresh.');
        await callback();
    } catch (error) {
        if ([401,403,419].includes(error.status)) {
            localStorage.removeItem(active);
            lock(error.message);
        } else notice(error.message, true);
    } finally { busy = false; screen.inert = false; }
}

async function api(path, body, token) {
    const headers = {Accept:'application/json'};
    if (vault) headers['X-Offline-Key'] = work().secret;
    if (body) {
        headers['X-CSRF-TOKEN'] = session.csrf;
        headers['Content-Type'] = 'application/json';
    }
    if (token) headers['X-Offline-Review'] = token;
    let response;
    try {
        response = await fetch('../offline-access/' + path, {
            headers, cache:'no-store', method:body?'POST':'GET', body:body?JSON.stringify(body):undefined,
            signal:AbortSignal.timeout(18000)
        });
    } catch {
        status(false);
        throw Object.assign(Error('No connection. Your saved drafts remain on this device.'), {network:true});
    }
    if (response.redirected || [401,419].includes(response.status)) {
        throw Object.assign(Error('Sign in to the portal again to verify access.'), {status:401});
    }
    const answer = await response.json().catch(()=>null);
    if (!answer || !response.ok) {
        const message = answer?.errors ? Object.values(answer.errors).flat().join(' ') : answer?.message;
        throw Object.assign(Error(response.status >= 500 || !message ? 'Could not verify the result. Retry with this same draft.' : message), {status:response.status});
    }
    status(true);
    return answer;
}
async function verify() {
    const result = await api('session');
    if (user && result.user !== user) throw Object.assign(Error('The signed-in account has changed. Unlock your own workspace.'), {status:403});
    session = result;
    return result;
}
function lock(reason = '') {
    vault = null;
    user = null;
    session = null;
    clearTimeout(timer);
    $('#lock').hidden = true;
    view();
    notice(reason, Boolean(reason));
    const panel = add(screen,'section','');
    add(panel,'h2','Offline work is locked');
    action(panel,'Unlock work',start,'primary');
    add(panel,'a','Sign in to portal','inline').href='../login';
}
$('#lock').onclick = () => lock();
window.addEventListener('storage', event => {
    if (!event.key || event.key === active) lock('Browser access changed. Unlock to continue.');
});
window.addEventListener('pagehide', () => lock());
window.addEventListener('offline', () => status(false));
window.addEventListener('online', () => {
    status(true);
    if (vault && !busy && current()) run(async()=>{ await refresh(); if (!editOpen) home(); if ($('#notice').hidden) notice('Reconnected. Review pending drafts before posting.'); });
});
function updateRemaining() {
    const label = $('#remaining');
    if (!label || !vault || !current()) return;
    const minutes = Math.max(0, Math.ceil((end() - Date.now()) / 60000));
    const time = minutes >= 60 ? Math.floor(minutes / 60) + 'h ' + minutes % 60 + 'm' : minutes + 'm';
    label.textContent = time + ' of offline access remaining';
    label.classList.toggle('warn', minutes <= 60);
}
setInterval(updateRemaining, 30000);

function expiry() {
    clearTimeout(timer);
    timer = setTimeout(()=>lock('Offline time expired. Sign in online to refresh.'), Math.max(0,end()-Date.now()));
}
async function refresh() {
    await verify();
    const catalog = await api('catalog');
    if (!vault || catalog.user !== user) throw Error('Unlock your own workspace.');
    const changed = editOpen && current() && ['invoice','payment','accounts','products','reps','collectors'].some(k=>JSON.stringify(current()[k])!==JSON.stringify(catalog[k]));
    await vault.save({...work(),catalog,localSync:Date.now()});
    if (changed) {
        home();
        notice('Your available choices changed. Reopen the saved draft to check them.',true);
    }
    localStorage.setItem(active,String(user));
    expiry();
}
async function start() {
    if (!window.isSecureContext || !crypto.subtle || !navigator.serviceWorker || !window.indexedDB || !crypto.randomUUID) {
        throw Error('Open this page over HTTPS or localhost in a browser that supports offline storage.');
    }
    document.documentElement.dataset.theme=localStorage.getItem('pharmic-theme') || '';
    user=null;
    session=null;
    try {
        if (!navigator.onLine) throw Object.assign(Error(),{network:true});
        user=(await verify()).user;
    } catch(error) {
        if (!error.network) throw error;
        status(false);
        user=Number(localStorage.getItem(active));
        if (!user) return lock('Go online and sign in to prepare this browser first.');
    }
    const registration = (!session && await navigator.serviceWorker.getRegistration('./')) || await navigator.serviceWorker.register('./sw.js',{updateViaCache:'none'});
    if (!registration.active) await Promise.race([navigator.serviceWorker.ready,new Promise((_,reject)=>setTimeout(()=>reject(Error('Offline files are not ready. Refresh online.')),15000))]);
    const creating=!(await exists(user));
    if (creating && !session) return lock('Set up this device online.');
    view('access');
    const form=$('form',screen);
    $('#person').textContent=session?.name || 'Saved workspace';
    $('#name-label').hidden=$('#repeat-label').hidden=!creating;
    form.elements.device.required=form.elements.repeat.required=creating;
    if (creating) {
        $('h2',screen).textContent='Set up this browser';
        $('#passhelp').textContent='Use a separate passphrase of 12 or more characters. It cannot be reset. Clearing browser data or losing it will lose unposted drafts. Use a private device only.';
        $('button',form).textContent='Request device approval';
    } else {
        $('#passhelp').textContent='Use your separate offline passphrase. Saved entries stay encrypted on this device.';
    }
    form.onsubmit = e => {
        e.preventDefault();
        run(async()=>{
            const phrase=form.elements.phrase.value;
            if (creating && phrase!==form.elements.repeat.value) throw Error('The two passphrases must match.');
            const owner=user;
            const unlocked=await unlock(owner,phrase,creating);
            if(user!==owner) return;
            if (creating) {
                const name=form.elements.device.value.trim();
                if(!name) throw Error('Enter a device name.');
                await unlocked.save({name,secret:deviceKey(),drafts:[]});
                await navigator.storage?.persist?.().catch(()=>false);
            }
            vault=unlocked;
            $('#lock').hidden=false;
            view();
            try {
                if(session) {
                    if(!current()) {
                        const device=await api('enrol',{name:work().name});
                        if (device.status!=='approved') return pending(device);
                    }
                    await refresh();
                } else if (!valid() || String(user)!==localStorage.getItem(active)) {
                    return lock('Connect to the portal to verify this device.');
                }
                expiry();
                home();
            } catch(error) {
            if ([401,403,419].includes(error.status)) localStorage.removeItem(active);
            lock(error.message);
        }
        });
    };
}
function pending(device){
    const panel=add(screen,'section','');
    add(panel,'small','REQUEST #' + device.id);
    add(panel,'h2',device.status==='pending'?'Waiting for owner approval':'Device access declined');
    add(panel,'p','Share the request number and device name with the owner. No customer data has been downloaded.');
    if(session.owner) add(panel,'a','Manage devices','inline').href='../offline-access/devices';
    action(panel,'Check approval',async()=>{await refresh();home();},'primary');
}
async function replace(draft,remove=false){
    const drafts=work().drafts.filter(d=>d.id!==draft.id);
    if(!remove) drafts.unshift(draft);
    await vault.save({...work(),drafts});
}
function home(){
    view('work');
    $('#device').textContent=work().name;
    $('#stamp').textContent='Last sync · '+stamp(work().localSync);
    $('#expires').textContent='Offline access until '+stamp(end())+'. Refresh online to extend it. Clearing this browser removes saved drafts.';
    if(session?.owner) add($('#expires'),'a','Manage devices','inline').href='../offline-access/devices';
    updateRemaining();
    $('#refresh').disabled = !navigator.onLine;
    const count = work().drafts.length;
    $('#count').textContent = count;
    $('#pending-help').hidden = !count;
    $('#pending-help').textContent = count + (count === 1 ? ' draft needs' : ' drafts need') +
        ' online review. Reconnecting never posts a draft automatically.';
    $('#refresh').onclick=()=>run(async()=>{await refresh();home();notice('Data refreshed. Nothing was posted.');});
    for(const kind of ['invoice','payment']){
        $('#'+kind).hidden=!current()[kind];
        $('#'+kind).onclick=()=>run(()=>edit({kind,id:crypto.randomUUID()}));
    }
    if(!work().drafts.length) add($('#pending'),'p','No pending drafts. Save an entry above to review it here.');
    for(const draft of work().drafts){
        const row=add($('#pending'),'article','');
        const info=add(row,'div','');
        const account=findAccount(draft.body.account);
        const allowed=account && current()[draft.kind];
        add(info,'small',shortId(draft)+' · '+(draft.kind==='invoice'?'Invoice':'Provisional payment'));
        add(info,'h3',allowed?account.name:'Entry outside current access');
        if(allowed) add(info,'p',draft.kind==='invoice'?draft.body.issued_on+' · '+draft.body.lines.length+(draft.body.lines.length===1?' product line':' product lines'):draft.body.paid_on+' · '+money(draft.body.amount));
        if(!allowed) continue;
        const buttons=add(row,'div','','actions');
        if(!draft.attempted)action(buttons,'Edit',()=>edit(draft));
        action(buttons,draft.attempted?'Check posting status':'Review online',()=>review(draft),'primary');
    }
}
function options(select,items,value) {
    select.replaceChildren(...items.map(row=>new Option(row.name,row.id)));
    if(value!==undefined && value!==null)select.value=value;
}
function edit(draft) {
    view('edit');
    editOpen=true;
    const c=current(), body=draft.body||{}, invoice=draft.kind==='invoice', form=$('form',screen), fields=form.elements;
    $('#draft-id').textContent=shortId(draft)+' · Unposted';
    $('h2',screen).textContent=invoice?'Invoice draft':'Provisional payment';
    for(const [id,enabled] of [['sale',invoice],['receipt',!invoice]]) {
        $('#'+id).hidden=!enabled;
        $('#'+id).querySelectorAll('input,select').forEach(field=>field.disabled=!enabled);
    }
    const date=new Date();
    fields.day.value=body.paid_on || body.issued_on || new Date(date.getTime()-date.getTimezoneOffset()*60000).toISOString().slice(0,10);
    const byName=new Map(c.accounts.map(a=>[accountLabel(a),a.id]));
    for(const label of byName.keys()) $('#accounts').append(new Option(label,label));
    if(body.account)fields.customer.value=accountLabel(findAccount(body.account));
    fields.reference.value=body.reference||'';
    fields.note.value=body.note||'';
    fields.customer.oninput=()=>fields.customer.setCustomValidity('');
    const updateRep=()=>{
        const direct=byName.get(fields.customer.value)?.startsWith('c:');
        const selected=fields.medical_rep.value;
        options(fields.medical_rep,[{id:'',name:direct?'Use customer and product reps':'Choose a medical rep'},...c.reps,{id:'none',name:'No medical rep'}],selected);
        fields.medical_rep.required=!direct;
    };
    function line(item={}){
        const el=$('#product').content.firstElementChild.cloneNode(true);
        const select=$('select',el);
        options(select,[{id:'',name:'Choose product'},...c.products],item.product_id);
        for(const field of el.querySelectorAll('input'))field.value=item[field.name]??(field.name==='units'?1:0);
        $('button',el).onclick=()=>{if($('#lines').children.length>1) el.remove();else notice('Keep at least one product.',true);};
        $('#lines').append(el);
    }
    if(invoice) {
        fields.customer.onchange=updateRep;
        updateRep();
        fields.medical_rep.value=body.medical_rep||'';
        fields.discount_percent.value=body.discount_percent||0;
        (body.lines||[{}]).forEach(line);
        $('#add').onclick=()=>{if($('#lines').children.length<100)line();};
    }else{
        fields.amount.required=fields.collected_by.required=true;
        fields.amount.value=body.amount||'';
        options(fields.method,c.methods,body.method||'cash');
        options(fields.collected_by,c.collectors,body.collected_by||user);
        fields.allocation.value=body.allocation||'oldest';
    }
    $('#cancel').onclick=()=>{notice();home();};
    if(draft.body)action($('.foot',form),'Discard',async()=>{
        if(confirm('Discard this unposted draft from the device?')){await replace(draft,true);home();}
    },'danger').type='button';
    form.onsubmit=e=>{
        e.preventDefault();
        run(async()=>{
            const account=byName.get(fields.customer.value);
            if(!account)throw Error('Choose an account from the list.');
            const data={account,reference:fields.reference.value,note:fields.note.value};
            if(invoice) {
                const lines=Array.from($('#lines').children,row=>{
                    const value=name=>$('[name="'+name+'"]',row).value||'0';
                    if(+value('units') + +value('bonus')<=0)throw Error('Each product needs units or a bonus.');
                    return {product_id:value('product'),units:value('units'),bonus:value('bonus'),bonus_price:value('bonus_price')};
                });
                Object.assign(data,{lines,kind:'invoice',issued_on:fields.day.value,medical_rep:fields.medical_rep.value||'auto',discount_percent:fields.discount_percent.value||'0'});
            }else Object.assign(data,{type:'payment',paid_on:fields.day.value,amount:fields.amount.value,method:fields.method.value,collected_by:fields.collected_by.value,allocation:fields.allocation.value});
            await replace({...draft,body:data});
            home();
            notice('Saved on this device. No official entry has been posted.');
        });
    };
}
async function acknowledge(draft,response) {
    if(response.draft!==draft.id || !response.posted || !response.reference) throw Error('Could not confirm posting. Check status before trying again.');
    await replace(draft,true);
    home();
    notice('Posted · '+response.reference);
}
async function review(draft) {
    await refresh();
    home();
    if(!current()[draft.kind] || !findAccount(draft.body.account))throw Error('Your access has changed. The draft remains on the device.');
    const path='drafts/'+draft.id+'/';
    if(draft.attempted) {
        const ack=await api(path+'status');
        if(ack.posted) return acknowledge(draft,ack);
        // A request can still be in flight. The ID remains fixed and the draft stays read-only.
    }
    const result=await api(path+draft.kind+'/review',draft.body);
    if(result.posted) return acknowledge(draft,result);
    view();
    const panel=add(screen,'section','');
    const invoice=draft.kind==='invoice';
    add(panel,'small',shortId(draft)+' · Online review');
    add(panel,'h2',result.account);
    add(panel,'p',result.date+' · '+(invoice?'Invoice total':'Provisional payment'));
    add(panel,'h1',money(result.amount));
    for(const text of result.items)add(panel,'div',text,'item');
    if(draft.body.reference)add(panel,'p','Reference · '+draft.body.reference);
    if(draft.body.note)add(panel,'p',draft.body.note);
    for(const text of result.warnings)add(panel,'p',text,'warn');
    add(panel,'p',invoice?'Issuing updates stock and the ledger.':'Recording this payment updates the ledger.');
    const buttons=add(panel,'div','','actions foot');
    action(buttons,invoice?'Issue invoice':'Record payment',async()=>{
        const sent={...draft,attempted:true};
        await replace(sent);
        try {
            const ack=await api(path+draft.kind+'/post',draft.body,result.token);
            await acknowledge(sent,ack);
        } catch(error) {
            if(!vault) return;
            if(!draft.attempted && [409,422,423].includes(error.status))await replace(draft);
            home();
            throw error;
        }
    },'primary');
    action(buttons,'Back to pending',home);
}
if (window.top!==window.self) screen.replaceChildren();
else {
    status(navigator.onLine);
    lock();
    run(start);
}
