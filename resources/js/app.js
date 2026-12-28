import Alpine from 'alpinejs';
import './onesignal-test';
import './member-push';
import './turnstile';

// Immediate feedback for ordinary same-origin navigation; never intercept links,
// prefetch private pages, or delay the browser's default navigation.
let navigationFeedbackTimer;
const clearNavigationFeedback = () => {
    clearTimeout(navigationFeedbackTimer);
    document.documentElement.removeAttribute('data-navigation-pending');
};
window.addEventListener('pageshow', clearNavigationFeedback);
window.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
    const destination = new URL(link.href, location.href);
    if (destination.origin !== location.origin || !['http:', 'https:'].includes(destination.protocol)) return;
    if (destination.pathname === location.pathname && destination.search === location.search) return;
    document.documentElement.setAttribute('data-navigation-pending', '');
    clearTimeout(navigationFeedbackTimer);
    // If a browser cancels the navigation, never leave the old page busy indefinitely.
    navigationFeedbackTimer = setTimeout(clearNavigationFeedback, 10000);
});

// Native reset and history restoration may change values without input/change.
const syncRestoredForm = (form, sync) => {
    window.addEventListener('pageshow', () => {
        sync();
        setTimeout(sync, 0);
    });
    form?.addEventListener('reset', () => setTimeout(sync, 0));
};

// Keep related browse filters valid before a GET search, including history restore.
for (const radius of document.querySelectorAll('[data-radius-select]')) {
    const form = radius.form;
    const location = form?.querySelector('select[name="location"]');
    if (!location || !['/marketplace', '/jobs', '/real-estate', '/businesses', '/events'].includes(form.getAttribute('action'))) continue;
    const sort = form.querySelector('select[name="sort"]');
    
    let nearest = sort?.querySelector('option[value="nearest"]');
    if (sort && !nearest) {
        nearest = new Option('Nearest community', 'nearest');
        sort.add(nearest);
    }

    const sync = () => {
        const eligible = !!location.value && location.value !== 'other-rural' && location.selectedOptions[0]?.dataset.radiusEligible !== 'false';
        if (!eligible) radius.value = '';
        radius.disabled = !eligible;
        if (nearest) {
            nearest.disabled = !eligible || !radius.value;
            if (nearest.disabled && sort.value === 'nearest') sort.value = sort.options[0].value;
        }
    };
    location.addEventListener('change', sync);
    radius.addEventListener('change', sync);
    syncRestoredForm(form, sync);
    sync();
}

for (const unit of document.querySelectorAll('select[name="pay_unit"]')) {
    const form = unit.form;
    const minimum = form?.querySelector('input[name="minimum_pay"]');
    if (!minimum || form.getAttribute('action') !== '/jobs') continue;
    const sort = form.querySelector('select[name="sort"]');
    const highest = sort?.querySelector('option[value="pay-high"]');
    const sync = () => {
        if (highest) {
            highest.disabled = !unit.value;
            if (highest.disabled && sort.value === 'pay-high') sort.value = sort.options[0].value;
        }
        unit.required = minimum.value.trim() !== '' || sort?.value === 'pay-high';
    };
    unit.addEventListener('change', sync);
    minimum.addEventListener('input', sync);
    sort?.addEventListener('change', sync);
    syncRestoredForm(form, sync);
    sync();
}

// Search and filter disclosures start closed on every viewport.
// Progressive enhancement for management/search forms not already in details.
for (const form of document.querySelectorAll('main form[method="get"], .admin-main form[method="get"]')) {
    if (form.closest('details') || form.matches('.market-quick-search, .header-search, .site-drawer-search, .browse-compact-selector')) continue;
    if (!form.querySelector('input[type="search"], input[name="q"], select[name="sort"], select[name="status"], select[name="category"], input[name="reference"], select[name="location"], select[name="signup_location"]')) continue;
    const disclosure = document.createElement('details');
    disclosure.className = 'search-disclosure compact-search-disclosure';
    disclosure.open = !!document.querySelector('[data-validation-field]');
    const summary = document.createElement('summary');
    summary.textContent = 'Search & filters';
    form.before(disclosure);
    disclosure.append(summary, form);
}


const modes = ['system', 'light', 'dark'];
const themeChoice = document.getElementById('theme-choice');
const mobileThemeChoice = document.getElementById('theme-choice-mobile');
const settingsThemeChoice = document.getElementById('theme-choice-settings');
const systemDark = window.matchMedia('(prefers-color-scheme: dark)');
const systemBarTheme = document.querySelector('meta[name="theme-color"]');

function updateSystemBarTheme(value) {
    if (!systemBarTheme) return;
    const dark = value === 'dark' || (value === 'system' && systemDark.matches);
    const color = dark ? systemBarTheme.dataset.darkColor : systemBarTheme.dataset.lightColor;
    if (color && /^#[0-9a-f]{6}$/i.test(color)) systemBarTheme.content = color;
}

function theme(value) {
    if (value === 'system') {
        delete document.documentElement.dataset.theme;
    } else {
        document.documentElement.dataset.theme = value;
    }
    if (themeChoice) themeChoice.value = value;
    if (mobileThemeChoice) mobileThemeChoice.value = value;
    if (settingsThemeChoice) settingsThemeChoice.value = value;
    updateSystemBarTheme(value);
}

const applyStoredTheme = () => {
    try {
        const preference = localStorage.getItem('canadamb-theme') ?? 'system';
        theme(modes.includes(preference) ? preference : 'system');
    } catch {
        theme('system');
    }
};
applyStoredTheme();
// Storage is origin-local: open tabs on the same portal stay synchronized,
// without sharing preferences or account information between domains.
window.addEventListener('storage', event => {
    if (event.key !== 'canadamb-theme' && event.key !== null) return;
    applyStoredTheme();
});
window.addEventListener('pageshow', event => {
    if (event.persisted) applyStoredTheme();
});

// Keep installed PWA chrome aligned when the device's dark mode changes.
// An explicit Light/Dark selection always takes precedence over the OS.
systemDark.addEventListener('change', () => {
    if (!document.documentElement.dataset.theme) updateSystemBarTheme('system');
});

for (const control of [themeChoice, mobileThemeChoice, settingsThemeChoice]) {
    control?.addEventListener('change', () => {
        theme(control.value);
        try {
            localStorage.setItem('canadamb-theme', control.value);
        } catch {
            // A browser may disable persistent site storage.
        }
    });
}

Alpine.data('themeEditor', (palettes, current, selected) => ({
    palettes,
    current,
    selected,
    preset() {
        if (this.selected !== 'custom') {
            this.current = JSON.parse(JSON.stringify(this.palettes[this.selected]));
        }
    },
    modify(mode, token, value) {
        this.current[mode][token] = value;
        this.selected = 'custom';
    },
    preview(mode) {
        return Object.fromEntries(Object.entries(this.current[mode])
            .filter(([, value]) => /^#[\da-f]{6}$/i.test(value))
            .map(([key, value]) => ['--sample-' + key.replace('_', '-'), value]));
    },
    contrast(mode) {
        const { text, page, card, header, secondary, hover, muted, link, button, button_text: buttonText } = this.current[mode];
        const luminance = hex => {
            if (!/^#[\da-f]{6}$/i.test(hex)) return NaN;
            const values = hex.slice(1).match(/.{2}/g).map(value => parseInt(value, 16) / 255)
                .map(value => value <= 0.04045 ? value / 12.92 : ((value + .055) / 1.055) ** 2.4);
            return values[0] * .2126 + values[1] * .7152 + values[2] * .0722;
        };
        // Match the saved-palette warning checks in ThemeController.
        return [
            [text, page], [text, card], [text, header], [text, secondary],
            [muted, page], [muted, card], [muted, header], [muted, secondary],
            [link, page], [link, card], [link, header], [link, secondary], [link, hover],
            [buttonText, button],
        ].some(pair => {
            const values = pair.map(luminance);
            return (Math.max(...values) + .05) / (Math.min(...values) + .05) < 4.5;
        });
    },
}));

Alpine.data('accentEditor', (type, colors, size, direction, radius, shadow) => ({
    type, colors, size, direction, radius, shadow,
    preview() {
        const colors = this.colors.split(',').map(color => color.trim()).filter(color => /^#[\da-f]{6}$/i.test(color));
        const angle = Math.min(360, Math.max(0, Number(this.direction)));
        return { background: this.type === 'gradient' && colors.length > 1 ? 'linear-gradient(' + angle + 'deg,' + colors.join(',') + ')' : colors[0],
            height: Math.min(8, Math.max(2, Number(this.size))) + 'px', borderRadius: Math.min(8, Math.max(0, Number(this.radius))) + 'px',
            boxShadow: this.shadow ? '0 1px 4px rgb(0 0 0 / 0.18)' : 'none' };
    },
}));


// Keep image loading feedback local to the current viewer request. A replaced
// or closed image cannot complete an earlier request and overwrite its state.
function photoViewer(preview) {
    const status = document.createElement('p');
    status.className = 'photo-viewer-status';
    status.setAttribute('role', 'status');
    status.hidden = true;
    preview.before(status);
    preview.decoding = 'async';
    let generation = 0;
    let timer;
    const clear = () => {
        generation++;
        clearTimeout(timer);
        preview.onload = preview.onerror = null;
        preview.removeAttribute('src');
        preview.hidden = true;
        status.hidden = true;
    };
    const show = (url, alt) => {
        clear();
        const current = generation;
        preview.alt = alt;
        status.textContent = 'Loading photo…';
        status.hidden = false;
        const finish = success => {
            if (generation !== current) return;
            generation++;
            clearTimeout(timer);
            preview.onload = preview.onerror = null;
            preview.hidden = !success;
            status.hidden = success;
            if (!success) {
                preview.removeAttribute('src');
                status.textContent = 'Could not load photo. Reopen to retry.';
            }
        };
        // Bound stalled image transfers and decoding. Late completion must
        // not replace an error or interfere with a subsequent photo.
        timer = setTimeout(() => finish(false), 20000);
        if (typeof preview.decode !== 'function') {
            preview.onload = () => finish(true);
            preview.onerror = () => finish(false);
        }
        preview.src = url;
        if (typeof preview.decode === 'function') preview.decode().then(() => finish(true), () => finish(false));
    };
    return { show, clear };
}

/**
 * Photo viewer progressively enhances full-image links. Without JavaScript or
 * native <dialog> support, every photo opens as a normal accessible image URL.
 */
for (const gallery of document.querySelectorAll('[data-listing-gallery]')) {
    const links = Array.from(gallery.querySelectorAll('[data-gallery-item]'));
    const dialog = gallery.querySelector('[data-gallery-dialog]');
    if (!dialog || typeof dialog.showModal !== 'function' || links.length === 0) continue;

    const preview = dialog.querySelector('[data-gallery-preview]');
    const viewer = photoViewer(preview);
    const counter = dialog.querySelector('[data-gallery-counter]');
    const previous = dialog.querySelector('[data-gallery-prev]');
    const next = dialog.querySelector('[data-gallery-next]');
    const close = dialog.querySelector('[data-gallery-close]');
    let active = 0;
    let opener = null;
    let touchStart = null;
    const strip = document.createElement('div');
    strip.className = 'listing-lightbox-thumbnails';
    strip.setAttribute('role', 'group');
    strip.setAttribute('aria-label', 'Choose photo');
    strip.hidden = links.length < 2;
    const thumbnails = links.map((link, index) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'listing-lightbox-thumbnail';
        button.setAttribute('aria-label', 'Show photo ' + (index + 1) + ' of ' + links.length);
        const image = document.createElement('img');
        image.alt = '';
        image.loading = 'lazy';
        image.decoding = 'async';
        image.src = link.dataset.galleryThumbnail || link.querySelector('img').src;
        button.append(image);
        button.addEventListener('click', () => display(index));
        strip.append(button);
        return button;
    });
    dialog.querySelector('.listing-lightbox-stage').after(strip);

    const display = index => {
        active = (index + links.length) % links.length;
        viewer.show(links[active].href, links[active].querySelector('img')?.alt ?? 'Listing photo');
        counter.textContent = (active + 1) + ' of ' + links.length;
        previous.hidden = next.hidden = links.length < 2;
        thumbnails.forEach((button, index) => {
            if (index === active) button.setAttribute('aria-current', 'true');
            else button.removeAttribute('aria-current');
        });
        if (dialog.open) {
            const button = thumbnails[active];
            const edge = button.offsetLeft - strip.offsetLeft;
            if (edge < strip.scrollLeft) strip.scrollLeft = edge;
            else if (edge + button.offsetWidth > strip.scrollLeft + strip.clientWidth) {
                strip.scrollLeft = edge + button.offsetWidth - strip.clientWidth;
            }
        }
    };

    links.forEach((link, index) => link.addEventListener('click', event => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        opener = link;
        dialog.showModal();
        display(index);
        document.documentElement.classList.add('listing-lightbox-open');
        close.focus();
    }));

    previous.addEventListener('click', () => display(active - 1));
    next.addEventListener('click', () => display(active + 1));
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        viewer.clear();
        document.documentElement.classList.remove('listing-lightbox-open');
        opener?.focus();
    });
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            if (links.length > 1) display(active + (event.key === 'ArrowRight' ? 1 : -1));
        }
        // Native dialog already handles Escape and traps focus.
    });
    preview.addEventListener('touchstart', event => {
        touchStart = event.touches.length === 1 ? { x: event.touches[0].clientX, y: event.touches[0].clientY } : null;
    }, { passive: true });
    preview.addEventListener('touchend', event => {
        if (touchStart === null || !event.changedTouches.length) return;
        const change = event.changedTouches[0].clientX - touchStart.x;
        const vertical = event.changedTouches[0].clientY - touchStart.y;
        touchStart = null;
        if (Math.abs(change) >= 50 && Math.abs(change) > Math.abs(vertical) && links.length > 1) display(active + (change < 0 ? 1 : -1));
    }, { passive: true });
    preview.addEventListener('touchcancel', () => { touchStart = null; }, { passive: true });
    gallery.dataset.galleryReady = 'true';
}



