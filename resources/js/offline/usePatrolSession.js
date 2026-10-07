import { usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { patrolPages, prepareOffline } from './serviceWorker';
import { flushSession, mergeRecords, sessionRecords, submissionOf } from './syncQueue';

/**
 * Keadaan satu sesi ronda di HP, untuk layar serah terima dan konfirmasi:
 * data halaman digabung dengan catatan yang tersimpan di HP, lalu antrean dikirim
 * setiap ada kesempatan (saat dibuka, saat sinyal kembali, saat HP dibuka lagi, tiap 15 detik).
 *
 * onResult(result) dipanggil tiap kali selesai mencoba mengirim.
 */
export function usePatrolSession(props, onResult = null) {
    const slug = usePage().props.tenant.slug;
    const sessionId = props.session.id;

    const blocks = reactive(props.blocks.map((block) => ({ ...block, houses: block.houses.map((house) => ({ ...house })) })));
    // Catatan rumah yang belum dipastikan server.
    const pending = ref(0);
    // Serah terima di HP: null (belum), atau { synced: 0 | 1, session? }.
    const submission = ref(null);
    const sending = ref(false);
    // true setelah penyimpanan HP selesai dibaca; sebelum itu angka di layar belum final.
    const ready = ref(false);
    let timer = null;

    async function refresh() {
        pending.value = mergeRecords(blocks, await sessionRecords(slug, sessionId).catch(() => []));
        submission.value = await submissionOf(slug, sessionId).catch(() => null);
    }

    async function flush() {
        if (sending.value) {
            return null;
        }

        sending.value = true;
        const result = await flushSession(slug, sessionId).catch(() => ({ ok: false, kind: 'offline', applied: [] }));
        sending.value = false;

        await refresh();
        onResult?.(result);

        return result;
    }

    function onOnline() {
        flush();
        prepareOffline(patrolPages(slug));
    }

    function onVisible() {
        if (document.visibilityState === 'visible') {
            flush();
        }
    }

    onMounted(async () => {
        await refresh();
        ready.value = true;

        window.addEventListener('online', onOnline);
        document.addEventListener('visibilitychange', onVisible);
        timer = window.setInterval(flush, 15000);

        if (navigator.onLine) {
            prepareOffline(patrolPages(slug));
        }

        flush();
    });

    onBeforeUnmount(() => {
        window.removeEventListener('online', onOnline);
        document.removeEventListener('visibilitychange', onVisible);
        window.clearInterval(timer);
    });

    return { slug, sessionId, blocks, pending, submission, sending, ready, flush, refresh };
}
