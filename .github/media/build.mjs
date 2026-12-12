#!/usr/bin/env node
/*
 * Builds the animated README diagrams in this folder, each in a light and a dark variant:
 *
 *   pipeline(.dark).svg    signals → personas → targeting spec (the whole modelling run)
 *   evidence(.dark).svg    how an attribute's evidence level is derived (claims only move down)
 *   validation(.dark).svg  how a suggested Meta interest is validated, replaced or dropped
 *
 * Run:  node .github/media/build.mjs
 *
 * The SVGs use CSS animations only (GitHub renders them through <img>), no scripts and no external
 * fonts. The final frame is the static default, so with prefers-reduced-motion everything is shown
 * at once. Content mirrors the "Weinbar Kellerkind" demo client that `php artisan felt:demo` builds.
 */
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const OUT = dirname(fileURLToPath(import.meta.url));

const THEMES = {
    light: {
        bg: '#faf8f5', card: '#ffffff', ink: '#1c1b19', soft: '#57534c', faint: '#6f6a62', line: '#e7e2da', line2: '#d4cdc2',
        felt: '#2f5d50', feltBg: '#eef4f1', feltTint: '#d8e6df', felt3: '#8dbcaa', onFelt: '#ffffff',
        s: '#2f6b45', sBg: '#e8f2ea', p: '#8a5a12', pBg: '#fbf1de', h: '#6b675f', hBg: '#f3f1ed', d: '#a33a2c', dBg: '#fbecea',
    },
    dark: {
        bg: '#141311', card: '#1c1a17', ink: '#ece7df', soft: '#bab2a6', faint: '#9a9387', line: '#2e2b26', line2: '#423d36',
        felt: '#8cc4b0', feltBg: '#172520', feltTint: '#24392f', felt3: '#4c7a6a', onFelt: '#10201b',
        s: '#8ccda1', sBg: '#1a2a1f', p: '#e3b76c', pBg: '#2e2415', h: '#aca69a', hBg: '#25231f', d: '#f2a093', dBg: '#37201c',
    },
};
const SOURCE = ['#4c8a77', '#8a7bb8', '#5b84a8', '#c08a2e', '#b8664f'];
const SANS = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Helvetica, Arial, sans-serif";
const SERIF = "'Iowan Old Style', Charter, 'Bitstream Charter', Georgia, serif";
const MONO = "ui-monospace, SFMono-Regular, Menlo, Consolas, monospace";
const EASE = 'cubic-bezier(.2,.7,.2,1)';
const HOLD = 93; // % of the loop at which everything fades out before the next cycle

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const pc = (ms, loop) => Math.min(99, (ms / loop) * 100).toFixed(2);

/** Collects keyframes for one diagram. Every animated node is a <g> nested in a positioned <g>. */
class Timeline {
    constructor(loop) { this.loop = loop; this.css = []; this.n = 0; }

    #add(frames, base = '') {
        const name = `k${this.n++}`;
        this.css.push(`@keyframes ${name}{${frames}}.${name}{animation:${name} ${this.loop}ms ${EASE} infinite both;${base}}`);
        return name;
    }

    /** Fade and rise in at `at` ms, stay until the loop fades out. */
    in(at, dy = 6) {
        const p = pc(at, this.loop), q = pc(at + 450, this.loop);
        return this.#add(`0%,${p}%{opacity:0;transform:translateY(${dy}px)}${q}%,${HOLD}%{opacity:1;transform:none}${HOLD + 4}%,100%{opacity:0}`);
    }

    /** Grow horizontally from the left edge at `at` ms. */
    grow(at, ms = 900) {
        const p = pc(at, this.loop), q = pc(at + ms, this.loop);
        return this.#add(`0%,${p}%{transform:scaleX(0);opacity:1}${q}%,${HOLD}%{transform:scaleX(1);opacity:1}${HOLD + 4}%,100%{transform:scaleX(1);opacity:0}`, 'transform-box:fill-box;transform-origin:left center;');
    }

    /** Visible only between `from` and `to` (intermediate states; hidden when motion is reduced). */
    window(from, to) {
        const a = pc(from, this.loop), b = pc(from + 150, this.loop), c = pc(to, this.loop), d = pc(to + 150, this.loop);
        return this.#add(`0%,${a}%{opacity:0}${b}%,${c}%{opacity:1}${d}%,100%{opacity:0}`, 'opacity:0;') + ' tmp';
    }

    /** Travel by dx/dy between `from` and `to` (signal particles; hidden when motion is reduced). */
    move(from, to, dx, dy = 0) {
        const a = pc(from, this.loop), b = pc(from + 120, this.loop), c = pc(to, this.loop), d = pc(to + 150, this.loop);
        return this.#add(`0%,${a}%{opacity:0;transform:translate(0,0)}${b}%{opacity:1}${c}%{opacity:1;transform:translate(${dx}px,${dy}px)}${d}%,100%{opacity:0;transform:translate(${dx}px,${dy}px)}`, 'opacity:0;') + ' tmp';
    }

    /** Highlight a stage chip while its phase runs. */
    phase(from, to) {
        const a = pc(from, this.loop), b = pc(from + 300, this.loop), c = pc(to, this.loop), d = pc(to + 300, this.loop);
        return this.#add(`0%,${a}%{opacity:0}${b}%,${c}%{opacity:1}${d}%,100%{opacity:.0}`, 'opacity:0;') + ' tmp';
    }
}

