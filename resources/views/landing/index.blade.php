@php
    $github = config('felt.brand.github_url');
    $vidual = config('felt.brand.vidual_url');
    // No version number here: this page is public, and an exact version tells a scanner which advisories
    // to try. Signed-in operators see it in the app footer.

    $marquee = ['Website crawl', 'Web research', 'Google Keyword Planner', 'Google reviews', 'Meta Ad Library', 'Meta Marketing API', 'Anthropic Claude', 'Local LLM (OpenAI-compatible)', 'Customer CSV, local only', 'JSON Schema 2020-12', 'PDF report', 'Sanctum API', 'PostgreSQL', 'Redis', 'Docker'];

    // The hero run. Rendered in its final state; scripts.blade.php replays it with the data-at times (ms).
    // Content mirrors the "Weinbar Kellerkind" demo client that `felt:demo` builds on fake connectors.
    $signals = [
        ['#4c8a77', 'Wine flights of three glasses, changing every week', 'website · /karte', 300],
        ['#c08a2e', '“Perfect for a relaxed evening, they explain every wine”', 'google reviews · ★★★★★', 850],
        ['#5b84a8', 'weinbar münchen', 'keyword planner · 2.9k / mo', 1400],
        ['#b8664f', 'Tasting evening every Thursday', 'meta ad library · competitor', 1950],
        ['#8a7bb8', 'After-work crowd in Haidhausen, mostly 25–44', 'web research · city guide', 2500],
        ['#4c8a77', 'Private tastings for teams and birthdays', 'website · /events', 3050],
    ];
    $personas = [
        ['Discerning Regular Lena', 'Buyer', false, [80, 10, 10], 4200, [
            ['Age 25–44', 's'], ['Discover new wines by the glass', 's'], ['Comes on weekday evenings', 'p'],
        ]],
        ['Curious Newcomer Jonas', 'Buyer', false, [70, 15, 15], 5000, [
            ['Relaxed evening with friends', 's'], ['Wine lists feel intimidating', 's'], ['Finds bars on Instagram', 'h'],
        ]],
        ['Deal Seeker Chris', 'Negative', true, [40, 40, 20], 5800, [
            ['Only comes for discounts', 'p'], ['→ becomes exclusions', null],
        ]],
    ];
    $evLabel = ['s' => 'Sourced', 'p' => 'Plausible', 'h' => 'Hypothesis'];
    $spec = [
        ['grp', 'Meta · interests', null, 7000],
        ['ok', 'Wine', '990100000001', 7400],
        ['ok', 'Wine tasting', '990100000002', 7800],
        ['swap', 'Gourmet → Gourmet (food & drink)', 'replaced', 8200],
        ['drop', 'Natural wines', 'no such option', 8600],
        ['ex', 'Fast food', 'excluded · Chris', 9000],
        ['grp', 'Google · keywords', null, 9500],
        ['ok', '[weinbar münchen]', '2.9k · €1.02–2.65', 9900],
        ['ex', 'kostenlos', 'negative', 10300],
    ];
    $specMark = ['ok' => '✓', 'swap' => '↺', 'drop' => '✕', 'ex' => '−'];

    $statement = 'felt is the research step *before* the media plan. No black-box audiences, no invented interests: every persona attribute *links back to its source,* and every Meta interest is *checked against the real targeting API* before it reaches the spec.';

    $stats = [
        ['5', 'public research sources'],
        ['3–6', 'personas per client'],
        ['1', 'negative persona, always'],
        ['0', 'unvalidated interests'],
    ];

    // [kind, text]: "cmd" lines are what the copy button puts on the clipboard.
    $terminal = [
        ['cmt', '# 1 · clone and configure'],
        ['cmd', 'git clone '.$github.'.git && cd felt'],
        ['cmd', 'cp .env.example .env   # set DB_PASSWORD and FELT_ADMIN_*'],
        ['cmd', 'docker compose run --rm --no-deps app php artisan key:generate --show'],
        ['cmt', '# 2 · app, queue worker, scheduler, postgres, redis'],
        ['cmd', 'docker compose up --build -d'],
        ['cmt', '# 3 · three demo clients, all on fakes: no API key needed'],
        ['cmd', 'docker compose exec app php artisan felt:demo'],
        ['out', '✓ felt is up on :8000, sign in with your admin account'],
    ];
    $terminalCopy = collect($terminal)->where(0, 'cmd')->pluck(1)->implode("\n");

    $mark = '<svg viewBox="0 0 32 32" fill="currentColor" aria-hidden="true"><g opacity=".45"><circle cx="5.9" cy="7.8" r="2.4"/><circle cx="12.63" cy="7.8" r="2.4"/><circle cx="19.37" cy="7.8" r="2.4"/><circle cx="26.1" cy="7.8" r="2.4"/></g><g opacity=".72"><rect x="3.5" y="13" width="11" height="6" rx="3"/><rect x="17.5" y="13" width="11" height="6" rx="3"/></g><rect x="3.5" y="21" width="25" height="6" rx="3"/></svg>';
    $gh = '<svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.013 8.013 0 0016 8c0-4.42-3.58-8-8-8z"/></svg>';

    // Statement words, with *emphasis* kept as <em>, each word in a span the scroll script lights up.
    $statementHtml = preg_replace_callback('/\*([^*]+)\*|(\S+)/u', static function (array $m): string {
        $words = preg_split('/\s+/', trim($m[1] !== '' ? $m[1] : $m[2])) ?: [];
        $spans = implode(' ', array_map(static fn (string $w): string => '<span class="w">'.e($w).'</span>', $words));

        return $m[1] !== '' ? '<em>'.$spans.'</em>' : $spans;
    }, $statement);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>felt · Outside-in audience research for agencies</title>
    <meta name="description" content="felt researches a client's market from public signals, derives personas whose every attribute carries evidence, and exports a validated targeting spec for Meta, Google, LinkedIn and TikTok.">
    @include('partials.head')
    <script>document.documentElement.classList.add('js');</script>
    @include('landing.partials.styles')
