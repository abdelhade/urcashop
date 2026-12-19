const TENANT_STATUS: Record<string, string> = {
    active: 'bg-c-50 text-c-700',
    suspended: 'bg-y-100 text-y-800',
    cancelled: 'bg-m-50 text-m-700',
};

const INVOICE_STATUS: Record<string, string> = {
    issued: 'bg-c-50 text-c-700',
    review: 'bg-y-100 text-y-800',
    overdue: 'bg-m-100 text-m-700',
    paid: 'bg-kd-800 text-white',
    void: 'bg-k-100 text-k-500',
};

export const tenantStatusClass = (status: string) => TENANT_STATUS[status] ?? 'bg-k-100 text-k-600';
export const invoiceStatusClass = (status: string) => INVOICE_STATUS[status] ?? 'bg-k-100 text-k-600';

export function money(value: number | string | null | undefined, currency = ''): string {
    if (value === null || value === undefined || value === '') return '—';
    const n = Number(value).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
    return currency ? `${n} ${currency}` : n;
}

export const dateOnly = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleDateString('ar-EG', { dateStyle: 'medium' }) : '—');
export const dateTime = (iso: string | null | undefined) =>
    iso ? new Date(iso).toLocaleString('ar-EG', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—';

export function daysUntil(iso: string | null | undefined): number | null {
    if (!iso) return null;
    return Math.ceil((new Date(iso).getTime() - Date.now()) / 86_400_000);
}
