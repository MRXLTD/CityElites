// The admin's own small script: menus, the drawer, dialogs, tabs, the search (Ctrl K),
// times and dates in the admin's own zone. No library behind it.
(() => {
    const root = document.documentElement;
    const all = (sel, from = document) => [...from.querySelectorAll(sel)];
    const on = (type, fn) => document.addEventListener(type, fn);

    // ---- appearance: with the account; "auto" follows the computer ----
    const night = matchMedia('(prefers-color-scheme: dark)');
    const paint = () => { root.dataset.theme = root.dataset.mode === 'auto' ? (night.matches ? 'dark' : 'light') : root.dataset.mode; };
    night.addEventListener('change', paint);

    // ---- drawer, menus, dialogs, notices ----
    on('click', (e) => {
        const t = e.target.closest('[data-drawer],[data-menu],[data-dialog],[data-close],[data-dismiss],[data-toggle]');
        const open = t?.matches('[data-menu]') ? t.closest('.dd-wrap') : null;
        all('.dd-wrap.is-open').forEach((w) => { if (w !== open && !w.contains(e.target)) shut(w); });
        if (!t) {
            if (e.target.matches('.drawer-backdrop')) document.body.classList.remove('has-drawer-open');
            if (e.target.matches('dialog.modal')) e.target.close();
            const row = e.target.closest('tr[data-href]');
            if (row && !e.target.closest('a,button,input,select,label,form') && !getSelection().toString()) location.href = row.dataset.href;
            return;
        }
        if (t.matches('[data-drawer]')) document.body.classList.toggle('has-drawer-open');
        if (open) { const now = open.classList.toggle('is-open'); t.setAttribute('aria-expanded', now); }
        if (t.matches('[data-dialog]')) document.getElementById(t.dataset.dialog)?.showModal();
        if (t.matches('[data-close]')) t.closest('dialog')?.close();
        if (t.matches('[data-dismiss]')) t.closest('.alert')?.remove();
        if (t.matches('[data-toggle]')) { const el = document.getElementById(t.dataset.toggle); el.hidden = !el.hidden; t.setAttribute('aria-expanded', !el.hidden); if (!el.hidden) el.querySelector('input,select,textarea')?.focus(); }
    });
    const shut = (w) => { w.classList.remove('is-open'); w.querySelector('[data-menu]')?.setAttribute('aria-expanded', 'false'); };
    on('keydown', (e) => { if (e.key === 'Escape') { all('.dd-wrap.is-open').forEach(shut); document.body.classList.remove('has-drawer-open'); } });

    // ---- a form that asks first ----
    on('submit', (e) => {
        const ask = e.submitter?.dataset.confirm || e.target.dataset.confirm;
        if (ask && !confirm(ask)) e.preventDefault();
    });

    // ---- tabs inside one page: the open one is in the address, so saving comes back to it ----
    all('[data-tabs]').forEach((bar) => {
        const tabs = all('.tab', bar);
        const key = 'admin-tab:' + location.pathname;
        const show = (name, keep) => {
            const tab = tabs.find((t) => t.dataset.tab === name);
            if (!tab) return false;
            tabs.forEach((t) => { const is = t === tab; t.classList.toggle('is-active', is); t.setAttribute('aria-selected', is); t.tabIndex = is ? 0 : -1; document.getElementById('tab-' + t.dataset.tab)?.classList.toggle('is-active', is); });
            if (keep) { history.replaceState(null, '', '#' + name); try { sessionStorage.setItem(key, name); } catch { /* Private windows. */ } }
            return true;
        };
        tabs.forEach((t, i) => {
            t.addEventListener('click', () => show(t.dataset.tab, true));
            t.addEventListener('keydown', (e) => { const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key]; if (step) { const next = tabs[(i + step + tabs.length) % tabs.length]; next.focus(); show(next.dataset.tab, true); } });
        });
        // What was refused is shown first, then what the address says, then where they were before saving.
        const wrong = document.querySelector('.tab-panel .is-invalid')?.closest('.tab-panel')?.id.slice(4);
        const kept = document.querySelector('[data-flash]') ? sessionStorage.getItem(key) : null;
        [wrong, location.hash.slice(1), kept, tabs[0]?.dataset.tab].some((name) => name && show(name, false));
        addEventListener('hashchange', () => show(location.hash.slice(1), false));
    });

    // ---- hover words of a chart's columns ----
    let tip;
    const say = (e) => {
        const el = e.target.closest?.('[data-tip]');
        tip?.remove(); tip = null;
        if (!el || ['mouseout', 'focusout'].includes(e.type)) return;
        tip = Object.assign(document.createElement('div'), { id: 'tip', textContent: el.dataset.tip });
        document.body.append(tip);
        const r = el.getBoundingClientRect(), w = tip.offsetWidth;
        tip.style.left = Math.max(6, Math.min(innerWidth - w - 6, r.left + r.width / 2 - w / 2)) + 'px';
        tip.style.top = Math.max(6, r.top - tip.offsetHeight - 6) + 'px';
    };
    ['mouseover', 'mouseout', 'focusin', 'focusout'].forEach((type) => on(type, say));

    // ---- search ----
    const palette = document.getElementById('palette');
    if (palette) {
        const input = palette.querySelector('input'), list = palette.querySelector('.palette-results'), empty = palette.querySelector('.palette-empty');
        const pages = JSON.parse(document.getElementById('palette-pages').textContent);
        let found = [], at = 0, timer, asked = 0;
        const draw = () => {
            list.replaceChildren(...found.map((r, i) => {
                const a = document.createElement('a');
                a.className = 'palette-result' + (i === at ? ' is-selected' : ''); a.href = r.url; a.id = 'palette-' + i; a.setAttribute('role', 'option'); a.setAttribute('aria-selected', i === at);
                const icon = document.createElement('span'); icon.className = 'palette-result-icon';
                if (r.photo) { const img = new Image(28, 28); img.src = r.photo; img.alt = ''; img.style.cssText = 'width:28px;height:28px;object-fit:cover;border-radius:6px'; icon.append(img); } else { const s = document.createElement('i'); s.className = 'ti ti-' + r.icon; icon.append(s); }
                const copy = document.createElement('span'); copy.className = 'palette-result-copy';
                const name = document.createElement('span'); name.className = 'palette-result-label'; name.textContent = r.title; copy.append(name);
                if (r.detail) { const d = document.createElement('span'); d.className = 'palette-result-detail'; d.textContent = r.detail; copy.append(d); }
                const group = document.createElement('span'); group.className = 'palette-result-section'; group.textContent = r.group;
                a.append(icon, copy, group);
                return a;
            }));
            empty.hidden = found.length > 0;
            input.setAttribute('aria-activedescendant', found.length ? 'palette-' + at : '');
            list.children[at]?.scrollIntoView({ block: 'nearest' });
        };
        const look = () => {
            const q = input.value.trim(), words = q.toLowerCase();
            const mine = pages.filter((p) => !words || (p.title + ' ' + p.group + ' ' + (p.detail || '')).toLowerCase().includes(words));
            found = mine; at = 0; draw();
            clearTimeout(timer);
            if (q.length < 2) return;
            const turn = ++asked;
            timer = setTimeout(() => fetch(palette.dataset.search + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' } }).then((r) => r.json()).then((rows) => { if (turn === asked) { const rules = mine.filter((p) => p.group === 'Settings'); found = [...mine.filter((p) => p.group !== 'Settings'), ...rows, ...rules]; draw(); } }).catch(() => {}), 180);
        };
        const toggle = (open) => { document.body.classList.toggle('has-palette-open', open); if (open) { input.value = ''; look(); input.focus(); } };
        on('click', (e) => { if (e.target.closest('[data-palette]')) toggle(true); else if (e.target === palette || e.target.closest('.palette-esc')) toggle(false); });
        on('keydown', (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); toggle(!document.body.classList.contains('has-palette-open')); return; }
            if (!document.body.classList.contains('has-palette-open')) return;
            if (e.key === 'Escape') toggle(false);
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + found.length) % (found.length || 1); draw(); }
            if (e.key === 'Enter' && found[at]) { e.preventDefault(); location.href = found[at].url; }
        });
        input.addEventListener('input', look);
    }

    // ---- a city out of the list ----
    all('[data-city-search]').forEach((box) => {
        const input = box.querySelector('input[type=text]'), hidden = box.querySelector('input[type=hidden]'), menu = box.querySelector('.dd-menu'), submit = box.closest('form').querySelector('[data-needs-city]');
        let timer;
        input.addEventListener('input', () => {
            clearTimeout(timer); hidden.value = ''; submit.disabled = true;
            const q = input.value.trim();
            if (q.length < 2) return box.classList.remove('is-open');
            timer = setTimeout(() => fetch(box.dataset.citySearch + '?q=' + encodeURIComponent(q)).then((r) => r.json()).then((cities) => {
                menu.replaceChildren(...cities.map((c) => {
                    const b = document.createElement('button');
                    b.type = 'button'; b.className = 'dd-menu-item full'; b.textContent = c.name + ', ' + c.country;
                    b.addEventListener('click', () => { input.value = b.textContent; hidden.value = c.id; submit.disabled = false; box.classList.remove('is-open'); });
                    return b;
                }));
                box.classList.toggle('is-open', cities.length > 0);
            }), 250);
        });
    });

    // ---- rows to add and take away ----
    all('[data-rows]').forEach((box) => {
        const form = box.closest('form');
        let n = box.children.length;
        form.querySelector('[data-add-row]')?.addEventListener('click', () => {
            const row = form.querySelector('template').content.cloneNode(true);
            all('[name]', row).forEach((el) => { el.name = el.name.replace('__', n); });
            box.append(row); n += 1; box.lastElementChild.querySelector('input')?.focus();
        });
        box.addEventListener('click', (e) => e.target.closest('[data-remove-row]')?.closest('[data-row]').remove());
    });

    // ---- times are stored in UTC: shown in the admin's own zone, which goes with forms that take a time ----
    const parts = { day: '2-digit', month: '2-digit', year: 'numeric' };
    const whole = new Intl.DateTimeFormat('en-GB', { ...parts, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }), day = new Intl.DateTimeFormat('en-GB', parts);
    all('[data-local][datetime]').forEach((el) => {
        const d = new Date(el.getAttribute('datetime'));
        if (!isNaN(d)) el.textContent = (el.hasAttribute('data-day') ? day : whole).format(d).replace(',', '').replace(/\//g, '.');
    });
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
    all('[data-local-time-form] input[name="tz"]').forEach((el) => { el.value = zone; });

    // ---- a date is typed as dd.mm.yyyy and a time as hh:mm, whatever the computer's own way; a calendar or a clock of ours
    // opens with it and leaves the keyboard to the field (the browser's own takes it: user decision 2026-12-31) ----
    const two = (n) => String(n).padStart(2, '0');
    const picker = (field, draw) => {
        const box = document.createElement('div');
        box.className = 'picker'; box.hidden = true; box.setAttribute('aria-hidden', 'true');
        field.after(box);
        const close = () => { box.hidden = true; };
        const open = () => {
            box.hidden = false; draw(box, close);
            const at = field.getBoundingClientRect(), high = box.offsetHeight;
            box.style.top = `${at.bottom + high + 12 > innerHeight && at.top > high + 12 ? at.top - high - 6 : at.bottom + 6}px`;
            box.style.left = `${Math.max(6, Math.min(at.left, innerWidth - box.offsetWidth - 6))}px`;
        };
        box.addEventListener('pointerdown', (e) => e.preventDefault());
        box.addEventListener('mousedown', (e) => e.preventDefault());
        field.addEventListener('click', open);
        field.addEventListener('keyup', (e) => { if (e.key === 'Tab' || e.key === 'ArrowDown') open(); });
        field.addEventListener('keydown', (e) => { if (!box.hidden && (e.key === 'Escape' || e.key === 'Enter')) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); } close(); } });
        field.addEventListener('blur', close);
        addEventListener('scroll', (e) => { if (!box.contains(e.target)) close(); }, true);
        return (whole = false) => { if (whole) close(); else if (!box.hidden) draw(box, close); };
    };
    const cell = (text, on, off, pick) => {
        const b = document.createElement('button');
        Object.assign(b, { type: 'button', textContent: text, tabIndex: -1, disabled: off, className: on ? 'on' : '' });
        b.addEventListener('click', pick);
        return b;
    };
    const grid = (columns, cells) => { const g = document.createElement('div'); g.className = 'picker-grid'; g.style.setProperty('--of', columns); g.append(...cells); return g; };
    all('input[type="date"]').forEach((iso) => {
        const typed = document.createElement('input');
        const shown = (v) => (v ? v.split('-').reverse().join('.') : '');
        const read = (v) => {
            const m = /^(\d{1,2})\D(\d{1,2})\D(\d{4})$/.exec(v.trim());
            if (!m) return '';
            const text = `${m[3]}-${two(m[2])}-${two(m[1])}`, d = new Date(text + 'T00:00:00Z');
            return !isNaN(d) && d.toISOString().slice(0, 10) === text ? text : '';
        };
        const { min, max } = iso, off = (from, to) => (min !== '' && to < min) || (max !== '' && from > max);
        Object.assign(typed, { type: 'text', inputMode: 'numeric', autocomplete: 'off', placeholder: 'dd.mm.yyyy', className: iso.className, required: iso.required, disabled: iso.disabled, id: iso.id, value: shown(iso.value) });
        iso.removeAttribute('id'); iso.required = false; iso.type = 'hidden'; iso.className = '';
        iso.before(typed);
        const check = () => { typed.setCustomValidity(typed.value && (!iso.value || off(iso.value, iso.value)) ? 'Please enter a date as dd.mm.yyyy.' : ''); };
        let month = '', years = false;
        const redraw = picker(typed, (box, close) => {
            const now = new Date(), today = `${now.getFullYear()}-${two(now.getMonth() + 1)}-${two(now.getDate())}`;
            if (!month) { month = (iso.value || (off(today, today) ? min || max : today)).slice(0, 7); years = !iso.value && typed.id === 'born_on'; }
            const y = Number(month.slice(0, 4)), m = Number(month.slice(5)), again = () => draw(box, close);
            const to = (year, mon) => { const d = new Date(Date.UTC(year, mon - 1, 1)); month = d.toISOString().slice(0, 7); again(); };
            if (years) {
                const last = max ? Number(max.slice(0, 4)) : now.getFullYear() + (typed.id === 'born_on' ? 0 : 5), first = min ? Number(min.slice(0, 4)) : last - 90;
                box.replaceChildren(grid(4, Array.from({ length: last - first + 1 }, (_, i) => cell(last - i, last - i === y, false, () => { years = false; to(last - i, m); }))));
                return;
            }
            const head = document.createElement('div'); head.className = 'picker-head';
            const go = (by, icon) => { const b = cell('', false, false, () => to(y, m + by)); b.innerHTML = `<i class="ti ti-chevron-${icon}" aria-hidden="true"></i>`; return b; };
            head.append(go(-1, 'left'), cell(`${two(m)}.${y}`, false, false, () => { years = true; again(); }), go(1, 'right'));
            const names = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].map((d) => { const s = document.createElement('small'); s.textContent = d; return s; });
            const gap = Array.from({ length: (new Date(Date.UTC(y, m - 1, 1)).getUTCDay() + 6) % 7 }, () => document.createElement('span'));
            const days = Array.from({ length: new Date(Date.UTC(y, m, 0)).getUTCDate() }, (_, i) => {
                const d = `${month}-${two(i + 1)}`;
                return cell(i + 1, d === iso.value, off(d, d), () => { iso.value = d; typed.value = shown(d); check(); iso.dispatchEvent(new Event('change', { bubbles: true })); close(); });
            });
            box.replaceChildren(head, grid(7, [...names, ...gap, ...days]));
        });
        const draw = () => redraw();
        typed.addEventListener('click', () => { if (iso.value) { month = iso.value.slice(0, 7); years = false; } redraw(); });
        typed.addEventListener('input', () => { iso.value = read(typed.value); check(); if (iso.value) { month = iso.value.slice(0, 7); years = false; } iso.dispatchEvent(new Event('change', { bubbles: true })); redraw(iso.value !== ''); });
    });
    all('input[type="time"]').forEach((el) => {
        const { value } = el;
        el.type = 'text'; el.value = value.slice(0, 5); el.inputMode = 'numeric'; el.autocomplete = 'off'; el.placeholder = 'hh:mm'; el.pattern = '([01]?[0-9]|2[0-3]):[0-5][0-9]'; el.title = 'hh:mm';
        const redraw = picker(el, (box, close) => {
            const [h = '', m = ''] = /^\d\d:\d\d$/.test(el.value) ? el.value.split(':') : [];
            const set = (v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); };
            box.replaceChildren(
                grid(6, Array.from({ length: 24 }, (_, i) => cell(two(i), two(i) === h, false, () => { set(`${two(i)}:${m || '00'}`); redraw(); }))),
                grid(6, Array.from({ length: 12 }, (_, i) => cell(':' + two(i * 5), two(i * 5) === m, false, () => { set(`${h || '12'}:${two(i * 5)}`); close(); }))),
            );
        });
        el.addEventListener('input', () => { if (/^\d{4}$/.test(el.value)) el.value = `${el.value.slice(0, 2)}:${el.value.slice(2)}`; redraw(/^\d\d:\d\d$/.test(el.value)); });
        el.addEventListener('blur', () => { const d = /^(\d{1,2})(?::(\d\d))?$/.exec(el.value.trim()); if (d) el.value = `${two(d[1])}:${d[2] ?? '00'}`; });
    });

    // ---- Texts: where the one that is being written appears, in the app and on the website ----
    const seen = document.querySelector('[data-text-seen]');
    if (seen) {
        const part = (name) => seen.querySelector(`[data-seen-${name}]`), names = JSON.parse(seen.dataset.views), home = seen.parentElement;
        const rows = all('[data-text]'), wide = matchMedia('(min-width:1100px)');
        let on = null, view = null, at = 0, places = {};
        const show = (what, there) => { what.hidden = !there; };
        const draw = () => {
            const of = Object.keys(places.pictures ?? {}), kind = of.includes(view) ? view : of[0], list = places.pictures?.[kind] ?? [], one = list[at] ?? list[0];
            const email = !one && places.email;
            const tabs = part('views');
            tabs.replaceChildren(...of.map((v) => Object.assign(document.createElement('button'), { type: 'button', className: 'tab' + (v === kind ? ' is-active' : ''), textContent: names[v], ariaPressed: String(v === kind), onclick: () => { view = v; at = 0; draw(); } })));
            show(tabs, of.length > 0); show(part('frame'), !!one); show(part('open'), !!one); show(part('more'), list.length > 1); show(part('email'), !!email);
            if (email && part('email').src !== email.url) part('email').src = email.url;
            part('caption').textContent = email ? `In the email “${email.name}”` : !one ? 'No picture of this one: it shows only for a moment, or rarely.' : one.box === null ? `${one.caption}. The text itself shows only in some cases; this is its page.` : one.caption + (one.spoken ? '. Read aloud to people who can’t see the screen.' : '');
            if (!one) return;
            part('open').href = one.url;
            part('count').textContent = `${Math.min(at, list.length - 1) + 1} of ${list.length}`;
            const frame = part('frame'), page = part('page'), room = part('caption').clientWidth, phone = one.width < 600;
            // As much of the screen as there is room for, around the text and large enough to read.
            const w = phone ? Math.min(room, 330) : room, h = phone ? Math.min(w * one.height / one.width, Math.max(360, innerHeight - 300)) : Math.min(430, room * 0.9);
            const box = one.box ?? [0, 0, one.width, one.height];
            const scale = phone ? w / one.width : Math.min(1, Math.max(w / one.width, h / one.height, Math.min(w * 0.85 / box[2], 0.85)));
            const middle = (start, size, whole, seenSize) => Math.min(0, Math.max(seenSize - whole * scale, seenSize / 2 - (start + size / 2) * scale));
            Object.assign(frame.style, { width: `${w}px`, height: `${h}px` });
            Object.assign(page.style, { width: `${one.width * scale}px`, height: `${one.height * scale}px`, transform: `translate(${middle(box[0], box[2], one.width, w)}px, ${middle(box[1], box[3], one.height, h)}px)` });
            part('picture').src = one.url;
            const mark = part('box'), left = Math.max(2, box[0] - 5), top = Math.max(2, box[1] - 4);
            show(mark, one.box !== null);
            Object.assign(mark.style, { left: `${left * scale}px`, top: `${top * scale}px`, width: `${(Math.min(one.width - 2, box[0] + box[2] + 5) - left) * scale}px`, height: `${(Math.min(one.height - 2, box[1] + box[3] + 4) - top) * scale}px` });
        };
        const choose = (row) => {
            if (row === on) return;
            on?.classList.remove('is-on'); on = row; on.classList.add('is-on');
            places = JSON.parse(row.dataset.text); at = 0;
            // Without room beside the texts it opens below the one it is about.
            (wide.matches ? home : row).append(seen);
            draw();
        };
        rows.forEach((row) => ['focusin', 'click'].forEach((what) => row.addEventListener(what, (e) => { if (!seen.contains(e.target)) choose(row); })));
        all('[data-seen-step]').forEach((b) => b.addEventListener('click', () => { const n = on ? Object.values(places.pictures)[Math.max(0, Object.keys(places.pictures).indexOf(view))].length : 1; at = (at + Number(b.dataset.seenStep) + n) % n; draw(); }));
        wide.addEventListener('change', () => { (wide.matches || !on ? home : on).append(seen); if (on) draw(); });
        addEventListener('resize', () => { if (on) draw(); });
        if (wide.matches) choose(rows.find((r) => Object.keys(JSON.parse(r.dataset.text).pictures).length) ?? rows[0]);
    }

    // ---- Texts: Google's translation into the field; it is saved only with the rest of the page ----
    all('[data-google]').forEach((b) => b.addEventListener('click', async () => {
        const form = b.closest('form'), to = document.getElementById('t-' + b.dataset.google), row = b.closest('.text-field');
        row.parentElement.querySelector(`[data-said="${b.dataset.google}"]`)?.remove();
        const say = (words) => row.insertAdjacentElement('afterend', Object.assign(document.createElement('div'), { className: 'field-error', textContent: words })).setAttribute('data-said', b.dataset.google);
        b.setAttribute('aria-busy', 'true');
        try {
            const answer = await fetch(form.dataset.translate, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name=_token]').value }, body: JSON.stringify({ language: form.querySelector('[name=language]').value, field: b.dataset.google }) });
            const said = await answer.json();
            if (!answer.ok) return say(said.message ?? 'That did not work. Try again.');
            to.focus(); to.select();
            // As if typed, so that Ctrl Z brings back what stood there.
            if (!document.execCommand('insertText', false, said.text)) { to.value = said.text; to.dispatchEvent(new Event('input', { bubbles: true })); }
            if (said.problem) say(said.problem);
        } catch { say('That did not work. Try again.'); } finally { b.removeAttribute('aria-busy'); }
    }));

    // Changelog: a link to a version opens it.
    const version = () => { const v = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1))); if (v && v.matches('.versions details')) { v.open = true; v.scrollIntoView(); } };
    addEventListener('hashchange', version);
    // The one above closes as another opens: what was clicked stays under the pointer.
    all('.versions summary').forEach((el) => el.addEventListener('click', () => {
        const at = el.getBoundingClientRect().top;
        requestAnimationFrame(() => scrollBy(0, el.getBoundingClientRect().top - at));
    }));
    version();
})();