// Keep sibling desktop <details> menus exclusive, even during rapid clicks.
// Close on outside click, focus loss or Escape; native details still works
// with mouse, keyboard and with scripting unavailable.
const desktopMenus = [...document.querySelectorAll('.desktop-nav-group')];
if (desktopMenus.length) {
    const closeOthers = except => {
        for (const group of desktopMenus) {
            if (group !== except) group.open = false;
        }
    };
    for (const group of desktopMenus) {
        group.querySelector('summary')?.addEventListener('click', () => closeOthers(group));
        group.addEventListener('toggle', () => {
            if (group.open) closeOthers(group);
        });
    }
    document.addEventListener('pointerdown', event => {
        if (!event.target.closest('.desktop-nav-group')) closeOthers(null);
    });
    document.addEventListener('focusin', event => {
        if (!event.target.closest('.desktop-nav-group')) closeOthers(null);
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const opened = desktopMenus.find(group => group.open);
        if (!opened) return;
        event.preventDefault();
        opened.open = false;
        opened.querySelector('summary')?.focus();
    });
}

// Account disclosure is a separate native <details>; never leave it over other
// desktop dropdowns, and return keyboard focus after an Escape dismissal.
const accountMenu = document.querySelector('.header-account-menu');
if (accountMenu) {
    const summary = accountMenu.querySelector('summary');
    accountMenu.addEventListener('toggle', () => {
        if (accountMenu.open) {
            for (const menu of desktopMenus) menu.open = false;
        }
    });
    document.addEventListener('pointerdown', event => {
        if (!accountMenu.contains(event.target)) accountMenu.open = false;
    });
    document.addEventListener('focusin', event => {
        if (!accountMenu.contains(event.target)) accountMenu.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !accountMenu.open) return;
        event.preventDefault();
        accountMenu.open = false;
        summary?.focus();
    });
}

// Native modal drawer traps focus and supports Escape without custom key handling.
const siteDrawer = document.getElementById('site-drawer');
const siteMenuOpen = document.getElementById('site-menu-open');
const siteMenuClose = document.getElementById('site-menu-close');
if (siteDrawer && siteMenuOpen && typeof siteDrawer.showModal === 'function') {
    siteMenuOpen.addEventListener('click', () => {
        if (!siteDrawer.open) siteDrawer.showModal();
        siteMenuOpen.setAttribute('aria-expanded', 'true');
        document.documentElement.classList.add('site-menu-open');
        siteMenuClose?.focus();
    });
    siteMenuClose?.addEventListener('click', () => siteDrawer.close());
    siteDrawer.addEventListener('click', event => {
        if (event.target === siteDrawer) siteDrawer.close();
    });
    siteDrawer.addEventListener('close', () => {
        document.documentElement.classList.remove('site-menu-open');
        siteMenuOpen.setAttribute('aria-expanded', 'false');
        if (siteMenuOpen.getClientRects().length) siteMenuOpen.focus();
        else document.querySelector('.masthead .brand')?.focus();
    });
    window.matchMedia('(min-width: 1024px)').addEventListener('change', event => {
        if (event.matches && siteDrawer.open) siteDrawer.close();
    });
}



// Installation remains optional. The tiny service worker uses network-only
// fetches: it never caches account pages, OAuth responses or private messages. Chromium provides a prompt only after its own eligibility
// checks; iOS Safari offers on-demand Home Screen instructions instead.
// Register a pass-through worker so Chromium can offer real app install prompts.
// Every request still goes to Hostinger; no Cache API, precache or offline store.
if ('serviceWorker' in navigator && document.querySelector('link[rel="manifest"]')) {
    const registerWorker = async () => {
        try {
            const registration = await navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
            let checkedAt = Date.now();
            const checkWorker = () => {
                if (!document.hidden && navigator.onLine && Date.now() - checkedAt >= 30 * 60 * 1000) {
                    checkedAt = Date.now();
                    registration.update().catch(() => {});
                }
            };
            document.addEventListener('visibilitychange', checkWorker);
            window.addEventListener('online', checkWorker);
        } catch { /* Browser eligibility or access gate may prevent registration. */ }
    };
    if (document.readyState === 'complete') registerWorker();
    else window.addEventListener('load', registerWorker, { once: true });
}

const installWrap = document.getElementById('pwa-install');
const installButton = document.getElementById('pwa-install-button');
const installHelp = document.getElementById('pwa-install-help');
if (installWrap && installButton) {
    const standalone = () => window.matchMedia('(display-mode: standalone)').matches ||
        window.navigator.standalone === true;
    const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const safari = ios && /Safari/i.test(navigator.userAgent) &&
        !/CriOS|FxiOS|EdgiOS|OPiOS/i.test(navigator.userAgent);
    let pendingInstall = null;

    const reveal = () => {
        if (!standalone()) installWrap.hidden = false;
    };
    const hide = () => {
        installWrap.hidden = true;
        if (installHelp) installHelp.hidden = true;
    };

    const help = message => {
        if (installHelp) {
            installHelp.textContent = message;
            installHelp.hidden = false;
        }
    };
    const android = /Android/i.test(navigator.userAgent);
    const updateInstall = () => {
        if (standalone()) { hide(); return; }
        reveal();
        installButton.textContent = pendingInstall ? 'Install App' : 'App installation help';
    };
    updateInstall();

    window.addEventListener('beforeinstallprompt', event => {
        if (standalone()) return;
        event.preventDefault();
        pendingInstall = event;
        if (installHelp) installHelp.hidden = true;
        updateInstall();
    });

    installButton.addEventListener('click', async () => {
        if (standalone()) { hide(); return; }
        if (pendingInstall) {
            const request = pendingInstall;
            pendingInstall = null;
            try {
                await request.prompt();
                const choice = await request.userChoice;
                if (choice?.outcome === 'accepted') {
                    help('Installation requested. Your browser and device will finish the installation.');
                } else {
                    help('Installation was dismissed. You can also check your browser’s app installation menu.');
                }
            } catch {
                help('The browser withdrew the installation prompt. Try again from the browser menu.');
            }
            updateInstall();
        } else if (installHelp && !installHelp.hidden) {
            installHelp.hidden = true;
        } else if (safari) {
            help('In Safari, tap Share, then Add to Home Screen. Enable "Open as Web App" if offered.');
        } else if (android) {
            help('Open this website in Chrome and check its menu for Install app. If it only offers Add to Home screen or Create shortcut, a full app installation is not currently available. Private prelaunch access can limit installation.');
        } else {
            help('In a supported browser such as Chrome or Edge, look for the install icon or Install app in the browser menu. A shortcut is not necessarily an installed app.');
        }
    });

    window.addEventListener('appinstalled', hide);
    window.matchMedia('(display-mode: standalone)').addEventListener('change', event => {
        if (event.matches) hide();
        else updateInstall();
    });
}

// Keep the many administration links in a compact disclosure on phones.
const adminMenu = document.querySelector('.admin-nav-disclosure');
if (adminMenu) {
    const mobileAdmin = window.matchMedia('(max-width: 760px)');
    const syncAdmin = () => { adminMenu.open = !mobileAdmin.matches; };
    syncAdmin();
    mobileAdmin.addEventListener('change', syncAdmin);
    const adminSearch = adminMenu.querySelector('[data-admin-search]');
    const adminInput = adminSearch?.querySelector('input');
    if (adminSearch && adminInput) {
        adminSearch.hidden = false;
        const groups = [...adminMenu.querySelectorAll('.admin-nav-group')];
        let savedGroupState = null;
        const filterAdmin = () => {
            const words = adminInput.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
            if (words.length && savedGroupState === null) {
                savedGroupState = groups.map(group => group.open);
            }
            let visible = 0;
            for (const [index, group] of groups.entries()) {
                const heading = group.querySelector('summary').textContent.toLowerCase();
                let groupVisible = 0;
                for (const link of group.querySelectorAll('a')) {
                    const haystack = heading + ' ' + link.textContent.toLowerCase();
                    link.hidden = !words.every(word => haystack.includes(word));
                    if (!link.hidden) groupVisible++;
                }
                group.hidden = groupVisible === 0;
                if (words.length) {
                    group.open = groupVisible > 0;
                } else if (savedGroupState !== null) {
                    group.open = savedGroupState[index];
                }
                visible += groupVisible;
            }
            if (!words.length) savedGroupState = null;
            adminSearch.querySelector('[data-admin-search-empty]').hidden = visible !== 0;
        };
        adminInput.addEventListener('input', filterAdmin);
        adminInput.addEventListener('search', filterAdmin);
    }
}

Alpine.start();


// Profile photo preview stays local and never replaces the saved picture until submission.
for (const input of document.querySelectorAll('[data-avatar-photo]')) {
    const form = input.closest('form');
    const selection = form.querySelector('[data-avatar-selection]');
    const preview = form.querySelector('[data-avatar-preview]');
    const clearButton = form.querySelector('[data-avatar-clear]');
    const feedback = form.querySelector('[data-avatar-feedback]');
    let url = null;
    const release = () => {
        preview.onerror = null;
        preview.onload = null;
        preview.removeAttribute('src');
        preview.hidden = true;
        if (url) URL.revokeObjectURL(url);
        url = null;
    };
    const render = () => {
        release();
        const file = input.files[0];
        selection.hidden = !file;
        feedback.textContent = '';
        if (!file) return;
        if (file.size > 5 * 1024 * 1024 || !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            feedback.textContent = 'Choose a JPEG, PNG or WebP picture up to 5 MB.';
            return;
        }
        url = URL.createObjectURL(file);
        const selectedUrl = url;
        preview.onload = () => {
            if (url !== selectedUrl) return;
            preview.hidden = false;
            feedback.textContent = 'Preview only. Save to update your public picture.';
        };
        preview.onerror = () => {
            if (url !== selectedUrl) return;
            release();
            feedback.textContent = 'Preview unavailable. Choose another picture.';
        };
        preview.src = url;
    };
    input.addEventListener('change', render);
    clearButton.addEventListener('click', () => {
        input.value = '';
        render();
        input.focus();
    });
    window.addEventListener('pagehide', release);
    window.addEventListener('pageshow', render);
    render();
}

