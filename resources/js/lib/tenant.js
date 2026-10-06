import { usePage } from '@inertiajs/vue3';

/**
 * URL di dalam perumahan aktif: tenantUrl('login') → "/griya-demo/login".
 * Slug dikirim server lewat props bersama `tenant`.
 */
export function tenantUrl(path = '') {
    const slug = usePage().props.tenant?.slug;
    const cleanPath = String(path).replace(/^\/+/, '');

    return cleanPath ? `/${slug}/${cleanPath}` : `/${slug}`;
}
