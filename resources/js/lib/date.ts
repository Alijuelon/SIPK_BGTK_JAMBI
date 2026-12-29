const formatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
const dateFormatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
export const formatDateTime = (value: string | Date | null | undefined): string => value ? `${formatter.format(new Date(value))} WIB` : '-';
export const formatDate = (value: string | Date | null | undefined): string => value ? dateFormatter.format(new Date(value)) : '-';
export const formatRelative = (value: string | Date | null | undefined): string => { if (!value) return '-'; const minutes = Math.max(0, Math.round((Date.now() - new Date(value).getTime()) / 60000)); if (minutes < 60) return `${minutes} menit lalu`; const hours = Math.round(minutes / 60); if (hours < 24) return `${hours} jam lalu`; return `${Math.round(hours / 24)} hari lalu`; };

const keyFormatter = new Intl.DateTimeFormat('sv-SE', { year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
/** `YYYY-MM-DD HH:mm` waktu WIB. Teks tanpa zona waktu sudah berupa WIB. */
export const dateTimeKey = (value: string | null | undefined): string => {
    if (!value) return '';
    if (!/(Z|[+-]\d{2}:?\d{2})$/.test(value) || !value.includes('T')) return value.replace('T', ' ').slice(0, 16);
    return keyFormatter.format(new Date(value));
};
/** `YYYY-MM-DD` waktu WIB; aman untuk tanggal yang dikirim server sebagai UTC. */
export const dateKey = (value: string | null | undefined): string => dateTimeKey(value).slice(0, 10);
