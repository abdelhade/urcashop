# وثيقة مواصفات متطلبات البرمجيات (SRS) — UrcaShop

| البند | القيمة |
|---|---|
| الإصدار | 1.0 |
| الحالة | مسودة (Draft) |
| التاريخ | 2026-12-19 |
| المرجع | [PRD.md](PRD.md) · [USER_WORKFLOW.md](USER_WORKFLOW.md) |
| الهيكل | مستوحى من IEEE 830 / ISO 29148 |

---

## 1. المقدمة

### 1.1 الغرض
تحدد هذه الوثيقة المتطلبات الوظيفية وغير الوظيفية لمنصة UrcaShop، وهي المرجع الفني لفريق التطوير والاختبار. كل متطلب له معرف فريد (مثل `FR-ORD-03`) لاستخدامه في المهام والاختبارات.

### 1.2 نطاق النظام
UrcaShop منصة SaaS للتجارة الإلكترونية تتكون من ثلاثة تطبيقات منطقية داخل مشروع Laravel واحد:

1. **التطبيق المركزي (Central App):** موقع المنصة التسويقي، تسجيل التجار، لوحة مدير المنصة. يعمل على النطاقات المركزية (`urcashop.com`، و`localhost` في التطوير).
2. **تطبيق المتجر (Tenant App):** واجهة المتجر للعملاء ولوحة تحكم التاجر. يعمل على نطاق كل متجر (`{store}.urcashop.com`).
3. **خادم اللحظي (Reverb):** خادم WebSocket مشترك لبث الأحداث.

### 1.3 التعريفات والاختصارات

| المصطلح | التعريف |
|---|---|
| Tenant / المتجر | تاجر مشترك في المنصة، له قاعدة بيانات ونطاق خاصان |
| Central DB | قاعدة البيانات المركزية (`urcashop_central`) وتحتوي المتاجر والنطاقات والباقات |
| Tenant DB | قاعدة بيانات المتجر (`urcashop_tenant_{id}`) وتحتوي كل بياناته التجارية |
| Broadcasting | بث الأحداث من الخادم للعميل عبر WebSocket |
| Channel | قناة بث؛ عامة (Public) أو خاصة (Private) أو تواجد (Presence) |
| SKU | معرّف فريد لمتغير منتج |
| COD | الدفع عند الاستلام |
| Reservation | حجز مؤقت لكمية من المخزون أثناء عملية الدفع |

### 1.4 المراجع
- Laravel 12: https://laravel.com/docs/12.x
- Laravel Reverb: https://laravel.com/docs/12.x/reverb
- Tenancy for Laravel v3: https://tenancyforlaravel.com/docs/v3

---

## 2. الوصف العام

### 2.1 منظور المنتج (البنية المعمارية)

```mermaid
flowchart LR
    subgraph Clients
        B1["متصفح العميل"]
        B2["لوحة التاجر"]
        B3["لوحة مدير المنصة"]
    end

    subgraph App["Laravel 12 Application"]
        MW["Tenancy Middleware<br/>تحديد المتجر من النطاق"]
        CA["Central Routes<br/>routes/web.php"]
        TA["Tenant Routes<br/>routes/tenant.php"]
        Q["Queue Workers<br/>tenant-aware"]
    end

    RV["Laravel Reverb<br/>WebSocket :8080"]
    CDB[("Central DB<br/>tenants, domains, plans")]
    TDB[("Tenant DBs<br/>واحدة لكل متجر")]
    PG["بوابات الدفع<br/>Paymob / Stripe"]

    B3 --> CA
    B1 --> MW --> TA
    B2 --> MW
    CA --> CDB
    TA --> TDB
    TA --> Q
    Q -- "broadcast" --> RV
    RV -- "ws events" --> B1
    RV -- "ws events" --> B2
    PG -- "webhooks" --> TA
```

### 2.2 نموذج تعدد المستأجرين
- **العزل:** قاعدة بيانات منفصلة لكل متجر (Database-per-Tenant) عبر حزمة `stancl/tenancy`.
- **تحديد المتجر:** من اسم النطاق (Domain Identification) عبر `InitializeTenancyByDomain`.
- **ما يُعزل تلقائيًا عند تهيئة المتجر (Bootstrappers):**
  - قاعدة البيانات: `DatabaseTenancyBootstrapper`.
  - الملفات: `FilesystemTenancyBootstrapper` (مجلد تخزين لكل متجر).
  - الطوابير: `QueueTenancyBootstrapper` (المهمة تعمل في سياق متجرها).
  - الكاش: `CacheTenancyBootstrapper` — **معطل حاليًا** ويُفعّل عند الانتقال إلى Redis لأنه يتطلب Cache Tags.
