(function (config) {
    'use strict';
    if (!config || !window.fetch || !window.AbortController) return;

    const root = document.documentElement;
    root.classList.add('tk-username-step');

    function init() {
        const form = document.getElementById('loginform');
        const login = form?.querySelector('#user_login');
        const password = form?.querySelector('.user-pass-wrap #user_pass');
        const submit = form?.querySelector('#wp-submit');
        if (!login || !password || !submit) {
            root.classList.remove('tk-username-step');
            return;
        }

        const originalLabel = submit.value;
        const error = document.createElement('div');
        error.className = 'tk-username-error';
        error.setAttribute('role', 'alert');
        login.after(error);
        let confirmed = '';
        let pending = null;

        function reset() {
            pending?.abort();
            pending = null;
            confirmed = '';
            error.textContent = '';
            password.value = '';
            if (password.type === 'text') form.querySelector('.wp-hide-pw')?.click();
            password.type = 'password';
            password.disabled = true;
            root.classList.add('tk-username-step');
            submit.disabled = false;
            submit.value = config.next;
        }

        reset();
        login.addEventListener('input', reset);
        login.addEventListener('change', () => {
            if (confirmed && login.value !== confirmed) reset();
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) reset();
        });

        // Capture before the CAPTCHA submit listener. Only the second submit is a login.
        window.addEventListener('submit', async event => {
            if (event.target !== form || (confirmed && login.value === confirmed)) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            if (pending) return;
            reset();
            const value = login.value;
            if (!value.trim()) {
                error.textContent = config.invalid;
                login.focus();
                return;
            }

            const request = new AbortController();
            pending = request;
            submit.disabled = true;
            submit.value = config.checking;
            const timer = setTimeout(() => request.abort(), 15000);
            try {
                const response = await fetch(form.action, {
                    method: 'POST', mode: 'same-origin', redirect: 'error', signal: request.signal,
                    headers: { 'X-TK-Login-Nonce': config.nonce },
                    body: new URLSearchParams({ action: 'tk_check_username', log: value })
                });
                const result = response.ok ? await response.json() : null;
                if (pending !== request || login.value !== value) return;
                if (result?.success !== true) {
                    error.textContent = response.status === 429 ? config.limited : config.error;
                } else if (result.data?.valid !== true) {
                    error.textContent = config.invalid;
                    login.focus();
                } else {
                    confirmed = value;
                    root.classList.remove('tk-username-step');
                    password.disabled = false;
                    password.focus();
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
        }, true);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})(window.tkLoginUsername);
