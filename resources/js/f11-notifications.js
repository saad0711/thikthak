// This file expects the shared project to configure window.Echo for Laravel Reverb.
// It does nothing if Echo is not configured, so a missing client setup will not break the page.

document.addEventListener('DOMContentLoaded', () => {
    const userId = document.body.dataset.authUserId;
    if (!userId || !window.Echo) return;

    window.Echo.private(`users.${userId}`).listen('.notification.created', (notification) => {
        const badge = document.querySelector('[data-notification-count]');
        if (badge) {
            const current = Number.parseInt(badge.textContent || '0', 10) || 0;
            badge.textContent = String(current + 1);
        }

        const list = document.querySelector('[data-notification-list]');
        if (list) {
            const item = document.createElement('article');
            item.className = 'rounded-lg border border-blue-300 bg-blue-50 p-4';
            const title = document.createElement('p');
            title.className = 'font-medium';
            title.textContent = String(notification.event_type || 'Update').replaceAll('.', ' ');
            const body = document.createElement('p');
            body.className = 'mt-1 text-sm';
            body.textContent = String(notification.body || 'You have a new notification.');
            item.append(title, body);
            list.prepend(item);
        }
    });
});
