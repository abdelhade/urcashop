import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: string | null;
}

export interface TenantShared {
    id: string;
    name: string;
    plan: 'free' | 'basic' | 'pro' | 'enterprise' | string;
    status: string;
    currency: string;
    locale: string;
    onboarding_completed: boolean;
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