- **إنشاء متجر:** حدث `TenantCreated` ينشئ قاعدة البيانات ويشغل ترحيلات `database/migrations/tenant` تلقائيًا.

### 2.3 فئات المستخدمين والصلاحيات

| الدور | النطاق | أين يُخزّن | الصلاحيات الرئيسية |
|---|---|---|---|
| `super_admin` | المنصة | Central DB | إدارة كل المتاجر والباقات، إيقاف متجر، انتحال هوية (Impersonation) للدعم |
| `owner` | متجر | Tenant DB | كل صلاحيات المتجر + الفوترة + حذف المتجر |
| `admin` | متجر | Tenant DB | كل شيء عدا الفوترة وحذف المتجر |
| `staff` | متجر | Tenant DB | صلاحيات محددة (طلبات/منتجات/عملاء) |
| `customer` | متجر | Tenant DB | الشراء، متابعة طلباته، إدارة حسابه |
| `guest` | متجر | — | التصفح والشراء كضيف |

> العميل المسجل في متجر A لا يملك حسابًا في متجر B؛ الحسابات معزولة لكل متجر.

### 2.4 بيئة التشغيل

| المكون | الإصدار / التقنية |
|---|---|
| PHP | 8.2+ |
| Framework | Laravel 12 |
| Multi-Tenancy | stancl/tenancy ^3.10 |
| Real-Time | Laravel Reverb + Laravel Echo + pusher-js |
| قاعدة البيانات | MySQL 8 / MariaDB 10.4+ |
| Cache / Queue (إنتاج) | Redis |
| Frontend | Inertia.js + Vite 7 + Tailwind CSS 4 |
| التخزين (إنتاج) | S3 متوافق |
| الخادم (إنتاج) | Nginx + PHP-FPM + Supervisor (queue, reverb) |

### 2.5 القيود
- يجب أن تكون كل قناة بث مسبوقة بمعرّف المتجر: `tenant.{tenantId}.*`.
- لا يجوز أي استعلام مباشر من تطبيق المتجر إلى Central DB إلا عبر النماذج المركزية المعتمدة.
- كل أسماء النطاقات المركزية مُعرّفة في `config/tenancy.php` → `central_domains`.

### 2.6 الافتراضات والقرارات المعتمدة
- كل متجر يعمل **بعملة واحدة فقط** في الإصدار الأول ولغة افتراضية واحدة (مع دعم الترجمة العربية/الإنجليزية).
- تُحصّل رسوم المنصة على الطلبات التامة حسب طريقة فوترة الباقة (مجاني/مسبق/فوترة/سنوي) بدلًا من تقسيم الدفع اللحظي، والتسجيل والسداد يدويان من لوحة المنصة.
- فترة الاحتفاظ ببيانات المتجر بعد إلغاء الاشتراك هي **30 يومًا** قبل الحذف النهائي.
- تُبنى لوحة التحكم باستخدام **Inertia.js**.
- بوابات الدفع تدعم Webhooks موقّعة.

---

## 3. المتطلبات الوظيفية

صيغة الأولوية: **M** = Must، **S** = Should، **C** = Could.

