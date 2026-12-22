<script setup lang="ts">
// ตั้งค่าระบบ › API token — token ให้ระบบอื่น (เช่น LibBoard) ดึงสถิติ · ยอดรวมเท่านั้น ไม่มีข้อมูลรายบุคคล
// แบบเดียวกับ libwork_new: มีได้ทีละ 1 token, เห็นตัว token ครั้งเดียวตอนสร้าง
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

interface TokenInfo {
    exists: boolean;
    source: 'web' | 'env' | 'none';
    created_at: string | null;
    last_used_at: string | null;
    endpoints: { url: string; desc: string }[];
    new_token?: string;
}

const info     = ref<TokenInfo | null>(null);
const newToken = ref('');
const loading  = ref(true);
const busy     = ref(false);
const error    = ref('');
const copied   = ref('');

const when = (iso: string | null) =>
    iso ? new Date(iso).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' }) : '—';

async function load() {
    loading.value = true;
    error.value = '';
    try {
        info.value = (await axios.get('/admin/api-token')).data;
    } catch (e: any) {
        error.value = e.response?.data?.message ?? 'โหลดข้อมูลไม่สำเร็จ';
    } finally {
        loading.value = false;
    }
}
onMounted(load);

async function generate() {
    const r = await Swal.fire({
        title: info.value?.exists ? 'สร้าง token ใหม่?' : 'สร้าง token?',
        text: info.value?.exists
            ? 'token เดิมจะใช้ไม่ได้ทันที ระบบที่ดึงข้อมูลอยู่ (เช่น LibBoard) ต้องเปลี่ยนไปใช้ token ใหม่'
            : 'สร้าง token สำหรับให้ระบบอื่นดึงสถิติ',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#1e3a5f',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'สร้าง',
        cancelButtonText: 'ยกเลิก',
    });
    if (!r.isConfirmed) return;

    busy.value = true;
    try {
        const { data } = await axios.post('/admin/api-token');
        newToken.value = data.new_token ?? '';
        info.value = data;
    } catch (e: any) {
        Swal.fire({ title: 'ไม่สำเร็จ', text: e.response?.data?.message ?? 'เกิดข้อผิดพลาด', icon: 'error', confirmButtonColor: '#1e3a5f' });
    } finally {
        busy.value = false;
    }
}

async function revoke() {
    const r = await Swal.fire({
        title: 'ยกเลิก token?',
        text: 'ระบบที่ดึงข้อมูลอยู่จะดึงไม่ได้จนกว่าจะสร้าง token ใหม่',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: 'ยกเลิก token',
        cancelButtonText: 'ไม่ใช่ตอนนี้',
    });
    if (!r.isConfirmed) return;

    busy.value = true;
    try {
        info.value = (await axios.delete('/admin/api-token')).data;
        newToken.value = '';
    } catch (e: any) {
        Swal.fire({ title: 'ไม่สำเร็จ', text: e.response?.data?.message ?? 'เกิดข้อผิดพลาด', icon: 'error', confirmButtonColor: '#1e3a5f' });
    } finally {
        busy.value = false;
    }
}

// http:// (ไม่ใช่ HTTPS) ไม่มี navigator.clipboard → เลือกข้อความแล้ว copy แทน
async function copy(text: string, el: HTMLInputElement | null, key: string) {
    try {
        if (navigator.clipboard && window.isSecureContext) await navigator.clipboard.writeText(text);
        else {
            el?.select();
            document.execCommand('copy');
        }
        copied.value = key;
        setTimeout(() => (copied.value = ''), 2000);
    } catch {
        el?.select();
    }
}

const tokenInput = ref<HTMLInputElement | null>(null);
const curlInputs = ref<HTMLInputElement[]>([]);
const curl = (url: string) => `curl -H "Authorization: Bearer <token>" "${url}"`;

const statusText = computed(() => {
    switch (info.value?.source) {
        case 'web': return 'มี token ใช้งานอยู่';
        case 'env': return 'ใช้ token เดิม (จากไฟล์ .env)';
        default:    return 'ยังไม่มี token';
    }
});
</script>

