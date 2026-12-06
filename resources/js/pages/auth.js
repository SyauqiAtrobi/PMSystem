import { request, submitForm, appUrl } from '../ajax-helpers.js';

export function initLogin() {
    const form = document.getElementById('login-form');

    if (!form) {
        return;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();

        const payload = await submitForm(form, {
            onSuccess: (result) => {
                window.location.href = appUrl(result?.data?.redirect ?? '/');
            },
        });

        if (!payload) {
            form.querySelector('[name="password"]')?.select();
        }
    });

    request('/up', { timeout: 4000 }).catch(() => {});
}