function svg({ w, h, title, desc, t, body, tl }) {
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}" role="img" aria-labelledby="t d">
<title id="t">${esc(title)}</title>
<desc id="d">${esc(desc)}</desc>
<style>
text{font-family:${SANS};fill:${t.ink}}
.serif{font-family:${SERIF};font-weight:700}
.mono{font-family:${MONO}}
.soft{fill:${t.soft}}.faint{fill:${t.faint}}
${tl.css.join('\n')}
@media (prefers-reduced-motion: reduce){[class^="k"],[class*=" k"]{animation:none!important;opacity:1;transform:none}.tmp{opacity:0!important}}
</style>
<rect x=".5" y=".5" width="${w - 1}" height="${h - 1}" rx="14" fill="${t.bg}" stroke="${t.line}"/>
${body}
</svg>
`;
}

/* Small building blocks */
const badge = (t, level, x, y, w = null) => {
    const map = { s: ['Sourced', t.s, t.sBg], p: ['Plausible', t.p, t.pBg], h: ['Hypothesis', t.h, t.hBg] };
    const [label, fg, bg] = map[level];
    const bw = w ?? label.length * 6.4 + 18;
    const dash = level === 'h' ? ` stroke="${t.h}" stroke-opacity=".5" stroke-dasharray="3 2"` : '';
    return `<rect x="${x}" y="${y}" width="${bw}" height="20" rx="10" fill="${bg}"${dash}/><text x="${x + bw / 2}" y="${y + 14}" font-size="11" font-weight="600" text-anchor="middle" style="fill:${fg}">${label}</text>`;
};
const chip = (t, x, y, w, label, on) => `<rect x="${x}" y="${y}" width="${w}" height="24" rx="12" fill="${on ? t.feltBg : 'none'}" stroke="${on ? t.feltTint : t.line}"/>
<circle cx="${x + 13}" cy="${y + 12}" r="3" fill="${on ? t.felt : t.line2}"/><text x="${x + 22}" y="${y + 16}" font-size="11.5" style="fill:${on ? t.felt : t.faint}">${label}</text>`;
const header = (x, y, label, right = '', t) => `<text x="${x}" y="${y}" class="mono faint" font-size="10.5" letter-spacing="1">${label}</text>${right}`;
const mark = (t, x, y, s = 1) => `<g transform="translate(${x} ${y}) scale(${s})" fill="${t.felt}"><g opacity=".45"><circle cx="5.9" cy="7.8" r="2.4"/><circle cx="12.63" cy="7.8" r="2.4"/><circle cx="19.37" cy="7.8" r="2.4"/><circle cx="26.1" cy="7.8" r="2.4"/></g><g opacity=".72"><rect x="3.5" y="13" width="11" height="6" rx="3"/><rect x="17.5" y="13" width="11" height="6" rx="3"/></g><rect x="3.5" y="21" width="25" height="6" rx="3"/></g>`;
const at = (x, y, cls, inner) => `<g transform="translate(${x} ${y})"><g class="${cls}">${inner}</g></g>`;

/* ───────────── 1 · pipeline ───────────── */
function pipeline(t) {
    const tl = new Timeline(13000);
    const W = 900, H = 400;
    let b = '';

    // Top bar: wordmark, client, stage chips that light up per phase.
    b += mark(t, 22, 14, .78);
    b += `<text x="52" y="33" class="serif" font-size="17">felt</text><text x="92" y="33" class="soft" font-size="12.5">Weinbar Kellerkind · B2C · hyperlocal · demo data</text>`;
    const stages = [['Plan', 0, 300, 52], ['Research', 300, 4200, 78], ['Personas', 4200, 7400, 78], ['Spec', 7400, 11300, 52]];
    let cx = W - 22 - stages.reduce((s, [, , , w]) => s + w + 6, 0) + 6;
    for (const [label, from, to, w] of stages) {
        b += chip(t, cx, 15, w, label, false);
        b += `<g class="${tl.phase(from, to)}">${chip(t, cx, 15, w, label, true)}</g>`;
        b += `<g class="${tl.in(to, 0)}">${chip(t, cx, 15, w, label, true)}</g>`;
        cx += w + 6;
    }
    b += `<line x1="0" y1="54" x2="${W}" y2="54" stroke="${t.line}"/>`;

    // Column A: public signals, with a counter that ticks up.
    const ax = 22, aw = 236;
    b += header(ax, 80, 'PUBLIC SIGNALS');
    const counts = [[0, 0], [12, 700], [27, 1500], [41, 2300], [55, 3000], [64, 3700]];
    counts.forEach(([n, ms], i) => {
        const last = i === counts.length - 1;
        const cls = last ? tl.in(ms, 0) : tl.window(ms, counts[i + 1][1]);
        b += `<g class="${cls}"><text x="${ax + aw}" y="82" class="serif" font-size="20" text-anchor="end">${n}</text></g>`;
    });
    const sources = [
        ['Website crawl', 'example-weinbar.de · 6 pages'],
        ['Web research', 'city guides · press · forums'],
        ['Keyword Planner', '“weinbar münchen” · 2.9k / mo'],
        ['Google reviews', '★★★★★ · 3 venues'],
        ['Meta Ad Library', '2 competitors · active ads'],
    ];
    sources.forEach(([name, sub], i) => {
        const y = 96 + i * 56, ms = 350 + i * 500;
        b += at(ax, y, tl.in(ms), `<rect width="${aw}" height="46" rx="9" fill="${t.card}" stroke="${t.line}"/>
