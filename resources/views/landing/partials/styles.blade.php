{{--
    Landing page styles. Hand-written and inline on purpose: the public page must not depend on the
    Vite bundle (a stale build would silently drop new utilities), and it loads no third-party assets.
    Same structure as the lodgely landing page (rails, crosshair dividers, animated hero), in felt's own
    palette: warm paper, serif headings, felt green. html.dark switches every token.
--}}
<style>
    :root {
        --bg: #faf8f5;
        --bg-2: #f4f0ea;
        --card: #ffffff;
        --ink: #1c1b19;
        --soft: #57534c;
        --faint: #6f6a62;
        --line: #e7e2da;
        --line-2: #d4cdc2;
        --line-3: #b9b0a3;
        --felt: #2f5d50;
        --felt-2: #3a7062;
        --felt-3: #8dbcaa;
        --felt-bg: #eef4f1;
        --felt-tint: #d8e6df;
        --on-felt: #ffffff;
        --sourced: #2f6b45;
        --sourced-bg: #e8f2ea;
        --plausible: #8a5a12;
        --plausible-bg: #fbf1de;
        --hypothesis: #6b675f;
        --hypothesis-bg: #f3f1ed;
        --danger: #a33a2c;
        --danger-bg: #fbecea;
        --term: #1c1b19;
        --term-text: #ece7df;
        --shadow: 0 1px 2px rgba(28, 27, 25, .04), 0 12px 32px -12px rgba(28, 27, 25, .14);
        --sans: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        --serif: "Iowan Old Style", Charter, "Bitstream Charter", "Palatino Linotype", Palatino, "Book Antiqua", Georgia, serif;
        --mono: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        --shell: 1200px;
        --ease: cubic-bezier(.2, .7, .2, 1);
        color-scheme: light;
    }

    html.dark {
        --bg: #141311;
        --bg-2: #181715;
        --card: #1c1a17;
        --ink: #ece7df;
        --soft: #bab2a6;
        --faint: #9a9387;
        --line: #2e2b26;
        --line-2: #423d36;
        --line-3: #5a544b;
        --felt: #8cc4b0;
        --felt-2: #7cbfa6;
        --felt-3: #4c7a6a;
        --felt-bg: #172520;
        --felt-tint: #24392f;
        --on-felt: #10201b;
        --sourced: #8ccda1;
        --sourced-bg: #1a2a1f;
        --plausible: #e3b76c;
        --plausible-bg: #2e2415;
        --hypothesis: #aca69a;
        --hypothesis-bg: #25231f;
        --danger: #f2a093;
        --danger-bg: #37201c;
        --term: #0f0e0d;
        --term-text: #ece7df;
        --shadow: 0 1px 2px rgba(0, 0, 0, .3), 0 16px 40px -16px rgba(0, 0, 0, .6);
        color-scheme: dark;
    }

    *, *::before, *::after { box-sizing: border-box; }
    html { scroll-behavior: smooth; -webkit-text-size-adjust: 100%; overflow-x: clip; }
    body {
        margin: 0;
        background: var(--bg);
        color: var(--ink);
        font-family: var(--sans);
        font-size: 16px;
        line-height: 1.6;
        -webkit-font-smoothing: antialiased;
        overflow-x: hidden;
        transition: background-color .3s var(--ease), color .3s var(--ease);
    }
    a { color: inherit; text-decoration: none; }
    svg { display: block; }
    button { font: inherit; color: inherit; background: none; border: 0; cursor: pointer; padding: 0; }
    h1, h2, h3 { font-family: var(--serif); font-weight: 700; letter-spacing: -.015em; margin: 0; }
    p { margin: 0; }
    ::selection { background: var(--felt-tint); }
    :focus-visible { outline: 2px solid var(--felt); outline-offset: 3px; border-radius: 4px; }
    .skip { position: absolute; left: -9999px; top: 8px; z-index: 100; background: var(--ink); color: var(--bg); padding: 8px 14px; border-radius: 6px; }
    .skip:focus { left: 16px; }
    .sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

    /* ── Shell: vertical rails with "+" marks where section dividers meet them (as on lodgely) ── */
    .shell { position: relative; max-width: var(--shell); margin: 0 auto; border-left: 1px solid var(--line); border-right: 1px solid var(--line); }
    .sec { position: relative; border-top: 1px solid var(--line); }
    .sec::before, .sec::after {
        content: "";
        position: absolute;
        top: -6px;
        width: 11px;
        height: 11px;
        background:
            linear-gradient(var(--line-3), var(--line-3)) center / 1px 100% no-repeat,
            linear-gradient(var(--line-3), var(--line-3)) center / 100% 1px no-repeat;
        z-index: 2;
        pointer-events: none;
    }
    .sec::before { left: -6px; }
    .sec::after { right: -6px; }
    .pad { padding: 96px 56px; }
    .pad-sm { padding: 56px; }

    .eyebrow { display: inline-flex; align-items: center; gap: 8px; font-family: var(--mono); font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: var(--felt-2); }
    .eyebrow::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
    .h2 { font-size: clamp(30px, 4vw, 44px); line-height: 1.1; margin-top: 14px; }
    .lede { color: var(--soft); font-size: 18px; max-width: 640px; margin-top: 16px; }

    /* ── Nav ── */
    .nav { position: sticky; top: 0; z-index: 50; background: color-mix(in srgb, var(--bg) 82%, transparent); backdrop-filter: saturate(1.4) blur(12px); -webkit-backdrop-filter: saturate(1.4) blur(12px); border-bottom: 1px solid var(--line); }
    .nav-in { max-width: var(--shell); margin: 0 auto; height: 64px; display: flex; align-items: center; gap: 28px; padding: 0 24px; border-left: 1px solid var(--line); border-right: 1px solid var(--line); }
    .brand { display: flex; align-items: center; gap: 10px; font-family: var(--serif); font-size: 22px; font-weight: 700; letter-spacing: -.02em; }
    .brand svg { width: 28px; height: 28px; color: var(--felt); }
    .nav-links { display: flex; gap: 4px; font-size: 14px; color: var(--soft); }
    .nav-links a { padding: 6px 10px; border-radius: 6px; transition: color .2s, background-color .2s; }
    .nav-links a:hover { color: var(--ink); background: var(--bg-2); }
    .nav-right { margin-left: auto; display: flex; align-items: center; gap: 8px; }
    .icon-btn { width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border-radius: 8px; color: var(--soft); transition: color .2s, background-color .2s; }
    .icon-btn:hover { color: var(--ink); background: var(--bg-2); }
    .signin { font-size: 14px; color: var(--soft); padding: 6px 10px; border-radius: 6px; white-space: nowrap; transition: color .2s, background-color .2s; }
    .signin:hover { color: var(--ink); background: var(--bg-2); }
    .nav .btn { white-space: nowrap; }
    .icon-btn svg { width: 18px; height: 18px; }
    .theme-sun { display: none; }
    html.dark .theme-sun { display: block; }
    html.dark .theme-moon { display: none; }

    .btn { display: inline-flex; align-items: center; gap: 8px; border-radius: 8px; padding: 10px 16px; font-size: 15px; font-weight: 500; line-height: 1.2; transition: background-color .2s, border-color .2s, color .2s, transform .2s var(--ease); }
    .btn:active { transform: translateY(1px); }
    .btn-primary { background: var(--felt); color: var(--on-felt); }
    .btn-primary:hover { background: color-mix(in srgb, var(--felt) 86%, var(--ink)); }
    .btn-line { border: 1px solid var(--line-2); background: var(--card); }
    .btn-line:hover { border-color: var(--line-3); }
    .btn-sm { padding: 7px 12px; font-size: 14px; }
    .btn svg { width: 16px; height: 16px; }

    /* ── Hero ── */
    .hero { padding: 88px 56px 56px; position: relative; overflow: hidden; }
    .hero-grid {
        position: absolute; inset: 0; pointer-events: none; opacity: .55;
        background-image: radial-gradient(var(--line-2) 1px, transparent 1px);
        background-size: 22px 22px;
        -webkit-mask-image: radial-gradient(ellipse 70% 60% at 50% 0%, #000 30%, transparent 75%);
        mask-image: radial-gradient(ellipse 70% 60% at 50% 0%, #000 30%, transparent 75%);
    }
    .hero-copy { position: relative; max-width: 1040px; }
    .hero h1 { font-size: clamp(44px, 7vw, 84px); line-height: 1.02; letter-spacing: -.03em; margin-top: 22px; }
    .hero h1 em { font-style: italic; color: var(--felt); }
    .hero .lede { font-size: clamp(17px, 1.6vw, 20px); max-width: 680px; margin-top: 24px; }
    .hero-cta { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 32px; align-items: center; }
    .hero-note { font-size: 13px; color: var(--faint); margin-top: 18px; }

    /* ── The modelling run (hero visual) ── */
    .run { position: relative; margin-top: 56px; border: 1px solid var(--line-2); border-radius: 14px; background: var(--card); box-shadow: var(--shadow); overflow: hidden; }
    .run-bar { display: flex; align-items: center; gap: 14px; padding: 12px 18px; border-bottom: 1px solid var(--line); background: var(--bg-2); font-size: 13px; }
    .run-title { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .run-dims { color: var(--faint); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .steps { margin-left: auto; display: flex; gap: 6px; flex-shrink: 0; }
    .step { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 99px; border: 1px solid var(--line); color: var(--faint); font-size: 12px; transition: all .4s var(--ease); }
    .step i { width: 6px; height: 6px; border-radius: 50%; background: var(--line-2); transition: background-color .4s; }
    .step.on { border-color: var(--felt-tint); background: var(--felt-bg); color: var(--felt); }
    .step.on i { background: var(--felt); }
    .step.live i { animation: pulse 1.2s ease-in-out infinite; }
    @keyframes pulse { 50% { transform: scale(1.6); opacity: .45; } }

    .run-cols { display: grid; grid-template-columns: 1fr 1.08fr 1.08fr; min-height: 420px; }
    .col { padding: 18px; min-width: 0; }
    .col + .col { border-left: 1px solid var(--line); }
    .col-h { display: flex; align-items: baseline; justify-content: space-between; font-size: 12px; font-family: var(--mono); text-transform: uppercase; letter-spacing: .06em; color: var(--faint); margin-bottom: 14px; }
    .col-h b { font-family: var(--serif); font-size: 22px; color: var(--ink); letter-spacing: 0; text-transform: none; font-variant-numeric: tabular-nums; }

    .sig { display: flex; gap: 10px; padding: 9px 10px; border: 1px solid var(--line); border-radius: 8px; margin-bottom: 8px; font-size: 13px; line-height: 1.35; background: var(--card); }
    .sig .dot { width: 8px; height: 8px; border-radius: 50%; margin-top: 5px; flex-shrink: 0; }
    .sig small { display: block; color: var(--faint); font-size: 11.5px; margin-top: 2px; font-family: var(--mono); }

    .pcard { border: 1px solid var(--line); border-radius: 10px; padding: 11px 12px; margin-bottom: 10px; background: var(--card); }
    .pcard.neg { border-style: dashed; border-color: var(--line-2); background: var(--bg-2); }
    .pcard-h { display: flex; align-items: center; gap: 8px; }
    .pcard-h strong { font-family: var(--serif); font-size: 15px; }
    .tag { font-size: 11px; padding: 1px 8px; border-radius: 99px; background: var(--bg-2); color: var(--soft); white-space: nowrap; }
    .tag.neg { background: var(--danger-bg); color: var(--danger); }
    .ebar { display: flex; height: 5px; border-radius: 99px; overflow: hidden; background: var(--line); margin: 9px 0 7px; }
    .ebar span { height: 100%; transition: width 1.1s var(--ease); }
    .ebar .s { background: var(--sourced); }
    .ebar .p { background: var(--plausible); }
    .ebar .h { background: color-mix(in srgb, var(--hypothesis) 60%, transparent); }
    .attr { display: flex; justify-content: space-between; gap: 8px; font-size: 12.5px; padding: 2px 0; }
    .attr span:first-child { color: var(--soft); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .ev { font-size: 11px; font-weight: 500; padding: 1px 8px; border-radius: 99px; white-space: nowrap; border: 1px solid transparent; }
    .ev-s { background: var(--sourced-bg); color: var(--sourced); }
    .ev-p { background: var(--plausible-bg); color: var(--plausible); }
    .ev-h { background: var(--hypothesis-bg); color: var(--hypothesis); border: 1px dashed color-mix(in srgb, var(--hypothesis) 50%, transparent); }

    .spec { font-family: var(--mono); font-size: 12.5px; line-height: 1.5; }
    .spec-grp { color: var(--faint); font-size: 11px; text-transform: uppercase; letter-spacing: .06em; margin: 4px 0 6px; }
    .spec-grp:not(:first-child) { margin-top: 14px; }
    .line { display: flex; align-items: center; gap: 8px; padding: 4px 8px; border-radius: 6px; margin-bottom: 3px; }
    .line .k { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .line .v { color: var(--faint); font-size: 11.5px; white-space: nowrap; }
    .line .mk { width: 16px; height: 16px; flex-shrink: 0; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 10px; font-family: var(--sans); font-weight: 700; }
    .line.ok .mk { background: var(--sourced-bg); color: var(--sourced); }
    .line.swap { background: var(--plausible-bg); }
    .line.swap .mk { background: var(--plausible); color: var(--card); }
    .line.drop { color: var(--faint); }
    .line.drop .k { text-decoration: line-through; text-decoration-color: var(--danger); }
    .line.drop .mk { background: var(--danger-bg); color: var(--danger); }
    .line.ex .mk { background: var(--hypothesis-bg); color: var(--soft); }
    .reach { margin-top: 14px; padding: 10px 12px; border-radius: 8px; background: var(--felt-bg); color: var(--felt); font-family: var(--sans); font-size: 13px; display: flex; justify-content: space-between; gap: 8px; }
    .reach b { font-variant-numeric: tabular-nums; }

    /* Timeline: everything with data-at is rendered in its final state for no-JS and reduced motion.
       When the script runs, .playing hides them and the timeline reveals them one by one. */
    .run.playing [data-at] { opacity: 0; transform: translateY(8px); transition: opacity .5s var(--ease), transform .5s var(--ease); }
    .run.playing [data-at].on { opacity: 1; transform: none; }
    .run.playing .ebar span { width: 0 !important; }
    .run.playing .pcard.on .ebar span { width: var(--w) !important; }
    .run.fading [data-at] { opacity: 0 !important; transition-duration: .6s; }

    /* ── Marquee ── */
    .marquee { overflow: hidden; padding: 22px 0; -webkit-mask-image: linear-gradient(90deg, transparent, #000 10%, #000 90%, transparent); mask-image: linear-gradient(90deg, transparent, #000 10%, #000 90%, transparent); }
    .marquee-track { display: flex; gap: 40px; width: max-content; animation: marquee 48s linear infinite; }
    .marquee span { font-family: var(--mono); font-size: 13px; color: var(--faint); white-space: nowrap; display: inline-flex; align-items: center; gap: 40px; }
    .marquee span::after { content: "·"; color: var(--line-3); }
    @keyframes marquee { to { transform: translateX(-50%); } }

    /* ── Statement ── */
    .statement { font-family: var(--serif); font-size: clamp(26px, 3.4vw, 40px); line-height: 1.28; letter-spacing: -.01em; max-width: 980px; color: var(--faint); }
    .statement em { font-style: normal; color: var(--ink); }
    .statement .w { transition: color .5s var(--ease); }
    .statement .w.lit { color: var(--ink); }
    .statement em .w, .statement em.lit { color: var(--felt); }

    /* ── How it works ── */
    .flow { display: grid; grid-template-columns: repeat(4, 1fr); margin-top: 56px; border: 1px solid var(--line); border-radius: 14px; overflow: hidden; background: var(--card); }
    .flow-step { padding: 26px 24px 28px; position: relative; }
    .flow-step + .flow-step { border-left: 1px solid var(--line); }
    .flow-n { font-family: var(--mono); font-size: 12px; color: var(--felt-2); }
    .flow-step h3 { font-size: 21px; margin-top: 10px; }
    .flow-step p { color: var(--soft); font-size: 14.5px; margin-top: 8px; }
    .flow-art { height: 92px; margin-bottom: 18px; display: flex; align-items: flex-end; }
    .chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 14px; }
    .chip { font-size: 12px; padding: 3px 9px; border: 1px solid var(--line); border-radius: 99px; color: var(--soft); background: var(--bg); }
    .flow-step:not(:last-child)::after {
        content: ""; position: absolute; right: -7px; top: 58px; width: 12px; height: 12px; z-index: 2;
        border-top: 1px solid var(--line-2); border-right: 1px solid var(--line-2); background: var(--card); transform: rotate(45deg);
    }

    /* Flow art: tiny animated diagrams, CSS only. */
    .art-dims { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; width: 100%; align-items: end; height: 100%; }
    .art-dims i { display: block; border-radius: 5px; background: var(--felt-tint); animation: dims 4s var(--ease) infinite; }
    .art-dims i:nth-child(1) { height: 45%; }
    .art-dims i:nth-child(2) { height: 80%; animation-delay: .2s; }
    .art-dims i:nth-child(3) { height: 60%; animation-delay: .4s; }
    .art-dims i:nth-child(4) { height: 95%; animation-delay: .6s; background: var(--felt-3); }
    .art-dims i:nth-child(5) { height: 35%; animation-delay: .8s; }
    @keyframes dims { 0%, 100% { transform: scaleY(1); } 50% { transform: scaleY(.6); } }
    .art-dims i { transform-origin: bottom; }

    .art-sig { position: relative; width: 100%; height: 100%; }
    .art-sig i { position: absolute; width: 9px; height: 9px; border-radius: 50%; background: var(--felt-3); animation: drift 3.2s var(--ease) infinite; }
    .art-sig i:nth-child(1) { left: 4%; top: 12%; }
    .art-sig i:nth-child(2) { left: 22%; top: 62%; animation-delay: .5s; background: var(--plausible); }
    .art-sig i:nth-child(3) { left: 40%; top: 24%; animation-delay: 1s; }
    .art-sig i:nth-child(4) { left: 58%; top: 70%; animation-delay: 1.5s; background: var(--felt); }
    .art-sig i:nth-child(5) { left: 74%; top: 18%; animation-delay: 2s; }
    .art-sig i:nth-child(6) { left: 88%; top: 52%; animation-delay: 2.5s; background: var(--plausible); }
    @keyframes drift { 0% { transform: translate(0, 0); opacity: 0; } 20% { opacity: 1; } 80% { opacity: 1; } 100% { transform: translate(14px, -10px); opacity: 0; } }

    .art-per { display: flex; gap: 8px; width: 100%; height: 100%; align-items: flex-end; }
    .art-per div { flex: 1; border: 1px solid var(--line-2); border-radius: 8px; height: 88%; padding: 8px; display: flex; flex-direction: column; gap: 5px; background: var(--card); }
    .art-per div.neg { border-style: dashed; background: var(--bg-2); }
    .art-per b { display: block; width: 18px; height: 18px; border-radius: 50%; background: var(--felt-tint); }
    .art-per div.neg b { background: var(--danger-bg); }
    .art-per s { display: block; height: 5px; border-radius: 9px; background: var(--line); overflow: hidden; text-decoration: none; }
    .art-per s::before { content: ""; display: block; height: 100%; width: var(--w); background: var(--sourced); animation: grow 3.6s var(--ease) infinite; transform-origin: left; }
    @keyframes grow { 0% { transform: scaleX(0); } 45%, 100% { transform: scaleX(1); } }

    .art-spec { width: 100%; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; gap: 6px; font-family: var(--mono); font-size: 11px; }
    .art-spec span { display: flex; align-items: center; gap: 6px; padding: 3px 8px; border-radius: 5px; background: var(--bg-2); color: var(--soft); animation: tick 4.8s var(--ease) infinite; }
    .art-spec span::before { content: "✓"; color: var(--sourced); font-weight: 700; }
    .art-spec span:nth-child(2) { animation-delay: .4s; }
    .art-spec span:nth-child(3) { animation-delay: .8s; }
    @keyframes tick { 0%, 8% { opacity: 0; transform: translateX(-6px); } 18%, 85% { opacity: 1; transform: none; } 100% { opacity: 0; } }

    /* ── Evidence ── */
    .split { display: grid; grid-template-columns: 1fr 1fr; gap: 56px; align-items: center; }
    .levels { margin-top: 32px; display: grid; gap: 14px; }
    .level { display: grid; grid-template-columns: 104px 1fr; gap: 16px; align-items: baseline; }
    .level .ev { justify-self: start; font-size: 12.5px; padding: 3px 11px; }
    .level p { color: var(--soft); font-size: 15px; }
    .level b { color: var(--ink); font-weight: 600; }

    .why { border: 1px solid var(--line-2); border-radius: 14px; background: var(--card); box-shadow: var(--shadow); overflow: hidden; }
    .why-h { padding: 16px 20px; border-bottom: 1px solid var(--line); }
    .why-h strong { font-family: var(--serif); font-size: 18px; }
    .why-h p { color: var(--soft); font-size: 13.5px; margin-top: 2px; }
    .why-row { padding: 14px 20px; border-bottom: 1px solid var(--line); font-size: 14px; }
    .why-row:last-child { border-bottom: 0; }
    .why-top { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
    .why-src { margin-top: 8px; padding-left: 12px; border-left: 2px solid var(--line); font-size: 12.5px; color: var(--soft); display: grid; gap: 4px; }
    .why-src a { color: var(--felt); }
    /* The downgrade: the model claims "Sourced", no signal backs it, felt settles on "Hypothesis". */
    .claim { position: relative; display: inline-grid; justify-items: end; }
    .claim > * { grid-area: 1 / 1; }
    .claim .from { animation: claim-from 6s var(--ease) infinite; }
    .claim .to { animation: claim-to 6s var(--ease) infinite; }
    @keyframes claim-from { 0%, 30% { opacity: 1; transform: none; text-decoration: none; } 38% { opacity: 1; text-decoration: line-through; } 48%, 92% { opacity: 0; transform: translateY(-6px); } 100% { opacity: 1; transform: none; } }
    @keyframes claim-to { 0%, 42% { opacity: 0; transform: translateY(6px); } 52%, 90% { opacity: 1; transform: none; } 98%, 100% { opacity: 0; } }
    .claim-note { font-size: 12px; color: var(--faint); margin-top: 6px; font-family: var(--mono); }

    /* ── Output ── */
    .outs { display: grid; gap: 12px; margin-top: 32px; }
    .out { display: grid; grid-template-columns: 38px 1fr; gap: 14px; align-items: start; }
    .out-ic { width: 38px; height: 38px; border-radius: 10px; background: var(--felt-bg); color: var(--felt); display: flex; align-items: center; justify-content: center; }
    .out-ic svg { width: 18px; height: 18px; }
    .out strong { display: block; font-size: 15.5px; }
    .out p { color: var(--soft); font-size: 14.5px; }
    .out code, .lede code, .guard code { font-family: var(--mono); font-size: .88em; background: var(--bg-2); border: 1px solid var(--line); border-radius: 5px; padding: 1px 5px; }

    .code { border-radius: 14px; background: var(--term); color: var(--term-text); box-shadow: var(--shadow); overflow: hidden; border: 1px solid color-mix(in srgb, var(--term-text) 10%, transparent); }
    .code-bar { display: flex; align-items: center; gap: 8px; padding: 11px 16px; border-bottom: 1px solid rgba(255, 255, 255, .08); font-family: var(--mono); font-size: 12px; color: rgba(236, 231, 223, .55); }
    .code-bar i { width: 10px; height: 10px; border-radius: 50%; background: rgba(255, 255, 255, .14); }
    .code-bar span { margin-left: 8px; }
    .code pre { margin: 0; padding: 18px 20px; font-family: var(--mono); font-size: 12.8px; line-height: 1.65; overflow-x: auto; }
    .tk-k { color: #9fd0bd; }
    .tk-s { color: #e8c98f; }
    .tk-n { color: #f0a58f; }
    .tk-c { color: rgba(236, 231, 223, .45); }
    .tk-b { color: #b5b0e8; }

    /* ── Guardrails ── */
    .guards { display: grid; grid-template-columns: repeat(3, 1fr); margin-top: 48px; border-top: 1px solid var(--line); border-left: 1px solid var(--line); }
    .guard { padding: 28px 26px; border-right: 1px solid var(--line); border-bottom: 1px solid var(--line); transition: background-color .3s; }
    .guard:hover { background: var(--card); }
    .guard svg { width: 22px; height: 22px; color: var(--felt); }
    .guard h3 { font-size: 19px; margin-top: 16px; }
    .guard p { color: var(--soft); font-size: 14.5px; margin-top: 8px; }

    /* ── Stats ── */
    .stats { display: grid; grid-template-columns: repeat(4, 1fr); }
    .stat { padding: 40px 32px; }
    .stat + .stat { border-left: 1px solid var(--line); }
    .stat b { display: block; font-family: var(--serif); font-size: clamp(40px, 5vw, 60px); line-height: 1; letter-spacing: -.03em; color: var(--felt); font-variant-numeric: tabular-nums; }
    .stat span { display: block; margin-top: 10px; color: var(--soft); font-size: 14.5px; }

    /* ── Self-host ── */
    .term-line { display: block; white-space: pre-wrap; padding-left: 2ch; text-indent: -2ch; }
    .term-line.cmt { color: rgba(236, 231, 223, .45); }
    .term-line.cmd::before { content: "$ "; color: #9fd0bd; }
    .term-line.out { color: #9fd0bd; }
    .copy { margin-left: auto; font-family: var(--sans); font-size: 12px; color: rgba(236, 231, 223, .75); border: 1px solid rgba(255, 255, 255, .14); border-radius: 6px; padding: 3px 10px; transition: background-color .2s; }
    .copy:hover { background: rgba(255, 255, 255, .08); }

    /* ── CTA + footer ── */
    .cta { text-align: center; padding: 104px 56px; position: relative; overflow: hidden; }
    .cta .mark-big { width: 64px; height: 64px; margin: 0 auto 26px; color: var(--felt); }
    .cta h2 { font-size: clamp(34px, 5vw, 56px); line-height: 1.06; }
    .cta .lede { margin: 18px auto 0; }
    .cta .hero-cta { justify-content: center; }
    .license-note { margin-top: 26px; font-size: 14px; color: var(--soft); }
    .license-note a { color: var(--ink); text-decoration: underline; text-underline-offset: 3px; text-decoration-color: var(--line); }
    .license-note a:hover { text-decoration-color: currentColor; }
    .foot { display: flex; flex-wrap: wrap; gap: 16px 28px; align-items: center; padding: 26px 56px; font-size: 13px; color: var(--faint); }
    .foot a:hover { color: var(--ink); }
    .foot .grow { flex: 1; }

    /* Reveal on scroll (only when the script runs; content is visible without it). */
    .js .reveal { opacity: 0; transform: translateY(18px); transition: opacity .8s var(--ease), transform .8s var(--ease); }
    .js .reveal.in { opacity: 1; transform: none; }

    @media (max-width: 1020px) {
        .run-cols { grid-template-columns: 1fr 1fr; }
        .run-cols .col:first-child { grid-column: 1 / -1; border-bottom: 1px solid var(--line); }
        .run-cols .col:nth-child(2) { border-left: 0; }
        .sig-list { display: grid; grid-template-columns: 1fr 1fr; gap: 0 8px; }
        .flow { grid-template-columns: 1fr 1fr; }
        .flow-step:nth-child(3) { border-left: 0; }
        .flow-step:nth-child(n+3) { border-top: 1px solid var(--line); }
        .flow-step:nth-child(2)::after { display: none; }
        .split { grid-template-columns: 1fr; gap: 40px; }
        .guards { grid-template-columns: 1fr 1fr; }
        .nav-links { display: none; }
    }
    @media (max-width: 680px) {
        .pad { padding: 72px 22px; }
        .pad-sm { padding: 44px 22px; }
        .hero { padding: 64px 22px 40px; }
        .cta { padding: 80px 22px; }
        .foot { padding: 24px 22px; }
        .nav-in { padding: 0 16px; gap: 12px; }
        .run-cols { grid-template-columns: 1fr; }
        .run-cols .col + .col { border-left: 0; border-top: 1px solid var(--line); }
        .sig-list { display: block; }
        .run-dims { display: none; }
        .run-bar { flex-wrap: wrap; row-gap: 8px; }
        .steps { margin-left: 0; flex-wrap: wrap; }
        .flow, .guards { grid-template-columns: 1fr; }
        .flow-step + .flow-step { border-left: 0; border-top: 1px solid var(--line); }
        .flow-step::after { display: none; }
        .stats { grid-template-columns: 1fr 1fr; }
        .stat:nth-child(3) { border-left: 0; }
        .stat:nth-child(n+3) { border-top: 1px solid var(--line); }
        .level { grid-template-columns: 1fr; gap: 6px; }
        .hide-sm { display: none; }
    }

    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after { animation: none !important; transition: none !important; }
        html { scroll-behavior: auto; }
        .js .reveal { opacity: 1; transform: none; }
        .claim .to { opacity: 1; }
        .claim .from { opacity: 0; }
    }
</style>
