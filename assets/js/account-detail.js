// assets/js/account-detail.js — Pantalla de una cuenta o tarjeta: cifras, gráficas y movimientos (views/account_detail.php).
(function () {
    'use strict';

    const $ = id => document.getElementById(id);
    const switcher = $('rp-switch');
    if (!switcher) return;                       // la cuenta no existe: solo está el aviso
    switcher.addEventListener('change', () => { location.href = switcher.value; });

    const ENDPOINT = 'ajax/account_report.php';
    const box = $('rp-body'), state = $('rp-state');
    const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    // Colores de las series, validados para daltonismo en cada tema (el orden importa)
    const COLORS = {
        light: { income: '#00b894', in: '#257de0', expense: '#ec4647', out: '#6a4ce2', charge: '#ec4647', payment: '#00b894', refund: '#257de0', line: '#257de0' },
        dark:  { income: '#00a888', in: '#338ced', expense: '#eb6263', out: '#9887ef', charge: '#eb6263', payment: '#00a888', refund: '#338ced', line: '#338ced' },
    };
    const SERIES = { income: 'Ingresos', in: 'Entradas', expense: 'Gastos', out: 'Salidas', charge: 'Consumos', payment: 'Pagos', refund: 'Devoluciones' };

    let period = '6m', currency = 'DOP', filter = 'all', data = null, seq = 0, movSeq = 0, page = 1;
    const charts = {};

    const money = n => CF.money(n, data.account.currency);
    const signed = n => (n < 0 ? '− ' : '+ ') + money(Math.abs(n));
    const day = (iso, year = false) => {
        const [y, m, d] = iso.split('-').map(Number);
        return `${d} ${MONTHS[m - 1]}` + (year || y !== new Date().getFullYear() ? ` ${y}` : '');
    };
    const short = v => {
        const a = Math.abs(v);
        return a >= 1e6 ? +(v / 1e6).toFixed(1) + ' M' : a >= 1e3 ? +(v / 1e3).toFixed(1) + ' k' : String(v);
    };
    const empty = text => `<div class="rp-empty"><i class="fas fa-chart-simple" aria-hidden="true"></i>${CF.esc(text)}</div>`;

    async function ask(action, extra = {}) {
        const body = new URLSearchParams({ action, id: box.dataset.id, period, currency, today: CF.today(), ...extra });
        return cfJson(ENDPOINT, { method: 'POST', body });
    }

    async function load() {
        const mine = ++seq;
        movSeq++;
        if (data) box.classList.add('is-loading'); else state.innerHTML = cfLoading();
        try {
            const res = await ask('report');
            if (mine !== seq) return;
            data = res;
            currency = data.account.currency === 'USD' ? 'USD' : 'DOP';
            filter = 'all';
            state.innerHTML = '';
            box.hidden = false;
            render();
        } catch (e) {
            if (mine !== seq) return;
            if (data) CF.error('No se pudieron cargar los datos.', e.message, { tag: 'AccountDetail' });
            else cfShowError(state, 'No se pudieron cargar los datos.', e.message, load);
        } finally {
            if (mine === seq) box.classList.remove('is-loading');
        }
    }

    /* ── Cifras del período ───────────────────────────────────────── */
    // good: 'up' si subir es buena noticia (ingresos, pagos), 'down' si lo es bajar (gastos, consumos)
    function delta(key, good) {
        if (!data.previous) return '';
        const now = data.totals[key], before = data.previous[key];
        if (!before) return now ? '<em class="rp-delta">antes: nada</em>' : '';
        const pct = Math.round((now - before) / before * 100);
        if (!pct) return '<em class="rp-delta">igual que antes</em>';
        const tone = (pct > 0) === (good === 'up') ? 'is-good' : 'is-bad';
        return `<em class="rp-delta ${tone}"><i class="fas fa-arrow-${pct > 0 ? 'up' : 'down'}" aria-hidden="true"></i> ${Math.abs(pct)}% ${pct > 0 ? 'más' : 'menos'}</em>`;
    }

    function stat(icon, label, value, extra = '', cls = '', wide = false) {
        return `<div class="cf-stat ${wide ? 'is-wide' : ''}"><small><i class="fas ${icon}" aria-hidden="true"></i> ${label}</small>
            <b class="${cls}">${value}</b>${extra}</div>`;
    }

    function renderStats() {
        const a = data.account, t = data.totals;
        let html, note = '';
        if (a.is_card) {
            const used = a.limit > 0 ? Math.round(Math.max(0, a.balance) / a.limit * 100) : null;
            html = stat('fa-credit-card', `Deuda en ${a.currency === 'USD' ? 'US$' : 'RD$'}`, money(a.balance),
                    used === null ? '' : `<span class="rp-meter" aria-hidden="true"><i style="width:${Math.min(100, used)}%" class="${used >= 100 ? 'is-over' : used >= 80 ? 'is-near' : ''}"></i></span>
                        <em class="rp-delta">${used}% del límite de ${money(a.limit)}</em>`, a.balance > 0 ? 'is-danger' : 'is-ok', true)
                + stat('fa-bag-shopping', 'Consumos', money(t.charge), delta('charge', 'down'))
                + stat('fa-money-bill-wave', 'Pagos', money(t.payment), delta('payment', 'up'))
                + stat('fa-tag', 'Devoluciones', money(t.refund), delta('refund', 'up'))
                + (a.limit > 0
                    ? stat('fa-wallet', 'Disponible', money(Math.max(0, a.limit - a.balance)))
                    : stat('fa-calendar-day', 'Consumo por día', money(t.charge / data.days)));
        } else {
            const diff = t.income - t.expense;
            html = stat('fa-wallet', 'Saldo actual', money(a.balance), '', a.balance < 0 ? 'is-danger' : '', true)
                + stat('fa-arrow-down', 'Ingresos', money(t.income), delta('income', 'up'))
                + stat('fa-arrow-up', 'Gastos', money(t.expense), delta('expense', 'down'))
                + stat('fa-scale-balanced', 'Diferencia', signed(diff), '<em class="rp-delta">ingresos − gastos</em>', diff < 0 ? 'is-danger' : 'is-ok')
                + stat('fa-calendar-day', 'Gasto por día', money(t.expense / data.days), '<em class="rp-delta">en promedio</em>');
            if (t.in || t.out) note = `Aparte, entraron ${money(t.in)} y salieron ${money(t.out)} en transferencias, pagos de tarjeta y metas.`;
        }
        $('rp-stats').innerHTML = html;
        $('rp-note').textContent = note;
        $('rp-note').hidden = !note;
        $('rp-range').textContent = `Del ${day(data.from)} al ${day(data.to)}` + (data.previous ? ' · los % comparan con el período anterior' : '');
    }

    function renderCycle() {
        const c = data.cycle;
        $('rp-cycle').hidden = !c;
        if (!c) return;
        const cur = data.account.currency;
        const inDays = n => n === 0 ? 'hoy' : n === 1 ? 'mañana' : n > 0 ? `en ${n} días` : `hace ${-n} días`;
        const rows = [
            ['Próximo corte', `${day(c.next_cut)} · ${inDays(c.days_to_cut)}`],
            ['Fecha límite de pago', `${day(c.pay_by)} · ${inDays(c.days_to_pay)}`],
            ['Consumido desde el último corte', money(c.spent[cur])],
        ];
        if (c.statement) rows.push(['Balance al corte', money(c.statement.balance[cur])], ['Falta por pagar', money(c.statement.pending[cur])]);
        $('rp-cycle-body').innerHTML = c.messages.map(m => `<p class="rp-alert is-${m.level === 'danger' ? 'danger' : 'warn'}">${CF.esc(m.text)}</p>`).join('')
            + '<dl class="rp-dl">' + rows.map(r => `<div><dt>${r[0]}</dt><dd>${CF.esc(r[1])}</dd></div>`).join('') + '</dl>';
    }

    /* ── Gráficas ─────────────────────────────────────────────────── */
    function canvas(holder, key, label) {
        charts[key]?.destroy();
        charts[key] = null;
        $(holder).innerHTML = `<div class="rp-chart"><canvas role="img" aria-label="${CF.esc(label)}"></canvas></div>`;
        return $(holder).querySelector('canvas');
    }

    function monthSeries() {
        if (data.account.is_card) return ['charge', 'payment'].concat(data.months.some(m => m.refund) ? ['refund'] : []);
        return $('rp-transfers').checked ? ['income', 'in', 'expense', 'out'] : ['income', 'expense'];
    }

    function renderMonths(colors) {
        const keys = monthSeries(), months = data.months;
        const any = months.some(m => keys.some(k => m[k]));
        if (!any) {
            charts.months?.destroy(); charts.months = null;
            $('rp-months').innerHTML = empty('Sin movimientos en estos meses.');
        } else {
            charts.months = new Chart(canvas('rp-months', 'months', 'Totales por mes; la tabla de abajo tiene las cifras'), {
                type: 'bar',
                data: {
                    labels: months.map(m => m.label),
                    datasets: keys.map(k => ({ label: SERIES[k], data: months.map(m => m[k]), backgroundColor: colors[k],
                        borderRadius: 4, borderWidth: 0, maxBarThickness: 26, categoryPercentage: .74, barPercentage: .84 })),
                },
                options: {
                    responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { labels: { boxWidth: 10, boxHeight: 10, padding: 12, font: { size: 11 } } },
                        tooltip: { callbacks: { label: c => `${c.dataset.label}: ${money(c.raw)}` } },
                    },
                    scales: { x: { grid: { display: false } }, y: { beginAtZero: true, border: { display: false }, ticks: { maxTicksLimit: 5, callback: short } } },
                },
            });
        }
        $('rp-months-table').innerHTML = `<table><thead><tr><th scope="col">Mes</th>${keys.map(k => `<th scope="col">${SERIES[k]}</th>`).join('')}</tr></thead>
            <tbody>${months.map(m => `<tr><th scope="row">${CF.esc(m.label)}</th>${keys.map(k => `<td>${CF.fmt(m[k])}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
    }

    function renderTrend(colors) {
        const { dates, values } = data.trend;
        const what = data.account.is_card ? 'Deuda' : 'Saldo';
        if (!dates.length) {
            charts.trend?.destroy(); charts.trend = null;
            $('rp-trend').innerHTML = empty(`La ${data.account.is_card ? 'tarjeta' : 'cuenta'} todavía no existía en este período.`);
            $('rp-trend-caption').textContent = '';
            return;
        }
        const first = values[0], last = values[values.length - 1], diff = Math.round((last - first) * 100) / 100;
        charts.trend = new Chart(canvas('rp-trend', 'trend', `${what} día a día: de ${money(first)} a ${money(last)}`), {
            type: 'line',
            data: { labels: dates.map(d => day(d)), datasets: [{ label: what, data: values, borderColor: colors.line,
                backgroundColor: colors.line + '1f', fill: true, borderWidth: 2, tension: 0,
                pointRadius: dates.length < 3 ? 4 : 0, pointHoverRadius: 5, pointBackgroundColor: colors.line }] },
            options: {
                responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => `${what}: ${money(c.raw)}` } } },
                scales: { x: { grid: { display: false }, ticks: { maxTicksLimit: 6, maxRotation: 0 } },
                          y: { border: { display: false }, ticks: { maxTicksLimit: 5, callback: short } } },
            },
        });
        $('rp-trend-caption').textContent = `${diff === 0 ? 'Sin cambio' : (diff > 0 ? 'Subió ' : 'Bajó ') + money(Math.abs(diff))} · `
            + `mínimo ${money(Math.min(...values))} · máximo ${money(Math.max(...values))}`;
    }

    function drawCharts() {
        window.cfApplyChartTheme?.();
        const colors = COLORS[document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light'];
        renderMonths(colors);
        renderTrend(colors);
    }

    /* ── Categorías y listas ──────────────────────────────────────── */
    function categories(holder, list, text) {
        if (!$(holder)) return;
        const total = list.reduce((s, c) => s + c.total, 0);
        const max = Math.max(...list.map(c => c.total), 0);
        $(holder).innerHTML = !list.length ? empty(text) : '<ul class="rp-bars">' + list.map(c => `
            <li><div><span>${CF.esc(c.name)}</span><b>${money(c.total)}</b></div>
                <div class="rp-bar"><i style="width:${Math.max(2, c.total / max * 100)}%"></i></div>
                <small>${Math.round(c.total / total * 100)}%</small></li>`).join('') + '</ul>';
    }

    // Título, detalle, icono y color de un movimiento
    function describe(m) {
        const card = data.account.is_card, other = m.other || 'otra cuenta';
        let fallback = m.category || SERIES[m.group] || 'Movimiento', icon, tone = m.effect > 0 ? 'up' : 'down', from = '';
        if (m.kind === 'opening_balance') { fallback = 'Saldo inicial'; icon = 'fa-flag'; tone = 'flat'; }
        else if (m.group === 'other') { fallback = 'Ajuste de saldo'; icon = 'fa-sliders'; tone = 'flat'; }
        else if (m.group === 'payment') { icon = 'fa-money-bill-wave'; from = `desde ${other}`; fallback = 'Pago de tarjeta'; }
        else if (m.group === 'refund') icon = 'fa-tag';
        else if (m.group === 'charge') icon = 'fa-bag-shopping';
        else if (m.type === 'transfer') { icon = 'fa-right-left'; tone = 'move'; from = `${m.group === 'in' ? 'de' : 'a'} ${other}`; fallback = 'Transferencia'; }
        else if (m.kind === 'card_payment') { icon = 'fa-credit-card'; tone = 'move'; from = `a ${other}`; fallback = 'Pago de tarjeta'; }
        else if (m.kind === 'goal_contribution') { icon = 'fa-piggy-bank'; tone = 'move'; fallback = 'Aporte a meta'; }
        else icon = m.group === 'income' ? 'fa-arrow-down' : 'fa-arrow-up';
        // en una tarjeta, que suba la deuda es lo «malo»; en una cuenta, que suba el saldo es lo bueno
        if (tone === 'up' || tone === 'down') tone = (m.effect > 0) === card ? 'bad' : 'good';
        const title = m.kind === 'card_payment' ? 'Pago de tarjeta' : m.description || fallback;
        const meta = [day(m.date), m.category && m.category !== title ? m.category : '', from].filter(Boolean).join(' · ');
        return { title, meta, icon, tone };
    }

    function item(m, withBalance) {
        const d = describe(m);
        return `<li class="rp-item"><span class="rp-ico is-${d.tone}"><i class="fas ${d.icon}" aria-hidden="true"></i></span>
            <span class="rp-main"><b>${CF.esc(d.title)}</b><small>${CF.esc(d.meta)}</small></span>
            <span class="rp-amount"><b class="is-${d.tone}">${signed(m.effect)}</b>${withBalance
                ? `<small>${data.account.is_card ? 'Deuda' : 'Saldo'} ${money(m.balance)}</small>` : ''}</span></li>`;
    }

    function renderMovements(res, append = false) {
        page = res.page;
        const list = $('rp-movements');
        const html = res.items.map(m => item(m, true)).join('');
        if (append) list.insertAdjacentHTML('beforeend', html);
        else list.innerHTML = html || `<li>${empty(filter === 'all' ? 'Sin movimientos en este período.' : 'No hay ninguno de este tipo en el período.')}</li>`;
        $('rp-count').textContent = res.total ? `(${res.total})` : '';
        $('rp-more').hidden = res.page >= res.pages;
    }

    async function loadMovements(wanted, append) {
        const mine = ++movSeq;
        $('rp-more').disabled = true;
        try {
            const res = await ask('movements', { filter, page: wanted });
            if (mine === movSeq) renderMovements(res, append);
        } catch (e) {
            if (mine === movSeq) CF.error('No se pudieron cargar los movimientos.', e.message, { tag: 'AccountDetail' });
        } finally {
            $('rp-more').disabled = false;
        }
    }

    function render() {
        $('rp-currency').hidden = !data.account.has_usd;
        press('rp-currency', 'currency', data.account.currency);
        press('rp-filter', 'filter', filter);
        renderStats();
        renderCycle();
        drawCharts();
        categories('rp-cat-out', data.categories.out, data.account.is_card ? 'Sin consumos en este período.' : 'Sin gastos en este período.');
        categories('rp-cat-in', data.categories.in, 'Sin ingresos en este período.');
        $('rp-top').innerHTML = data.top.map(m => item(m, false)).join('')
            || `<li>${empty(data.account.is_card ? 'Sin consumos en este período.' : 'Sin gastos en este período.')}</li>`;
        renderMovements(data.movements);
    }

    function press(group, key, value) {
        $(group).querySelectorAll('button').forEach(b => {
            const on = b.dataset[key] === value;
            b.setAttribute('aria-pressed', String(on));
            b.classList.toggle('active', on);
        });
    }

    $('rp-periods').addEventListener('click', e => {
        const button = e.target.closest('[data-period]');
        if (!button || button.dataset.period === period) return;
        period = button.dataset.period;
        press('rp-periods', 'period', period);
        load();
    });
    $('rp-currency').addEventListener('click', e => {
        const button = e.target.closest('[data-currency]');
        if (!button || button.dataset.currency === currency) return;
        currency = button.dataset.currency;
        press('rp-currency', 'currency', currency);
        load();
    });
    $('rp-filter').addEventListener('click', e => {
        const button = e.target.closest('[data-filter]');
        if (!button || button.dataset.filter === filter || !data) return;
        filter = button.dataset.filter;
        press('rp-filter', 'filter', filter);
        loadMovements(1, false);
    });
    $('rp-more').addEventListener('click', () => loadMovements(page + 1, true));
    $('rp-transfers')?.addEventListener('change', () => data && drawCharts());
    new MutationObserver(() => data && drawCharts()).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });

    load();
})();