<circle cx="16" cy="23" r="4.5" fill="${SOURCE[i]}"/><text x="30" y="20" font-size="12.5" font-weight="600">${esc(name)}</text>
<text x="30" y="35" class="mono faint" font-size="10">${esc(sub)}</text>`);
        // particles flowing towards the persona engine, a few per source
        for (let k = 0; k < 3; k++) {
            const from = ms + 400 + k * 900;
            b += `<g transform="translate(${ax + aw + 4} ${y + 23})"><circle class="${tl.move(from, from + 700, 52)}" r="3" fill="${SOURCE[i]}"/></g>`;
        }
    });

    // Column B: personas with evidence bars.
    const bx = 316, bw = 262;
    b += header(bx, 80, 'PERSONAS', `<text x="${bx + bw}" y="80" class="mono faint" font-size="10.5" text-anchor="end">3–6 · ONE NEGATIVE</text>`);
    const personas = [
        ['Discerning Regular Lena', 'Buyer', false, [.8, .1, .1], 'New wines by the glass', 's'],
        ['Curious Newcomer Jonas', 'Buyer', false, [.7, .15, .15], 'Finds bars on Instagram', 'h'],
        ['Deal Seeker Chris', 'Negative', true, [.4, .4, .2], 'Discounts only, excluded', 'p'],
    ];
    personas.forEach(([name, type, neg, bar, attr, lvl], i) => {
        const y = 96 + i * 94, ms = 4300 + i * 900;
        const tagW = type.length * 6.3 + 16;
        const nameW = name.length * 7.1;
        let card = `<rect width="${bw}" height="82" rx="10" fill="${neg ? t.bg : t.card}" stroke="${neg ? t.line2 : t.line}"${neg ? ' stroke-dasharray="4 3"' : ''}/>