### 3.1 المنصة المركزية (PLT)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-PLT-01 | يتمكن التاجر من التسجيل بالاسم والبريد وكلمة المرور واسم المتجر | M |
| FR-PLT-02 | يختار التاجر نطاقًا فرعيًا فريدًا (أحرف لاتينية صغيرة وأرقام وشرطة، 3–30 حرفًا) مع تحقق لحظي من التوفر | M |
| FR-PLT-03 | عند التسجيل يُنشأ المتجر وقاعدة بياناته وتُشغّل ترحيلاته ويُنشأ حساب `owner` داخله | M |
| FR-PLT-04 | تُحجز نطاقات فرعية محمية (`www`, `admin`, `api`, `app`, `mail`) | M |
| FR-PLT-05 | يعرض مدير المنصة قائمة المتاجر مع الحالة والباقة وتاريخ الإنشاء | M |
| FR-PLT-06 | يستطيع مدير المنصة إيقاف (`suspended`) أو إعادة تفعيل متجر؛ المتجر الموقوف يعرض صفحة "المتجر غير متاح" | M |
| FR-PLT-07 | إدارة الباقات وحدودها (عدد المنتجات، الموظفين، حد الطلبات التامة، طريقة الفوترة ورسوم الطلب، الميزات) | M |
| FR-PLT-08 | انتحال هوية مالك المتجر لأغراض الدعم مع تسجيل ذلك في سجل التدقيق | S |
| FR-PLT-09 | فوترة المتاجر على الطلبات التامة: مجانية بحد 25 طلبًا، دفع مسبق برصيد (2 ج/طلب)، فوترة برسم اشتراك أول 2000 ج ثم 1.60 ج/طلب وفاتورة عند 4000 ج مستحق، واشتراك سنوي مفتوح 8000 ج | S |
| FR-PLT-10 | ربط نطاق خاص (Custom Domain) بعد التحقق من سجل DNS | C (v2) |
| FR-PLT-11 | احتساب رسوم الطلب التام عند التسليم حسب باقة المتجر؛ الفاتورة المتأخرة لا توقف المتجر لكن بيانات العملاء تظل مخفية حتى السداد (وكذلك عند نفاد رصيد الدفع المسبق أو انتهاء الاشتراك السنوي) | S |
| FR-PLT-12 | عند إلغاء اشتراك المتجر يتحول إلى حالة `cancelled` مع الاحتفاظ بقاعدة بياناته وملفاته لمدة **30 يومًا** (قابلة للاستعادة خلالها)، ثم تُحذف نهائيًا بمهمة مجدولة | M |

### 3.2 إعدادات المتجر (STO)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-STO-01 | تعديل اسم المتجر والشعار والألوان ومعلومات التواصل | M |
| FR-STO-02 | تحديد عملة المتجر الوحيدة (في الإصدار الأول) واللغة الافتراضية والمنطقة الزمنية؛ ويُمنع تغيير العملة بعد وجود طلبات | M |
| FR-STO-03 | إعداد مناطق الشحن (حسب المحافظة) وتكلفة كل منطقة وحد الشحن المجاني | M |
| FR-STO-04 | تفعيل/تعطيل طرق الدفع وإدخال مفاتيح البوابات (تُخزّن مشفرة) | M |
| FR-STO-05 | صفحات ثابتة (من نحن، سياسة الاسترجاع، الشروط) | S |

### 3.3 الكتالوج (CAT)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-CAT-01 | إنشاء/تعديل/أرشفة المنتجات (الاسم، الوصف، السعر، سعر المقارنة، الحالة) | M |
| FR-CAT-02 | تصنيفات هرمية (مستويان على الأقل) | M |
| FR-CAT-03 | متغيرات المنتج حسب خيارات (مقاس، لون) ولكل متغير SKU وسعر وكمية | M |
| FR-CAT-04 | رفع عدة صور للمنتج مع ترتيبها وتحديد صورة رئيسية | M |
| FR-CAT-05 | حقول SEO (Slug، عنوان، وصف) مع Slug فريد داخل المتجر | S |
| FR-CAT-06 | استيراد/تصدير المنتجات بملف CSV | S |
| FR-CAT-07 | منع تجاوز حد المنتجات المسموح به في باقة المتجر | M |

### 3.4 المخزون (INV)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-INV-01 | تتبع الكمية لكل SKU مع خيار "عدم تتبع المخزون" | M |
| FR-INV-02 | عند بدء الدفع تُحجز الكمية لمدة 15 دقيقة؛ وتُحرر عند فشل الدفع أو انتهاء المهلة | M |
| FR-INV-03 | خصم الكمية نهائيًا عند تأكيد الطلب، وإرجاعها عند الإلغاء | M |
| FR-INV-04 | منع البيع بالسالب باستخدام قفل على مستوى الصف (`SELECT ... FOR UPDATE`) | M |
| FR-INV-05 | حد تنبيه انخفاض المخزون لكل منتج يطلق حدث `LowStockDetected` | M |
| FR-INV-06 | سجل حركات المخزون (Stock Movements) مع السبب والمستخدم | S |