</head>
<body>
<a class="skip" href="#main">Skip to content</a>

<header class="nav">
    <div class="nav-in">
        <a href="{{ url('/') }}" class="brand">{!! $mark !!}<span>felt</span></a>
        <nav class="nav-links" aria-label="Sections">
            <a href="#how">How it works</a>
            <a href="#evidence">Evidence</a>
            <a href="#output">Output</a>
            <a href="#guardrails">Guardrails</a>
            <a href="#self-host">Self-host</a>
        </nav>
        <div class="nav-right">
            <button type="button" class="icon-btn" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode">
                <svg class="theme-moon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16.5 12.2A7 7 0 0 1 7.8 3.5a7 7 0 1 0 8.7 8.7Z"/></svg>
                <svg class="theme-sun" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><circle cx="10" cy="10" r="3.4"/><path d="M10 2v1.6M10 16.4V18M2 10h1.6M16.4 10H18M4.3 4.3l1.15 1.15M14.55 14.55l1.15 1.15M4.3 15.7l1.15-1.15M14.55 5.45l1.15-1.15"/></svg>
            </button>
            <a href="{{ $github }}" class="icon-btn hide-sm" aria-label="felt on GitHub" title="felt on GitHub" target="_blank" rel="noopener noreferrer">{!! $gh !!}</a>
            <a href="{{ route('login') }}" class="signin">Sign in</a>
            <a href="{{ $vidual }}" class="btn btn-primary btn-sm" target="_blank" rel="noopener noreferrer">Talk to vidual <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg></a>
        </div>
    </div>
</header>

