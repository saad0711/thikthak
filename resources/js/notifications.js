// F11 Real-Time Notification Center.
// Every few seconds, ask the server for notifications newer than the last one we
// know about. Update the unread count and show the new ones, without a reload.
const page = document.body.dataset;

if (page.notificationsUrl) {
    const toasts = document.querySelector('[data-notification-toasts]');
    const badge = document.querySelector('[data-notification-count]');
    let lastId = Number(page.notificationsLast);

    const show = ({ title, body, url }) => {
        const toast = document.createElement('a');
        toast.href = url;
        toast.className = 'block rounded-xl border border-teal-200 bg-white p-4 text-sm shadow-lg hover:border-teal-400';

        // textContent, never innerHTML: the text can contain what other people typed.
        const heading = document.createElement('p');
        heading.className = 'font-semibold text-stone-900';
        heading.textContent = title;
        const text = document.createElement('p');
        text.className = 'mt-1 text-stone-600';
        text.textContent = body;

        toast.append(heading, text);
        toasts.append(toast);
        setTimeout(() => toast.remove(), 10000);
    };

    const check = async () => {
        if (document.hidden) return;

        try {
            const response = await fetch(`${page.notificationsUrl}?after=${lastId}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) return;

            const { unread, last_id, items } = await response.json();
            lastId = last_id;
            badge.textContent = unread;
            badge.hidden = unread === 0;
            items.forEach(show);
        } catch {
            // Offline or logged out: try again next time.
        }
    };

    setInterval(check, Number(page.notificationsSeconds) * 1000);
    document.addEventListener('visibilitychange', check);
}
