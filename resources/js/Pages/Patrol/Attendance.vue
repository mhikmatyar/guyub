<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { Check } from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import Eyebrow from '@/Components/Eyebrow.vue';
import SyncChip from '@/Components/SyncChip.vue';
import PhoneScreen from '@/Layouts/PhoneScreen.vue';
import { formatDayMonth } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';
import { flushAll, pendingCount } from '@/offline/syncQueue';

// Absensi petugas (docs/mockup Absensi): centang yang hadir, lalu mulai ronda.
const props = defineProps({
    // { date, weekday, duty_weekday, blocked_reason, night_note, session: { id, status, attendee_ids, attendees } | null }
    tonight: {
        type: Object,
        required: true,
    },
    // Rumah pada malam itu: { occupied, vacant }
    houses: {
        type: Object,
        required: true,
    },
    // Urut nama: [{ id, name, attending }]
    members: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const group = computed(() => page.props.auth.patrolGroup);
const slug = page.props.tenant.slug;
const homeUrl = tenantUrl('ronda');

const form = useForm({
    members: props.members.filter((member) => member.attending).map((member) => member.id),
});

const isContinuing = computed(() => props.tonight.session !== null);
const isLocked = computed(() => isContinuing.value && props.tonight.session.status !== 'open');
const count = computed(() => form.members.length);
const error = computed(() => form.errors.members ?? form.errors.session);

function toggle(id) {
    form.clearErrors();
    form.members = form.members.includes(id) ? form.members.filter((member) => member !== id) : [...form.members, id];
}

function submit() {
    form.post(tenantUrl('ronda/hadir'), { preserveScroll: true });
}

// Chip status kirim selalu tampil di layar petugas.
const unsent = ref(0);

async function sendUnsent() {
    unsent.value = await flushAll(slug).catch(() => pendingCount(slug).catch(() => 0));
}

onMounted(async () => {
    unsent.value = await pendingCount(slug).catch(() => 0);
});
</script>

<template>
    <PhoneScreen title="Petugas Hadir" brand>
        <template #top>
            <Eyebrow>{{ group.name }}</Eyebrow>
            <SyncChip :pending="unsent" @retry="sendUnsent" />
        </template>

        <div class="flex flex-col gap-3">
            <Link :href="homeUrl" class="flex min-h-11 items-center self-start text-[15px] font-bold text-primary-text underline">‹ Beranda</Link>

            <div class="px-1">
                <h1 class="text-[26px] leading-tight font-extrabold tracking-[-0.03em]" data-testid="night-title">Siapa yang hadir?</h1>
                <p class="mt-1 text-[15px] text-muted" data-testid="house-counts">
                    {{ group.name }} · {{ formatDayMonth(tonight.date) }}. {{ houses.occupied }} rumah berpenghuni · {{ houses.vacant }} kosong.
                </p>
            </div>

            <div v-if="tonight.blocked_reason" class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-warn" data-testid="blocked-reason">
                <p class="text-[15px] leading-snug font-bold">{{ tonight.blocked_reason }}</p>
                <p v-if="tonight.night_note" class="mt-1 text-[13px] leading-snug font-medium" data-testid="night-note">{{ tonight.night_note }}</p>
                <p class="mt-1 text-[13px] leading-snug font-medium">Bila ada tukar jadwal, minta bendahara atau admin membukakan sesi pengganti.</p>
            </div>

            <div v-else-if="isLocked" class="rounded-input bg-primary-soft px-3.5 py-3 text-[15px] leading-snug font-bold text-primary-text">
                Laporan malam ini sudah diserahkan. Daftar hadir tidak bisa diubah lagi.
            </div>

            <template v-else>
                <p v-if="isContinuing" class="rounded-input border border-warn-line bg-warn-soft px-3.5 py-3 text-[15px] leading-snug font-semibold text-warn" data-testid="continuing">
                    Ronda malam ini sudah dimulai. Anda melanjutkan catatan yang sama; tambahkan centang bila ada petugas lain.
                </p>

                <AppCard v-if="members.length === 0" class="text-center">
                    <p class="text-base font-bold">Kelompok ini belum punya anggota</p>
                    <p class="mt-1 text-[15px] text-muted">Minta admin menambahkan nama anggota di menu Kelompok Ronda.</p>
                </AppCard>

                <form v-else id="attendance" class="flex flex-col gap-2.5" novalidate data-testid="attendance-form" @submit.prevent="submit">
                    <label
                        v-for="member in members"
                        :key="member.id"
                        :class="[
                            'flex min-h-16 cursor-pointer items-center justify-between gap-3 rounded-card border-[1.5px] bg-surface px-4 py-3 has-focus-visible:ring-2 has-focus-visible:ring-primary',
                            form.members.includes(member.id) ? 'border-primary' : 'border-line-strong',
                        ]"
                    >
                        <input type="checkbox" name="members" :value="member.id" :checked="form.members.includes(member.id)" class="sr-only" @change="toggle(member.id)" />
                        <span :class="['min-w-0 truncate text-[17px]', form.members.includes(member.id) ? 'font-extrabold text-ink' : 'font-semibold text-muted']">{{ member.name }}</span>
                        <span
                            :class="[
                                'grid size-7 shrink-0 place-items-center rounded-full',
                                form.members.includes(member.id) ? 'bg-primary text-on-primary' : 'border-[1.5px] border-line-strong',
                            ]"
                            aria-hidden="true"
                        >
                            <Check v-if="form.members.includes(member.id)" :size="16" :stroke-width="3" />
                        </span>
                    </label>
                </form>

                <p v-if="error" role="alert" class="rounded-input bg-danger-soft px-3.5 py-2.5 text-[15px] font-semibold text-danger">{{ error }}</p>
            </template>
        </div>

        <template v-if="!tonight.blocked_reason && !isLocked && members.length > 0" #footer>
            <AppButton type="submit" form="attendance" size="lg" :disabled="count === 0" :loading="form.processing" data-testid="attendance-submit">
                <template v-if="count === 0">Centang dulu yang hadir</template>
                <template v-else-if="isContinuing">Simpan daftar hadir · {{ count }} petugas</template>
                <template v-else>Mulai ronda · {{ count }} petugas</template>
            </AppButton>
        </template>
    </PhoneScreen>
</template>