// Preview locally selected photos; never upload before submission.
for (const input of document.querySelectorAll('[data-listing-photos]')) {
    const form = input.closest('form');
    const preview = form.querySelector('[data-photo-preview]');
    const feedback = form.querySelector('[data-photo-feedback]');
    const limit = Number(input.dataset.photoLimit) || 5;
    const megabytes = Number(input.dataset.photoMb) || 4;
    const simple = input.hasAttribute('data-photo-simple');
    const existing = form.querySelector('[data-existing-photo-grid]');
    const existingFeedback = form.querySelector('[data-existing-feedback]');
    const resetPhotos = form.querySelector('[data-reset-photo-changes]');
    const photoFlag = form.querySelector('[data-new-photos-selected]');
    const recovery = form.querySelector('[data-photo-recovery]');
    // Saved positions are independent of temporarily restored edit choices.
    const savedOrder = existing ? [...existing.querySelectorAll('[data-existing-photo]')]
        .sort((a, b) => Number(a.dataset.savedPhotoPosition) - Number(b.dataset.savedPhotoPosition)) : [];
    const kept = () => existing ? [...existing.querySelectorAll('input[name="keep_photos[]"]:checked')] : [];
    const updateExisting = () => {
        if (!existing) return;
        const retained = kept();
        for (const figure of existing.querySelectorAll('[data-existing-photo]')) {
            const checkbox = figure.querySelector('input');
            const index = retained.indexOf(checkbox);
            figure.classList.toggle('photo-will-remove', index < 0);
            const caption = figure.querySelector('[data-existing-caption]');
            caption.textContent = index < 0 ? 'Will be removed' : !simple && index === 0 ? 'Cover photo' : 'Photo ' + (index + 1);
            if (simple) continue;
            const cover = figure.querySelector('[data-existing-cover]');
            const move = figure.querySelector('[data-existing-move]');
            const later = figure.querySelector('[data-existing-later]');
            cover.disabled = index <= 0;
            move.disabled = index <= 0;
            if (later) {
                later.disabled = index < 0 || index >= retained.length - 1;
                later.setAttribute('aria-label', index >= 0 ? 'Move existing photo ' + (index + 1) + ' later' : 'Move later');
            }
            cover.setAttribute('aria-label', index > 0 ? 'Make existing photo ' + (index + 1) + ' the cover' : 'Make cover');
            move.setAttribute('aria-label', index > 0 ? 'Move existing photo ' + (index + 1) + ' earlier' : 'Move earlier');
        }
        if (existingFeedback) existingFeedback.textContent = retained.length + ' existing photo(s) kept.';
    };
    let selectedFiles = [...input.files];
    const editable = typeof DataTransfer === 'function';
    const validFile = file => file.size <= megabytes * 1024 * 1024 &&
        ['image/jpeg', 'image/png', 'image/webp'].includes(file.type);
    const setFiles = updated => {
        if (!editable) return false;
        try {
            const transfer = new DataTransfer();
            for (const file of updated) transfer.items.add(file);
            input.files = transfer.files;
            return true;
        } catch {
            return false;
        }
    };
    let urls = [];
    const clear = () => {
        for (const url of urls) URL.revokeObjectURL(url);
        urls = [];
        preview.replaceChildren();
        preview.hidden = true;
    };

    const render = (notice = '') => {
        clear();
        input.setCustomValidity('');
        const files = [...input.files];
        selectedFiles = files;
        const invalid = files.some(file => !validFile(file));
        const available = Math.max(0, limit - kept().length);
        const oversized = new Set();
        const count = files.length + kept().length;
        const slots = Math.max(0, limit - count);
        const updateFeedback = () => {
            const error = files.length > available ? 'Choose no more than ' + available + ' new photos, or remove existing photos first.' :
                invalid ? 'Use JPEG, PNG or WebP photos no larger than ' + megabytes + ' MB each.' :
                oversized.size ? 'Remove photos larger than 16 megapixels.' : '';
            input.setCustomValidity(error);
            const countLabel = simple ? count + ' of ' + limit + ' photos' : count + ' of ' + limit + ' photos · ' + slots + ' slot(s) left.';
            feedback.textContent = [error, countLabel, notice].filter(Boolean).join(' ');
            // Reconcile previous native feedback after programmatic removal or reordering.
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };
        if (photoFlag) photoFlag.value = files.length ? '1' : '0';
        if (recovery && files.length) recovery.hidden = true;
        if (resetPhotos) {
            const retained = kept();
            const changed = retained.length !== savedOrder.length ||
                retained.some((checkbox, index) => checkbox.closest('figure') !== savedOrder[index]);
            resetPhotos.hidden = !files.length && !changed;
        }
        updateFeedback();
        // Rebuilding the preview removes the original focused button.
        // Keep keyboard users at the affected photo, or return to the picker.
        const apply = (updated, focusIndex) => {
            if (!setFiles(updated)) {
                feedback.textContent = simple ? 'Choose your photos again to change the selection.'
                    : 'This browser cannot reorder selected files. Choose them again using the file picker.';
                return;
            }
            render();
            const target = preview.querySelectorAll('[data-remove-selected-photo]')[focusIndex];
            (target || input).focus();
        };
        for (const [index, file] of files.entries()) {
            const url = validFile(file) ? URL.createObjectURL(file) : null;
            if (url) urls.push(url);
            const figure = document.createElement('figure');
            const image = document.createElement('img');
            image.alt = 'Selected photo ' + (index + 1);
            const caption = document.createElement('figcaption');
            caption.textContent = !simple && index === 0 && kept().length === 0 ? 'Cover photo' : 'Photo ' + (kept().length + index + 1);
            if (url) {
                // A decoded preview catches oversized image dimensions before
                // a normal submission. Server validation remains authoritative.
                image.addEventListener('load', () => {
                    if (!preview.contains(figure) || image.naturalWidth * image.naturalHeight <= 16_000_000) return;
                    oversized.add(index);
                    caption.textContent += ' · Over 16 MP';
                    figure.classList.add('photo-too-large');
                    updateFeedback();
                }, { once: true });
                image.src = url;
            }
            if (url) figure.append(image);
            else caption.textContent = file.name + ' (unsupported photo)';
            figure.append(caption);
            if (editable) {
                const actions = document.createElement('div');
                actions.className = 'listing-photo-actions';
                const button = (label, accessible, action) => {
                    const control = document.createElement('button');
                    control.type = 'button';
                    control.className = 'button button-outline';
                    control.textContent = label;
                    control.setAttribute('aria-label', accessible);
                    control.addEventListener('click', action);
                    actions.append(control);
                    return control;
                };
                if (!simple && index > 0) button(kept().length ? 'Move first among new photos' : 'Make cover', kept().length ? 'Move new photo ' + (index + 1) + ' first among new photos' : 'Make photo ' + (index + 1) + ' the cover', () => {
                    const updated = [...files];
                    updated.unshift(updated.splice(index, 1)[0]);
                    apply(updated, 0);
                });
                const move = (offset) => {
                    const updated = [...files];
                    [updated[index], updated[index + offset]] = [updated[index + offset], updated[index]];
                    apply(updated, index + offset);
                };
                if (!simple && index > 0) button('Move earlier', 'Move new photo ' + (index + 1) + ' earlier', () => move(-1));
                if (!simple && index < files.length - 1) button('Move later', 'Move new photo ' + (index + 1) + ' later', () => move(1));
                const remove = button('Remove', 'Remove photo ' + (index + 1), () => {
                    apply(files.filter((_, position) => position !== index), Math.min(index, files.length - 2));
                });
                remove.dataset.removeSelectedPhoto = '';
                figure.append(actions);
            }
            preview.append(figure);
        }
        preview.hidden = files.length === 0;
    };
    if (existing) {
        const initialOrder = [...existing.querySelectorAll('[data-existing-photo]')];
        // Native reset restores checkbox values but not a reordered DOM.
        // Restore the server-rendered order as well, without changing history restoration.
        form.addEventListener('reset', event => {
            if (event.defaultPrevented) return;
            setTimeout(() => {
                if (event.defaultPrevented) return;
                for (const figure of initialOrder) existing.append(figure);
                updateExisting();
                render();
            }, 0);
        });
        for (const figure of initialOrder) {
            figure.querySelector('input').addEventListener('change', () => { updateExisting(); render(); });
            if (simple) continue;
            figure.querySelector('[data-existing-controls]').hidden = false;
            figure.querySelector('[data-existing-cover]').addEventListener('click', () => {
                existing.prepend(figure);
                updateExisting(); render();
                figure.querySelector('input').focus();
            });
            figure.querySelector('[data-existing-move]').addEventListener('click', () => {
                const retained = kept();
                const index = retained.indexOf(figure.querySelector('input'));
                if (index > 0) existing.insertBefore(figure, retained[index - 1].closest('figure'));
                updateExisting(); render();
                const move = figure.querySelector('[data-existing-move]');
                (move.disabled ? figure.querySelector('input') : move).focus();
            });
            figure.querySelector('[data-existing-later]')?.addEventListener('click', () => {
                const retained = kept();
                const index = retained.indexOf(figure.querySelector('input'));
                if (index >= 0 && index < retained.length - 1) {
                    const next = retained[index + 1].closest('figure');
                    existing.insertBefore(figure, next.nextSibling);
                }
                updateExisting(); render();
                const later = figure.querySelector('[data-existing-later]');
                (later.disabled ? figure.querySelector('input') : later).focus();
            });
        }
        updateExisting();
    }
    resetPhotos?.addEventListener('click', () => {
        input.value = '';
        for (const figure of savedOrder) {
            figure.querySelector('input[name="keep_photos[]"]').checked = true;
            existing.append(figure);
        }
        updateExisting();
        render();
        input.focus();
    });
    input.addEventListener('change', () => {
        const picked = [...input.files];
        if (!picked.length) {
            render();
            return;
        }
        const updated = selectedFiles.filter(validFile);
        const available = Math.max(0, limit - kept().length);
        let invalid = selectedFiles.length - updated.length;
        let extra = 0;
        let duplicates = 0;
        for (const file of picked) {
            if (!validFile(file)) { invalid++; continue; }
            if (updated.some(previous => previous.name === file.name && previous.size === file.size &&
                previous.type === file.type && previous.lastModified === file.lastModified)) { duplicates++; continue; }
            if (updated.length >= available) { extra++; continue; }
            updated.push(file);
        }
        if (setFiles(updated)) {
            const notices = [];
            if (invalid) notices.push(invalid + ' photo(s) skipped: unsupported format or size.');
            if (extra) notices.push(extra + ' photo(s) skipped: limit reached.');
            if (duplicates) notices.push(duplicates + ' duplicate photo(s) skipped.');
            render(notices.join(' '));
        } else {
            render('This browser replaces the selection; choose photos together.');
        }
        if (!input.validity.valid) input.reportValidity();
    });
    // Browser history restoration and native form reset can change form
    // controls without dispatching input/change. Read the actual controls
    // again, never restore file selections from cached preview state.
    const restorePhotoState = () => {
        updateExisting();
        render();
    };
    syncRestoredForm(form, restorePhotoState);
    // Hydrate a selection made before the deferred module finished loading.
    render();
    input.dataset.photoReady = 'true';
}

