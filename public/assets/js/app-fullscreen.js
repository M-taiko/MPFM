/* Persistent fullscreen host for the server-rendered application. */
(function (root, factory) {
    'use strict';
    const api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root.document) api.mount(root);
})(typeof window !== 'undefined' ? window : globalThis, function () {
    'use strict';
    function internalNavigation(href, current, target, download) {
        if (!href || href.trim().startsWith('#') || download || (target && target !== '_self')) return false;
        let next, previous;
        try { next = new URL(href, current); previous = new URL(current); } catch (_) { return false; }
        if (/(?:^|\/)(?:download(?:-[^/]*)?|export(?:-[^/]*)?)(?:\/|$)/i.test(next.pathname) || /\.(?:csv|xlsx?|zip)$/i.test(next.pathname)) return false;
        return /^https?:$/.test(next.protocol) && next.origin === previous.origin
            && !(next.pathname === previous.pathname && next.search === previous.search && next.hash);
    }
    function mount(win) {
        if (win.AppFullscreen) return win.AppFullscreen;
        const doc = win.document;
        let host = null, frame = null, frameReady = false;
        const frameName = 'mpfm-fullscreen-content';
        function parentHost() {
            try {
                if (win.parent !== win && win.parent.location.origin === win.location.origin
                    && win.parent.AppFullscreen?.owns(win)) return win.parent.AppFullscreen;
            } catch (_) { /* Cross-origin embeds have their own controls. */ }
            return null;
        }
        function active() {
            const parent = parentHost();
            return parent ? parent.active() : !!(doc.fullscreenElement || doc.webkitFullscreenElement || doc.msFullscreenElement);
        }
        function updateButtons() {
            const enabled = active();
            doc.querySelectorAll('.full-screen-link').forEach(button => {
                button.setAttribute('aria-label', enabled ? 'Exit fullscreen' : 'Fullscreen');
                button.setAttribute('title', enabled ? 'Exit fullscreen (Esc)' : 'Fullscreen');
                button.setAttribute('aria-pressed', String(enabled));
            });
            if (frameReady) {
                try { frame.contentWindow.AppFullscreen?.sync(); } catch (_) { /* Not an application page. */ }
            }
        }
        function failure() {
            const message = doc.createElement('div');
            message.setAttribute('role', 'status');
            message.textContent = 'Fullscreen could not be enabled. Try again using the button, or use F11 in your browser.';
            message.style.cssText = 'position:fixed;right:20px;top:85px;z-index:2147483647;padding:16px;max-width:360px;border-radius:12px;background:#142236;color:#edf5ff;border:1px solid #55d7da';
            doc.body.append(message);
            win.setTimeout(() => message.remove(), 6000);
        }
        function toggle() {
            const parent = parentHost();
            if (parent) return parent.toggle();
            const target = doc.documentElement;
            const action = active()
                ? (doc.exitFullscreen || doc.webkitExitFullscreen || doc.msExitFullscreen)
                : (target.requestFullscreen || target.webkitRequestFullscreen || target.msRequestFullscreen);
            if (!action) { failure(); return Promise.resolve(false); }
            try {
                // Called synchronously from a click so transient user activation is preserved.
                return Promise.resolve(action.call(active() ? doc : target)).then(() => {
                    updateButtons(); return true;
                }).catch(() => { failure(); updateButtons(); return false; });
            } catch (_) { failure(); updateButtons(); return Promise.resolve(false); }
        }
        function ensureFrame() {
            if (frame) return frame;
            host = doc.createElement('div');
            host.id = 'app-fullscreen-host';
            host.style.cssText = 'position:fixed;inset:0;z-index:2147483000;background:#080f1b;width:100%;height:100%';
            frame = doc.createElement('iframe');
            frame.name = frameName;
            frame.title = 'Application pages';
            frame.allowFullscreen = true;
            frame.setAttribute('allow', 'fullscreen');
            frame.style.cssText = 'display:block;width:100%;height:100%;border:0;background:#080f1b';
            frame.addEventListener('load', () => {
                try {
                    const child = frame.contentWindow;
                    if (child.location.href === 'about:blank') return;
                    if (child.location.origin !== win.location.origin) return;
                    frameReady = true;
                    // Keep refresh, address copying and the current title on the displayed page.
                    win.history.replaceState(win.history.state, '', child.location.href);
                    doc.title = child.document.title;
                    doc.documentElement.style.overflow = 'hidden';
                    doc.body.style.overflow = 'hidden';
                    updateButtons();
                    frame.focus();
                } catch (_) { /* External/file responses keep normal browser handling. */ }
            });
            host.append(frame);
            doc.body.append(host);
            return frame;
        }
        function mayLeaveOriginal() {
            // Replacing the first page with a frame must still respect unsaved-change handlers.
            const event = new win.Event('beforeunload', {cancelable:true});
            win.dispatchEvent(event);
            return !event.defaultPrevented || win.confirm('You have unsaved changes. Leave this page?');
        }
        doc.addEventListener('click', event => {
            const control = event.target.closest?.('.fullscreen-button');
            if (control) { event.preventDefault(); toggle(); return; }
            if (parentHost() || frame || !active() || event.defaultPrevented || event.button !== 0
                || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const link = event.target.closest?.('a[href]');
            if (!link || !internalNavigation(link.getAttribute('href'), win.location.href,
                link.getAttribute('target'), link.hasAttribute('download'))) return;
            event.preventDefault();
            if (!mayLeaveOriginal()) return;
            ensureFrame().src = link.href;
        });
        doc.addEventListener('submit', event => {
            if (parentHost() || frame || !active() || event.defaultPrevented) return;
            const form = event.target;
            const submitter = event.submitter;
            const action = submitter?.getAttribute('formaction') || form.action || win.location.href;
            const target = submitter?.getAttribute('formtarget') || form.target;
            if (!internalNavigation(action, win.location.href, target, false)) return;
            // Native submission retains method, CSRF, multipart uploads, validation and redirects.
            ensureFrame();
            const original = form.getAttribute('target');
            const originalButtonTarget = submitter?.getAttribute('formtarget');
            form.target = frameName;
            if (submitter) submitter.setAttribute('formtarget', frameName);
            win.setTimeout(() => {
                if (original === null) form.removeAttribute('target'); else form.setAttribute('target', original);
                if (submitter) {
                    if (originalButtonTarget === null) submitter.removeAttribute('formtarget');
                    else submitter.setAttribute('formtarget', originalButtonTarget);
                }
            }, 0);
        });
        // Once navigation succeeds, only the displayed child should warn about its unsaved data.
        win.addEventListener('beforeunload', event => {
            if (frameReady) event.stopImmediatePropagation();
        }, {capture:true});
        ['fullscreenchange', 'webkitfullscreenchange', 'MSFullscreenChange'].forEach(name => doc.addEventListener(name, updateButtons));
        function navigate(href) {
            if (!parentHost() && active() && internalNavigation(href,win.location.href,'',false)) {
                if (!frame && !mayLeaveOriginal()) return;
                ensureFrame().src = new URL(href,win.location.href).href;
            } else win.location.assign(href);
        }
        win.AppFullscreen = {toggle, active, navigate, sync:updateButtons, owns:child => !!frame && frame.contentWindow === child};
        if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', updateButtons);
        else updateButtons();
        return win.AppFullscreen;
    }
    return {internalNavigation, mount};
});
