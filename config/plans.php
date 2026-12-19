<?php

return [
    'reserved_subdomains' => [
        'www',
        'admin',
        'api',
        'app',
        'mail',
        'reverb',
        'ws',
        'cdn',
        'static',
        'billing',
        'support',
        'dashboard',
    ],

    'plans' => [
        'free' => [
            'name' => 'الباقة المجانية (Free)',
            'price_monthly' => 0,
            'commission_rate' => 0.02,
            'max_products' => 25,
            'max_staff' => 1,
            // PRD §8: Free = COD only; online gateways start from Basic.
            'features' => ['payment_gateways' => false],
        ],
        'basic' => [
            'name' => 'الباقة الأساسية (Basic)',
            'price_monthly' => 299,
            'commission_rate' => 0.01,
            'max_products' => 500,
            'max_staff' => 3,
            'features' => ['payment_gateways' => true],
        ],
        'pro' => [
            'name' => 'الباقة الاحترافية (Pro)',
            'price_monthly' => 799,
            'commission_rate' => 0.00,
            'max_products' => null,
            'max_staff' => 10,
            'features' => ['payment_gateways' => true],
        ],
        'enterprise' => [
            'name' => 'باقة المؤسسات (Enterprise)',
            'price_monthly' => null,
            'commission_rate' => 0.00,
            'max_products' => null,
            'max_staff' => null,
            'features' => ['payment_gateways' => true],
        ],
    ],

    // Seed values only: the live plans are in the central `plans` table and editable from /admin/plans.
    'feature_labels' => [
        'payment_gateways' => 'بوابات الدفع الإلكتروني (Stripe / Paymob)',
        'coupons' => 'الكوبونات',
        'advanced_reports' => 'تقارير متقدمة',
        'custom_domain' => 'نطاق خاص',
        'live_dashboard' => 'لوحة حية',
    ],

    'billing' => [
        // Plan prices and platform invoices are in this currency.
        'currency' => 'EGP',
        // FR-PLT-11: unpaid invoices suspend the store after this many days.
        'grace_days' => 14,
        // FR-PLT-12 / NFR-REL-05.
        'retention_days' => 30,
    ],

    // FR-INV-02: online-payment stock holds expire after this many minutes.
    'reservation_minutes' => 15,

    'supported_currencies' => [
        'EGP' => 'جنيه مصري (EGP)',
        'SAR' => 'ريال سعودي (SAR)',
        'AED' => 'درهم إماراتي (AED)',
        'USD' => 'دولار أمريكي (USD)',
    ],
];