// Review a new Marketplace listing without moving or replacing any inputs.
// The native submit event runs only after ordinary constraint validation;
// the original server POST remains the only write and validates again.
for (const form of document.querySelectorAll('form[data-listing-review]')) {
    const dialog = form.querySelector('[data-listing-review-dialog]');
    const trigger = form.querySelector('[data-listing-review-trigger]');
    const edit = dialog?.querySelector('[data-review-edit]');
    const submit = dialog?.querySelector('[data-review-submit]');
    const photos = dialog?.querySelector('[data-review-photos]');
    if (!dialog || !trigger || !edit || !submit || !photos ||
        typeof dialog.showModal !== 'function' || typeof form.requestSubmit !== 'function') continue;

    const value = name => form.querySelector('[name="' + name + '"]')?.value ?? '';
    const selectedLabel = name => form.querySelector('select[name="' + name + '"]')?.selectedOptions[0]?.textContent.trim() ?? '';
    const showValue = (name, text) => { dialog.querySelector('[data-review-value="' + name + '"]').textContent = text; };
    const clearPhotos = () => { photos.replaceChildren(); photos.hidden = true; };
    const render = () => {
        showValue('title', value('title'));
        const price = Number(value('price'));
        const negotiable = form.querySelector('input[type=checkbox][name=negotiable]')?.checked;
        showValue('price', (price === 0 ? 'Free' : new Intl.NumberFormat('en-CA', { style: 'currency', currency: 'CAD', currencyDisplay: 'symbol' }).format(price) + ' CAD') + (negotiable ? ' · Negotiable' : ''));
        showValue('category', selectedLabel('category'));
        showValue('condition', selectedLabel('condition'));
        dialog.querySelector('[data-review-condition]').hidden = value('category') === 'food';
        showValue('community', value('location_id') === 'other-rural' ? value('custom_community').trim() :
            selectedLabel('location_id') || form.querySelector('[data-listing-fixed-location]')?.value || '');
        showValue('description', value('description'));
        clearPhotos();
        const input = form.querySelector('[data-listing-photos]');
        const count = input?.files?.length ?? 0;
        showValue('photo-count', count ? count + (count === 1 ? ' photo selected' : ' photos selected') : 'No photos selected');
        // Reuse the existing local previews, with no additional object URLs,
        // file reads, upload requests or interactive photo-editing controls.
        for (const source of form.querySelectorAll('[data-photo-preview] figure')) {
            const image = source.querySelector('img');
            if (!image || !image.src.startsWith('blob:')) continue;
            const figure = document.createElement('figure');
            const copy = document.createElement('img');
            copy.src = image.src;
            copy.alt = image.alt;
            const caption = document.createElement('figcaption');
            caption.textContent = source.querySelector('figcaption')?.textContent ?? '';
            figure.append(copy, caption);
            photos.append(figure);
        }
        photos.hidden = photos.childElementCount === 0;
    };

    let confirmed = false;
    form.addEventListener('submit', event => {
        if (confirmed || form.dataset.turnstileReplay === 'true') return;
        event.preventDefault();
        if (dialog.open) return;
        render();
        dialog.showModal();
    });
    edit.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', clearPhotos);
    submit.addEventListener('click', () => {
        // Close first so any newly invalid field is visible and focusable.
        dialog.close();
        confirmed = true;
        try { form.requestSubmit(trigger); } finally { confirmed = false; }
    });
    window.addEventListener('pageshow', () => {
        if (dialog.open) dialog.close();
    });
    trigger.textContent = 'Review listing';
    form.dataset.reviewReady = 'true';
}

const updateActivityCounts = counts => {
    for (const [name, path] of [['messages', '/account/messages'], ['notifications', '/account/notifications']]) {
        const count = Math.max(0, Number(counts[name]) || 0);
        for (const link of document.querySelectorAll('.site-header a, .site-drawer a, .mobile-tab-bar a, .account-shortcut')) {
            const destination = new URL(link.href);
            if (destination.origin !== window.location.origin || destination.pathname !== path) continue;
            let badge = link.querySelector('.nav-count');
            if (!count) { badge?.remove(); continue; }
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'nav-count';
                link.append(badge);
            }
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.setAttribute('aria-label', count + ' unread ' + name);
            badge.title = count + ' unread ' + name;
        }
    }
};

// Reply to a visible comment without navigating away from an unsent draft.
const replyComposer = document.querySelector('#reply-composer');
if (replyComposer?.querySelector('[data-reply-selection]')) {
    const selection = replyComposer.querySelector('[data-reply-selection]');
    const parent = replyComposer.querySelector('input[name="parent_reply_id"]');
    const heading = replyComposer.querySelector('[data-reply-heading]');
    const body = replyComposer.querySelector('textarea[name="body"]');
    const focusReply = () => {
        replyComposer.scrollIntoView({block: 'nearest'});
        body.focus({preventScroll: true});
    };
    for (const link of document.querySelectorAll('[data-reply-to]')) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const article = link.closest('article');
            const name = article?.querySelector('[data-reply-byline] strong');
            const text = article?.querySelector('[data-reply-text]');
            if (!name || !text || !/^[1-9][0-9]*$/.test(link.dataset.replyTo)) return;
            event.preventDefault();
            parent.value = link.dataset.replyTo;
            heading.textContent = 'Reply to comment';
            selection.querySelector('[data-reply-name]').textContent = 'Replying to ' + name.textContent.trim();
            const preview = text.textContent.trim().replace(/\s+/g, ' ');
            selection.querySelector('[data-reply-preview]').textContent = preview.length > 140 ? preview.slice(0, 140) + '…' : preview;
            selection.hidden = false;
            window.history.replaceState(null, '', link.href);
            focusReply();
        });
    }
    // The original post's Reply action explicitly selects the discussion,
    // just like Cancel comment reply, without discarding the local draft.
    const selectDiscussion = event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        parent.value = '';
        heading.textContent = 'Write a reply';
        selection.hidden = true;
        window.history.replaceState(null, '', event.currentTarget.href);
        focusReply();
    };
    for (const link of document.querySelectorAll('[data-reply-root], [data-reply-cancel]')) {
        link.addEventListener('click', selectDiscussion);
    }
}

// Keep the composer above the mobile keyboard without scrolling the document.
if (document.body.classList.contains('chat-page') && window.visualViewport) {
    const fitChat = () => {
        const unzoomed = Math.abs(window.visualViewport.scale - 1) < 0.01;
        const height = Math.floor(Math.min(window.innerHeight, window.visualViewport.height));
        document.body.classList.toggle('chat-short-viewport', unzoomed && height <= 430);
        if (unzoomed) document.body.style.setProperty('--chat-viewport-height', height + 'px');
        else document.body.style.removeProperty('--chat-viewport-height');
    };
    window.visualViewport.addEventListener('resize', fitChat);
    window.addEventListener('resize', fitChat);
    fitChat();
}

// Incremental, same-origin conversation refresh. Do not replace the composer
// or reload the page; only acknowledge messages after they are visible.
const chatPanel = document.querySelector('[data-chat-sync]');
if (chatPanel) {
    const history = chatPanel.querySelector('[data-chat-history]');
    const status = chatPanel.querySelector('[data-chat-status]');
    const send = chatPanel.querySelector('[data-chat-send]');
    const archiveForm = chatPanel.querySelector('[data-chat-archive]');
    const atLatest = () => history.scrollHeight - history.scrollTop - history.clientHeight < 48;
    let unseenMessages = 0;
    let newMessageNotice = '';
    const goLatest = () => { history.scrollTop = history.scrollHeight; };
    goLatest();
    // Observe the content as well as the viewport. A photo, font or other
    // late layout change must keep the bottom anchored only for readers who
    // were already following the latest messages.
    let geometry = [history.clientHeight, history.clientWidth, history.scrollHeight];
    let pinnedToLatest = atLatest();
    const dimensions = () => [history.clientHeight, history.clientWidth, history.scrollHeight];
    const layoutChanged = () => dimensions().some((value, index) => value !== geometry[index]);
    const preserveLatest = () => {
        if (!layoutChanged()) return;
        if (pinnedToLatest) goLatest();
        geometry = dimensions();
    };
    const observer = typeof ResizeObserver !== 'undefined' ? new ResizeObserver(preserveLatest) : null;
    const observeHistory = () => {
        observer?.observe(history);
        for (const child of history.children) observer?.observe(child);
    };
    observeHistory();
    history.addEventListener('load', preserveLatest, true);
    history.addEventListener('error', preserveLatest, true);
    history.addEventListener('scroll', () => {
        if (!layoutChanged() || !observer) {
            pinnedToLatest = atLatest();
            geometry = dimensions();
        }
        if (!atLatest() || !unseenMessages) return;
        unseenMessages = 0;
        if (status.textContent === newMessageNotice) status.textContent = '';
        newMessageNotice = '';
    }, {passive: true});
    // Progressively enhance the server's stable cursor links. No private
    // history is cached, and the original link remains usable without JS.
    const older = history.querySelector('[data-chat-older]');
    const olderStatus = history.querySelector('[data-chat-older-status]');
    let loadingOlder = false;
    older?.addEventListener('click', async event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || history.querySelectorAll('[data-message-id]').length >= 300) return;
        event.preventDefault();
        if (loadingOlder) return;
        loadingOlder = true;
        older.setAttribute('aria-busy', 'true');
        const url = new URL(older.href);
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 15000);
        try {
            if (url.origin !== location.origin || url.pathname !== location.pathname) throw new Error('Invalid history link');
            const response = await fetch(url, {credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal});
            if (!response.ok) throw new Error('History unavailable');
            const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
            const previous = parsed.querySelector('[data-chat-history]');
            if (!previous) throw new Error('History unavailable');
            const next = previous.querySelector('[data-chat-older]');
            const nextUrl = next ? new URL(next.getAttribute('href'), url) : null;
            if (nextUrl && (nextUrl.origin !== location.origin || nextUrl.pathname !== location.pathname)) throw new Error('Invalid history link');
            const first = history.querySelector('[data-message-id]');
            const oldTop = first?.getBoundingClientRect().top;
            const existing = new Set([...history.querySelectorAll('[data-message-id]')].map(node => node.dataset.messageId));
            const fragment = document.createDocumentFragment();
            for (const article of previous.querySelectorAll('article[data-message-id]')) {
                if (!existing.has(article.dataset.messageId)) fragment.append(document.importNode(article, true));
            }
            if (first) first.before(fragment);
            else history.append(fragment);
            if (nextUrl) {
                older.href = nextUrl.href;
            } else {
                if (document.activeElement === older) history.focus({preventScroll: true});
                older.hidden = true;
            }
            olderStatus.textContent = nextUrl ? '' : 'Beginning of conversation';
            // Account for the history navigation changing size as well as the inserted messages.
            if (first) history.scrollTop += first.getBoundingClientRect().top - oldTop;
            pinnedToLatest = atLatest();
            geometry = dimensions();
            observeHistory();
        } catch {
            // Keep history errors separate from the periodic message refresh status.
            olderStatus.textContent = 'Could not load older messages. Select Older messages to retry.';
        } finally {
            clearTimeout(deadline);
            loadingOlder = false;
            older.removeAttribute('aria-busy');
        }
    });
    let cursor = Number(chatPanel.dataset.chatCursor);
    let pending = false;
    let stopped = false;
    let suspended = false;
    let delay = 15000;
    let nextRefresh = Date.now() + delay;
    let timer;
    const defaultStatus = '';
    const latestVisible = () => {
        if (document.hidden || !document.hasFocus()) return 0;
        const last = history.lastElementChild;
        if (!last) return 0;
        const rect = last.getBoundingClientRect();
        const viewport = history.getBoundingClientRect();
        return rect.bottom <= viewport.bottom + 2 && rect.bottom > viewport.top ? Number(last.dataset.messageId) : 0;
    };
    const reportQuery = chatPanel.dataset.chatReportQuery || '';
    const reportPath = (type, id) => '/account/report/' + type + '/' + id + (reportQuery ? '?' + reportQuery : '');
    const append = item => {
        if (item.id <= cursor) return;
        const article = document.createElement('article');
        article.className = 'chat-message ' + (item.own ? 'is-own' : 'is-other');
        article.dataset.messageId = String(item.id);
        const meta = document.createElement('div');
        meta.className = 'chat-message-meta';
        const sender = document.createElement('strong');
        sender.textContent = item.sender;
        const time = document.createElement('time');
        time.dateTime = item.created_at;
        time.textContent = item.time_label;
        const body = document.createElement('p');
        body.className = 'chat-bubble';
        body.textContent = item.body;
        meta.append(sender, time);
        article.append(meta);
        if (item.body) article.append(body);
        const conversation = Number(chatPanel.dataset.chatConversation);
        if (item.has_attachment && Number.isSafeInteger(item.id) && Number.isSafeInteger(conversation) && conversation > 0) {
            const attachment = document.createElement('a');
            attachment.className = 'chat-photo';
            attachment.href = '/account/messages/' + conversation + '/attachments/' + item.id + '?inline=1';
            attachment.setAttribute('aria-label', 'View photo attachment');
            const image = document.createElement('img');
            image.src = attachment.href.replace('?inline=1', '?preview=1');
            image.alt = 'Photo attachment';
            image.width = 240;
            image.height = 180;
            image.loading = 'lazy';
            image.decoding = 'async';
            attachment.append(image);
            article.append(attachment);
        }
        if (item.has_document && Number.isSafeInteger(item.id) && Number.isSafeInteger(conversation) && conversation > 0) {
            const documentLink = document.createElement('a');
            documentLink.className = 'chat-document';
            documentLink.href = '/account/messages/' + conversation + '/documents/' + item.id;
            documentLink.setAttribute('aria-label', 'Download document. Open only files you trust.');
            documentLink.title = 'Open only files you trust.';
            documentLink.textContent = '📎 Document attachment';
            article.append(documentLink);
        }
        if (!item.own && chatPanel.dataset.chatReportable === '1' && Number.isSafeInteger(item.id)) {
            const report = document.createElement('a');
            report.className = 'text-link field-note';
            report.href = reportPath('message', item.id);
            report.textContent = 'Report message';
            article.append(report);
            if (item.has_document) {
                const documentReport = document.createElement('a');
                documentReport.className = 'text-link field-note';
                documentReport.href = reportPath('message-document', item.id);
                documentReport.textContent = 'Report document';
                article.append(documentReport);
            }
            if (item.has_attachment) {
                const photoReport = document.createElement('a');
                photoReport.className = 'text-link field-note';
                photoReport.href = reportPath('message-photo', item.id);
                photoReport.textContent = 'Report photo';
                article.append(photoReport);
            }
        }
        history.append(article);
        observer?.observe(article);
        cursor = item.id;
    };
    const schedule = () => {
        clearTimeout(timer);
        if (!pending && !stopped && !suspended && !document.hidden) {
            timer = setTimeout(refresh, Math.max(0, Math.min(delay, nextRefresh - Date.now())));
        }
    };
    async function refresh() {
        if (pending || stopped || suspended || document.hidden) return;
        pending = true;
        const seen = latestVisible();
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(chatPanel.dataset.chatSync, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': chatPanel.dataset.chatToken },
                body: JSON.stringify({ after: cursor, seen }),
            });
            if ([401, 403, 404, 419].includes(response.status) || response.redirected) {
                stopped = true;
                status.textContent = 'Refresh paused. Reload this page to reconnect.';
                return;
            }
            if (!response.ok) throw new Error('Refresh failed');
            const data = await response.json();
            const wasAtLatest = atLatest();
            for (const item of data.messages) append(item);
            pinnedToLatest = wasAtLatest;
            if (data.messages.length && wasAtLatest) goLatest();
            else if (data.messages.length) {
                unseenMessages += data.messages.length;
                newMessageNotice = unseenMessages + (unseenMessages === 1 ? ' new message below.' : ' new messages below.');
            }
            geometry = dimensions();
            if (archiveForm && data.messages.length) {
                archiveForm.querySelector('button').disabled = true;
                archiveForm.querySelector('[data-chat-archive-note]').textContent = 'Review the latest messages before changing archive status.';
            }
            if (archiveForm && data.archive && data.archive.seen === cursor && data.archive.seen === seen) {
                const sameState = Boolean(data.archive.archived) === (archiveForm.dataset.archived === '1');
                archiveForm.querySelector('button').disabled = !sameState;
                archiveForm.querySelector('[data-chat-archive-note]').textContent = sameState ? '' : 'Archive state changed. Reload this page before continuing.';
                if (sameState && /^[a-f0-9]{64}$/.test(data.archive.version)) {
                    archiveForm.querySelector('input[name="version"]').value = data.archive.version;
                }
            }
            updateActivityCounts(data.counts);
            if (send) send.disabled = Boolean(data.blocked);
            if (data.blocked) status.textContent = 'New messages are blocked for this conversation.';
            else if (unseenMessages) status.textContent = newMessageNotice;
            else if (data.messages.length) status.textContent = data.messages.length + (data.messages.length === 1 ? ' new message received.' : ' new messages received.');
            else if (!send) status.textContent = 'Messaging availability changed. Reload to reply.';
            else status.textContent = defaultStatus;
            delay = 15000;
        } catch {
            status.textContent = 'Could not refresh messages. Retrying automatically.';
            delay = Math.min(delay * 2, 120000);
        } finally {
            clearTimeout(deadline);
            pending = false;
            nextRefresh = Date.now() + delay;
            schedule();
        }
    }
    document.addEventListener('visibilitychange', schedule);
    window.addEventListener('pagehide', () => {
        suspended = true;
        clearTimeout(timer);
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            suspended = false;
            schedule();
        }
    });
    schedule();
}