### 3.5 السلة والدفع (CRT / CHK)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-CRT-01 | إضافة/تعديل/حذف عناصر السلة للضيف (عبر Session) وللعميل المسجل (DB) | M |
| FR-CRT-02 | دمج سلة الضيف مع سلة العميل عند تسجيل الدخول | M |
| FR-CRT-03 | إعادة التحقق من السعر والمخزون عند فتح السلة وعند بدء الدفع | M |
| FR-CHK-01 | الدفع كضيف (الاسم، الهاتف، البريد اختياري، العنوان) | M |
| FR-CHK-02 | حساب الإجمالي = المنتجات − الخصم + الشحن (+ الضريبة إن وُجدت) على الخادم فقط | M |
| FR-CHK-03 | تطبيق كوبون خصم مع التحقق من الصلاحية والحد الأدنى وعدد مرات الاستخدام | S |
| FR-CHK-04 | منع إنشاء طلب مكرر عند الضغط المتكرر (Idempotency Key) | M |

### 3.6 المدفوعات (PAY)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-PAY-01 | الدفع عند الاستلام (COD) | M |
| FR-PAY-02 | الدفع عبر Paymob (بطاقة، محافظ إلكترونية) | M |
| FR-PAY-03 | الدفع عبر Stripe | M |
| FR-PAY-04 | تأكيد الدفع يعتمد على Webhook موقّع فقط، وليس على صفحة إعادة التوجيه | M |
| FR-PAY-05 | تسجيل كل معاملة (Transaction) بحالتها ومرجع البوابة | M |
| FR-PAY-06 | استرداد كامل أو جزئي (Refund) من لوحة التاجر | S |
| FR-PAY-07 | تجريد بوابات الدفع خلف واجهة `PaymentGateway` موحدة لسهولة إضافة بوابات جديدة | M |

