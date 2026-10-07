<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import EmptyState from '@/Components/EmptyState.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatDateLong } from '@/lib/format';
import { tenantUrl } from '@/lib/tenant';

// Absensi petugas (FLOWS: /ronda/hadir): centang yang hadir, lalu mulai keliling.
const props = defineProps({
    // { date, weekday, duty_weekday, blocked_reason, session: { id, status, attendee_ids, attendees } | null }
    tonight: {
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
</script>

<template>
    <AppLayout title="Petugas Hadir">
        <div class="flex flex-col gap-3">
            <Link :href="homeUrl" class="self-start text-[15px] font-bold text-primary underline">‹ Kembali</Link>

            <div class="flex flex-col gap-0.5">
                <h1 class="text-[26px] leading-tight font-extrabold">Siapa yang hadir?</h1>
                <p class="text-[15px] text-muted">{{ group.name }} · {{ formatDateLong(tonight.date) }}</p>
            </div>

            <AppCard v-if="tonight.blocked_reason" variant="danger" data-testid="blocked-reason">
                <p class="text-[15px] leading-snug font-bold">{{ tonight.blocked_reason }}</p>
                <p class="mt-1 text-sm leading-snug">Bila ada tukar jadwal, minta bendahara atau admin membukakan sesi pengganti.</p>
            </AppCard>

            <AppCard v-else-if="isLocked" variant="success">
                <p class="text-[15px] leading-snug font-bold">Laporan malam ini sudah diserahkan. Daftar hadir tidak bisa diubah lagi.</p>
            </AppCard>

            <template v-else>
                <p v-if="isContinuing" class="rounded-xl bg-pending-soft px-3 py-2.5 text-[15px] leading-snug font-semibold text-warning" data-testid="continuing">
                    Ronda malam ini sudah dimulai. Anda melanjutkan catatan yang sama; tambahkan centang bila ada petugas lain.
                </p>

                <EmptyState
                    v-if="members.length === 0"
                    message="Kelompok ini belum punya anggota"
                    description="Minta admin menambahkan nama anggota di menu Kelompok Ronda."
                />

                <form v-else class="flex flex-col gap-3" novalidate data-testid="attendance-form" @submit.prevent="submit">
                    <ul class="flex flex-col gap-2">
                        <li v-for="member in members" :key="member.id">
                            <label
                                :class="[
                                    'flex min-h-16 cursor-pointer items-center gap-3 rounded-card border-2 px-4 text-[19px] font-bold',
                                    form.members.includes(member.id) ? 'border-primary bg-primary-soft text-success' : 'border-line-strong bg-surface text-ink',
                                ]"
                            >
                                <input
                                    type="checkbox"
                                    name="members"
                                    :value="member.id"
                                    :checked="form.members.includes(member.id)"
                                    class="size-6 shrink-0 accent-primary"
                                    @change="toggle(member.id)"
                                />
                                <span class="min-w-0 flex-1 truncate">{{ member.name }}</span>
                                <span v-if="form.members.includes(member.id)" class="text-sm font-extrabold">Hadir</span>
                            </label>
                        </li>
                    </ul>

                    <p v-if="error" role="alert" class="rounded-xl bg-danger-soft px-3 py-2.5 text-[15px] font-semibold text-danger">{{ error }}</p>

                    <AppButton type="submit" size="lg" :disabled="count === 0" :loading="form.processing">
                        <template v-if="count === 0">Centang dulu yang hadir</template>
                        <template v-else-if="isContinuing">Simpan Daftar Hadir ({{ count }})</template>
                        <template v-else>Mulai Keliling ({{ count }} petugas)</template>
                    </AppButton>
                </form>
            </template>
        </div>
    </AppLayout>
</template>
