const STATUS_CLASSES: Record<string, string> = {
    pending_payment: 'bg-y-100 text-y-800',
    pending: 'bg-m-50 text-m-700',
    confirmed: 'bg-c-50 text-c-700',
    processing: 'bg-c-100 text-c-800',
    shipped: 'bg-c-100 text-c-800',
    delivered: 'bg-kd-800 text-white',
    cancelled: 'bg-k-100 text-k-500',
    refunded: 'bg-k-100 text-k-500',
};

export function orderStatusClass(status: string): string {
    return STATUS_CLASSES[status] ?? 'bg-k-100 text-k-600';
}

export function paymentStatusLabel(status: string): string {
    return { paid: 'مدفوع', failed: 'فشل الدفع', pending: 'بانتظار الدفع' }[status] ?? 'غير مدفوع';
}