### 3.7 الطلبات (ORD)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-ORD-01 | رقم طلب مقروء وفريد داخل المتجر (مثل `#1001`) | M |
| FR-ORD-02 | حالات الطلب: `pending_payment`, `pending`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`, `refunded` | M |
| FR-ORD-03 | الانتقالات المسموحة فقط وفق آلة الحالات (انظر USER_WORKFLOW §5)، وأي انتقال غير مسموح يُرفض | M |
| FR-ORD-04 | سجل زمني لكل تغيير حالة مع الموظف المسؤول وملاحظة | M |
| FR-ORD-05 | العميل يستطيع إلغاء الطلب قبل حالة `processing` | M |
| FR-ORD-06 | لقطة (Snapshot) من بيانات المنتج والسعر داخل عنصر الطلب لا تتأثر بتعديل المنتج لاحقًا | M |
| FR-ORD-07 | فلترة الطلبات وبحثها حسب الحالة والتاريخ والعميل وطريقة الدفع | M |
| FR-ORD-08 | طباعة فاتورة/بوليصة شحن PDF | S |

### 3.8 اللحظي (RT)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-RT-01 | عند إنشاء طلب يُبث `OrderPlaced` على قناة `tenant.{id}.orders` ويظهر في لوحة التاجر مع تنبيه صوتي خلال ثانيتين | M |
| FR-RT-02 | عند تغيير حالة طلب يُبث `OrderStatusUpdated` على قناة العميل `tenant.{id}.user.{userId}` وعلى قناة الطلب للضيف | M |
| FR-RT-03 | عند تغير مخزون منتج يُبث `StockUpdated` على القناة العامة `tenant.{id}.product.{productId}` | M |
| FR-RT-04 | عند انخفاض المخزون تحت الحد يُبث `LowStockDetected` لموظفي المتجر | M |
| FR-RT-05 | عند تغير سعر منتج في سلة نشطة يُبث `PriceChanged` ويُعرض تنبيه للعميل | S |
| FR-RT-06 | لوحة إحصائيات تتحدث لحظيًا (مبيعات اليوم، عدد الطلبات، الطلبات المعلقة) | S |
| FR-RT-07 | قناة تواجد `tenant.{id}.presence.order.{orderId}` لإظهار الموظفين الذين يشاهدون الطلب | C |
| FR-RT-08 | إعادة الاتصال تلقائيًا عند انقطاع WebSocket، ومزامنة الحالة عبر HTTP بعد إعادة الاتصال | M |
| FR-RT-09 | كل الأحداث تُبث عبر Queue (`ShouldBroadcast`) حتى لا تؤخر استجابة الطلب | M |

### 3.9 العملاء (CUS)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-CUS-01 | تسجيل عميل داخل المتجر (بريد أو هاتف) وتسجيل الدخول | M |
| FR-CUS-02 | دفتر عناوين متعددة | M |
| FR-CUS-03 | سجل الطلبات وتفاصيل كل طلب مع التتبع اللحظي | M |
| FR-CUS-04 | استعادة كلمة المرور | M |
| FR-CUS-05 | قائمة الأمنيات (Wishlist) | C |

### 3.10 الموظفون والصلاحيات (STF)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-STF-01 | دعوة موظف بالبريد مع تحديد الدور | M |
| FR-STF-02 | صلاحيات دقيقة (مثل `orders.view`, `orders.update`, `products.manage`) | M |
| FR-STF-03 | سجل تدقيق (Audit Log) للعمليات الحساسة | S |
| FR-STF-04 | منع تجاوز حد الموظفين في الباقة | M |

### 3.11 الإشعارات (NOT)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-NOT-01 | بريد تأكيد الطلب للعميل | M |
| FR-NOT-02 | بريد/إشعار داخلي للتاجر بالطلب الجديد | M |
| FR-NOT-03 | إشعارات داخل التطبيق (Database Notifications) مع عداد غير مقروء لحظي | M |
| FR-NOT-04 | رسائل SMS/WhatsApp لتحديثات الطلب | C (v2) |

### 3.12 التقارير (RPT)

| المعرف | المتطلب | الأولوية |
|---|---|---|
| FR-RPT-01 | إجمالي المبيعات وعدد الطلبات ومتوسط قيمة الطلب حسب الفترة | S |
| FR-RPT-02 | أفضل المنتجات مبيعًا | S |
| FR-RPT-03 | تصدير التقارير CSV | C |

---

## 4. متطلبات الواجهات الخارجية

### 4.1 واجهات المستخدم
- تصميم Mobile-first متجاوب، يدعم RTL للعربية و LTR للإنجليزية.
- لوحة التاجر: قائمة جانبية، شريط إشعارات لحظي، مؤشر حالة الاتصال اللحظي.
- واجهة المتجر: الرئيسية، التصنيف، المنتج، السلة، الدفع، تتبع الطلب، حسابي.

### 4.2 واجهات برمجية (API)
- REST API بإصدار `/api/v1` لكل متجر (لتطبيقات الموبايل لاحقًا) بمصادقة Laravel Sanctum.
- Webhooks واردة: `/webhooks/paymob`, `/webhooks/stripe` على نطاق المتجر.

### 4.3 واجهات الاتصال
- WebSocket عبر Reverb (بروتوكول Pusher) على المنفذ 8080 في التطوير و 443 (wss) في الإنتاج.
- مصادقة القنوات الخاصة عبر `POST /broadcasting/auth` على نطاق المتجر نفسه.
- البريد عبر SMTP / Amazon SES.

---

## 5. المتطلبات غير الوظيفية

### 5.1 الأداء
| المعرف | المتطلب |
|---|---|
| NFR-PRF-01 | زمن استجابة صفحات المتجر أقل من 300ms (p95) بدون زمن الشبكة |
| NFR-PRF-02 | زمن وصول الحدث اللحظي من الخادم للمتصفح أقل من ثانيتين (p95) |
| NFR-PRF-03 | دعم 10,000 اتصال WebSocket متزامن في الإصدار الأول |
| NFR-PRF-04 | تحميل الصور عبر CDN مع أحجام مُصغّرة (Thumbnails) |

### 5.2 قابلية التوسع
| المعرف | المتطلب |
|---|---|
| NFR-SCL-01 | توسيع خوادم التطبيق أفقيًا (Stateless؛ الجلسات والكاش في Redis) |
| NFR-SCL-02 | توسيع Reverb أفقيًا عبر `REVERB_SCALING_ENABLED=true` مع Redis |
| NFR-SCL-03 | إمكانية توزيع قواعد بيانات المتاجر على أكثر من خادم قاعدة بيانات |
| NFR-SCL-04 | ترحيلات المتاجر (`tenants:migrate`) تعمل على دفعات وبالتوازي |

### 5.3 الأمان وعزل المستأجرين
| المعرف | المتطلب |
|---|---|
| NFR-SEC-01 | يمنع الوصول إلى مسارات المتجر من النطاقات المركزية (`PreventAccessFromCentralDomains`) والعكس |
| NFR-SEC-02 | تفويض كل قناة خاصة يتحقق أن `tenant('id')` يطابق معرف المتجر في اسم القناة |
| NFR-SEC-03 | النطاق غير المعروف يُرجع 404 وليس خطأ خادم |
| NFR-SEC-04 | تشفير مفاتيح بوابات الدفع في قاعدة البيانات (Encrypted Casts) |
| NFR-SEC-05 | حماية CSRF، Rate Limiting على تسجيل الدخول والدفع والكوبونات |
| NFR-SEC-06 | التحقق من توقيع كل Webhook |
| NFR-SEC-07 | اختبارات آلية تثبت أن مستخدم متجر A لا يصل لبيانات/قنوات متجر B |
| NFR-SEC-08 | HTTPS إلزامي في الإنتاج و `wss://` للاتصال اللحظي |

