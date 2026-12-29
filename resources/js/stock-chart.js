import { CandlestickSeries, ColorType, CrosshairMode, HistogramSeries, LineSeries, createChart } from 'lightweight-charts';
import license from '../../node_modules/lightweight-charts/LICENSE?url';

const price = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const volume = new Intl.NumberFormat('en-IN');
const date = new Intl.DateTimeFormat('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const formatDate = value => date.format(new Date(value));
const money = value => value == null ? '—' : price.format(value);
const up = '#059669';
const down = '#e11d48';

export function initStockChart(root) {
    const el = name => root.querySelector('[data-' + name + ']');
    const fields = Array.from(root.querySelectorAll('[data-value]'));
    const intervals = root.querySelectorAll('[data-interval]');
    const dialog = root instanceof HTMLDialogElement;
    const state = el('state');
    const plot = el('plot');
    const dark = () => document.documentElement.classList.contains('dark');
    let currentRequest, chart, candles, bars, fast, slow;
    let interval = 'day';
    let urls = [];
    let index = 0;
    let history = [];
    let lastIndex;

    el('license').href = license;

    function readout(position) {
        if (lastIndex === position || !history[position]) return;
        lastIndex = position;
        const bar = history[position];
        const previous = history[position - 1]?.close;
        const delta = previous ? (bar.close / previous - 1) * 100 : null;
        el('price').textContent = '₹' + money(bar.close);
        el('change').textContent = delta == null ? '' : (delta >= 0 ? '+' : '') + delta.toFixed(2) + '%';
        el('change').style.color = delta >= 0 ? (dark() ? '#34d399' : '#047857') : (dark() ? '#fb7185' : '#be123c');
        el('date').textContent = bar.time === bar.end ? formatDate(bar.time) : formatDate(bar.time) + ' – ' + formatDate(bar.end);
        for (const field of fields) {
            const key = field.dataset.value;
            field.textContent = key === 'volume' && bar.volume != null ? volume.format(bar.volume) : money(bar[key]);
        }
    }

    function theme() {
        const edge = dark() ? '#273549' : '#edf1f7';
        return {
            layout: {
                background: { type: ColorType.Solid, color: dark() ? '#0f172a' : '#ffffff' },
                textColor: dark() ? '#cbd5e1' : '#475569',
                fontSize: Math.max(12, Math.round(parseFloat(getComputedStyle(root).fontSize) * 0.79)),
            },
            grid: { vertLines: { color: edge }, horzLines: { color: edge } },
            rightPriceScale: { borderColor: edge },
            timeScale: { borderColor: edge },
        };
    }

    function create() {
        chart = createChart(plot, {
            autoSize: true,
            ...theme(),
            crosshair: { mode: CrosshairMode.Normal },
            localization: { locale: 'en-IN' },
        });
        candles = chart.addSeries(CandlestickSeries, {
            upColor: up, downColor: down, wickUpColor: up, wickDownColor: down, borderVisible: false,
        });
        const line = { priceLineVisible: false, lastValueVisible: false, lineWidth: 2 };
        fast = chart.addSeries(LineSeries, { ...line, color: '#3b82f6' });
        slow = chart.addSeries(LineSeries, { ...line, color: '#f97316' });
        bars = chart.addSeries(HistogramSeries, {
            priceFormat: { type: 'volume' }, lastValueVisible: false, priceLineVisible: false,
        }, 1);
        chart.panes()[0].setStretchFactor(4);
        chart.panes()[1].setStretchFactor(1);
        chart.subscribeCrosshairMove(event => {
            const target = Number.isInteger(event.logical) && history[event.logical] ? event.logical : history.length - 1;
            readout(target);
        });
    }

    function draw(data) {
        if (!chart) create();
        history = data;
        const points = key => data.filter(item => item[key] != null).map(item => ({ time: item.time, value: item[key] }));
        candles.setData(data);
        bars.setData(data.map(item => item.volume == null ? { time: item.time } : {
            time: item.time, value: item.volume, color: item.close >= item.open ? '#05966999' : '#e11d4899',
        }));
        fast.setData(points('ema20'));
        slow.setData(points('ema200'));
        const count = data.length;
        const spacing = parseFloat(getComputedStyle(root).fontSize) * 0.54;
        const visible = Math.min(Math.max(24, Math.floor(plot.clientWidth / spacing)), Math.max(16, count + 1));
        chart.timeScale().setVisibleLogicalRange({ from: count - visible, to: count + 2 });
        lastIndex = null;
        readout(count - 1);
        const period = { day: 'daily', week: 'weekly', month: 'monthly' }[interval];
        const missing = count < 20 ? ' · EMAs start at 20 and 200 candles' : count < 200 ? ' · EMA 200 needs 200 candles' : '';
        el('coverage').textContent = 'End of day through ' + formatDate(data[count - 1].end) + ' · ' + count + ' ' + period +
            (count === 1 ? ' candle' : ' candles') + missing;
        el('fit').disabled = false;
        state.hidden = true;
    }

    async function load() {
        currentRequest?.abort();
        const request = new AbortController();
        currentRequest = request;
        const url = new URL(urls[index], location.href);
        url.searchParams.set('interval', interval);
        intervals.forEach(item => item.setAttribute('aria-pressed', String(item.dataset.interval === interval)));
        el('prev').hidden = el('next').hidden = urls.length < 2;
        el('prev').disabled = index === 0;
        el('next').disabled = index === urls.length - 1;
        el('fit').disabled = true;
        el('readout').hidden = el('retry').hidden = true;
        el('coverage').textContent = el('company').textContent = '';
        el('symbol').textContent = 'Stock chart';
        el('message').textContent = 'Loading price history…';
        state.hidden = false;
        try {
            const response = await fetch(url, { signal: request.signal, headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected) throw new Error();
            const data = await response.json();
            if (request.signal.aborted) return;
            el('symbol').textContent = data.symbol;
            el('company').textContent = data.company;
            if (!data.candles.length) {
                el('message').textContent = 'No complete price candles have been imported for this stock yet.';
                return;
            }
            el('readout').hidden = false;
            draw(data.candles);
        } catch (error) {
            if (request.signal.aborted) return;
            el('message').textContent = 'Couldn’t load the chart. Check your connection and sign-in, then try again.';
            el('retry').hidden = false;
        }
    }

    function expand(value) {
        root.classList.toggle('is-expanded', value);
        el('maximize').setAttribute('aria-pressed', String(value));
        const label = value ? 'Restore chart size' : 'Expand chart';
        el('maximize').setAttribute('aria-label', label);
        el('maximize').title = label;
    }

    intervals.forEach(item => item.addEventListener('click', () => {
        if (interval === item.dataset.interval) return;
        interval = item.dataset.interval;
        load();
    }));
    el('prev').onclick = () => { index--; load(); };
    el('next').onclick = () => { index++; load(); };
    el('fit').onclick = () => chart?.timeScale().fitContent();
    el('retry').onclick = load;
    el('maximize').onclick = () => expand(!root.classList.contains('is-expanded'));
    new MutationObserver(() => chart?.applyOptions(theme())).observe(document.documentElement, {
        attributes: true, attributeFilter: ['class'],
    });

    if (dialog) {
        el('close').onclick = () => root.close();
        root.addEventListener('close', () => {
            currentRequest?.abort();
            chart?.remove();
            chart = null;
            history = [];
            expand(false);
        });
        root.addEventListener('keydown', event => event.stopPropagation());
    } else {
        window.addEventListener('keydown', event => { if (event.key === 'Escape') expand(false); });
    }

    return link => {
        const table = link?.closest('table');
        const url = link?.href ?? root.dataset.chartPage;
        urls = table ? [...new Set(Array.from(table.querySelectorAll('[data-stock-chart]'))
            .filter(item => item.getClientRects().length).map(item => item.href))] : [url];
        if (!urls.includes(url)) urls = [url];
        index = urls.indexOf(url);
        if (dialog) root.showModal();
        load();
    };
}
