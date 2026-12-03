/**
 * Registers the service worker that makes the Zone installable and shows the
 * offline page when the signal drops.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {
            // The game works without it; installing and the offline page are extras.
        });
    });
}