<text x="14" y="24" class="serif" font-size="14">${esc(name)}</text>
<rect x="${Math.min(bw - tagW - 12, 20 + nameW)}" y="11" width="${tagW}" height="18" rx="9" fill="${neg ? t.dBg : t.hBg}"/><text x="${Math.min(bw - tagW - 12, 20 + nameW) + tagW / 2}" y="24" font-size="10.5" text-anchor="middle" style="fill:${neg ? t.d : t.soft}">${type}</text>
<rect x="14" y="36" width="${bw - 28}" height="5" rx="2.5" fill="${t.line}"/>`;
        const segW = bw - 28;
        let x = 14;
        const fills = [t.s, t.p, t.h];
        const bars = bar.map((f, j) => {
            const r = `<rect x="${x}" y="36" width="${(segW * f).toFixed(1)}" height="5" fill="${fills[j]}"${j === 2 ? ' fill-opacity=".55"' : ''}/>`;
            x += segW * f;
            return r;
        }).join('');
        card += `<g class="${tl.grow(ms + 300, 1000)}">${bars}</g>`;
        card += `<text x="14" y="66" class="soft" font-size="12">${esc(attr)}</text>`;
        card += `<g class="${tl.in(ms + 900, 3)}">${badge(t, lvl, bw - 14 - ({ s: 63, p: 70, h: 82 }[lvl]), 52)}</g>`;
        b += at(bx, y, tl.in(ms), card);
    });

    // Column C: the targeting spec, line by line.
    const cxx = 634, cw = 244;
    b += header(cxx, 80, 'TARGETING SPEC', `<text x="${cxx + cw}" y="82" class="serif" font-size="18" text-anchor="end">v1</text>`);
    const lines = [
        ['grp', 'META · INTERESTS'],
        ['ok', 'Wine', '9901…0001'],
        ['ok', 'Wine tasting', '9901…0002'],
        ['swap', 'Gourmet → Gourmet (food & drink)', ''],
        ['drop', 'Natural wines', 'dropped'],
        ['ex', 'Fast food', 'excluded'],
        ['grp', 'GOOGLE · KEYWORDS'],
        ['ok', '[weinbar münchen]', '2.9k / mo'],
        ['ex', 'kostenlos', 'negative'],
    ];
    let y = 100, ms = 7600;
    for (const [kind, k, v] of lines) {
        if (kind === 'grp') {
            b += at(cxx, y, tl.in(ms, 3), `<text x="0" y="12" class="mono faint" font-size="10">${k}</text>`);
            y += 22; ms += 250;
            continue;
        }
        const [sym, fg, bg, rowBg] = {
            ok: ['✓', t.s, t.sBg, 'none'], swap: ['↺', t.card, t.p, t.pBg], drop: ['✕', t.d, t.dBg, 'none'], ex: ['−', t.soft, t.hBg, 'none'],
        }[kind];
        const strike = kind === 'drop' ? `<line x1="24" y1="13.5" x2="${24 + k.length * 6.95}" y2="13.5" stroke="${t.d}" stroke-width="1.2"/>` : '';
        b += at(cxx, y, tl.in(ms, 4), `<rect x="-6" y="-2" width="${cw + 12}" height="24" rx="6" fill="${rowBg}"/>
<circle cx="8" cy="10" r="8" fill="${bg}"/><text x="8" y="14" font-size="10" font-weight="700" text-anchor="middle" style="fill:${fg}">${sym}</text>
<text x="24" y="14.5" class="mono" font-size="11.5"${kind === 'drop' ? ` style="fill:${t.faint}"` : ''}>${esc(k)}</text>${strike}
<text x="${cw}" y="14.5" class="mono faint" font-size="10.5" text-anchor="end">${esc(v)}</text>`);
        y += 26; ms += 380;
    }
    b += at(cxx - 6, 344, tl.in(ms + 200), `<rect width="${cw + 12}" height="32" rx="8" fill="${t.feltBg}"/>