// Refresh counts, not message contents, while browsing other signed-in pages.
// The open chat already includes counts in its own sync response.
const activityEndpoint = document.body.dataset.activityCounts;
const activitySetting = document.getElementById('activity-refresh-setting');
const preferenceStatus = document.getElementById('device-preference-status');
let activityEnabled = true;
try {
    activityEnabled = localStorage.getItem('canadamb-activity-refresh') !== 'off';
} catch {
    // Storage restrictions leave the default enabled.
}
if (activitySetting) {
    activitySetting.checked = activityEnabled;
    activitySetting.addEventListener('change', () => {
        activityEnabled = activitySetting.checked;
        try {
            localStorage.setItem('canadamb-activity-refresh', activityEnabled ? 'on' : 'off');
            preferenceStatus.textContent = 'Device preference saved.';
        } catch {
            preferenceStatus.textContent = 'Preference applies to this page only; browser storage is unavailable.';
        }
        document.dispatchEvent(new Event('activity-preference-changed'));
    });
}

if (activityEndpoint && !chatPanel) {
    let running = false;
    let stopped = false;
    let suspended = false;
    let timer;
    let delay = 45000;
    // Initial HTML already contains the counts. Preserve the next refresh
    // deadline when changing tabs; visibility must not defeat failure backoff.
    let nextRefresh = Date.now() + delay;
    const schedule = () => {
        clearTimeout(timer);
        if (!running && !document.hidden && !stopped && !suspended && activityEnabled) {
            timer = setTimeout(refresh, Math.max(0, Math.min(delay, nextRefresh - Date.now())));
        }
    };
    async function refresh() {
        if (running || stopped || suspended || document.hidden || !activityEnabled) return;
        running = true;
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(activityEndpoint, {
                credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal,
            });
            if (response.redirected || [401, 403, 404, 419].includes(response.status)) {
                stopped = true;
                return;
            }
            if (!response.ok) throw new Error('Activity refresh failed');
            updateActivityCounts(await response.json());
            delay = 45000;
        } catch {
            delay = Math.min(delay * 2, 180000);
        } finally {
            clearTimeout(deadline);
            running = false;
            nextRefresh = Date.now() + delay;
            schedule();
        }
    }
    const syncActivityPreference = () => {
        try {
            activityEnabled = localStorage.getItem('canadamb-activity-refresh') !== 'off';
        } catch {
            // Retain the in-page preference if persistent storage is unavailable.
        }
        if (activitySetting) activitySetting.checked = activityEnabled;
    };
    document.addEventListener('visibilitychange', schedule);
    window.addEventListener('pagehide', () => {
        suspended = true;
        clearTimeout(timer);
    });
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        suspended = false;
        syncActivityPreference();
        schedule();
    });
    document.addEventListener('activity-preference-changed', schedule);
    window.addEventListener('storage', event => {
        if (event.key !== 'canadamb-activity-refresh' && event.key !== null) return;
        syncActivityPreference();
        schedule();
    });
    schedule();
}

// Keep text length feedback local; submissions still use server validation.
let characterFeedbackSequence = 0;
for (const field of document.querySelectorAll('[data-character-count]')) {
    const feedback = field.closest('label')?.querySelector('[data-character-feedback]');
    if (!feedback || field.maxLength < 0) continue;
    if (!feedback.id) {
        do { feedback.id = 'character-feedback-' + (++characterFeedbackSequence); }
        while (document.getElementById(feedback.id) !== feedback);
    }
    const descriptions = new Set((field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    descriptions.add(feedback.id);
    field.setAttribute('aria-describedby', [...descriptions].join(' '));
    // Keep the changing count out of the accessible label, while retaining it
    // as a description. Do not announce every keystroke as a live alert.
    feedback.setAttribute('aria-hidden', 'true');
    const update = () => { feedback.textContent = field.value.length + ' / ' + field.maxLength + ' characters'; };
    field.addEventListener('input', update);
    syncRestoredForm(field.form, update);
    update();
    field.dataset.characterCountReady = 'true';
}

// Password visibility remains local; password values are never persisted.
for (const toggle of document.querySelectorAll('[data-password-toggle]')) {
    const field = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!field) continue;
    const setVisible = visible => {
        field.type = visible ? 'text' : 'password';
        toggle.textContent = visible ? 'Hide' : 'Show';
        toggle.setAttribute('aria-label', toggle.textContent + ' ' + (toggle.dataset.passwordLabel || 'password'));
    };
    toggle.hidden = false;
    toggle.addEventListener('click', () => setVisible(field.type === 'password'));
    // Do not leave an exposed credential in a background tab or restored page.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && field.type !== 'password') setVisible(false);
    });
    window.addEventListener('pagehide', () => {
        if (field.type !== 'password') setVisible(false);
    });
    field.form?.addEventListener('submit', () => {
        if (field.type !== 'password') setVisible(false);
    });
}

// Manitoba-local clock: use the named timezone, not the visitor device timezone.
const localClocks = document.querySelectorAll('[data-manitoba-clock]');
if (localClocks.length) {
    const timeFormat = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Winnipeg', hour: 'numeric', minute: '2-digit', hour12: localClocks[0].dataset.clockFormat !== '24' });
    const dateFormat = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Winnipeg', weekday: 'short', month: 'short', day: 'numeric' });
    let clockTimer;
    const updateClocks = () => {
        clearTimeout(clockTimer);
        const now = new Date();
        const timeText = timeFormat.format(now);
        const dateText = dateFormat.format(now);
        const timestamp = now.toISOString();
        for (const clock of localClocks) {
            clock.textContent = timeText;
            clock.dateTime = timestamp;
        }
        for (const date of document.querySelectorAll('[data-manitoba-date]')) date.textContent = dateText;
        if (!document.hidden) clockTimer = setTimeout(updateClocks, 60000 - Date.now() % 60000 + 50);
    };
    document.addEventListener('visibilitychange', updateClocks);
    updateClocks();
}