### 5.4 الاعتمادية والتوفر
| المعرف | المتطلب |
|---|---|
| NFR-REL-01 | توفر 99.9% شهريًا |
| NFR-REL-02 | نسخ احتياطي يومي لكل قواعد البيانات مع احتفاظ 30 يومًا |
| NFR-REL-03 | فشل خادم WebSocket لا يمنع الشراء؛ النظام يعمل بدون لحظي ويعود للمزامنة عبر HTTP |
| NFR-REL-04 | إعادة محاولة المهام الفاشلة في الطوابير ومراقبتها |
| NFR-REL-05 | الاحتفاظ ببيانات المتجر الملغي اشتراكه لمدة 30 يومًا قبل الحذف النهائي الآلي |

### 5.5 قابلية الصيانة
| المعرف | المتطلب |
|---|---|
| NFR-MNT-01 | تنظيم الكود حسب الوحدات (Domain Modules) مع Actions/Services |
| NFR-MNT-02 | تغطية اختبارات (Pest/PHPUnit) لا تقل عن 70% لمنطق الطلبات والمخزون والدفع |
| NFR-MNT-03 | معايير الكود عبر Laravel Pint، وتشغيل الاختبارات في CI |

### 5.6 التدويل وسهولة الوصول
| المعرف | المتطلب |
|---|---|
| NFR-I18N-01 | دعم العربية والإنجليزية كاملًا مع RTL |
| NFR-I18N-02 | تنسيق العملة والتاريخ حسب لغة ومنطقة المتجر |
| NFR-A11Y-01 | الالتزام بمستوى WCAG 2.1 AA في واجهة المتجر |

---

## 6. نموذج البيانات

### 6.1 قاعدة البيانات المركزية (Central DB)

| الجدول | الحقول الرئيسية | ملاحظات |
|---|---|---|
| `tenants` | `id`, `name`, `plan`, `status`, `billing_cycle`, `current_period_ends_at`, `wallet_balance`, `completed_orders_count`, `unbilled_amount`, `unbilled_orders_count`, `unbilled_since`, `setup_fee_paid_at`, `suspended_reason`, `cancelled_at`, `purge_at`, `data` (JSON), timestamps | ✅ منفذ (بيانات الاشتراك مخزنة على المتجر مباشرة بدل جدول `subscriptions` منفصل) |
| `domains` | `id`, `domain`, `tenant_id` | ✅ منفذ |
| `users` | مديرو المنصة، `role` افتراضيًا `user` ومدير المنصة `super_admin` | ✅ منفذ |
| `plans` | `key`, `name`, `billing_mode`, `price_monthly`, `price_yearly`, `order_fee`, `discount_rate`, `setup_fee`, `invoice_threshold`, `max_completed_orders`, `max_products`, `max_staff`, `features` (JSON), `is_active`, `is_public`, `sort_order` | ✅ منفذ (مبذور من `config/plans.php`) |
| `merchant_invoices` | `number`, `tenant_id`, `tenant_name`, `period_start`, `period_end`, `plan_key`, `billing_cycle`, `type` (setup/usage/annual), `subscription_amount`, `setup_amount`, `usage_amount`, `order_fee`, `store_currency`, `gmv`, `orders_count`, `total`, `status`, `issued_at`, `due_at`, `paid_at` | ✅ منفذ (فاتورة رسوم أولى/استخدام عند الحد/سنوية) |
| `wallet_transactions` | `tenant_id`, `type` (topup/order_fee/order_fee_refund/adjustment), `amount`, `balance_after`, `reference`, `note`, `user_id`, timestamps | ✅ منفذ (سجل رصيد الدفع المسبق) |
| `audit_logs` | `user_id`, `action`, `tenant_id`, `description`, `meta` (JSON), `ip`, `created_at` | ✅ منفذ |

