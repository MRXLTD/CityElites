// Generates the app's mockups in the Rawtracks design language.
// Run: node design/rawtracks/build.mjs   (output: design/rawtracks/mockups/*.html)
// The name and mail domain come from the Laravel .env (APP_NAME, APP_URL).
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
const here = dirname(fileURLToPath(import.meta.url));
const out = join(here, 'mockups');
mkdirSync(out, { recursive: true });

const env = Object.fromEntries(readFileSync(join(here, '../../.env'), 'utf8').split('\n')
  .map((l) => l.match(/^([A-Z0-9_]+)=(.*)$/)).filter(Boolean)
  .map(([, k, v]) => [k, v.trim().replace(/^(["'])(.*)\1$/, '$2')]));
const NAME = env.APP_NAME ?? '';
const DOMAIN = (env.APP_URL ?? '').replace(/^[a-z]+:\/\//, '').replace(/[/:].*$/, '').replace(/^www\./, '');
// Same split as the app's wordmarkParts(): at the last space, else the last capital.
const split = (() => { const sp = NAME.lastIndexOf(' '); if (sp > 0) return [NAME.slice(0, sp).replace(/\s+/g, ''), NAME.slice(sp + 1)];
  const c = NAME.search(/[A-Z][^A-Z]*$/); return c > 0 ? [NAME.slice(0, c), NAME.slice(c)] : [NAME, '']; })();
const esc = (v) => v.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');

const logo = `<a class="logo" href="#">${esc(split[0])}<b>${esc(split[1])}</b></a>`;
const navCreator = (on) => ['Discover', 'Bookings', 'Inbox', 'Pass', 'Me'].map(n => `<a href="#"${n === on ? ' class="on"' : ''}>${n}</a>`).join('');
const navBrand = (on) => ['Desk', 'Invitations', 'Requests', 'Inbox', 'Scan'].map(n => `<a href="#"${n === on ? ' class="on"' : ''}>${n}</a>`).join('');

const header = (nav, who = 'MD', cls = '') => `
<header class="hdr ${cls}">${logo}<nav class="nav">${nav}</nav>
  <div class="hdr-right"><span class="avatar">${who}</span><span class="burger"></span></div></header>`;

const tabbar = (items, on) => `<nav class="tabbar">${items.map(([n, dot]) => `<a href="#"${n === on ? ' class="on"' : ''}>${n}${dot ? '<i></i>' : ''}</a>`).join('')}</nav>`;
const creatorTabs = (on) => tabbar([['Discover'], ['Bookings'], ['Inbox', 1], ['Pass'], ['Me']], on);
const brandTabs = (on) => tabbar([['Desk'], ['Invites'], ['Requests', 1], ['Inbox'], ['Scan']], on);

const footer = `
<footer class="ftr"><div class="wrap">
  <div class="cols">${logo}
    <div><h5>hello@${esc(DOMAIN)} <span class="accent">↗</span></h5><p>Questions about a booking, a payout or your account.</p></div>
    <div><h5>brands@${esc(DOMAIN)} <span class="accent">↗</span></h5><p>List a venue, run an invitation, get verified creators.</p></div>
    <div><h5>creators@${esc(DOMAIN)} <span class="accent">↗</span></h5><p>Membership, tiers and experiences by invitation.</p></div></div>
  <div class="soc"><span>x</span><span>Instagram</span><span>TikTok</span><span>LinkedIn</span></div>
</div><div class="bar">© 2026 ${esc(NAME)} — Collaborations for verified creators &amp; selective venues.</div></footer>`;

const sidetabs = `<div class="sidetabs"><a href="#">?</a><a class="w" href="#">↑</a></div>`;

// pseudo-QR: deterministic modules + 3 finder squares
const qrSvg = (() => { const n = 25; let r = 7, m = ''; const fin = (x, y) => `<rect x="${x}" y="${y}" width="7" height="7"/><rect x="${x+1}" y="${y+1}" width="5" height="5" fill="#fff"/><rect x="${x+2}" y="${y+2}" width="3" height="3"/>`;
  for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) { const inF = (x < 8 && y < 8) || (x > n - 9 && y < 8) || (x < 8 && y > n - 9); r = (r * 1103515245 + 12345) & 0x7fffffff; if (!inF && (r >> 8) % 100 < 48) m += `<rect x="${x}" y="${y}" width="1" height="1"/>`; }
  return `<svg viewBox="0 0 ${n} ${n}" width="100%" height="100%" shape-rendering="crispEdges" fill="#000">${m}${fin(0,0)}${fin(n-7,0)}${fin(0,n-7)}</svg>`; })();
const page = (title, body) => `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>${title} — ${esc(NAME)}</title>
<link rel="stylesheet" href="../collabhub.css"></head><body>${body}</body></html>`;

const invites = [
  ['a', 'Tasting menu & rooftop content night', 'Atelier Riga', 'comped + €150', 'Review', 'Nov 28', 1],
  ['b', 'Spa weekend — launch of the winter ritual', 'Nordic Bath House', 'comped', 'Advertisement', 'Dec 02 – Dec 14', 0],
  ['c', 'Cocktail masterclass with the head bartender', 'Parallel Bar', 'cash €300', 'Review', 'Dec 05', 0],
  ['d', 'Chef\'s table: seven courses, one evening', 'Kalku Dining', 'comped + €200', 'Advertisement', 'Dec 09', 1],
  ['e', 'Sunrise yoga & brunch at the lake', 'Villa Ezera', 'comped', 'Review', 'Dec 13 – Jan 11', 0],
  ['f', 'New collection preview, private showroom', 'Maison Verde', 'cash €450', 'Advertisement', 'Dec 16', 0],
];
const card = ([k, t, brand, pay, type, date, hot]) => `
<a class="card" href="#"><div class="ph ${k}" style="aspect-ratio:7/10"><span class="badge${hot ? ' solid' : ''}">${hot ? 'Last 2 spots' : pay}</span></div>
<h3>${t}</h3><div class="meta"><span class="tag">#${type.toLowerCase()}</span><span>${date}</span></div><div class="meta muted" style="margin-top:4px">${brand}</div></a>`;

/* 01 — Landing */
writeFileSync(join(out, '01-landing.html'), page('Home', `
${header(`<a href="#">How it works</a><a href="#">Experiences</a><a href="#">Members</a><a href="#">Venues</a><a href="#">Join</a>`, 'IN', 'overlay')}
<section class="hero"><div class="ph a"></div><div class="shade"></div>
  <div class="in wrap wide"><div class="sticker" style="position:relative;display:inline-block;margin-bottom:34px">By invitation</div>
  <h1 class="giant">Collabs worth<br>showing up for.</h1>
  <p style="max-width:430px;margin:36px 0 38px;font-size:17px">Selective venues invite verified creators to comped experiences, cash deals or both. Scan in on the night, rate each other, build your standing.</p>
  <a class="btn solid" href="#">Request to join</a>&nbsp;&nbsp;<a class="btn" href="#">I run a venue</a></div></section>
<div class="marquee"><span>Comped experiences</span><span>Cash via escrow</span><span>QR check-in</span><span>Verified creators</span><span>Creators never pay</span><span>Comped experiences</span><span>Cash via escrow</span></div>
<section class="section"><div class="wrap">
  <div class="grid g3 stack" style="gap:60px 40px">
    <div class="stat"><b>01</b><h3>Apply</h3><p>Browse invitations that match your reach and niche. Ineligible? You'll know before you ask.</p></div>
    <div class="stat"><b>02</b><h3>Agree a date</h3><p>Chat opens once the venue accepts. One message each while a request is pending — make it count.</p></div>
    <div class="stat"><b>03</b><h3>Show up, scan, rate</h3><p>The venue scans your pass on site. Both sides rate each other, blind, afterwards.</p></div></div></div></section>
<section class="section" style="padding-top:0"><div class="wrap wide"><div style="display:flex;justify-content:space-between;align-items:end;margin-bottom:44px"><h2 style="margin:0">Open invitations</h2><a class="link-arrow hide-m" href="#">View all</a></div>
  <div class="grid g3" style="grid-template-columns:repeat(4,1fr)">${invites.slice(0, 4).map(card).join('')}</div></div></section>
${footer}`));

/* 02 — Discover */
writeFileSync(join(out, '02-discover.html'), page('Discover', `
${header(navCreator('Discover'))}${sidetabs}
<div class="wrap wide"><div class="crumbs">Home <span>Discover</span></div>
  <div style="display:flex;justify-content:space-between;align-items:end;gap:20px;flex-wrap:wrap;margin-bottom:34px"><h2 style="margin:0">Discover</h2>
  <div class="muted">34 invitations · 12 you're eligible for</div></div>
  <div class="seg"><a class="on">Eligible<i>12</i></a><a>Ineligible</a><a>All</a><a style="margin-left:auto">Near me</a><a>Newest</a><a>Oldest</a></div>
  <div class="chips hide-m" style="margin-bottom:46px"><span class="chip on">Dining</span><span class="chip">Cocktails</span><span class="chip">Wellness</span><span class="chip">Fashion</span><span class="chip">Hotels</span><span class="chip">Nightlife</span><span class="chip">Travel</span></div>
  <div class="grid g3">${invites.map(card).join('')}</div></div>
${footer}${creatorTabs('Discover')}`));

/* 03 — Invitation detail */
writeFileSync(join(out, '03-invitation.html'), page('Invitation', `
${header(navCreator('Discover'))}${sidetabs}
<section class="pagehero" style="height:460px"><div class="ph c"></div><div class="shade"></div>
  <div class="wrap wide" style="position:relative;z-index:2;width:100%"><div class="eyebrow accent" style="margin-bottom:18px">Atelier Riga · Review</div><h1 style="margin:0;max-width:760px">Tasting menu &amp; rooftop content night</h1></div></section>
<div class="wrap section" style="padding-top:60px"><div class="grid split g2" style="grid-template-columns:1.5fr 1fr;gap:80px">
  <div><h4 class="accent">The brief</h4><p style="font-size:17px">An eight-course tasting menu on the rooftop at golden hour. We'd love honest, creative coverage of the evening — you decide the angle, we only ask that the venue tag is visible.</p>
    <hr class="rule" style="margin:36px 0"><h4>Choose a date</h4>
    <div class="chips" style="margin:18px 0 36px"><span class="chip on">Fri 28 Nov</span><span class="chip">Sat 29 Nov</span><span class="chip">Fri 5 Dec</span></div>
    <h4>Location</h4><div class="chips" style="margin-top:18px"><span class="chip on">Old Town, Riga</span><span class="chip">Jūrmala</span></div></div>
  <aside><div class="panel"><dl class="kv"><dt>Payment</dt><dd>Comped + €150</dd><dt>Type</dt><dd>Review</dd><dt>Reach</dt><dd>5,000+ on Instagram</dd><dt>Guests</dt><dd>+1</dd><dt>Spots left</dt><dd class="accent">2 of 6</dd></dl>
    <hr class="rule" style="margin:28px 0"><p class="muted" style="font-size:14px">You meet the requirements. Creators never pay to apply.</p>
    <a class="btn solid block" href="#">Request this</a></div></aside></div></div>
${footer}${creatorTabs('Discover')}`));

/* 04 — Booking + pass */
writeFileSync(join(out, '04-booking-pass.html'), page('Booking', `
${header(navCreator('Pass'))}${sidetabs}
<div class="wrap"><div class="crumbs">Bookings <span>Atelier Riga</span></div>
<div class="grid split g2" style="grid-template-columns:1fr 1fr;gap:80px;align-items:start" >
  <div><div class="pill on" style="display:inline-block;margin-bottom:22px">Confirmed</div><h2>Tasting menu &amp; rooftop content night</h2>
    <p class="muted" style="font-size:17px">Friday 28 November · 19:30 · Old Town, Riga</p>
    <hr class="rule" style="margin:34px 0"><dl class="kv"><dt>Deal</dt><dd>Comped + €150 via escrow</dd><dt>Type</dt><dd>Review — creative control</dd><dt>Guests</dt><dd>You +1</dd><dt>Next</dt><dd class="accent">Show this pass on arrival</dd></dl>
    <div style="margin-top:40px;display:flex;gap:14px;flex-wrap:wrap"><a class="btn" href="#">Open chat</a><a class="btn danger" href="#">Cancel booking</a></div></div>
  <div class="panel" style="text-align:center;padding:48px 32px"><div class="eyebrow accent" style="margin-bottom:26px">Your pass · valid for 10 min</div>
    <div class="qr" style="margin:0 auto 30px">${qrSvg}</div><div class="pin">4 8 2 7</div><p class="muted" style="margin:18px 0 0;font-size:14px">The venue can scan the code or enter the PIN.</p></div></div></div>
${footer}${creatorTabs('Pass')}`));

/* 05 — Inbox thread */
const rows = [['a', 'Atelier Riga', 'Lovely — Friday works. We\'ll seat you at 19:30.', '2m', 1], ['b', 'Nordic Bath House', 'Your request is awaiting a decision.', '1h', 0], ['c', 'Parallel Bar', 'Booking closed after completion.', '3d', 0], ['d', 'Kalku Dining', 'Content approved. Thank you!', '6d', 0]];
writeFileSync(join(out, '05-inbox.html'), page('Inbox', `
${header(navCreator('Inbox'))}${sidetabs}
<div class="wrap wide"><div class="crumbs">Home <span>Inbox</span></div>
<div class="grid split" style="grid-template-columns:380px 1fr;gap:60px;align-items:start">
  <div class="hide-m">${rows.map(([k, n, m, t, u]) => `<div class="row"><div class="ph ${k} th" style="border-radius:50%"></div><div class="grow"><h4>${n}</h4><div class="muted" style="font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${m}</div></div><div style="text-align:right"><div class="muted" style="font-size:12px">${t}</div>${u ? '<span class="pill on" style="display:inline-block;margin-top:6px">1</span>' : ''}</div></div>`).join('')}</div>
  <div><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:30px;padding-bottom:24px;border-bottom:1px solid var(--line)"><div><h3 style="margin:0 0 4px">Atelier Riga</h3><div class="muted">Tasting menu &amp; rooftop content night · Fri 28 Nov</div></div><span class="pill dot">Confirmed</span></div>
  <div class="thread">
    <div class="event"><b>Request accepted</b>Atelier Riga accepted your request</div>
    <div class="msg">Welcome! Would Friday 28th at 19:30 suit you?<small>Atelier Riga · 14:02</small></div>
    <div class="msg me">Friday is perfect. Can I bring a photographer as my +1?<small>You · 14:05 · Seen</small></div>
    <div class="msg">Lovely — Friday works. We'll seat you at 19:30.<small>Atelier Riga · 14:11</small></div>
    <div class="event"><b>Booking confirmed</b>Fri 28 Nov · Pass ready on the day</div></div>
  <div class="composer"><input placeholder="Write a message"><a class="btn ghost" href="#">Send</a></div></div></div></div>
${footer}${creatorTabs('Inbox')}`));

/* 06 — Brand desk */
writeFileSync(join(out, '06-brand-desk.html'), page('Desk', `
${header(navBrand('Desk'), 'AR')}${sidetabs}
<div class="wrap wide"><div class="crumbs">Atelier Riga <span>Desk</span></div>
  <div style="display:flex;justify-content:space-between;align-items:end;margin-bottom:50px;flex-wrap:wrap;gap:24px"><h2 style="margin:0">Good evening, Atelier.</h2><a class="btn solid" href="#">New invitation</a></div>
  <div class="grid g4" style="gap:30px;margin-bottom:80px"><div class="stat"><b>6</b><span class="muted">Live invitations</span></div><div class="stat"><b>4</b><span class="muted">Requests waiting</span></div><div class="stat"><b>2</b><span class="muted">Arrivals today</span></div><div class="stat"><b>96<em>%</em></b><span class="muted">Show-up rate</span></div></div>
  <div class="grid split g2" style="grid-template-columns:1fr 1fr;gap:70px;align-items:start">
    <div><h3 style="margin-bottom:24px">Today's arrivals</h3>
      <div class="row"><div class="ph a th" style="border-radius:50%"></div><div class="grow"><h4>Mattea Dega</h4><div class="muted">@matteadega · 48k · 19:30</div></div><span class="pill on">Scan</span></div>
      <div class="row"><div class="ph e th" style="border-radius:50%"></div><div class="grow"><h4>Jason Lee</h4><div class="muted">@jasonlee · 22k · 20:00</div></div><span class="pill on">Scan</span></div>
      <a class="btn" href="#" style="margin-top:30px">Open scanner</a></div>
    <div><h3 style="margin-bottom:24px">Requests</h3>
      ${[['b', 'Lisa Chavez', '31k · Dining, Travel', 'Fri 5 Dec'], ['c', 'Ruth Fowler', '12k · Cocktails', 'Sat 6 Dec'], ['d', 'Ryan Murphy', '64k · Nightlife', 'Fri 5 Dec']].map(([k, n, m, d]) => `<div class="row"><div class="ph ${k} th" style="border-radius:50%"></div><div class="grow"><h4>${n}</h4><div class="muted">${m} · ${d}</div></div><a class="pill" href="#">Decline</a><a class="pill on" href="#">Accept</a></div>`).join('')}</div></div></div>
${footer}${brandTabs('Desk')}`));

/* 07 — Request to join */
writeFileSync(join(out, '07-join.html'), page('Join', `
${header(`<a href="#">How it works</a><a href="#">Venues</a><a class="on" href="#">Join</a>`, '··')}
<section class="pagehero"><div class="ph d"></div><div class="shade"></div><div class="wrap wide" style="position:relative;z-index:2;width:100%"><h1 style="margin:0">Request to join</h1></div></section>
<div class="wrap section" style="padding-top:60px"><div class="grid split g2" style="grid-template-columns:1fr 1.2fr;gap:90px;align-items:start">
  <div><h3>Membership is by review.</h3><p style="font-size:17px">We approve creators and venues by hand so every invitation stays worth accepting. You'll hear back within a few days.</p>
    <div class="round arrow" style="margin-top:20px"></div></div>
  <form><div class="seg"><a class="on">I'm a creator</a><a>I run a venue</a></div>
    <div class="field"><label>Name</label><input value="Mattea Dega"></div>
    <div class="field"><label>Email</label><input value="mattea@example.com"></div>
    <div class="field"><label>Instagram handle</label><input value="matteadega"></div>
    <div class="field"><label>Followers</label><input value="48,000"></div>
    <div class="field"><label>Your niches</label><div class="chips" style="margin-top:10px"><span class="chip on">Dining</span><span class="chip on">Travel</span><span class="chip">Wellness</span><span class="chip">Fashion</span><span class="chip">Nightlife</span></div></div>
    <div class="field"><label>Invite code (optional)</label><input placeholder="—"></div>
    <a class="btn solid" href="#" style="margin-top:12px">Send request</a></form></div></div>
${footer}`));

/* 08 — Creator profile */
writeFileSync(join(out, '08-creator-profile.html'), page('Creator', `
${header(navBrand('Requests'), 'AR')}
<section class="hero" style="min-height:640px"><div class="ph b"></div><div class="shade"></div><div class="in wrap wide"><div class="sticker" style="position:relative;display:inline-block;margin-bottom:26px">Top rated</div><h1 class="giant" style="font-size:130px">Mattea<br>Dega</h1></div></section>
<div class="wrap section"><div class="grid g3" style="gap:40px">
  <div class="stat"><b>48<em>k</em></b><span class="muted">Instagram followers</span></div><div class="stat"><b>14</b><span class="muted">Completed collaborations</span></div><div class="stat"><b>96<em>%</em></b><span class="muted">Collaboration score</span></div></div>
  <hr class="rule" style="margin:60px 0"><div class="grid split g2" style="grid-template-columns:1fr 1fr;gap:80px"><div><h4 class="accent">About</h4><p style="font-size:17px">Riga-based food &amp; travel storyteller. Honest, editorial coverage of tables worth the trip.</p><div class="chips"><span class="chip">Dining</span><span class="chip">Travel</span><span class="chip">Hotels</span></div></div>
  <div><h4 class="accent">Send an invitation</h4><p class="muted">Offer a collaboration from your live invitations.</p><a class="btn solid" href="#">Invite</a></div></div></div>
${footer}${brandTabs('Requests')}`));

console.log('built');
