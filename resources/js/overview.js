/** Tanggal & hitungan beranda. Aturannya sama dengan aplikasi ponsel (mobile/lib/widgets/charts.dart). */
export const two = (n) => String(n).padStart(2, '0');
export const iso = (d) => `${d.getFullYear()}-${two(d.getMonth() + 1)}-${two(d.getDate())}`;
export const parse = (s) => {
    const [y, m, d] = s.split('-').map(Number);
    return new Date(y, m - 1, d);
};
export const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
export const dayCount = (a, b) => Math.round((Date.UTC(b.getFullYear(), b.getMonth(), b.getDate()) - Date.UTC(a.getFullYear(), a.getMonth(), a.getDate())) / 86400000) + 1;
export const clock = (d) => `${two(d.getHours())}.${two(d.getMinutes())}`;
const fmt = (o) => (d) => d.toLocaleDateString('id-ID', o);
export const dayName = fmt({ weekday: 'long' });
export const shortDay = fmt({ weekday: 'short' });
export const longDate = fmt({ day: 'numeric', month: 'long', year: 'numeric' });
export const shortDate = fmt({ day: 'numeric', month: 'short' });
export const fullDate = fmt({ weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
export const rangeText = (a, b) => (iso(a) === iso(b) ? longDate(a) : `${longDate(a)} sampai ${longDate(b)}`);

/** [awal, akhir], keduanya ikut dihitung. */
export function resolve(period, now) {
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    if (period.kind === 'week') return [addDays(today, -6), today];
    if (period.kind === 'month') return [new Date(now.getFullYear(), now.getMonth(), 1), today];
    if (period.kind === 'custom') return [parse(period.from), parse(period.to)];
    return [today, today];
}

/** 0, 50 rb, 1,2 jt, 3 M */
export function rpShort(value) {
    const v = Math.abs(value);
    const cut = (n) => n.toLocaleString('id-ID', { maximumFractionDigits: n < 100 ? 1 : 0 });
    if (v < 1000) return String(Math.round(v));
    // Batas 999.500 mencegah "1.000 rb" akibat pembulatan.
    if (v < 999500) return cut(v / 1000) + ' rb';
    if (v < 999500000) return cut(v / 1e6) + ' jt';
    return cut(v / 1e9) + ' M';
}

/** Batas atas sumbu yang enak dibaca, minimal 100 rb. */
export function niceMax(value) {
    if (value <= 100000) return 100000;
    const unit = 10 ** Math.floor(Math.log10(value));
    return [1, 2, 4, 5, 6, 8, 10].find((m) => value <= m * unit) * unit;
}

/** Satu hari: penjualan kumulatif per jam. Beberapa hari: penjualan per hari. */
export function chartData({ data, single, isToday, at }) {
    if (!single) {
        const n = data.daily.length;
        const label = (x) => shortDate(parse(data.daily[Math.round(x)].date));
        const step = Math.max(1, Math.ceil(n / 7));
        return {
            main: data.daily.map((d, i) => [i, d.total]), compare: null, minX: 0, maxX: Math.max(1, n - 1),
            ticks: data.daily.map((_, i) => [i, label(i)]).filter(([i]) => i % step === 0),
            xLabel: label, mainName: 'Penjualan', compareName: null,
        };
    }
    const end = isToday ? at.getHours() + at.getMinutes() / 60 : 24;
    let start = Math.min(8, Math.floor(end));
    for (const hours of [data.hourly, data.previous_hourly]) {
        const first = hours.findIndex((v) => v > 0);
        if (first >= 0) start = Math.min(start, first);
    }
    const cumulative = (hours) => {
        let sum = 0;
        const points = [[start, 0]];
        for (let h = start; h < 24 && h < end; h++) points.push([Math.min(h + 1, end), (sum += hours[h])]);
        return points;
    };
    const maxX = Math.max(end, start + 1);
    const step = maxX - start > 14 ? 3 : maxX - start > 5 ? 2 : 1;
    const ticks = [];
    for (let h = start; h <= maxX; h += step) ticks.push([h, two(h)]);
    return {
        main: cumulative(data.hourly), compare: cumulative(data.previous_hourly), minX: start, maxX, ticks,
        xLabel: (x) => `sampai ${two(Math.floor(x))}.${two(Math.round((x % 1) * 60))}`,
        mainName: isToday ? 'Hari ini' : 'Tanggal ini', compareName: isToday ? 'Kemarin' : 'Hari sebelumnya',
    };
}