<main id="main" class="shell">

    {{-- ── Hero ── --}}
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-grid" aria-hidden="true"></div>
        <div class="hero-copy">
            <span class="eyebrow">Outside-in audience research · for agencies</span>
            <h1 id="hero-title">Personas you can defend.<br>Targeting you can ship.</h1>
            <p class="lede">felt researches a client's market from public signals (their website, web research, search demand, reviews and competitor ads), derives 3–6 personas where every attribute shows its evidence, and hands you a validated targeting spec for Meta and Google, plus LinkedIn for B2B and recruiting and TikTok for consumer audiences.</p>
            <div class="hero-cta">
                <a href="{{ route('login') }}" class="btn btn-primary">Sign in
                    <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg>
                </a>
                <a href="#how" class="btn btn-line">See how it works</a>
            </div>
            <p class="hero-note">Self-hosted, DACH-first, runs on deterministic fakes until you add API keys.</p>
        </div>

        <figure class="run" id="run" aria-label="Animated example: a research run for a demo client, from signals to personas to a targeting spec" style="margin-left:0;margin-right:0;margin-bottom:0">
            <div class="run-bar">
                <span class="run-title">Weinbar Kellerkind</span>
                <span class="run-dims">B2C · Hyperlocal · Impulse · Low ticket · demo data</span>
                <div class="steps" aria-hidden="true">
                    <span class="step on" data-step="0"><i></i><span>Plan</span></span>
                    <span class="step on" data-step="1"><i></i><span>Research</span></span>
                    <span class="step on" data-step="2"><i></i><span>Personas</span></span>
                    <span class="step on" data-step="3"><i></i><span>Spec</span></span>
                </div>
            </div>
            <div class="run-cols">
                <div class="col">
                    <div class="col-h">Signals <b data-count="64">64</b></div>
                    <div class="sig-list">
                        @foreach ($signals as [$color, $text, $meta, $at])
                            <div class="sig" data-at="{{ $at }}">
                                <span class="dot" style="background: {{ $color }}"></span>
                                <div>{{ $text }}<small>{{ $meta }}</small></div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="col">
                    <div class="col-h">Personas <b>4</b></div>
                    @foreach ($personas as [$name, $type, $negative, $bar, $at, $attrs])
                        <div @class(['pcard', 'neg' => $negative]) data-at="{{ $at }}">
                            <div class="pcard-h"><strong>{{ $name }}</strong><span @class(['tag', 'neg' => $negative])>{{ $type }}</span></div>
                            <div class="ebar" aria-hidden="true">
                                <span class="s" style="--w: {{ $bar[0] }}%; width: {{ $bar[0] }}%"></span>
                                <span class="p" style="--w: {{ $bar[1] }}%; width: {{ $bar[1] }}%"></span>
                                <span class="h" style="--w: {{ $bar[2] }}%; width: {{ $bar[2] }}%"></span>
                            </div>
                            @foreach ($attrs as [$label, $level])
                                <div class="attr"><span>{{ $label }}</span>@if ($level)<span class="ev ev-{{ $level }}">{{ $evLabel[$level] }}</span>@endif</div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="col spec">
                    <div class="col-h">Targeting spec <b>v1</b></div>
                    @foreach ($spec as [$kind, $key, $value, $at])
                        @if ($kind === 'grp')
                            <div class="spec-grp" data-at="{{ $at }}">{{ $key }}</div>
                        @else
                            <div class="line {{ $kind }}" data-at="{{ $at }}">
                                <span class="mk" aria-hidden="true">{{ $specMark[$kind] }}</span>
                                <span class="k">{{ $key }}</span>
                                <span class="v">{{ $value }}</span>
                            </div>
                        @endif
                    @endforeach
                    <div class="reach" data-at="10900"><span>Meta reach estimate</span><b>6.3k – 7.4k · ok</b></div>
                </div>
            </div>
        </figure>
    </section>

    {{-- ── Sources marquee ── --}}
    <div class="sec" aria-label="Sources and building blocks">
        <div class="marquee">
            <div class="marquee-track">
                @foreach ([0, 1] as $copy)
                    @foreach ($marquee as $item)
                        <span @if ($copy === 1) aria-hidden="true" @endif>{{ $item }}</span>
                    @endforeach
                @endforeach
            </div>
        </div>
    </div>

    {{-- ── Statement ── --}}
    <section class="sec pad" aria-label="What felt is">
        <p class="statement" id="statement">{!! $statementHtml !!}</p>
    </section>

    {{-- ── How it works ── --}}
    <section class="sec pad" id="how" aria-labelledby="how-title">
        <div class="reveal">
            <span class="eyebrow">How it works</span>
            <h2 class="h2" id="how-title">From a website address to a spec your media buyer can use.</h2>
            <p class="lede">Each step runs as a queued job with live progress. Only one run per client is active at a time, and every result is versioned.</p>
        </div>
        <div class="flow reveal">
            <div class="flow-step">
                <div class="flow-art"><div class="art-dims" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div></div>
                <span class="flow-n">01 · Plan</span>
                <h3>Five dimensions</h3>
                <p>Market relationship, reach, decision mode, campaign goal and ticket size decide which sources are researched and which persona types are built.</p>
            </div>
            <div class="flow-step">
                <div class="flow-art"><div class="art-sig" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></div></div>
                <span class="flow-n">02 · Research</span>
                <h3>Public signals</h3>
                <p>Website crawl, web research, Keyword Planner, Google reviews and Meta Ad Library. Every signal keeps its source URL and retrieval time.</p>
            </div>
            <div class="flow-step">
                <div class="flow-art"><div class="art-per" aria-hidden="true"><div><b></b><s style="--w:80%"></s><s style="--w:55%"></s></div><div><b></b><s style="--w:70%"></s><s style="--w:40%"></s></div><div class="neg"><b></b><s style="--w:45%"></s><s style="--w:30%"></s></div></div></div>
                <span class="flow-n">03 · Personas</span>
                <h3>Evidence on every line</h3>
                <p>3–6 personas, always exactly one negative persona. Its interests and keywords become exclusions for the others.</p>
            </div>
            <div class="flow-step">
                <div class="flow-art"><div class="art-spec" aria-hidden="true"><span>interest · 9901…01</span><span>[keyword] · 2.9k/mo</span><span>reach · ok</span></div></div>
                <span class="flow-n">04 · Spec</span>
                <h3>Meta, Google, LinkedIn, TikTok</h3>
                <p>Validated interests, TikTok categories and LinkedIn job titles with real IDs, keywords with volume and CPC, geo, exclusions, reach estimates and policy warnings.</p>
            </div>
        </div>
    </section>

    {{-- ── Evidence ── --}}
    <section class="sec pad" id="evidence" aria-labelledby="evidence-title">
        <div class="split">
            <div class="reveal">
                <span class="eyebrow">Evidence levels</span>
                <h2 class="h2" id="evidence-title">The model proposes. The signals decide.</h2>
                <p class="lede">Every persona attribute is linked to the signals behind it, and its level is derived from those links rather than taken from the model. A claim can only ever move down.</p>
                <div class="levels">
                    <div class="level"><span class="ev ev-s">Sourced</span><p><b>Stated</b> in at least one linked source: a page, a review, an ad.</p></div>
                    <div class="level"><span class="ev ev-p">Plausible</span><p><b>Inferred</b> from two or more linked signals.</p></div>
                    <div class="level"><span class="ev ev-h">Hypothesis</span><p><b>Everything else.</b> Verify with the client before spending budget on it.</p></div>
                </div>
            </div>
            <div class="why reveal" aria-label="Example persona attributes with their evidence">
                <div class="why-h">
                    <strong>Discerning Regular Lena</strong>
                    <p>Buyer, 25–44, München-Haidhausen (+8 km)</p>
                </div>
                <div class="why-row">
                    <div class="why-top"><span>Goal: discover new wines without committing to a full bottle</span><span class="ev ev-s">Sourced</span></div>
                    <div class="why-src">
                        <span>“Wine flights of three glasses, changing every week”, <a href="#evidence">example-weinbar.de</a></span>
                    </div>
                </div>
                <div class="why-row">
                    <div class="why-top"><span>Comes on weekday evenings after work</span><span class="ev ev-p">Plausible</span></div>
                    <div class="why-src">
                        <span>“After-work crowd in Haidhausen”, web research</span>
                        <span>“Tasting evening every Thursday”, competitor ad</span>
                    </div>
                </div>
                <div class="why-row">
                    <div class="why-top">
                        <span>Books tables through Instagram messages</span>
                        <span class="claim" aria-label="Claimed Sourced by the model, downgraded to Hypothesis">
                            <span class="ev ev-s from" aria-hidden="true">Sourced</span>
                            <span class="ev ev-h to" aria-hidden="true">Hypothesis</span>
                        </span>
                    </div>
                    <p class="claim-note">model said “sourced” · linked signals: 0 → hypothesis</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ── Output ── --}}
    <section class="sec pad" id="output" aria-labelledby="output-title">
        <div class="split">
            <div class="reveal">
                <span class="eyebrow">Output</span>
                <h2 class="h2" id="output-title">One spec, wherever it needs to go.</h2>
                <p class="lede">Specs are immutable and versioned: a rebuild creates the next version, and every version is validated against a JSON Schema before it is stored.</p>
                <div class="outs">
                    <div class="out"><span class="out-ic"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="14" height="14" rx="2"/><path d="M6.5 7.5h7M6.5 10.5h7M6.5 13.5h4"/></svg></span><div><strong>Web report and PDF</strong><p>Persona cards with evidence, targeting per platform, warnings. Ready to send to the client.</p></div></div>
                    <div class="out"><span class="out-ic"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 4C5 4 5 5.5 5 7s-1 3-2 3c1 0 2 1.5 2 3s0 3 2 3M13 4c2 0 2 1.5 2 3s1 3 2 3c-1 0-2 1.5-2 3s0 3-2 3"/></svg></span><div><strong>Versioned JSON</strong><p>Platform-ready: interest IDs, keywords with match types, geo, exclusions, seeds.</p></div></div>
                    <div class="out"><span class="out-ic"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7" cy="10" r="3"/><path d="M10 10h7M14.5 10v3M17 10v2"/></svg></span><div><strong>Token-protected API</strong><p><code>GET /api/projects/{id}/spec</code> with a read-only Sanctum token, for the other vidual labs tools.</p></div></div>
                </div>
            </div>
            <div class="code reveal" role="region" aria-label="Excerpt of a targeting spec">
                <div class="code-bar"><i></i><i></i><i></i><span>weinbar-kellerkind.spec.v1.json</span></div>