<template>
    <div class="max-w-3xl space-y-5">
        <div class="flex items-center gap-3">
            <div class="flex items-center justify-center w-10 h-10 bg-blue-500/10 text-blue-700 rounded-xl">
                <i class="fa-solid fa-key"></i>
            </div>
            <div>
                <h3 class="text-sm font-bold text-slate-900">token สำหรับ API สถิติ</h3>
                <p class="text-xs text-slate-500">ให้ระบบอื่น (เช่น LibBoard) ดึงสถิติการเข้าใช้งาน · ยอดรวมเท่านั้น ไม่มีชื่อหรือข้อมูลรายบุคคล · มีได้ทีละ 1 token</p>
            </div>
        </div>

        <div v-if="loading" class="py-10 text-xs text-center text-slate-400">
            <i class="mr-1 fa-solid fa-spinner fa-spin"></i> กำลังโหลด...
        </div>
        <div v-else-if="error" class="px-4 py-3 text-xs text-red-700 border border-red-200 bg-red-50 rounded-xl">{{ error }}</div>

        <template v-else-if="info">
            <section class="p-5 space-y-4 bg-white border shadow-sm rounded-2xl border-slate-200">
                <!-- token ใหม่ แสดงครั้งเดียว -->
                <div v-if="newToken" class="p-4 space-y-2 border-2 border-amber-400 bg-amber-50 rounded-xl">
                    <p class="text-sm font-bold text-slate-900">token ใหม่ (แสดงครั้งเดียว คัดลอกเก็บไว้ตอนนี้)</p>
                    <div class="flex gap-2">
                        <input ref="tokenInput" :value="newToken" readonly aria-label="token ใหม่"
                            class="flex-1 min-w-0 px-3 py-2 font-mono text-xs bg-white border rounded-xl border-slate-200"
                            @focus="($event.target as HTMLInputElement).select()" />
                        <button type="button" @click="copy(newToken, tokenInput, 'token')"
                            class="flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-slate-900 hover:bg-slate-800 rounded-xl shrink-0">
                            <i :class="copied === 'token' ? 'fa-solid fa-check' : 'fa-regular fa-copy'"></i>
                            {{ copied === 'token' ? 'คัดลอกแล้ว' : 'คัดลอก' }}
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-600">ระบบเก็บเฉพาะค่าที่เข้ารหัสไว้ ออกจากหน้านี้แล้วจะดู token นี้อีกไม่ได้ ถ้าหายให้สร้างใหม่ · อย่าลืมนำไปใส่ในระบบที่ดึงข้อมูล</p>
                </div>

                <dl class="grid gap-3 text-xs sm:grid-cols-3">
                    <div>
                        <dt class="text-slate-500">สถานะ</dt>
                        <dd class="mt-1">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border"
                                :class="info.exists ? 'bg-green-50 text-green-700 border-green-200' : 'bg-slate-100 text-slate-500 border-slate-200'">
                                {{ statusText }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">สร้างเมื่อ</dt>
                        <dd class="mt-1 font-semibold text-slate-800">{{ info.source === 'env' ? 'ตั้งไว้ในไฟล์ .env' : when(info.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">ถูกเรียกใช้ล่าสุด</dt>
                        <dd class="mt-1 font-semibold text-slate-800">{{ info.exists && !info.last_used_at ? 'ยังไม่เคย' : when(info.last_used_at) }}</dd>
                    </div>
                </dl>

                <p v-if="info.source === 'env'" class="px-3 py-2 text-[11px] text-blue-900 border border-blue-200 bg-blue-50 rounded-xl">
                    <i class="mr-1 fa-solid fa-circle-info"></i>
                    ตอนนี้ใช้ token เดิมที่ตั้งไว้ในไฟล์ .env ระบบที่ดึงข้อมูลอยู่ใช้ได้ตามปกติ · ถ้ากด "สร้าง token ใหม่" หรือ "ยกเลิก token" ค่าใน .env จะไม่ถูกใช้อีก
                </p>

                <div class="flex flex-wrap gap-2">
                    <button type="button" :disabled="busy" @click="generate"
                        class="flex items-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-blue-900 hover:bg-blue-950 disabled:bg-slate-300 rounded-xl">
                        <i :class="busy ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-key'"></i>
                        {{ info.exists ? 'สร้าง token ใหม่' : 'สร้าง token' }}
                    </button>
                    <button v-if="info.exists" type="button" :disabled="busy" @click="revoke"
                        class="px-4 py-2 text-xs font-bold bg-white border text-slate-600 border-slate-300 hover:bg-red-50 hover:text-red-700 hover:border-red-200 disabled:opacity-50 rounded-xl">
                        ยกเลิก token
                    </button>
                </div>
            </section>

            <section class="p-5 space-y-3 bg-white border shadow-sm rounded-2xl border-slate-200">
                <h4 class="text-sm font-bold text-slate-900">วิธีเรียกใช้</h4>
                <dl class="space-y-1 text-xs">
                    <div><dt class="text-slate-500">Header</dt><dd class="font-mono text-slate-800">Authorization: Bearer &lt;token&gt;</dd></div>
                </dl>
                <div v-for="(ep, i) in info.endpoints" :key="ep.url" class="space-y-1.5">
                    <p class="text-xs text-slate-700"><span class="font-mono font-bold break-all">GET {{ ep.url }}</span><br><span class="text-slate-500">{{ ep.desc }}</span></p>
                    <div class="flex gap-2">
                        <input :ref="(el) => { if (el) curlInputs[i] = el as HTMLInputElement }" :value="curl(ep.url)" readonly aria-label="ตัวอย่างคำสั่ง curl"
                            class="flex-1 min-w-0 px-3 py-2 font-mono text-[11px] border bg-slate-50 rounded-xl border-slate-200"
                            @focus="($event.target as HTMLInputElement).select()" />
                        <button type="button" @click="copy(curl(ep.url), curlInputs[i] ?? null, 'curl' + i)"
                            class="flex items-center gap-1.5 px-3 py-2 text-xs font-bold bg-white border text-slate-600 border-slate-300 hover:bg-slate-50 rounded-xl shrink-0">
                            <i :class="copied === 'curl' + i ? 'fa-solid fa-check' : 'fa-regular fa-copy'"></i>
                            {{ copied === 'curl' + i ? 'คัดลอกแล้ว' : 'คัดลอก' }}
                        </button>
                    </div>
                </div>
                <ul class="pl-5 space-y-1 text-[11px] list-disc text-slate-500">
                    <li>ส่งกลับเป็น JSON · ยอดรวมเท่านั้น</li>
                    <li>เรียกได้ไม่เกิน 60 ครั้ง/นาที</li>
                    <li>token ผิดหรือถูกยกเลิก = ได้รหัส 401</li>
                </ul>
            </section>
        </template>
    </div>
</template>
