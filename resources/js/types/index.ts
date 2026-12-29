import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: string | null;
}

export interface BillingSummary {
    plan_key: string;
    plan_name: string;
    billing_mode: 'free' | 'prepaid' | 'invoice' | 'annual' | string;
    order_fee: number;
    discount_rate: number;
    effective_order_fee: number;
    setup_fee: number;
    setup_fee_paid_at: string | null;
    invoice_threshold: number | null;
    wallet_balance: number;
    completed_orders_count: number;
    max_completed_orders: number | null;
    free_limit_reached: boolean;
    unbilled_amount: number;
    unbilled_orders_count: number;
    unbilled_since: string | null;
    current_period_ends_at: string | null;
    price_yearly: number | null;
    customer_data_locked: boolean;
    lock_reason: string | null;
}

export interface TenantShared {
    id: string;
    name: string;
    plan: 'free' | 'prepaid' | 'invoice' | 'annual' | string;
    status: string;
    currency: string;
    locale: string;
    onboarding_completed: boolean;
    billing?: BillingSummary | null;
}

export interface FlashMessages {
    success?: string | null;
    error?: string | null;
}

export interface AppPageProps {
    auth: {
        user: AuthUser | null;
    };
    tenant: TenantShared | null;
    cartCount: number;
    platformSupport: boolean;
    flash: FlashMessages;
    [key: string]: unknown;
}

declare global {
    interface Window {
        Pusher: typeof Pusher;
        Echo: Echo<'reverb'>;
    }
}