<pre><code>{
  <span class="tk-k">"schema_version"</span>: <span class="tk-s">"4.0.0"</span>,
  <span class="tk-k">"personas"</span>: [{
    <span class="tk-k">"name"</span>: <span class="tk-s">"Discerning Regular Lena"</span>,
    <span class="tk-k">"evidence"</span>: {
      <span class="tk-k">"sourced"</span>: <span class="tk-n">8</span>, <span class="tk-k">"plausible"</span>: <span class="tk-n">1</span>, <span class="tk-k">"hypothesis"</span>: <span class="tk-n">1</span>
    },
    <span class="tk-k">"meta"</span>: {
      <span class="tk-k">"interests"</span>: [{
        <span class="tk-k">"id"</span>: <span class="tk-s">"990100000001"</span>, <span class="tk-k">"name"</span>: <span class="tk-s">"Wine"</span>,
        <span class="tk-k">"validated"</span>: <span class="tk-b">true</span>, <span class="tk-k">"match"</span>: <span class="tk-s">"exact"</span>
      }, <span class="tk-c">…</span>],
      <span class="tk-k">"exclusions"</span>: {
        <span class="tk-k">"interests"</span>: [{ <span class="tk-k">"name"</span>: <span class="tk-s">"Fast food"</span>, <span class="tk-c">…</span> }]
      },
      <span class="tk-k">"reach_estimate"</span>: { <span class="tk-k">"lower"</span>: <span class="tk-n">6268</span>, <span class="tk-k">"upper"</span>: <span class="tk-n">7374</span> }
    },
    <span class="tk-k">"google"</span>: {
      <span class="tk-k">"keywords"</span>: [{ <span class="tk-k">"text"</span>: <span class="tk-s">"weinbar münchen"</span>, <span class="tk-c">…</span> }],
      <span class="tk-k">"negative_keywords"</span>: [{ <span class="tk-k">"text"</span>: <span class="tk-s">"kostenlos"</span>, <span class="tk-c">…</span> }]
    }
  }, <span class="tk-c">…</span>]
}</code></pre>
            </div>
        </div>
    </section>

    {{-- ── Guardrails ── --}}
    <section class="sec pad" id="guardrails" aria-labelledby="guard-title">
        <div class="reveal">
            <span class="eyebrow">Guardrails</span>
            <h2 class="h2" id="guard-title">Built so nothing embarrassing reaches an ad account.</h2>
        </div>
        <div class="guards reveal">
            <div class="guard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="6"/><path d="m20 20-4.5-4.5M8.5 11l1.8 1.8 3.4-3.6"/></svg>
                <h3>No unvalidated interest</h3>
                <p>Every Meta interest is checked via targeting search, replaced by the closest real option or dropped, with a warning either way.</p>
            </div>
            <div class="guard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8"/><path d="m6.5 6.5 11 11"/></svg>
                <h3>Sensitive segments stay out</h3>
                <p>Health, religion, politics, sexual orientation, ethnicity and trade union membership are never targeted. They are excluded and flagged as critical.</p>
            </div>
            <div class="guard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.4 8 8 9 4.6-1 8-4.5 8-9V6l-8-3Z"/><path d="M12 9v4M12 16h.01"/></svg>
                <h3>Special ad categories</h3>
                <p>Employment, housing, financial products and social issues are detected; age, gender, postal-code and lookalike options are removed.</p>
            </div>
            <div class="guard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                <h3>Confidential stays local</h3>
                <p>The client briefing and anything derived from it only ever reach a local model. There is no fallback to the cloud.</p>
            </div>
            <div class="guard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h10M4 18h6"/><circle cx="18" cy="16" r="3"/></svg>
                <h3>Customer data, aggregated</h3>
                <p>A CSV import never reads identifying columns, keeps only groups of five or more, encrypted, and deletes the upload.</p>
            </div>
            <div class="guard">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16v10H4z"/><path d="M8 11h.01M12 11h.01M16 11h.01M8 14h8"/></svg>
                <h3>Works without keys</h3>
                <p>Every connector and both models have deterministic fakes. Try the full pipeline before you wire up a single API.</p>
            </div>
        </div>
    </section>

    {{-- ── Stats ── --}}
    <section class="sec" aria-label="felt in numbers">
        <div class="stats">
            @foreach ($stats as [$n, $label])
                <div class="stat reveal"><b>{{ $n }}</b><span>{{ $label }}</span></div>
            @endforeach
        </div>
    </section>

    {{-- ── Self-host ── --}}
    <section class="sec pad" id="self-host" aria-labelledby="host-title">
        <div class="split">
            <div class="reveal">
                <span class="eyebrow">Self-host</span>
                <h2 class="h2" id="host-title">One agency, one installation, your servers.</h2>
                <p class="lede">Laravel, PostgreSQL and Redis in Docker Compose. Bring an Anthropic key for the cloud model, a local OpenAI-compatible model for confidential input, and Meta, Google, LinkedIn and TikTok credentials when you are ready. Until then, felt runs on fakes.</p>
                <div class="hero-cta">
                    <a href="{{ $github }}" class="btn btn-line" target="_blank" rel="noopener noreferrer">{!! $gh !!} Read the setup guide</a>
                </div>
            </div>
            <div class="code reveal" role="region" aria-label="Setup commands">
                <div class="code-bar"><i></i><i></i><i></i><span>~/felt</span>
                    <button type="button" class="copy" data-copy="{{ $terminalCopy }}">Copy</button>
                </div>
