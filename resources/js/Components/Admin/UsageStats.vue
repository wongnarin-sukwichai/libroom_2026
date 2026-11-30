<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue';
import axios from 'axios';
import type { Chart as ChartType } from 'chart.js';

interface ZoneCol { id: number; title: string; icon: string | null }
interface MonthRow { month: string; label: string; zones: Record<number, number>; total: number }
interface LocStat { id: number; title: string; zones: ZoneCol[]; rows: MonthRow[]; total: number }
interface StatsRes { from: string; to: string; unit: string; months: { key: string; label: string }[]; locations: LocStat[]; total: number }

const pad = (n: number) => String(n).padStart(2, '0');
const ym  = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}`;
const thisMonth = ym(new Date());

const from    = ref(thisMonth);
const to      = ref(thisMonth);
const stats   = ref<StatsRes | null>(null);
const loading = ref(false);
const error   = ref('');

type Preset = 'this' | 'last3' | 'last6' | 'year';
const presets: { key: Preset; label: string }[] = [
    { key: 'this',  label: 'เดือนนี้' },
    { key: 'last3', label: '3 เดือนล่าสุด' },
    { key: 'last6', label: '6 เดือนล่าสุด' },
    { key: 'year',  label: 'ปีนี้' },
];
const activePreset = computed<Preset | null>(() => {
    if (to.value !== thisMonth) return null;
    const now = new Date();
    const back = (n: number) => ym(new Date(now.getFullYear(), now.getMonth() - n, 1));
    if (from.value === thisMonth) return 'this';
    if (from.value === back(2)) return 'last3';
    if (from.value === back(5)) return 'last6';
    if (from.value === `${now.getFullYear()}-01`) return 'year';
    return null;
});

function applyPreset(p: Preset) {
    const now = new Date();
    const back = (n: number) => ym(new Date(now.getFullYear(), now.getMonth() - n, 1));
    to.value   = thisMonth;
    from.value = p === 'this' ? thisMonth : p === 'last3' ? back(2) : p === 'last6' ? back(5) : `${now.getFullYear()}-01`;
    fetchStats();
}

async function fetchStats() {
    if (!from.value || !to.value) return;
    loading.value = true;
    error.value   = '';
    try {
        const { data } = await axios.get('/admin/stats/usage', { params: { from: from.value, to: to.value } });
        stats.value = data;
    } catch (e: any) {
        error.value = e.response?.data?.message ?? 'โหลดสถิติไม่สำเร็จ';
    } finally {
        loading.value = false;
    }
}

const multiMonth = computed(() => (stats.value?.locations[0]?.rows.length ?? 0) > 1);

const zoneSum = (loc: LocStat, zoneId: number) =>
    loc.rows.reduce((s, r) => s + (r.zones[zoneId] ?? 0), 0);

const fmt = (n: number) => n.toLocaleString('th-TH');

const LOC_ICONS = ['fa-book', 'fa-circle-play', 'fa-house', 'fa-building'];
const LOC_COLORS = ['text-violet-600', 'text-slate-700', 'text-amber-500', 'text-blue-600'];

// ─── มุมมอง: ตาราง | กราฟ (จำไว้ในเบราว์เซอร์) ─────────────────────────────
type View = 'table' | 'chart';
const VIEW_KEY = 'libroom_usage_stats_view';
const view = ref<View>((() => { try { return localStorage.getItem(VIEW_KEY) === 'chart' ? 'chart' : 'table'; } catch { return 'table'; } })());
function setView(v: View) {
    view.value = v;
    try { localStorage.setItem(VIEW_KEY, v); } catch { /* storage ใช้ไม่ได้ — ไม่ต้องจำ */ }
}

// สีประจำ "อาคาร" (ไม่ใช่ตามอันดับ) — ชุดสีมาตรฐาน 3 ช่องแรก ผ่านตัวตรวจตาบอดสีแบบ all-pairs แล้ว
// contrast ของส้ม/เขียวอมฟ้าต่ำกว่า 3:1 → มีป้ายชื่อ (legend) + แท็บตารางให้อ่านตัวเลขเสมอ
// อาคารที่ 4 ขึ้นไป: ใช้เทา (ยังไม่มีในระบบ — ถ้าเพิ่มควรกลับมาทบทวนสี)
const SERIES = ['#257de0', '#f47230', '#00b894'];
const locColor = (i: number) => SERIES[i] ?? '#94a3b8';
const INK = { primary: '#0f172a', secondary: '#64748b', grid: '#eef2f7', surface: '#ffffff' };

// กราฟ 1: แนวโน้มรายเดือน แท่งซ้อนตามอาคาร
const trend = computed(() => {
    const s = stats.value;
    if (!s) return null;
    return {
        labels: s.locations[0]?.rows.map(r => r.label) ?? [],
        series: s.locations.map((l, i) => ({ label: l.title, color: locColor(i), data: l.rows.map(r => r.total) })),
    };
});
// กราฟ 2: จัดอันดับโซน (รวมทุกเดือนที่เลือก) สีตามอาคาร
const ranking = computed(() => {
    const s = stats.value;
    if (!s) return [];
    return s.locations
        .flatMap((l, i) => l.zones.map(z => ({ zone: z.title, loc: l.title, color: locColor(i), total: zoneSum(l, z.id) })))
        .sort((a, b) => b.total - a.total);
});

// กราฟ 3: สัดส่วนตามอาคาร (รวมทุกเดือนที่เลือก) — โดนัท + รายการตัวเลข/เปอร์เซ็นต์ข้างล่าง
const share = computed(() => {
    const s = stats.value;
    if (!s) return [];
    const sum = s.locations.reduce((a, l) => a + l.total, 0);
    return s.locations.map((l, i) => ({ loc: l.title, color: locColor(i), total: l.total, pct: sum ? (l.total / sum) * 100 : 0 }));
});
const hasShare = computed(() => share.value.some(x => x.total > 0));
const pct = (n: number) => `${n.toLocaleString('th-TH', { maximumFractionDigits: 1 })}%`;

// กราฟ 4: เดือนนี้ (ถึงวันนี้) เทียบช่วงวันเดียวกันของเดือนก่อน — โหลดแยก ไม่ขึ้นกับช่วงที่เลือก
interface MomRes {
    unit: string; current_label: string; previous_label: string; current_range: string; previous_range: string;
    locations: { id: number; title: string; current: number; previous: number }[];
}
const mom      = ref<MomRes | null>(null);
const momError = ref('');
const PREV_COLOR = '#cbd5e1';   // เดือนก่อน = เทาจาง (บริบท) เดือนนี้ = สีอาคาร
async function fetchMom() {
    momError.value = '';
    try {
        mom.value = (await axios.get('/admin/stats/usage/mom')).data;
    } catch (e: any) {
        momError.value = e.response?.data?.message ?? 'โหลดข้อมูลเทียบเดือนไม่สำเร็จ';
    }
}
const momRows = computed(() => {
    const m = mom.value;
    if (!m) return [];
    const idx = (id: number, i: number) => { const k = stats.value?.locations.findIndex(l => l.id === id) ?? -1; return k >= 0 ? k : i; };
    return m.locations.map((l, i) => {
        const diff = l.current - l.previous;
        const delta = l.previous === 0
            ? (l.current > 0 ? { text: 'ใหม่', icon: 'fa-arrow-up', cls: 'text-emerald-700' } : { text: '—', icon: '', cls: 'text-slate-400' })
            : diff === 0
                ? { text: '0%', icon: 'fa-equals', cls: 'text-slate-500' }
                : { text: pct(Math.abs(diff) / l.previous * 100), icon: diff > 0 ? 'fa-arrow-up' : 'fa-arrow-down', cls: diff > 0 ? 'text-emerald-700' : 'text-red-700' };
        return { id: l.id, loc: l.title, color: locColor(idx(l.id, i)), current: l.current, previous: l.previous, delta };
    });
});

const trendCanvas = ref<HTMLCanvasElement | null>(null);
const pieCanvas   = ref<HTMLCanvasElement | null>(null);
const momCanvas   = ref<HTMLCanvasElement | null>(null);
const rankCanvas  = ref<HTMLCanvasElement | null>(null);
let charts: ChartType[] = [];
const destroyCharts = () => { charts.forEach(c => c.destroy()); charts = []; };

async function drawCharts() {
    destroyCharts();
    if (view.value !== 'chart' || !stats.value) return;
    await nextTick();
    const { default: Chart } = await import('chart.js/auto');   // โหลดเฉพาะตอนเปิดแท็บกราฟ

    const unit = stats.value.unit;
    const font = { family: getComputedStyle(document.body).fontFamily, size: 11 };
    const axisBase = {
        grid:   { color: INK.grid, drawTicks: false },
        border: { display: false },
        ticks:  { color: INK.secondary, font, padding: 6 },
    };
    const tooltip = {
        backgroundColor: INK.primary, titleFont: { ...font, weight: 'bold' as const }, bodyFont: font,
        padding: 10, cornerRadius: 8, boxPadding: 4,
    };

    // กราฟ 1 — แสดงเมื่อเลือกหลายเดือน: แท่งเรียงข้างกัน 1 แท่งต่ออาคาร (เทียบอาคารในแต่ละเดือน)
    // ยอดรวมของเดือนอยู่ในกล่องตอนชี้ (footer)
    if (multiMonth.value && trendCanvas.value && trend.value) {
        const t = trend.value;
        charts.push(new Chart(trendCanvas.value, {
            type: 'bar',
            data: {
                labels: t.labels,
                datasets: t.series.map(s => ({
                    label: s.label, data: s.data, backgroundColor: s.color,
                    borderColor: INK.surface, borderWidth: { left: 1, right: 1 },   // ช่องว่าง 2px ระหว่างแท่งข้างกัน
                    borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'start',
                    maxBarThickness: 22, categoryPercentage: 0.7, barPercentage: 0.95,
                })),
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        ...tooltip,
                        callbacks: {
                            label: (c: any) => ` ${c.dataset.label}: ${fmt(c.parsed.y)} ${unit}`,
                            footer: (items: any[]) => `รวม ${fmt(items.reduce((a, i) => a + i.parsed.y, 0))} ${unit}`,
                        },
                    },
                },
                scales: {
                    x: { ...axisBase, grid: { display: false } },
                    y: { ...axisBase, beginAtZero: true, ticks: { ...axisBase.ticks, precision: 0 } },
                },
            },
        }));
    }

    // กราฟ 2 — จัดอันดับโซน แท่งแนวนอน
    if (rankCanvas.value) {
        const r = ranking.value;
        charts.push(new Chart(rankCanvas.value, {
            type: 'bar',
            data: {
                labels: r.map(x => x.zone),
                datasets: [{
                    label: unit, data: r.map(x => x.total), backgroundColor: r.map(x => x.color),
                    borderRadius: { topRight: 4, bottomRight: 4 }, borderSkipped: 'start', maxBarThickness: 18,
                }],
            },
            options: {
                indexAxis: 'y', responsive: true, maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        ...tooltip,
                        callbacks: {
                            title: (items: any[]) => r[items[0].dataIndex].zone,
                            label: (c: any) => ` ${r[c.dataIndex].loc}: ${fmt(c.parsed.x)} ${unit}`,
                        },
                    },
                },
                scales: {
                    x: { ...axisBase, beginAtZero: true, ticks: { ...axisBase.ticks, precision: 0 } },
                    y: { ...axisBase, grid: { display: false }, ticks: { ...axisBase.ticks, color: INK.primary } },
                },
            },
        }));
    }

    // กราฟ 4 — เดือนนี้เทียบเดือนก่อน: แท่งแนวตั้ง อาคารละ 2 แท่ง (ซ้าย = เดือนก่อน เทา, ขวา = เดือนนี้ สีอาคาร)
    if (momCanvas.value && mom.value) {
        const m = mom.value, rows = momRows.value;
        const bar = { borderColor: INK.surface, borderWidth: { left: 1, right: 1 }, borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: 'start' as const, maxBarThickness: 36, categoryPercentage: 0.6, barPercentage: 0.95 };
        charts.push(new Chart(momCanvas.value, {
            type: 'bar',
            data: {
                labels: rows.map(x => x.loc),
                datasets: [
                    { label: m.previous_range, data: rows.map(x => x.previous), backgroundColor: PREV_COLOR, ...bar },
                    { label: m.current_range,  data: rows.map(x => x.current),  backgroundColor: rows.map(x => x.color), ...bar },
                ],
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        ...tooltip,
                        callbacks: {
                            label: (c: any) => ` ${c.dataset.label}: ${fmt(c.parsed.y)} ${m.unit}`,
                            footer: (items: any[]) => { const d = rows[items[0].dataIndex].delta; return d.text === '—' ? '' : `เปลี่ยนแปลง: ${d.icon === 'fa-arrow-down' ? '▼' : d.icon === 'fa-equals' ? '' : '▲'} ${d.text}`; },
                        },
                    },
                },
                scales: {
                    x: { ...axisBase, grid: { display: false }, ticks: { ...axisBase.ticks, color: INK.primary } },
                    y: { ...axisBase, beginAtZero: true, ticks: { ...axisBase.ticks, precision: 0 } },
                },
            },
        }));
    }

    // กราฟ 3 — สัดส่วนตามอาคาร (โดนัท)
    if (pieCanvas.value && hasShare.value) {
        const p = share.value;
        charts.push(new Chart(pieCanvas.value, {
            type: 'doughnut',
            data: {
                labels: p.map(x => x.loc),
                datasets: [{ data: p.map(x => x.total), backgroundColor: p.map(x => x.color), borderColor: INK.surface, borderWidth: 2, borderRadius: 4 }],
            },
            options: {
                responsive: true, maintainAspectRatio: false, cutout: '60%',
                plugins: {
                    legend: { display: false },
                    tooltip: { ...tooltip, callbacks: { label: (c: any) => ` ${p[c.dataIndex].loc}: ${fmt(c.parsed)} ${unit} (${pct(p[c.dataIndex].pct)})` } },
                },
            },
        }));
    }
}

watch([stats, view, mom], drawCharts);

// ─── ดาวน์โหลดเป็นรูป (ทั้งส่วนที่แสดงอยู่: ตาราง หรือ กราฟ) ──────────────────
const exportArea = ref<HTMLElement | null>(null);
const exporting  = ref(false);
const printedAt  = ref('');
const rangeLabel = computed(() => {
    const m = stats.value?.months ?? [];
    if (!m.length) return '';
    return m.length === 1 ? m[0].label : `${m[0].label} – ${m[m.length - 1].label}`;
});

// ช่วงข้อมูลแบบอ่านง่าย: "3 เดือนล่าสุด (กันยายน 2569 – พฤศจิกายน 2569)" / เลือกเองแสดงแค่ช่วงเดือน
const periodLabel = computed(() => {
    const p = presets.find(x => x.key === activePreset.value);
    return p ? `${p.label} (${rangeLabel.value})` : rangeLabel.value;
});

async function exportPng() {
    if (!exportArea.value || exporting.value) return;
    exporting.value = true;
    printedAt.value = new Date().toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' });
    try {
        // .stats-exporting กางตารางที่กว้างเกินจอออกเต็ม (ไม่ถูกตัด) → รอให้ layout/กราฟปรับขนาดก่อนถ่าย
        await nextTick();
        await new Promise(r => setTimeout(r, 350));
        const { toPng } = await import('html-to-image');
        const opts = {
            pixelRatio: 2,
            backgroundColor: '#f8fafc',
            filter: (n: HTMLElement) => !(n instanceof HTMLElement && n.dataset?.exportIgnore !== undefined),
        };
        let url: string;
        try {
            url = await toPng(exportArea.value, opts);
        } catch {
            // ฟอนต์จาก CDN บางตัวฝังไม่ได้ (CORS) → ถ่ายใหม่แบบไม่ฝังฟอนต์ ใช้ฟอนต์ของเครื่องแทน
            url = await toPng(exportArea.value, { ...opts, skipFonts: true });
        }
        const a = document.createElement('a');
        a.href = url;
        a.download = `สถิติการเข้าใช้งาน-${stats.value?.from}_${stats.value?.to}-${view.value === 'chart' ? 'กราฟ' : 'ตาราง'}.png`;
        a.click();
    } catch {
        alert('ดาวน์โหลดรูปไม่สำเร็จ กรุณาลองใหม่');
    } finally {
        exporting.value = false;
    }
}
onBeforeUnmount(destroyCharts);
onMounted(() => { fetchStats(); fetchMom(); });
</script>

<template>
    <div class="space-y-5">
        <!-- Header + filter -->
        <div class="p-5 bg-white border shadow-sm rounded-2xl border-slate-200">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h3 class="flex items-center gap-2 text-base font-bold text-slate-900">
                        <i class="fa-solid fa-chart-column text-amber-500"></i>
                        สถิติการเข้าใช้งาน
                    </h3>
                    <p class="mt-1 text-[11px] text-slate-400">
                        นับเฉพาะผู้ที่เช็คอินแล้ว · 1 คน ต่อ 1 ห้อง ต่อ 1 วัน นับเป็น 1 (จองหลายชั่วโมงติดกันนับครั้งเดียว)
                    </p>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <div class="flex flex-wrap items-center gap-1 p-1 bg-slate-100 rounded-xl w-fit">
                        <button
                            v-for="p in presets"
                            :key="p.key"
                            @click="applyPreset(p.key)"
                            :class="activePreset === p.key ? 'bg-white text-blue-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                            class="px-3 py-1.5 text-xs font-bold rounded-lg transition-all"
                        >{{ p.label }}</button>
                    </div>
                    <div class="flex items-center gap-1.5 text-xs text-slate-500">
                        <input
                            v-model="from"
                            type="month"
                            :max="thisMonth"
                            @change="fetchStats"
                            class="px-2 py-1.5 text-xs border rounded-lg border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-200"
                        />
                        <span>ถึง</span>
                        <input
                            v-model="to"
                            type="month"
                            :max="thisMonth"
                            @change="fetchStats"
                            class="px-2 py-1.5 text-xs border rounded-lg border-slate-200 focus:outline-none focus:ring-2 focus:ring-blue-200"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- Loading / error -->
        <div v-if="loading" class="py-12 text-xs text-center text-slate-400">
            <i class="mr-1 fa-solid fa-spinner fa-spin"></i> กำลังโหลด...
        </div>
        <div v-else-if="error" class="p-4 text-xs text-red-600 border border-red-200 rounded-xl bg-red-50">
            <i class="mr-1 fa-solid fa-triangle-exclamation"></i>{{ error }}
        </div>

        <template v-else-if="stats">
        <!-- กรอบที่ถ่ายเป็นรูป (ปุ่มที่มี data-export-ignore ไม่ติดไปในรูป) -->
        <div ref="exportArea" class="space-y-5" :class="{ 'stats-exporting p-5 bg-slate-50': exporting }">
            <div class="flex items-baseline justify-between gap-2">
                <div class="text-sm font-bold text-slate-900">
                    สถิติการเข้าใช้งาน · {{ rangeLabel }}
                    <span class="font-normal text-slate-400">· หน่วย: {{ stats.unit }}</span>
                </div>
                <div v-if="exporting" class="text-[11px] text-slate-400">สำนักวิทยบริการ มหาวิทยาลัยมหาสารคาม · พิมพ์ {{ printedAt }}</div>
            </div>
            <!-- Grand total -->
            <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div class="p-4 text-center bg-white border shadow-sm rounded-2xl border-slate-200">
                    <p class="text-xs font-semibold text-slate-400">รวมทุกพื้นที่</p>
                    <p class="mt-1 text-2xl font-bold text-blue-900">{{ fmt(stats.total) }}</p>
                    <p class="text-[10px] text-slate-400">{{ stats.unit }}</p>
                </div>
                <div
                    v-for="loc in stats.locations"
                    :key="loc.id"
                    class="p-4 text-center bg-white border shadow-sm rounded-2xl border-slate-200"
                >
                    <p class="text-xs font-semibold truncate text-slate-400" :title="loc.title">{{ loc.title }}</p>
                    <p class="mt-1 text-2xl font-bold text-slate-700">{{ fmt(loc.total) }}</p>
                    <p class="text-[10px] text-slate-400">{{ stats.unit }}</p>
                </div>
            </div>

            <!-- สลับมุมมอง ตาราง | กราฟ -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2" data-export-ignore>
                    <div class="flex items-center gap-1 p-1 bg-slate-100 rounded-xl w-fit">
                        <button v-for="v in ([['table', 'ตาราง', 'fa-table'], ['chart', 'กราฟ', 'fa-chart-column']] as const)" :key="v[0]"
                            @click="setView(v[0])"
                            :class="view === v[0] ? 'bg-white text-blue-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                            class="px-3.5 py-1.5 text-xs font-bold rounded-lg transition-all flex items-center gap-1.5">
                            <i :class="`fa-solid ${v[2]}`"></i>{{ v[1] }}
                        </button>
                    </div>
                    <button @click="exportPng" :disabled="exporting"
                        class="px-3 py-2 text-xs font-bold transition-colors bg-white border rounded-xl border-slate-200 text-slate-600 hover:bg-slate-50 disabled:opacity-50 flex items-center gap-1.5"
                        :title="`ดาวน์โหลด${view === 'chart' ? 'กราฟ' : 'ตาราง'}ที่แสดงอยู่เป็นรูป PNG`">
                        <i :class="exporting ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-download'"></i>
                        ดาวน์โหลดรูป
                    </button>
                </div>
                <!-- legend อาคาร (ใช้ร่วมทั้ง 2 กราฟ) -->
                <div v-if="view === 'chart'" class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-600">
                    <span v-for="(loc, li) in stats.locations" :key="loc.id" class="inline-flex items-center gap-1.5">
                        <span class="w-3 h-3 rounded" :style="{ background: locColor(li) }"></span>{{ loc.title }}
                    </span>
                </div>
            </div>

            <!-- ══ กราฟ ══ -->
            <template v-if="view === 'chart'">
                <div v-if="multiMonth" class="p-5 bg-white border shadow-sm rounded-2xl border-slate-200">
                    <h4 class="text-sm font-bold text-slate-900">แนวโน้มรายเดือน</h4>
                    <p class="text-[11px] text-slate-400 mb-3">{{ periodLabel }} · ผู้เข้าใช้งานแต่ละเดือน เทียบแต่ละอาคาร · หน่วย: {{ stats.unit }} · ชี้ที่แท่งเพื่อดูตัวเลขและยอดรวม</p>
                    <div class="relative h-72">
                        <canvas ref="trendCanvas" role="img" :aria-label="`กราฟแท่งแนวโน้มผู้เข้าใช้งานรายเดือน แยกตามอาคาร รวม ${fmt(stats.total)} ${stats.unit} — ดูตัวเลขในแท็บตาราง`"></canvas>
                    </div>
                </div>
                <div v-else class="px-4 py-3 text-xs border rounded-xl text-slate-500 bg-slate-50 border-slate-200">
                    <i class="mr-1 fa-solid fa-circle-info"></i>กราฟแนวโน้มรายเดือนจะแสดงเมื่อเลือกมากกว่า 1 เดือน (เช่น 3 เดือนล่าสุด)
                </div>

                <!-- แถว 2: เดือนนี้ vs เดือนก่อน + สัดส่วนตามอาคาร -->
                <div class="grid items-stretch gap-4 lg:grid-cols-2">
                <div class="p-5 bg-white border shadow-sm rounded-2xl border-slate-200">
                    <h4 class="text-sm font-bold text-slate-900">เดือนนี้เทียบเดือนก่อน</h4>
                    <template v-if="mom">
                        <div class="mt-1 mb-3">
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-800 border border-blue-200">
                                <i class="fa-solid fa-calendar"></i>{{ mom.current_range }} เทียบ {{ mom.previous_range }}
                            </span>
                            <span class="ml-1 text-[11px] text-slate-400">ช่วงวันเดียวกัน (ไม่ขึ้นกับช่วงที่เลือกด้านบน) · หน่วย: {{ mom.unit }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mb-2 text-[11px] text-slate-600">
                            <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" :style="{ background: PREV_COLOR }"></span>{{ mom.previous_label }} (แท่งซ้าย)</span>
                            <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-gradient-to-r from-[#257de0] via-[#f47230] to-[#00b894]"></span>{{ mom.current_label }} (แท่งขวา · สีอาคาร)</span>
                        </div>
                        <div class="relative h-52">
                            <canvas ref="momCanvas" role="img" :aria-label="`กราฟแท่งเทียบผู้เข้าใช้งาน ${mom.current_range} กับ ${mom.previous_range} แยกตามอาคาร: ${momRows.map(x => x.loc + ' ' + x.current + ' จาก ' + x.previous).join(', ')}`"></canvas>
                        </div>
                        <ul class="mt-4 space-y-1.5">
                            <li v-for="x in momRows" :key="x.id" class="flex items-center gap-2 text-xs">
                                <span class="w-3 h-3 rounded shrink-0" :style="{ background: x.color }"></span>
                                <span class="flex-1 truncate text-slate-700">{{ x.loc }}</span>
                                <span class="tabular-nums text-slate-500">{{ fmt(x.previous) }} →</span>
                                <span class="font-bold tabular-nums text-slate-900">{{ fmt(x.current) }}</span>
                                <span class="inline-flex items-center justify-end w-16 gap-1 font-bold tabular-nums" :class="x.delta.cls">
                                    <i v-if="x.delta.icon" class="fa-solid text-[10px]" :class="x.delta.icon"></i>{{ x.delta.text }}
                                </span>
                            </li>
                        </ul>
                    </template>
                    <p v-else-if="momError" class="py-10 text-xs text-center text-red-600">{{ momError }}</p>
                    <p v-else class="py-10 text-xs text-center text-slate-400"><i class="mr-1 fa-solid fa-spinner fa-spin"></i>กำลังโหลด…</p>
                </div>

                <div class="p-5 bg-white border shadow-sm rounded-2xl border-slate-200">
                    <h4 class="text-sm font-bold text-slate-900">สัดส่วนตามอาคาร</h4>
                    <div class="mt-1 mb-3">
                        <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-800 border border-blue-200">
                            <i class="fa-solid fa-calendar"></i>{{ periodLabel }}
                        </span>
                        <span class="ml-1 text-[11px] text-slate-400">ผู้เข้าใช้งานรวมทั้งช่วง · หน่วย: {{ stats.unit }}</span>
                    </div>
                    <template v-if="hasShare">
                        <div class="relative h-52">
                            <canvas ref="pieCanvas" role="img" :aria-label="`แผนภูมิโดนัทสัดส่วนผู้เข้าใช้งานตามอาคาร: ${share.map(x => x.loc + ' ' + pct(x.pct)).join(', ')}`"></canvas>
                            <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                                <span class="text-lg font-bold text-slate-900">{{ fmt(stats.total) }}</span>
                                <span class="text-[11px] text-slate-500">{{ stats.unit }}</span>
                            </div>
                        </div>
                        <ul class="mt-4 space-y-1.5">
                            <li v-for="x in share" :key="x.loc" class="flex items-center gap-2 text-xs">
                                <span class="w-3 h-3 rounded shrink-0" :style="{ background: x.color }"></span>
                                <span class="flex-1 truncate text-slate-700">{{ x.loc }}</span>
                                <span class="font-bold tabular-nums text-slate-900">{{ fmt(x.total) }}</span>
                                <span class="w-12 text-right tabular-nums text-slate-500">{{ pct(x.pct) }}</span>
                            </li>
                        </ul>
                    </template>
                    <p v-else class="py-10 text-xs text-center text-slate-400">ยังไม่มีผู้เข้าใช้งานในช่วงนี้</p>
                </div>
                </div>

                <!-- แถว 3: จัดอันดับโซน เต็มแถว -->
                <div class="p-5 bg-white border shadow-sm rounded-2xl border-slate-200">
                    <h4 class="text-sm font-bold text-slate-900">จัดอันดับโซน</h4>
                    <div class="mt-1 mb-3">
                        <span class="inline-flex items-center gap-1 text-[11px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-800 border border-blue-200">
                            <i class="fa-solid fa-calendar"></i>{{ periodLabel }}
                        </span>
                        <span class="ml-1 text-[11px] text-slate-400">ผู้เข้าใช้งานรวมทั้งช่วง เรียงจากมากไปน้อย · สีตามอาคาร · หน่วย: {{ stats.unit }}</span>
                    </div>
                    <div class="relative" :style="{ height: `${Math.max(160, ranking.length * 30 + 40)}px` }">
                        <canvas ref="rankCanvas" role="img" :aria-label="`กราฟแท่งแนวนอนจัดอันดับ ${ranking.length} โซนตามจำนวนผู้เข้าใช้งาน — ดูตัวเลขในแท็บตาราง`"></canvas>
                    </div>
                </div>
            </template>

            <!-- Per-location tables -->
            <template v-else>
            <div
                v-for="(loc, li) in stats.locations"
                :key="loc.id"
                class="overflow-hidden bg-white border shadow-sm rounded-2xl border-slate-200"
            >
                <div class="flex items-center gap-2 px-5 py-3 border-b border-slate-200">
                    <i :class="`fa-solid ${LOC_ICONS[li % LOC_ICONS.length]} ${LOC_COLORS[li % LOC_COLORS.length]}`"></i>
                    <h4 class="text-sm font-bold text-slate-900">{{ loc.title }}</h4>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-center">
                        <thead>
                            <tr class="font-bold border-b bg-amber-50 border-slate-200 text-slate-700">
                                <th class="p-3 text-left whitespace-nowrap">เดือน</th>
                                <th v-for="z in loc.zones" :key="z.id" class="p-3 min-w-[6rem]">{{ z.title }}</th>
                                <th class="p-3 bg-slate-100">ทั้งหมด</th>
                                <th class="p-3 bg-slate-100">หน่วย</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-slate-600">
                            <tr v-for="r in loc.rows" :key="r.month" class="hover:bg-slate-50/70">
                                <td class="p-3 font-semibold text-left whitespace-nowrap text-slate-800">{{ r.label }}</td>
                                <td
                                    v-for="z in loc.zones"
                                    :key="z.id"
                                    :class="r.zones[z.id] ? '' : 'text-slate-300'"
                                    class="p-3"
                                >{{ fmt(r.zones[z.id] ?? 0) }}</td>
                                <td class="p-3 font-bold bg-slate-50 text-slate-900">{{ fmt(r.total) }}</td>
                                <td class="p-3 bg-slate-50 text-slate-400">{{ stats.unit }}</td>
                            </tr>
                        </tbody>
                        <tfoot v-if="multiMonth">
                            <tr class="font-bold border-t-2 border-slate-200 bg-blue-50/60 text-blue-900">
                                <td class="p-3 text-left">รวม</td>
                                <td v-for="z in loc.zones" :key="z.id" class="p-3">{{ fmt(zoneSum(loc, z.id)) }}</td>
                                <td class="p-3">{{ fmt(loc.total) }}</td>
                                <td class="p-3 font-normal text-slate-400">{{ stats.unit }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            </template>
        </div>
        </template>
    </div>
</template>

<style scoped>
/* ตอนถ่ายรูป: กางตารางที่ปกติเลื่อนซ้าย-ขวาได้ ให้กว้างเต็มเนื้อหา รูปจะได้ไม่ถูกตัด */
.stats-exporting { width: max-content; min-width: 100%; }
.stats-exporting :deep(.overflow-x-auto) { overflow: visible; }
</style>