// Only request configured community weather while its desktop row or mobile
// drawer is visible. Refresh long-open views without retaining stale observations.
const weatherWidgets = [...document.querySelectorAll('[data-local-weather]')];
if (weatherWidgets.length) {
    const endpoint = weatherWidgets[0].dataset.localWeather;
    const desktop = window.matchMedia('(min-width: 1024px)');
    const drawer = document.getElementById('site-drawer');
    let suspended = false;
    const visible = () => !suspended && !document.hidden && (desktop.matches || drawer?.open);
    const observationLimit = 2 * 60 * 60 * 1000;
    let nextAttempt = 0, observedAt = 0, failedAttempts = 0, pending = false, timer;
    const displayWeather = value => {
        for (const widget of weatherWidgets) {
            widget.querySelector('[data-weather-value]').textContent = value;
        }
    };
    const schedule = () => {
        clearTimeout(timer);
        if (!visible()) return;
        const now = Date.now();
        const next = Math.min(nextAttempt, observedAt ? observedAt + observationLimit : Infinity);
        timer = setTimeout(loadWeather, Math.max(1000, next - now));
    };
    const loadWeather = async () => {
        clearTimeout(timer);
        const now = Date.now();
        if (observedAt && now >= observedAt + observationLimit) {
            observedAt = 0;
            displayWeather('Weather unavailable');
        }
        // Weather is optional; leave initial navigation and its images/assets
        // uncontended. A visible drawer still fetches immediately after load.
        if (document.readyState !== 'complete' || !visible() || pending) return;
        if (now < nextAttempt) { schedule(); return; }
        pending = true;
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(endpoint, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal });
            if (!response.ok || response.redirected) throw new Error('Weather unavailable');
            const { weather, place } = await response.json();
            if (!weather || !Number.isFinite(weather.temperature_c) || Math.abs(weather.temperature_c) > 80 ||
                !Number.isFinite(weather.observed_at) || typeof weather.condition !== 'string' || !weather.condition.trim() ||
                weather.condition.length > 80 || weather.observed_at * 1000 <= Date.now() - observationLimit ||
                weather.observed_at * 1000 > Date.now() + 300000) throw new Error('Weather unavailable');
            observedAt = weather.observed_at * 1000;
            displayWeather((typeof place === 'string' && place ? place + ' · ' : '') + weather.temperature_c + '°C · ' + weather.condition);
            failedAttempts = 0;
            nextAttempt = Date.now() + 45 * 60 * 1000;
        } catch {
            // Match the provider cache's ten-minute negative TTL on the first retry.
            failedAttempts = Math.min(failedAttempts + 1, 3);
            nextAttempt = Date.now() + [10, 20, 45][failedAttempts - 1] * 60 * 1000;
            if (!observedAt || observedAt + observationLimit <= Date.now()) {
                observedAt = 0;
                displayWeather('Weather unavailable');
            }
        } finally { clearTimeout(deadline); pending = false; schedule(); }
    };
    desktop.addEventListener('change', loadWeather);
    document.addEventListener('visibilitychange', loadWeather);
    window.addEventListener('pagehide', () => {
        suspended = true;
        clearTimeout(timer);
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) suspended = false;
        loadWeather();
    });
    window.addEventListener('load', loadWeather, { once: true });
    if (drawer) new MutationObserver(loadWeather).observe(drawer, { attributes: true, attributeFilter: ['open'] });
    loadWeather();
}


// Native form validation remains authoritative. Label indicators follow
// disabled/required state, including conditional category fields.
const fieldsOnPage = () => [...document.querySelectorAll('input:not([type=hidden]):not([type=submit]):not([type=button]):not([type=reset]), select, textarea')].filter(control => control.form);
const syncRequiredMarkers = () => {
    const labels = new Map();
    const fields = fieldsOnPage();
    // Index required radio groups once per synchronization, including controls
    // associated via the form attribute. Names are scoped to their form owner.
    const requiredRadioGroups = new Map();
    for (const control of fields) {
        if (control.type !== 'radio' || !control.name || !control.required || control.matches(':disabled')) continue;
        if (!requiredRadioGroups.has(control.form)) requiredRadioGroups.set(control.form, new Set());
        requiredRadioGroups.get(control.form).add(control.name);
    }
    for (const control of fields) {
        const radioRequired = control.type === 'radio' && control.name && requiredRadioGroups.get(control.form)?.has(control.name);
        const required = (control.required || radioRequired) && !control.matches(':disabled') && !control.readOnly;
        for (const label of control.labels || []) {
            labels.set(label, labels.get(label) || required);
        }
    }
    // A label can survive removal or reassociation of its last control.
    // Remove orphaned generated markers as well as markers on optional fields.
    for (const marker of document.querySelectorAll('label .required-marker')) {
        if (!labels.get(marker.closest('label'))) marker.remove();
    }
    for (const [label, required] of labels) {
        let marker = label.querySelector('.required-marker');
        if (required && !marker) {
            marker = document.createElement('span');
            marker.className = 'required-marker';
            marker.setAttribute('aria-hidden', 'true');
            marker.textContent = ' *';
            // Keep the marker beside the label text, not on a separate grid row.
            const labelText = [...label.childNodes].find(node => node.nodeType === Node.TEXT_NODE && node.textContent.trim());
            const textSpan = label.querySelector(':scope > span:not(.required-marker)');
            if (labelText) {
                const caption = document.createElement('span');
                labelText.replaceWith(caption);
                caption.append(labelText, marker);
            } else if (textSpan) textSpan.append(marker);
            else label.prepend(marker);
        } else if (!required) marker?.remove();
    }
};
// Retain server validation feedback until the rejected value actually changes.
const serverRejectedValues = new WeakMap();
const fieldValue = control => {
    if (control.type === 'radio' && control.name && control.form) {
        return JSON.stringify([...control.form.elements].filter(field => field.type === 'radio' && field.name === control.name && !field.matches(':disabled')).map(field => [field.value, field.checked]));
    }
    if (control.type === 'checkbox' || control.type === 'radio') return control.checked;
    if (control.type === 'file') return JSON.stringify([...control.files].map(file => [file.name, file.size, file.lastModified]));
    if (control.multiple && control.tagName === 'SELECT') return JSON.stringify([...control.selectedOptions].map(option => option.value));
    return control.value;
};
const showInvalidField = (control, errorId) => {
    control.setAttribute('aria-invalid', 'true');
    for (const label of control.labels || []) label.classList.add('invalid-field-label');
    if (errorId) {
        serverRejectedValues.set(control, fieldValue(control));
        const ids = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
        ids.add(errorId);
        control.setAttribute('aria-describedby', [...ids].join(' '));
    }
};
// Match the existing server compensation requirements without changing data.
for (const group of document.querySelectorAll('[data-job-pay]')) {
    const controls = [...group.querySelectorAll('select[name="pay_unit"], input[name="pay_min"], input[name="pay_max"]')];
    const minimum = group.querySelector('input[name="pay_min"]');
    const maximum = group.querySelector('input[name="pay_max"]');
    const sync = () => {
        const disclosed = controls.some(control => control.value !== '');
        for (const control of controls) control.required = disclosed;
        if (minimum && maximum) maximum.min = minimum.value !== '' && minimum.validity.valid ? minimum.value : '0';
    };
    group.addEventListener('input', sync);
    group.addEventListener('change', sync);
    syncRestoredForm(controls[0]?.form, sync);
    sync();
}
for (const group of document.querySelectorAll('[data-event-repeat]')) {
    const frequency = group.querySelector('[name="repeat"]');
    const total = group.querySelector('[name="occurrences"]');
    if (!frequency || !total) continue;
    const sync = () => { total.disabled = frequency.value === 'none'; };
    frequency.addEventListener('change', sync);
    syncRestoredForm(frequency.form, sync);
    sync();
}
const eventBatchField = document.querySelector('#event-batch-edit select[name="field"]');
const eventBatchValue = document.querySelector('[data-event-batch-value]');
const syncEventBatchField = () => {
    if (!eventBatchField || !eventBatchValue) return;
    const field = eventBatchField.value;
    eventBatchValue.required = field !== 'event_url';
    eventBatchValue.maxLength = ({title: 140, venue: 180, organizer: 150, event_url: 1024})[field] || 180;
    eventBatchValue.type = field === 'event_url' ? 'url' : 'text';
};
eventBatchField?.addEventListener('change', syncEventBatchField);
if (eventBatchField) syncRestoredForm(eventBatchField.form, syncEventBatchField);
syncEventBatchField();
syncRequiredMarkers();
document.addEventListener('change', syncRequiredMarkers);
let markerFrame;
const formStateObserver = new MutationObserver(records => {
    // Ignore marker/error text mutations; observe newly rendered form controls.
    if (!records.some(record => record.type === 'attributes' || [...record.addedNodes, ...record.removedNodes].some(node => node.nodeType === Node.ELEMENT_NODE && (node.matches('input,select,textarea,label,form,fieldset') || node.querySelector('input,select,textarea,label,form,fieldset'))))) return;
    cancelAnimationFrame(markerFrame);
    markerFrame = requestAnimationFrame(syncRequiredMarkers);
});
formStateObserver.observe(document.body, { subtree: true, childList: true, attributes: true, attributeFilter: ['required', 'disabled', 'readonly', 'form', 'for', 'id', 'name', 'type'] });
// Native errors also have persistent visible text, not just a coloured border.
const nativeErrors = new Map();
let nativeErrorSequence = 0;
const showNativeError = control => {
    let message = nativeErrors.get(control);
    if (!message) {
        message = document.createElement('small');
        message.className = 'native-field-error';
        message.id = 'native-validation-error-' + (++nativeErrorSequence);
        // Keep the error out of the label's accessible name; aria-describedby
        // explicitly associates it with the input instead.
        message.setAttribute('aria-hidden', 'true');
        const label = control.closest('label');
        if (label) label.append(message);
        else (control.closest('.password-input-wrap') || control).insertAdjacentElement('afterend', message);
        nativeErrors.set(control, message);
    }
    message.textContent = control.validationMessage;
    const ids = new Set((control.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    ids.add(message.id);
    control.setAttribute('aria-describedby', [...ids].join(' '));
    showInvalidField(control);
};
// Native validation cannot focus a control hidden in a closed disclosure.
// Reveal ordinary disclosure ancestors before the browser focuses the field;
// never unhide intentionally disabled/hidden conditional UI.
const revealValidationDetails = control => {
    if (control.matches(':disabled') || control.closest('[hidden], [inert]')) return;
    for (let parent = control.parentElement; parent; parent = parent.parentElement) {
        if (parent.tagName === 'DETAILS') parent.open = true;
    }
};
document.addEventListener('invalid', event => {
    const control = event.target;
    if (control.matches('input, select, textarea') && control.form) {
        revealValidationDetails(control);
        showNativeError(control);
    }
}, true);
const validationErrors = document.querySelectorAll('[data-validation-field]');
const validationFields = validationErrors.length ? fieldsOnPage() : [];
for (const error of validationErrors) {
    const name = error.dataset.validationField;
    const [root, ...parts] = name.split('.');
    const bracketName = root + parts.map(part => '[' + part + ']').join('');
    const matches = validationFields.filter(control => !control.matches(':disabled') &&
        (control.name === name || control.name === bracketName || control.dataset.validationAlias === name || (parts.length && control.name === root + '[]')));
    // Shared field names across different forms are ambiguous. Keep those
    // errors in the visible summary instead of marking an unrelated form.
    if (new Set(matches.map(control => control.form)).size === 1) {
        for (const control of matches) showInvalidField(control, error.id);
        // Only link to a field if the error belongs to one unambiguous form.
        // Never move focus on load or change any field value.
        const focusable = matches.filter(control => !control.closest('[hidden], [inert]'));
        if (focusable.length) {
            const jump = document.createElement('button');
            jump.type = 'button';
            jump.className = 'validation-field-jump';
            jump.textContent = 'Go to field';
            jump.setAttribute('aria-label', 'Go to field: ' + error.textContent.trim());
            jump.addEventListener('click', () => {
                for (const control of focusable) {
                    if (control.matches(':disabled') || control.closest('[hidden], [inert]')) continue;
                    revealValidationDetails(control);
                    if (!control.getClientRects().length) continue;
                    control.focus({ preventScroll: true });
                    if (document.activeElement !== control) continue;
                    control.scrollIntoView({ block: 'center', inline: 'nearest' });
                    break;
                }
            });
            error.append(' ', jump);
        }
    }
}
const clearFieldError = (control, force = false) => {
    if (!force && (!control.validity.valid || control.getAttribute('aria-invalid') !== 'true')) return;
    if (!force && serverRejectedValues.has(control) && serverRejectedValues.get(control) === fieldValue(control)) return;
    serverRejectedValues.delete(control);
    control.removeAttribute('aria-invalid');
    const invalid = fieldsOnPage().filter(field => field.getAttribute('aria-invalid') === 'true');
    for (const label of control.labels || []) {
        if (!invalid.some(field => [...(field.labels || [])].includes(label))) label.classList.remove('invalid-field-label');
    }
    const nativeMessage = nativeErrors.get(control);
    nativeMessage?.remove();
    nativeErrors.delete(control);
    const ids = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && !id.startsWith('validation-error-') && id !== nativeMessage?.id);
    if (ids.length) control.setAttribute('aria-describedby', ids.join(' '));
    else control.removeAttribute('aria-describedby');
};
// Reconcile existing feedback only; never introduce new validation errors
// merely because a form was reset, restored or changed by conditional UI.
const reconcileFieldFeedback = control => {
    if (!control.isConnected || !control.form || !control.willValidate) return;
    if (control.validity.valid) {
        if (serverRejectedValues.has(control) && serverRejectedValues.get(control) === fieldValue(control)) {
            // A native constraint may have become valid independently of a
            // server rejection. Remove its obsolete message, not the rejection.
            const message = nativeErrors.get(control);
            if (message) {
                message.remove();
                nativeErrors.delete(control);
                const ids = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== message.id);
                if (ids.length) control.setAttribute('aria-describedby', ids.join(' '));
                else control.removeAttribute('aria-describedby');
            }
        } else {
            clearFieldError(control);
        }
    } else if (nativeErrors.has(control)) {
        const message = nativeErrors.get(control);
        if (message.textContent !== control.validationMessage) message.textContent = control.validationMessage;
    }
};
// Preserve typed event values while preventing invalid date/time combinations.
for (const group of document.querySelectorAll('[data-event-schedule]')) {
    const startDate = group.querySelector('[name="starts_on"]');
    const startTime = group.querySelector('[name="start_time"]');
    const endDate = group.querySelector('[name="ends_on"]');
    const endTime = group.querySelector('[name="end_time"]');
    const start = group.querySelector('[name="starts_at"]');
    const end = group.querySelector('[name="ends_at"]');
    const hint = group.querySelector('[data-event-schedule-hint]');
    const sync = () => {
        if (startDate && startTime && endDate && endTime) {
            endDate.min = startDate.value;
            startTime.required = !!endTime.value;
            endTime.required = !!startTime.value && !!endDate.value;
            const sameDay = !endDate.value || endDate.value === startDate.value;
            endTime.min = sameDay ? startTime.value : '';
            endTime.setCustomValidity(sameDay && startTime.value && endTime.value && endTime.value <= startTime.value
                ? 'End time must be after start time.' : '');
            if (hint) hint.textContent = startTime.value
                ? 'Leave the last date blank for a same-day end time.'
                : 'Leave both times blank for an all-day or time-unknown event.';
            for (const control of [startTime, endDate, endTime]) reconcileFieldFeedback(control);
        } else if (start && end) {
            end.min = start.value;
            end.setCustomValidity(start.value && end.value && end.value <= start.value
                ? 'End time must be after start time.' : '');
            reconcileFieldFeedback(end);
        }
    };
    group.addEventListener('input', sync);
    group.addEventListener('change', sync);
    syncRestoredForm((startDate || start)?.form, sync);
    sync();
}
const clearCorrectedField = event => {
    const control = event.target;
    if (!control.matches('input, select, textarea') || !control.form) return;
    const group = control.type === 'radio' && control.name
        ? [...control.form.elements].filter(field => field.type === 'radio' && field.name === control.name)
        : [control];
    for (const field of group) reconcileFieldFeedback(field);
};
document.addEventListener('input', clearCorrectedField);
document.addEventListener('change', clearCorrectedField);
// Conditional fields can become disabled or be removed without an input event.
// Remove obsolete native feedback, even when its label survives the control.
const clearInactiveNativeErrors = () => {
    for (const [control, message] of nativeErrors) {
        if (control.isConnected && control.form && control.willValidate) continue;
        const labels = [...(control.labels || [])];
        const parentLabel = message.closest('label');
        if (parentLabel) labels.push(parentLabel);
        // Do not erase an independent server rejection merely because a
        // conditional field has temporarily become disabled.
        if (control.isConnected && serverRejectedValues.has(control)) {
            message.remove();
            nativeErrors.delete(control);
            const ids = (control.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== message.id);
            if (ids.length) control.setAttribute('aria-describedby', ids.join(' '));
            else control.removeAttribute('aria-describedby');
        } else {
            clearFieldError(control, true);
        }
        for (const label of labels) {
            if (!fieldsOnPage().some(field => field.getAttribute('aria-invalid') === 'true' && [...(field.labels || [])].includes(label))) label.classList.remove('invalid-field-label');
        }
    }
};
const nativeStateObserver = new MutationObserver(records => {
    if (!nativeErrors.size) return;
    const constraintsChanged = records.some(record => record.type === 'attributes');
    if (constraintsChanged || records.some(record => record.removedNodes.length)) clearInactiveNativeErrors();
    if (constraintsChanged) for (const control of nativeErrors.keys()) reconcileFieldFeedback(control);
});
nativeStateObserver.observe(document.body, { subtree: true, childList: true, attributes: true,
    attributeFilter: ['disabled', 'readonly', 'form', 'type', 'required', 'min', 'max', 'minlength', 'maxlength', 'pattern', 'step', 'multiple'] });