<pre><code>@foreach ($terminal as [$kind, $text])<span class="term-line {{ $kind }}">{{ $text }}</span>@endforeach</code></pre>
            </div>
        </div>
    </section>

    {{-- ── CTA ── --}}
    <section class="sec cta" aria-labelledby="cta-title">
        <div class="hero-grid" aria-hidden="true"></div>
        <div style="position: relative">
            <div class="mark-big">{!! $mark !!}</div>
            <h2 id="cta-title">Know who to target.<br>And why.</h2>
            <p class="lede">felt is part of the vidual labs suite, next to lodgely for lead intake and vigilo for ad monitoring.</p>
            <div class="hero-cta">
                <a href="{{ $vidual }}" class="btn btn-primary" target="_blank" rel="noopener noreferrer">Talk to vidual <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 8h10M9 4l4 4-4 4"/></svg></a>
                <a href="{{ route('login') }}" class="btn btn-line">Sign in</a>
            </div>
            <p class="license-note">Free for noncommercial use. Commercial use needs a license from <a href="{{ $vidual }}" target="_blank" rel="noopener noreferrer">vidual</a>.</p>
        </div>
    </section>

    <footer class="sec foot">
        <a href="{{ url('/') }}" class="brand" style="font-size: 17px">{!! $mark !!}<span>felt</span></a>
        <span class="grow">Outside-in audience research. Source available under the PolyForm Noncommercial License.</span>
        <a href="{{ $github }}" target="_blank" rel="noopener noreferrer">GitHub</a>
        <a href="{{ $vidual }}" target="_blank" rel="noopener noreferrer">vidual labs</a>
        <a href="{{ $vidual }}" target="_blank" rel="noopener noreferrer">Commercial license</a>
        <a href="{{ route('login') }}">Sign in</a>
    </footer>
</main>

@include('landing.partials.scripts')
</body>
</html>