<text x="12" y="20.5" font-size="12" style="fill:${t.felt}">Meta reach estimate</text>
<text x="${cw}" y="20.5" font-size="12" font-weight="700" text-anchor="end" style="fill:${t.felt}">6.3k – 7.4k · ok</text>`);

    // Column dividers.
    b += `<line x1="296" y1="54" x2="296" y2="${H}" stroke="${t.line}"/><line x1="606" y1="54" x2="606" y2="${H}" stroke="${t.line}"/>`;

    return svg({
        w: W, h: H, t, tl, body: b,
        title: 'felt modelling run: public signals become personas, personas become a targeting spec',
        desc: 'Five public sources (website, web research, Keyword Planner, Google reviews, Meta Ad Library) produce 64 signals. felt derives personas whose attributes carry evidence levels, including one negative persona, and builds a targeting spec where Meta interests are validated, replaced or dropped and the negative persona becomes exclusions.',
    });
}

/* ───────────── 2 · evidence ───────────── */
function evidence(t) {
    const tl = new Timeline(11000);
    const W = 900, H = 300;
    let b = '';
    b += `<text x="24" y="38" class="serif" font-size="18">Evidence comes from linked signals, not from the model.</text>`;
    b += `<text x="24" y="60" class="soft" font-size="13">A model claim is kept only if the signals support it. Claims are only ever downgraded, never upgraded.</text>`;
    const cols = [[24, 'ATTRIBUTE'], [300, 'MODEL CLAIMS'], [450, 'LINKED SIGNALS'], [700, 'FELT STORES']];
    for (const [x, l] of cols) b += header(x, 96, l);
    b += `<line x1="24" y1="106" x2="${W - 24}" y2="106" stroke="${t.line}"/>`;

    const rows = [
        ['Age 25–44', 'Lena, demographics', 's', [['website', '“Our guests are mostly 25–45”']], 's', 'kept: stated in a source'],
        ['Comes on weekday evenings', 'Lena, behaviour', 's', [['web research', 'after-work crowd'], ['competitor ad', 'Thursday tastings']], 'p', 'downgraded: inferred from 2'],
        ['Books through Instagram', 'Jonas, channels', 'p', [], 'h', 'downgraded: no signal linked'],
    ];
    rows.forEach(([attr, who, claim, sigs, result, why], i) => {
        const y = 118 + i * 58, t0 = 300 + i * 3000;
        b += at(24, y, tl.in(t0), `<text y="20" font-size="13.5" font-weight="600">${esc(attr)}</text><text y="37" class="faint" font-size="11.5">${esc(who)}</text>`);
        const cw = { s: 63, p: 70, h: 82 }[claim];
        let claimSvg = badge(t, claim, 0, 8);
        if (claim !== result) claimSvg += `<g class="${tl.grow(t0 + 1900, 350)}"><line x1="-3" y1="18" x2="${cw + 3}" y2="18" stroke="${t.d}" stroke-width="1.6"/></g>`;
        b += at(300, y, tl.in(t0 + 300), claimSvg);
        if (sigs.length === 0) {
            b += at(450, y, tl.in(t0 + 900), `<text y="23" class="mono faint" font-size="11.5">0 signals</text>`);
        }
        sigs.forEach(([src, text], j) => {
            b += at(450 + j * 120, y, tl.in(t0 + 800 + j * 450), `<circle cx="5" cy="13" r="4.5" fill="${SOURCE[j * 2]}"/><text x="15" y="17" class="mono" font-size="10.5">${esc(src)}</text><text x="15" y="32" class="faint" font-size="10.5">${esc(text.length > 22 && sigs.length > 1 ? text.slice(0, 20) + '…' : text)}</text>`);
        });
        const arrow = claim !== result ? `<text x="-18" y="22" font-size="13" style="fill:${t.d}">↓</text>` : `<text x="-18" y="22" font-size="12" style="fill:${t.s}">✓</text>`;
        b += at(700, y, tl.in(t0 + 2200), `${arrow}${badge(t, result, 0, 8)}<text y="44" class="faint" font-size="10.5">${esc(why)}</text>`);
        if (i < rows.length - 1) b += `<line x1="24" y1="${y + 52}" x2="${W - 24}" y2="${y + 52}" stroke="${t.line}" stroke-dasharray="2 4"/>`;
    });

    return svg({
        w: W, h: H, t, tl, body: b,
        title: 'How felt derives evidence levels',
        desc: 'Three attributes. "Age 25–44" is claimed sourced and backed by one website signal: kept as sourced. "Comes on weekday evenings" is claimed sourced but only inferred from two signals: downgraded to plausible. "Books through Instagram" is claimed plausible with no linked signal: downgraded to hypothesis.',
    });
}

/* ───────────── 3 · validation ───────────── */
function validation(t) {
    const tl = new Timeline(10000);
    const W = 900, H = 290;
    let b = '';
    b += `<text x="24" y="38" class="serif" font-size="18">No unvalidated Meta interest ever reaches the spec.</text>`;
    b += `<text x="24" y="60" class="soft" font-size="13">Every suggestion is looked up in Meta's targeting search, then kept, replaced by the closest real option, or dropped.</text>`;
    b += header(24, 96, 'MODEL SUGGESTS') + header(356, 96, 'META TARGETING SEARCH') + header(600, 96, 'IN THE SPEC');

    // Search box in the middle.
    b += `<rect x="356" y="112" width="190" height="150" rx="12" fill="${t.card}" stroke="${t.line}"/>
<g transform="translate(436 160)" stroke="${t.felt}" stroke-width="2.4" fill="none" stroke-linecap="round"><circle cx="14" cy="14" r="11"/><path d="m22 22 9 9"/></g>
<text x="451" y="232" class="mono faint" font-size="10.5" text-anchor="middle">similarity ≥ threshold</text>`;

    const rows = [
        ['Wine', 'ok', 'Wine', 'ID 990100000001 · exact match'],
        ['Gourmet', 'swap', 'Gourmet (food & drink)', 'closest real option · warning stored'],
        ['Natural wines', 'drop', 'Natural wines', 'no such option · dropped · warning stored'],
    ];
    rows.forEach(([term, kind, result, note], i) => {
        const y = 112 + i * 52, t0 = 300 + i * 2600;
        const w = term.length * 7.6 + 30;
        b += at(24, y, tl.in(t0), `<rect width="${w}" height="34" rx="17" fill="${t.card}" stroke="${t.line2}"/><text x="${w / 2}" y="21.5" font-size="12.5" text-anchor="middle">${esc(term)}</text>`);
        // pulse into the search box, then out to the result
        b += `<g transform="translate(${24 + w + 6} ${y + 17})"><circle class="${tl.move(t0 + 400, t0 + 1000, 356 - 30 - w - 6)}" r="4" fill="${t.felt}"/></g>`;
        b += `<g transform="translate(546 ${y + 17})"><circle class="${tl.move(t0 + 1300, t0 + 1800, 46)}" r="4" fill="${kind === 'drop' ? t.d : t.felt}"/></g>`;
        // the box flashes while it is searching
        b += `<g class="${tl.window(t0 + 950, t0 + 1350)}"><rect x="356" y="112" width="190" height="150" rx="12" fill="none" stroke="${t.felt}" stroke-width="1.6"/></g>`;
        const [sym, fg, bg, rowBg] = { ok: ['✓', t.s, t.sBg, t.card], swap: ['↺', t.card, t.p, t.pBg], drop: ['✕', t.d, t.dBg, t.card] }[kind];
        const strike = kind === 'drop' ? `<line x1="34" y1="16" x2="${34 + result.length * 6.6}" y2="16" stroke="${t.d}" stroke-width="1.3"/>` : '';
        b += at(600, y, tl.in(t0 + 1800), `<rect width="276" height="40" rx="9" fill="${rowBg}" stroke="${t.line}"/>
<circle cx="17" cy="20" r="9" fill="${bg}"/><text x="17" y="24" font-size="11" font-weight="700" text-anchor="middle" style="fill:${fg}">${sym}</text>
<text x="34" y="20" font-size="12.5" font-weight="600"${kind === 'drop' ? ` style="fill:${t.faint}"` : ''}>${esc(result)}</text>${strike}
<text x="34" y="33" class="mono faint" font-size="9.5">${esc(note)}</text>`);
    });

    return svg({
        w: W, h: H, t, tl, body: b,
        title: 'How felt validates Meta interests',
        desc: 'The model suggests "Wine", "Gourmet" and "Natural wines". Each is looked up in Meta targeting search. "Wine" is kept with its real ID, "Gourmet" is replaced by the closest real option "Gourmet (food & drink)" with a warning, and "Natural wines" does not exist and is dropped with a warning.',
    });
}

for (const [name, build] of Object.entries({ pipeline, evidence, validation })) {
    for (const [theme, t] of Object.entries(THEMES)) {
        const file = join(OUT, theme === 'light' ? `${name}.svg` : `${name}.dark.svg`);
        writeFileSync(file, build(t));
        console.log('wrote', file);
    }
}