const reconcileRestoredFeedback = form => {
    clearInactiveNativeErrors();
    // Include server-marked controls, but only clear them if their value
    // actually changed and the browser now considers it valid.
    for (const control of document.querySelectorAll('input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]')) {
        if ((!form || control.form === form) && (nativeErrors.has(control) || serverRejectedValues.has(control))) reconcileFieldFeedback(control);
    }
};
window.addEventListener('pageshow', () => setTimeout(() => reconcileRestoredFeedback(), 0));
document.addEventListener('reset', event => {
    const form = event.target;
    setTimeout(() => reconcileRestoredFeedback(form), 0);
});


// Explicit opt-in only. Never request permission on page load or login.
const pushPanel = document.querySelector('[data-push-devices]');
if (pushPanel) {
    const status = pushPanel.querySelector('[data-push-status]');
    const controls = pushPanel.querySelector('[data-push-controls]');
    const buttons = [...controls.querySelectorAll('button')];
    const supported = window.isSecureContext && 'Notification' in window && 'PushManager' in window && 'serviceWorker' in navigator;
    const key = pushPanel.dataset.publicKey;
    class DeviceUpdateUnconfirmed extends Error {}
    const postDevice = async (path, payload) => {
        const controller = new AbortController();
        const deadline = setTimeout(() => controller.abort(), 15000);
        try {
            let response;
            try {
                response = await fetch(path, {
                    method: 'POST', credentials: 'same-origin', redirect: 'error', signal: controller.signal,
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': pushPanel.querySelector('input[name="_token"]').value},
                    body: JSON.stringify(payload)
                });
            } catch {
                throw new DeviceUpdateUnconfirmed();
            }
            if (response.redirected || response.status >= 500) throw new DeviceUpdateUnconfirmed();
            if (!response.ok) throw new Error('Registration request was not accepted.');
        } finally {
            clearTimeout(deadline);
        }
    };
    const waitForWorker = async () => {
        let deadline;
        try {
            return await Promise.race([
                navigator.serviceWorker.ready,
                new Promise((_, reject) => { deadline = setTimeout(() => reject(new Error('Service worker not ready')), 15000); })
            ]);
        } finally {
            clearTimeout(deadline);
        }
    };
    const act = async task => {
        buttons.forEach(button => button.disabled = true);
        try { await task(); } catch (error) {
            status.textContent = error instanceof DeviceUpdateUnconfirmed
                ? 'Device update could not be confirmed. Reload to check your registered devices before trying again.'
                : 'Device registration could not be updated. Check your browser settings or remove an existing registration and retry.';
        } finally { buttons.forEach(button => button.disabled = false); }
    };
    if (!supported) {
        status.textContent = 'This browser does not support device registration. On iPhone, use a supported installed Home Screen app.';
    } else {
        controls.hidden = false;
        status.textContent = key ? 'Registration is optional. Permission is requested only when you choose Register.' : 'New registrations are unavailable. You can still unsubscribe.';
        pushPanel.querySelector('[data-push-register]')?.addEventListener('click', () => act(async () => {
            if (await Notification.requestPermission() !== 'granted') {
                status.textContent = 'Notification permission was not granted.';
                return;
            }
            await navigator.serviceWorker.register('/sw.js', {scope: '/', updateViaCache: 'none'});
            const worker = await waitForWorker();
            const raw = atob(key.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - key.length % 4) % 4));
            const applicationServerKey = Uint8Array.from(raw, character => character.charCodeAt(0));
            let subscription = await worker.pushManager.getSubscription();
            if (subscription) {
                const existingKey = subscription.options?.applicationServerKey;
                const bytes = existingKey ? new Uint8Array(existingKey) : null;
                if (!bytes || bytes.length !== applicationServerKey.length || !bytes.every((byte, index) => byte === applicationServerKey[index])) {
                    status.textContent = 'This browser has a registration using a different or unavailable application key. Choose Unsubscribe this browser, then Register this device again.';
                    return;
                }
            }
            let created = false;
            if (!subscription) {
                subscription = await worker.pushManager.subscribe({userVisibleOnly: true, applicationServerKey});
                created = true;
            }
            try { await postDevice('/account/notifications/devices', subscription.toJSON()); }
            catch (error) {
                // A lost response can follow a committed registration. Retain
                // the local subscription for a deliberate idempotent retry.
                if (created && !(error instanceof DeviceUpdateUnconfirmed)) await subscription.unsubscribe().catch(() => {});
                throw error;
            }
            status.textContent = pushPanel.dataset.deliveryEnabled === '1' ? 'Device registered for generic activity alerts. Reload to see the registered device.' : pushPanel.dataset.privateTest === '1' ? 'Device registered for a private test. Reload to see the test button; ordinary activity push is off.' : 'Device registered. Delivery is not enabled yet. Reload to see the registered device.';
        }));
        pushPanel.querySelector('[data-push-unsubscribe]').addEventListener('click', () => act(async () => {
            const worker = await navigator.serviceWorker.getRegistration('/');
            const subscription = await worker?.pushManager.getSubscription();
            if (subscription) {
                await postDevice('/account/notifications/devices/unsubscribe', {endpoint: subscription.endpoint});
                if (!(await subscription.unsubscribe())) {
                    status.textContent = 'Account registration removed, but browser unsubscribe was not confirmed. Try again or review browser notification permissions.';
                    return;
                }
            }
            status.textContent = 'Browser unsubscribed. Remove any old registration from the account list if needed.';
        }));
    }
}


// Native disclosure remains keyboard-accessible; dismiss it without
// navigating away or clearing an unsent message.
for (const actions of document.querySelectorAll('.chat-actions')) {
    document.addEventListener('click', event => { if (actions.open && !actions.contains(event.target)) actions.open = false; });
    actions.addEventListener('keydown', event => {
        if (event.key === 'Escape' && actions.open) {
            actions.open = false;
            actions.querySelector('summary').focus();
        }
    });
}

