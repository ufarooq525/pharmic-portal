// Run from the repo root after building assets. Uses a fresh SQLite file and a loopback-only PHP server.
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { spawn, execFileSync } from 'node:child_process';
import { once } from 'node:events';
import { writeFileSync, unlinkSync, existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { createServer } from 'node:net';
import { chromium } from 'playwright';

const probe = createServer().listen(0, '127.0.0.1');
await once(probe, 'listening');
const host = '127.0.0.1:' + probe.address().port;
await new Promise(done => probe.close(done));
const base = 'http://' + host;
const db = resolve('storage/framework/testing', randomUUID() + '.sqlite');
const env = {...process.env, APP_ENV:'testing', APP_CONFIG_CACHE:db+'.config', APP_URL:base,
    DB_CONNECTION:'sqlite', DB_DATABASE:db, DB_URL:'', CACHE_STORE:'array', SESSION_DRIVER:'file',
    SESSION_DOMAIN:'127.0.0.1', SESSION_SECURE_COOKIE:'false', SESSION_COOKIE:'lotvia_demo',
    SEED_OWNER_PASSWORD:randomUUID()};
assert(!existsSync('public/hot'), 'Stop Vite dev server and build assets first.');
writeFileSync(db, '', {flag:'wx'});
let server, browser;
try {
    execFileSync('php', ['artisan','migrate','--seed'], {env, stdio:'pipe'});
    server=spawn('php',['-S',host,'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'],
        {env,cwd:resolve('public'),stdio:'ignore',windowsHide:true});
    browser=await chromium.launch(process.env.CHROME ? {channel:'chrome'} : {});
    const context=await browser.newContext({viewport:{width:390,height:844}});
    const page=await context.newPage();
    page.setDefaultTimeout(16000);
    const click = selector => page.locator(selector).first().click();
    const fill = (selector,value) => page.locator(selector).first().fill(value);
    const until = selector => page.locator(selector).first().waitFor();
    assert(server.exitCode===null);
    await page.goto(base+'/login');
    await fill('#email','owner@example.com');
    await fill('#password',env.SEED_OWNER_PASSWORD);
    await click('form[action$="/login"] button.btn-primary');
    await page.waitForURL(url=>url.pathname!=='/login');
    const phrase=randomUUID();
    await page.goto(base+'/offline/index.html');
    await fill('[name=device]','Test phone');
    await fill('[name=phrase]',phrase);
    await fill('[name=repeat]',phrase);
    await click('form button.primary');
    await until('#screen .inline');
    const admin=await context.newPage();
    await admin.goto(base+'/offline-access/devices');
    await admin.click('button[value="approved"]');
    await admin.waitForLoadState('networkidle');
    await click('#screen button.primary');
    await until('#invoice');
    await context.setOffline(true);
    const unlock = async () => {
        await page.reload();
        await fill('[name=phrase]',phrase);
        await click('form button.primary');
        await until('#invoice');
    };
    await unlock();
    await click('#payment');
    const account=await page.locator('#accounts option').first().getAttribute('value');
    await fill('[name=customer]',account);
    await fill('[name=day]','2026-11-15');
    await fill('[name=amount]','123.45');
    await click('form button.primary');
    await until('#pending article');
    await page.reload();
    await fill('[name=phrase]',randomUUID());
    await click('form button.primary');
    await until('#notice.warn');
    assert.equal(await page.locator('#pending').count(),0);
    await unlock();
    assert.equal(await page.locator('#count').innerText(),'1');
    const files=await page.evaluate(async()=>Promise.all((await caches.keys()).map(async name =>
        (await (await caches.open(name)).keys()).map(request=>new URL(request.url).pathname))));
    assert.equal(files.flat().length,4);
    assert(files.flat().every(path=>path.startsWith('/offline/')));
    await context.setOffline(false);
    await page.getByText(/Reconnected/).waitFor();
    await click('#pending .primary');
    await until('.foot .primary');
    let posted=false;
    await page.route('**/payment/post',async route=>{
        const response=await route.fetch();
        posted=response.ok() && (await response.json()).posted;
        await route.abort();
    },{times:1});
    await click('.foot .primary');
    await page.getByText('Check posting status').waitFor();
    assert(posted);
    await click('#pending .primary');
    await page.getByText(/Posted · Payment/).waitFor();
    assert.equal(await page.locator('#count').innerText(),'0');
    await context.setOffline(true);
    await page.clock.setFixedTime(new Date(Date.now()+25*60*60*1000));
    await page.reload();
    await fill('[name=phrase]',phrase);
    await click('form button.primary');
    await page.getByText('Connect to the portal to verify this device.').waitFor();
    assert.equal(await page.locator('#pending').count(),0);
    await page.clock.setFixedTime(new Date());
    await context.setOffline(false);
    await unlock();
    await admin.locator('button[data-sidebar-open]:visible').first().click();
    await admin.locator('[data-lock-offline] button').click();
    await page.getByText('Offline work is locked').waitFor();
    assert.equal(await page.locator('#pending').count(),0);
    console.log('Offline reload, wrong passphrase, expiry, cache scope, interrupted posting, acknowledgment and logout passed.');
} finally {
    await browser?.close();
    if(server && server.exitCode===null) {
        const ended=once(server,'exit');
        server.kill();
        await ended;
    }
    unlinkSync(db);
}
