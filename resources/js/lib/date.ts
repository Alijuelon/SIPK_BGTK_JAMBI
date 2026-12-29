const formatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' });
const dateFormatter = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' });
export const formatDateTime = (value: string | Date | null | undefined): string => value ? `${formatter.format(new Date(value))} WIB` : '-';
export const formatDate = (value: string | Date | null | undefined): string => value ? dateFormatter.format(new Date(value)) : '-';
export const formatRelative = (value: string | Date | null | undefined): string => { if (!value) return '-'; const minutes = Math.max(0, Math.round((Date.now() - new Date(value).getTime()) / 60000)); if (minutes < 60) return `${minutes} menit lalu`; const hours = Math.round(minutes / 60); if (hours < 24) return `${hours} jam lalu`; return `${Math.round(hours / 24)} hari lalu`; };