### 6.2 قاعدة بيانات المتجر (Tenant DB)

```mermaid
erDiagram
    USERS ||--o{ ORDERS : places
    USERS ||--o{ ADDRESSES : has
    CATEGORIES ||--o{ PRODUCTS : contains
    PRODUCTS ||--o{ PRODUCT_VARIANTS : has
    PRODUCTS ||--o{ PRODUCT_IMAGES : has
    PRODUCT_VARIANTS ||--o{ STOCK_MOVEMENTS : logs
    PRODUCT_VARIANTS ||--o{ STOCK_RESERVATIONS : reserves
    CARTS ||--o{ CART_ITEMS : contains
    ORDERS ||--o{ ORDER_ITEMS : contains
    ORDERS ||--o{ ORDER_STATUS_HISTORY : tracks
    ORDERS ||--o{ PAYMENTS : paid_by
    COUPONS ||--o{ ORDERS : applied_to
    SHIPPING_ZONES ||--o{ ORDERS : ships_to

    USERS {
        bigint id PK
        string name
        string email
        string phone
        string role
    }
    PRODUCTS {
        bigint id PK
        bigint category_id FK
        string name
        string slug
        string status
    }
    PRODUCT_VARIANTS {
        bigint id PK
        bigint product_id FK
        string sku
        decimal price
        int stock
        int low_stock_threshold
    }
    ORDERS {
        bigint id PK
        string number
        bigint user_id FK
        string status
        string payment_method
        decimal subtotal
        decimal discount
        decimal shipping
        decimal total
    }
    ORDER_ITEMS {
        bigint id PK
        bigint order_id FK
        bigint variant_id FK
        json product_snapshot
        int quantity
        decimal unit_price
    }
    PAYMENTS {
        bigint id PK
        bigint order_id FK
        string gateway
        string reference
        string status
        decimal amount
    }
```

> المبالغ المالية تُخزّن `decimal(12,2)`، أو كأعداد صحيحة بالقروش لتجنب أخطاء الكسور.

---

## 7. مواصفات البث اللحظي

### 7.1 القنوات

| القناة | النوع | من يشترك | قاعدة التفويض |
|---|---|---|---|
| `tenant.{tenantId}.orders` | Private | موظفو المتجر | ✅ منفذ: المتجر مطابق + `isStaff()` |
| `tenant.{tenantId}.user.{id}` | Private | العميل نفسه | ✅ منفذ: المتجر مطابق + نفس المستخدم |
| `tenant.{tenantId}.order.{token}` | Public | الضيف صاحب رابط التتبع | رمز عشوائي غير قابل للتخمين |
| `tenant.{tenantId}.product.{productId}` | Public | زوار صفحة المنتج | لا يلزم |
| `tenant.{tenantId}.dashboard` | Private | owner/admin | المتجر مطابق + الدور |
| `tenant.{tenantId}.presence.order.{orderId}` | Presence | الموظفون | المتجر مطابق + `isStaff()` |

### 7.2 الأحداث

| الحدث | القناة | البيانات (Payload) |
|---|---|---|
| `OrderPlaced` | `orders`, `dashboard` | `id`, `number`, `total`, `customer_name`, `items_count`, `created_at` |
| `OrderStatusUpdated` | `user.{id}` أو `order.{token}`، و`orders` | `id`, `number`, `status`, `previous_status`, `note`, `updated_at` |
| `StockUpdated` | `product.{productId}` | `variant_id`, `available`, `in_stock` |
| `LowStockDetected` | `orders` | `variant_id`, `sku`, `available`, `threshold` |
| `PriceChanged` | `product.{productId}` | `variant_id`, `old_price`, `new_price` |
| `DashboardStatsUpdated` | `dashboard` | `sales_today`, `orders_today`, `pending_orders` |