// A native file input remains keyboard-accessible through its compact icon.
for (const composer of document.querySelectorAll('.chat-composer')) {
    const files = [...composer.querySelectorAll('input[type=file]')];
    const selected = composer.querySelector('[data-chat-selected-file]');
    const name = composer.querySelector('[data-chat-file-name]');
    const body = composer.querySelector('textarea[name=body]');
    const submissionStatus = composer.querySelector('[data-chat-submission-status]');
    let submitting = false, submissionTimer, cancellationTimer;
    const clearSubmission = (message = '') => {
        clearTimeout(submissionTimer);
        clearTimeout(cancellationTimer);
        submitting = false;
        composer.removeAttribute('aria-busy');
        if (submissionStatus) {
            submissionStatus.textContent = message;
            submissionStatus.hidden = !message;
        }
    };
    // Allow other listeners to cancel the native submit first. Synthetic
    // submit events only exercise the lock, never cause a network upload.
    const enhancedSubmit = event => event.isTrusted && composer.hasAttribute('data-chat-reply') && typeof fetch === 'function';
    composer.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (submitting) {
            event.preventDefault();
            return;
        }
        if (enhancedSubmit(event)) return;
        clearSubmission();
        submitting = true;
        composer.setAttribute('aria-busy', 'true');
        // A later listener may cancel native submission. Check after event
        // dispatch rather than leaving the form locked until navigation.
        cancellationTimer = setTimeout(() => {
            if (event.defaultPrevented) clearSubmission();
        }, 0);
        // A stalled native navigation can leave the current document alive.
        // Never auto-resend or rotate the signed, server-deduplicated token.
        if (composer.querySelector('input[name="submission"]')?.value) {
            submissionTimer = setTimeout(() => clearSubmission(
                'Sending could not be confirmed. Check the conversation before trying again.'
            ), 30000);
        }
    });
    window.addEventListener('submit', async event => {
        if (event.target !== composer || event.defaultPrevented || !enhancedSubmit(event)) return;
        if (submitting) {
            event.preventDefault();
            return;
        }
        event.preventDefault();
        const payload = new FormData(composer);
        const controller = new AbortController();
        clearSubmission();
        submitting = true;
        composer.setAttribute('aria-busy', 'true');
        if (body) body.readOnly = true;
        for (const input of files) input.disabled = true;
        submissionTimer = setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch(composer.action, {
                method: 'POST', body: payload, headers: {'Accept': 'application/json'},
                credentials: 'same-origin', redirect: 'error', signal: controller.signal,
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.sent || typeof result.submission !== 'string') {
                if (response.status === 422 && result?.errors?.submission && typeof result.submission === 'string') {
                    const token = composer.querySelector('input[name="submission"]');
                    if (token) token.value = token.defaultValue = result.submission;
                }
                const error = Object.values(result?.errors || {}).flat()[0];
                clearSubmission(typeof error === 'string' ? error : 'Message could not be sent. Check the conversation before trying again.');
                return;
            }
            // A confirmed send must never leave a submitted form in the
            // browser's Back history. Refresh this history entry in place.
            if (body) {
                body.value = '';
                body.defaultValue = '';
                body.dispatchEvent(new Event('input', {bubbles: true}));
            }
            for (const input of files) input.value = '';
            const token = composer.querySelector('input[name="submission"]');
            if (token) token.value = token.defaultValue = result.submission;
            update();
            clearSubmission();
            window.location.replace(composer.action);
        } catch {
            clearSubmission('Sending could not be confirmed. Check the conversation before trying again.');
        } finally {
            if (body) body.readOnly = false;
            for (const input of files) input.disabled = false;
        }
    });
    const update = () => {
        const file = files.find(input => input.files.length)?.files[0];
        if (selected) selected.hidden = !file;
        if (name) name.textContent = file?.name || '';
        if (body) body.required = !file;
    };
    for (const input of files) input.addEventListener('change', () => {
        if (input.files.length) for (const other of files) if (other !== input) other.value = '';
        update();
    });
    composer.querySelector('[data-chat-clear-file]')?.addEventListener('click', () => {
        for (const input of files) input.value = '';
        update();
    });
    window.addEventListener('pagehide', () => {
        clearTimeout(submissionTimer);
        clearTimeout(cancellationTimer);
    });
    window.addEventListener('pageshow', () => clearSubmission());
    syncRestoredForm(composer, update);
    update();
}
document.addEventListener('submit', event => {
    const prompt = event.target.dataset.confirmAction;
    if (prompt && event.target.dataset.turnstileReplay !== 'true' && !window.confirm(prompt)) event.preventDefault();
});

// Delegation covers existing messages as well as newly fetched chat history.
const chatPhotoDialog = document.querySelector('[data-chat-photo-dialog]');
if (chatPhotoDialog && typeof chatPhotoDialog.showModal === 'function') {
    let photoOpener = null;
    const viewer = photoViewer(chatPhotoDialog.querySelector('[data-chat-photo-preview]'));
    document.addEventListener('click', event => {
        const link = event.target.closest('.chat-photo');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        photoOpener = link;
        viewer.show(link.href, 'Photo attachment');
        const downloadUrl = new URL(link.href);
        downloadUrl.searchParams.delete('inline');
        chatPhotoDialog.querySelector('[data-chat-photo-download]').href = downloadUrl.href;
        chatPhotoDialog.showModal();
        chatPhotoDialog.querySelector('[data-chat-photo-close]').focus({preventScroll: true});
    });
    chatPhotoDialog.querySelector('[data-chat-photo-close]').addEventListener('click', () => chatPhotoDialog.close());
    chatPhotoDialog.addEventListener('click', event => { if (event.target === chatPhotoDialog) chatPhotoDialog.close(); });
    chatPhotoDialog.addEventListener('close', () => { viewer.clear(); photoOpener?.focus({preventScroll: true}); });
}


// Other/Rural fields also work without JavaScript: the server independently
// validates the selected option and resolves exact normalized community names.
for (const form of document.querySelectorAll('[data-other-rural-form]')) {
    const select = form.querySelector('select[name=location], select[name=location_id], select[name=signup_location]');
    const field = form.querySelector('[data-other-rural-field]');
    const input = field?.querySelector('input');
    if (!select || !input) continue;
    const normalize = value => value.trim().replace(/\s+/gu, ' ').toLowerCase();
    const update = (clear = false) => {
        const custom = select.value === 'other-rural';
        field.hidden = !custom;
        input.disabled = !custom;
        input.required = custom;
        if (!custom && clear) input.value = '';
    };
    select.addEventListener('change', () => update(true));
    select.addEventListener('input', () => update());
    form.addEventListener('focusin', () => update());
    window.addEventListener('pageshow', () => {
        update();
        requestAnimationFrame(() => update());
        setTimeout(() => update(), 0);
    });
    const resolveKnown = () => {
        if (select.value !== 'other-rural') return;
        const name = normalize(input.value);
        const matches = [...select.options].filter(option => option.value && option.value !== 'other-rural' && normalize(option.textContent) === name);
        if (matches.length === 1) {
            select.value = matches[0].value;
            select.dispatchEvent(new Event('change', {bubbles: true}));
        } else if (name) {
            input.value = name.replace(/(^|[ .’'\-])\p{L}/gu, letter => letter.toUpperCase());
        }
    };
    input.addEventListener('change', resolveKnown);
    input.addEventListener('blur', resolveKnown);
    update();
}

// Agent application is a separate tab so an unfinished property form stays intact.
for (const section of document.querySelectorAll('[data-sale-agent-profile]')) {
    const form = section.closest('form');
    const transaction = form?.querySelector('select[name="transaction"]');
    if (!transaction) continue;
    const update = () => { section.hidden = transaction.value !== 'sale'; };
    transaction.addEventListener('change', update);
    syncRestoredForm(form, update);
    update();
}

// Selection feedback is advisory only. The existing server-side eligibility,
// version and confirmation checks remain authoritative for every batch action.
for (const form of document.querySelectorAll('form[data-review-selection]')) {
    const feedback = form.querySelector('[data-review-selection-count]');
    const clear = form.querySelector('[data-review-selection-clear]');
    if (!feedback || !clear) continue;
    const selected = () => Array.from(form.elements).filter(el => el instanceof HTMLInputElement && el.type === 'checkbox' && el.name.endsWith('[]'));
    const limit = Number(form.dataset.selectionLimit);
    const action = form.matches('[data-listing-batch]') ? form.querySelector('select[name="status"]') : null;
    const submit = form.querySelector('[data-listing-batch-submit]');
    const update = () => {
        if (action) {
            const boxes = selected();
            const checked = boxes.filter(el => el.checked);
            if (checked.length && !checked.some(el => el.dataset.listingBatchAction === action.value)) {
                action.value = checked[0].dataset.listingBatchAction;
            }
            boxes.forEach(el => {
                if (el.checked && el.dataset.listingBatchAction !== action.value) el.checked = false;
            });
            const hasSelection = boxes.some(el => el.checked);
            boxes.forEach(el => { el.disabled = hasSelection && el.dataset.listingBatchAction !== action.value; });
        }
        const count = selected().filter(el => el.checked).length;
        if (submit) submit.disabled = count === 0 || count > limit;
        feedback.textContent = count + ' of ' + limit + ' selected' + (count > limit ? ' — reduce the selection before submitting.' : '');
        clear.disabled = count === 0;
    };
    clear.hidden = false;
    feedback.hidden = false;
    document.addEventListener('change', event => {
        const target = event.target;
        if (target.form !== form) return;
        if (action && target === action) {
            selected().forEach(el => {
                if (el.dataset.listingBatchAction !== action.value) el.checked = false;
            });
        } else if (action && target.checked && target.dataset.listingBatchAction) {
            action.value = target.dataset.listingBatchAction;
            const panel = form.closest('details');
            if (panel) panel.open = true;
        }
        update();
    });
    clear.addEventListener('click', () => { selected().forEach(el => { el.checked = false; }); update(); });
    window.addEventListener('pageshow', update);
    form.addEventListener('reset', () => setTimeout(update, 0));
    update();
}

// Share only the public record URL supplied by the server, never account or browsing parameters.
for (const root of document.querySelectorAll('[data-content-share]')) {
    const button = root.querySelector('[data-share-action]');
    const feedback = root.querySelector('[data-share-feedback]');
    const fallback = root.querySelector('[data-share-fallback]');
    const input = root.querySelector('[data-share-link]');
    if (!button || !feedback || !fallback || !input) continue;
    root.hidden = false;
    button.addEventListener('click', async () => {
        const url = root.dataset.shareUrl;
        feedback.hidden = true;
        fallback.hidden = true;
        if (typeof navigator.share === 'function') {
            try {
                await navigator.share({ title: document.title, url });
                return;
            } catch (error) {
                if (error.name === 'AbortError') return;
            }
        }
        try {
            await navigator.clipboard.writeText(url);
            feedback.textContent = 'Link copied';
            feedback.hidden = false;
        } catch {
            fallback.hidden = false;
            input.focus();
            input.select();
        }
    });
}

// Native topic/category selects avoid duplicate navigation; the submit remains usable without JS.
for (const control of document.querySelectorAll('[data-quick-filter]')) {
    control.addEventListener('change', () => control.form?.requestSubmit());
}
for (const avatar of document.querySelectorAll('[data-member-avatar-image]')) {
    const fallback = () => { avatar.hidden = true; };
    avatar.addEventListener('error', fallback);
    if (avatar.complete && !avatar.naturalWidth) fallback();
}

for (const form of document.querySelectorAll('[data-moderation-action]')) {
    const action = form.querySelector('select[name="moderation_action"]');
    const password = form.querySelector('[data-moderation-password]');
    if (!action || !password) continue;
    const input = password.querySelector('input');
    const update = () => {
        const required = ['warn', 'suspended', 'banned'].includes(action.value);
        password.hidden = !required;
        input.disabled = !required;
        input.required = required;
        if (!required) input.value = '';
    };
    action.addEventListener('change', update);
    window.addEventListener('pageshow', update);
    update();
}

for (const form of document.querySelectorAll('[data-contact-form]')) {
    const topic = form.querySelector('[name="topic"]');
    const guidance = form.querySelector('[data-contact-guidance]');
    const email = form.parentElement.querySelector('[data-contact-email]');

    topic.addEventListener('change', () => {
        const option = topic.selectedOptions[0];
        if (!option) return;

        guidance.textContent = option.dataset.guidance;
        if (email) {
            const subject = encodeURIComponent(email.dataset.portal + ' — ' + option.textContent);
            email.href = 'mailto:' + email.dataset.address + '?subject=' + subject;
        }
    });
}
