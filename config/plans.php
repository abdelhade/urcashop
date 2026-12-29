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

    // Billing is per completed (delivered) order. `order_fee` is the base fee in EGP;
    // the invoice plan applies `discount_rate` (20% => 1.60 EGP per completed order).
    'plans' => [
        'free' => [
            'name' => 'الباقة المجانية (Free)',
            'billing_mode' => 'free',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'commission_rate' => 0,
            'order_fee' => 0,
            'discount_rate' => 0,
            'setup_fee' => 0,
            'invoice_threshold' => null,
            // Lifetime cap on completed orders; checkout closes once reached.
            'max_completed_orders' => 25,
            'max_products' => 25,
            'max_staff' => 1,
            // Free = COD only; online gateways require a paid plan.
            'features' => ['payment_gateways' => false],
        ],
        'prepaid' => [
            'name' => 'الدفع المسبق (Prepaid)',
            'billing_mode' => 'prepaid',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'commission_rate' => 0,
            'order_fee' => 2,
            'discount_rate' => 0,
            'setup_fee' => 0,
            'invoice_threshold' => null,
            'max_completed_orders' => null,
            'max_products' => null,
            'max_staff' => null,
            'features' => ['payment_gateways' => true],
        ],
        'invoice' => [
            'name' => 'الفوترة (Invoice)',
            'billing_mode' => 'invoice',
            'price_monthly' => 0,
            'price_yearly' => 0,
            'commission_rate' => 0,
            'order_fee' => 2,
            'discount_rate' => 0.20,
            'setup_fee' => 2000,
            'invoice_threshold' => 4000,
            'max_completed_orders' => null,
            'max_products' => null,
            'max_staff' => null,
            'features' => ['payment_gateways' => true],
        ],
        'annual' => [
            'name' => 'الاشتراك السنوي المفتوح (Annual)',
            'billing_mode' => 'annual',
            'price_monthly' => null,
            'price_yearly' => 8000,
            'commission_rate' => 0,
            'order_fee' => 0,
            'discount_rate' => 0,
            'setup_fee' => 0,
            'invoice_threshold' => null,
            'max_completed_orders' => null,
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
        // Monthly invoice day (15th of every month).
        'invoice_day' => 15,
        // Unpaid invoices get a 2-day grace period before turning overdue and
        // blurring customer data (the store itself keeps receiving orders).
        'grace_days' => 2,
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
