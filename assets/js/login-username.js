(function (config) {
    'use strict';
    if (!config || !window.fetch || !window.AbortController) return;

    const root = document.documentElement;
    root.classList.add('tk-username-step');

    function init() {
        const form = document.getElementById('loginform');
        const login = form?.querySelector('#user_login');
        const password = form?.querySelector('#user_pass, input[type="password"][name="pwd"]');
        const row = password?.closest('.user-pass-wrap') || password?.closest('.wp-pwd, p');
        const wrap = row && !row.contains(login) && !row.querySelector('[type="submit"]') ? row : password;
        const submit = form?.querySelector('#wp-submit');
        if (!login || !password || !submit) {
            root.classList.remove('tk-username-step');
            return;
        }

        const originalLabel = submit.value;
        const position = document.createComment('password');
        wrap.before(position);
        const proof = document.createElement('input');
        proof.type = 'hidden';
        proof.name = 'tk_login_retry';
        password.autocomplete = 'current-password';
        if (!login.autocomplete) login.autocomplete = 'username';
        const toggle = wrap.querySelector('.wp-hide-pw');
        const icon = toggle?.querySelector('.dashicons');
        const error = document.createElement('div');
        error.className = 'tk-username-error';
        error.setAttribute('role', 'alert');
        login.after(error);
        let confirmed = '';
        let pending = null;

        // WordPress may initialize its password toggle while the row is detached.
        function showPassword(visible) {
            password.type = visible ? 'text' : 'password';
            toggle?.setAttribute('aria-label', visible ? config.hidePassword : config.showPassword);
            toggle?.setAttribute('data-toggle', visible ? '1' : '0');
            icon?.classList.toggle('dashicons-visibility', !visible);
            icon?.classList.toggle('dashicons-hidden', visible);
        }
        toggle?.addEventListener('click', event => {
            event.preventDefault();
            event.stopImmediatePropagation();
            showPassword(password.type === 'password');
        }, true);

        // Some password managers populate both controls before DOMContentLoaded.
        // Keep the original input detached, never copy its value to another field.
        let prefilledFor = password.value && login.value ? login.value : '';
        function reveal(value, retryProof) {
            confirmed = value;
            proof.value = retryProof || '';
            position.after(wrap, proof);
            prefilledFor = '';
            root.classList.remove('tk-username-step');
            submit.value = originalLabel;
            password.focus();
        }

        function reset(keepAutofill = false) {
            pending?.controller.abort();
            pending = null;
            confirmed = '';
            error.textContent = '';
            if (!keepAutofill || !prefilledFor || login.value !== prefilledFor) {
                password.value = '';
                prefilledFor = '';
            }
            showPassword(false);
            proof.remove();
            proof.value = '';
            wrap.remove();
            root.classList.add('tk-username-step');
            submit.disabled = false;
            submit.value = config.next;
        }

        reset(!config.retryLogin);
        if (config.retryLogin && config.retryProof && (!login.value || login.value.trim() === config.retryLogin)) {
            login.value = config.retryLogin;
            reveal(login.value, config.retryProof);
        } else if (document.activeElement === document.body) {
            login.focus();
        }
        function edited() {
            if (login.value !== (pending ? pending.login : confirmed || prefilledFor)) reset();
        }
        login.addEventListener('input', edited);
        login.addEventListener('change', edited);
        login.addEventListener('keydown', event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            if (pending || event.repeat) return;
            if (confirmed && login.value === confirmed) password.focus();
            else checkUsername();
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) reset();
        });

        // Capture before the CAPTCHA submit listener. Only the second submit is a login.
        window.addEventListener('submit', event => {
            if (event.target !== form) return;
            if (confirmed && login.value === confirmed) {
                showPassword(false);
                return;
            }
            event.preventDefault();
            event.stopImmediatePropagation();
            checkUsername();
        }, true);

        async function checkUsername() {
            if (pending) return;
            reset(true);
            const value = login.value;
            if (!value.trim()) {
                error.textContent = config.invalid;
                login.focus();
                return;
            }

            const request = { controller: new AbortController(), login: value };
            pending = request;
            submit.disabled = true;
            submit.value = config.checking;
            const timer = setTimeout(() => request.controller.abort(), 15000);
            try {
                const response = await fetch(form.action, {
                    method: 'POST', mode: 'same-origin', redirect: 'error', signal: request.controller.signal,
                    headers: { 'X-TK-Login-Nonce': config.nonce },
                    body: new URLSearchParams({ action: 'tk_check_username', log: value })
                });
                const result = response.ok ? await response.json() : null;
                if (pending !== request || login.value !== value) return;
                if (result?.success !== true) {
                    error.textContent = response.status === 429 ? config.limited : config.error;
                } else if (result.data?.valid !== true) {
                    password.value = '';
                    prefilledFor = '';
                    error.textContent = config.invalid;
                    login.focus();
                } else {
                    reveal(value, result.data.retryProof);
                }
            } catch (e) {
                if (pending === request) error.textContent = config.error;
            } finally {
                clearTimeout(timer);
                if (pending === request) {
                    pending = null;
                    submit.disabled = false;
                    submit.value = confirmed ? originalLabel : config.next;
                }
            }
        }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})(window.tkLoginUsername);