قواعد:
- تُرسل البيانات الضرورية فقط؛ لا تُرسل بيانات شخصية (عنوان/هاتف) على القنوات العامة.
- اسم الحدث على العميل يُحدد عبر `broadcastAs()` بصيغة `order.placed`، `order.status-updated`… إلخ.
- الأحداث تُطلق بعد اكتمال المعاملة (`afterCommit`) لتجنب بث بيانات لم تُحفظ.

---

## 8. حالة التنفيذ الحالية (M0)

| البند | الحالة |
|---|---|
| مشروع Laravel 12 | ✅ |
| `stancl/tenancy` مع قاعدة بيانات لكل متجر وتحديد بالنطاق | ✅ |
| نموذج `App\Models\Tenant` بأعمدة `name`, `plan`, `status` | ✅ |
| ترحيلات المتجر (`users` مع `role`, `sessions`, `cache`, `jobs`) | ✅ |
| Laravel Reverb + Echo مُعدّان | ✅ |
| مسار مصادقة البث داخل سياق المتجر + قنوات معزولة | ✅ |
| النطاق غير المعروف يُرجع 404 | ✅ |
| متجر تجريبي `demo` على `demo.localhost` | ✅ |
| Inertia.js + Vue 3 + TypeScript | ✅ |
| M1: تسجيل التاجر وإنشاء المتجر تلقائيًا + الدخول التلقائي (Impersonation) | ✅ |
| M1: إعدادات المتجر، التصنيفات، المنتجات، المتغيرات، الصور، حركات المخزون | ✅ |
| M1: البث اللحظي للمخزون والسعر وتنبيه انخفاض المخزون (`StockUpdated`, `PriceChanged`, `LowStockDetected`) | ✅ |
| Redis للكاش والطوابير و`CacheTenancyBootstrapper` | ⏳ |
| M2: السلة (ضيف + دمج عند الدخول) مع إعادة التحقق من السعر والمخزون (FR-CRT-01..03) | ✅ |
| M2: الدفع بالتابات، إجمالي محسوب على الخادم، مفتاح Idempotency، رقم الطلب ولقطة المنتج (FR-CHK-01/02/04, FR-ORD-01/06) | ✅ |
| M2: حجز المخزون 15 دقيقة بقفل الصفوف + تحرير تلقائي مجدول `orders:expire-payments` (FR-INV-02..04) | ✅ |
| M2: COD + Stripe Checkout + Paymob Accept، التأكيد عبر Webhook موقّع فقط (FR-PAY-01..05, 07) | ✅ |
| M2: مناطق الشحن وإعدادات الدفع بمفاتيح مشفرة، والباقة المجانية COD فقط (FR-STO-03/04) | ✅ |
| M5: لوحة مدير المنصة `/admin` (دخول منفصل بدور `super_admin`، KPIs ورسوم) | ✅ |
| M5: إدارة الباقات (طريقة الفوترة، رسوم الطلب، الحدود، الميزات) من قاعدة البيانات | ✅ |
| M5: قائمة المتاجر وتفاصيلها، إيقاف/تفعيل، تغيير الباقة ودورة الفوترة | ✅ |
| M5: الدخول كدعم فني (Impersonation) مع شريط تنبيه وتسجيل في سجل التدقيق | ✅ |
| M5: فوترة الطلبات التامة (محفظة مسبقة/تراكم فوترة عند 4000/سنوي) `billing:issue-invoices` | ✅ |
| M5: الفواتير المتأخرة تُعلَّم `overdue` عبر `billing:enforce` مع إخفاء بيانات العملاء حتى السداد (بدون إيقاف المتجر) | ✅ |
| M5: إلغاء المتجر مع احتفاظ 30 يومًا ثم حذف نهائي `tenants:purge-cancelled` | ✅ |
| M5: سجل تدقيق لكل إجراءات مدير المنصة والمهام المجدولة | ✅ |
| M5: الإطلاق التجريبي (Beta) | ⏳ (خطوة تشغيلية) |
| M3: دورة حالات الطلب واللحظي (RT-1..RT-5) | ⏳ |
| M4: الموظفون والأدوار، التقارير، الكوبونات | ⏳ |
