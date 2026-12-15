// Exercise the WordPress login form and Tool Kits CAPTCHA with isolated browser responses.
const assert = require('node:assert/strict');
const {execFileSync} = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
    const {default: puppeteer} = await import('puppeteer');
    const assets = JSON.parse(execFileSync(process.env.TK_PHP_BINARY || 'php', [path.join(__dirname, 'login-username-regression.php'), '--assets']));
    const js = name => fs.readFileSync(path.join(__dirname, '../assets/js', name), 'utf8');
    const pageHtml = `<!doctype html><head>${assets.style}
        <script>window.tkLoginUsername = ${JSON.stringify(assets.config)}; window.tkCaptcha = {required:'CAPTCHA required',refreshUrl:'/refresh',refreshNonce:'fixture'}</script>
        <script src="${assets.script}"></script></head><body>
        <form id="loginform" method="post" action="/staff-door/">
            <p><label for="user_login">Username or Email Address</label><input name="log" id="user_login" required></p>
            <div class="user-pass-wrap"><label for="user_pass">Password</label><div class="wp-pwd">
                <input type="password" id="user_pass" name="pwd" required>
                <button type="button" class="wp-hide-pw"><span class="dashicons"></span></button></div></div>
            <div class="tk-captcha-field" data-tk-captcha-ready="1" data-tk-captcha-expires="${Date.now() + 300000}">
                <input name="tk_captcha_answer"><p class="tk-captcha-status"></p>
            </div>
            <p class="forgetmenot"><input type="checkbox" name="rememberme"></p>
            <input type="hidden" name="redirect_to" value="/wp-admin/">
            <input type="submit" id="wp-submit" value="Log In">
        </form><script src="/captcha.js"></script></body>`;
    const adminHtml = `<!doctype html><head><style>@media (prefers-reduced-motion: no-preference) {
        @view-transition { navigation: auto; }
    }</style>${assets.guard}</head><body>Dashboard</body>`;
    const browser = await puppeteer.launch({headless: true});
    try {
        const page = await browser.newPage();
        const requests = [], errors = [], nonces = [];
        let refreshes = 0;
        page.on('pageerror', error => errors.push(error.message));
        await page.setRequestInterception(true);
        page.on('request', async request => {
            const url = new URL(request.url());
            if (url.pathname === assets.script || url.pathname === '/captcha.js') {
                return request.respond({contentType: 'text/javascript', body: js(path.basename(url.pathname))});
            }
            if (url.pathname === '/refresh') {
                refreshes++;
                return request.respond({contentType:'application/json', body:JSON.stringify({success:true, data:{
                    markup:'<div class="tk-captcha-field refreshed"><input name="tk_captcha_answer"><p class="tk-captcha-status"></p></div>'
                }})});
            }
            if (url.pathname === '/wp-admin/') return request.respond({contentType: 'text/html', body: adminHtml});
            if (url.pathname !== '/staff-door/') return request.abort();
            if (request.method() === 'GET') {
                const custom = pageHtml.replace('class="user-pass-wrap"', 'class="theme-password"')
                    .replace('name="log"', 'name="log" value="editor"').replace('name="pwd"', 'name="pwd" value="autofilled"');
                return request.respond({contentType: 'text/html', body: url.searchParams.has('custom') ? custom : pageHtml});
            }
            const data = Object.fromEntries(new URLSearchParams(request.postData()));
            requests.push(data);
            nonces.push(request.headers()['x-tk-login-nonce']);
            if (!data.action) return request.respond({contentType: 'text/html', body: 'Logged in'});
            if (data.log === 'slow') await new Promise(resolve => setTimeout(resolve, 200));
            const valid = ['editor', 'slow'].includes(data.log);
            return request.respond({status: data.log === 'limited' ? 429 : 200, contentType: 'application/json',
                body: JSON.stringify({success: true, data: {valid, retryProof: valid ? 'proof' : ''}})});
        });
        await page.goto('https://site.example/staff-door/?redirect_to=/wp-admin/');
        const hidden = () => page.evaluate(() => !document.querySelector('.user-pass-wrap, #user_pass, [name=tk_login_retry]')
            && ['.tk-captcha-field', '.forgetmenot'].every(s => !document.querySelector(s).offsetHeight));
        const enter = async value => {
            await page.click('#user_login', {clickCount: 3});
            await page.keyboard.type(value);
            await page.keyboard.press('Enter');
        };
        assert.ok(await hidden());
        await enter('missing');
        await page.waitForFunction(text => document.querySelector('[role=alert]').textContent === text, {}, assets.config.invalid);
        assert.ok(await hidden());
        assert.deepEqual(requests[0], {action: 'tk_check_username', log: 'missing'});
        assert.equal(nonces[0], assets.config.nonce);
        await enter('limited');
        await page.waitForFunction(text => document.querySelector('[role=alert]').textContent === text, {}, assets.config.limited);
        await enter('slow');
        await page.waitForFunction(() => document.querySelector('#wp-submit').disabled);
        await page.type('#user_login', 'x');
        await new Promise(resolve => setTimeout(resolve, 250));
        assert.ok(await hidden(), 'Stale response opened the password field');
        await enter('editor');
        await page.waitForSelector('#user_pass:focus', {visible: true});
        await page.type('#user_pass', 'old');
        await page.click('.wp-hide-pw');
        assert.equal(await page.$eval('#user_pass', input => input.type), 'text');
        await page.type('#user_login', 'x');
        assert.ok(await hidden());
        await page.keyboard.press('Backspace');
        await page.click('#wp-submit');
        await page.waitForSelector('#user_pass:focus', {visible: true});
        assert.deepEqual(await page.$eval('#user_pass', input => [input.value, input.type]), ['', 'password']);
        await page.type('#user_pass', 'fixture');
        await page.$eval('#user_login', input => input.dispatchEvent(new Event('input')));
        assert.equal(await page.$eval('#user_pass', input => input.value), 'fixture');
        await page.click('#wp-submit');
        assert.equal(await page.$eval('.tk-captcha-status', el => el.textContent), 'CAPTCHA required');
        await page.$eval('.tk-captcha-field', field => { field.dataset.tkCaptchaExpires = '1'; });
        await page.focus('#user_pass');
        await page.waitForSelector('.tk-captcha-field.refreshed');
        assert.equal(refreshes, 1);
        assert.equal(await page.$eval('#user_pass', input => input.value), 'fixture');
        assert.equal(await page.$eval('#user_login', input => input.value), 'editor');
        await page.type('[name=tk_captcha_answer]', 'test');
        await page.focus('#user_pass');
        await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
        assert.deepEqual(requests.at(-1), {log: 'editor', pwd: 'fixture', tk_login_retry: 'proof', tk_captcha_answer: 'test', redirect_to: '/wp-admin/'});
        assert.equal(nonces.at(-1), undefined);
        await page.goto('https://site.example/staff-door/');
        await enter('editor');
        await page.waitForSelector('#user_pass:focus', {visible: true});
        await page.type('#user_pass', 'fixture');
        await page.goto('https://site.example/wp-admin/');
        const skipped = await page.evaluate(() => {
            const paths = [];
            for (const path of ['/wp-admin/edit.php', '/blog/wp-admin/', '/staff-door/']) {
                const event = new Event('pageswap');
                event.activation = {entry: {url: location.origin + path}};
                event.viewTransition = {ready: Promise.resolve(), skipTransition() { paths.push(path); }};
                dispatchEvent(event);
            }
            return paths;
        });
        assert.deepEqual(skipped, ['/staff-door/']);
        await page.goBack();
        assert.ok(await hidden());
        await page.goForward();
        await page.goBack();
        assert.ok(await hidden());
        await page.goto('https://site.example/staff-door/?custom=1');
        assert.ok(await hidden());
        await page.focus('#user_login');
        await page.keyboard.press('Enter');
        await page.waitForSelector('#user_pass:focus');
        assert.equal(await page.$eval('#user_pass', input => input.value), 'autofilled');
        assert.deepEqual(requests.at(-1), {action:'tk_check_username', log:'editor'});
        assert.deepEqual(errors, []);
        console.log('PASS: username step, CAPTCHA, native login POST, admin transitions and back/forward restoration');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
