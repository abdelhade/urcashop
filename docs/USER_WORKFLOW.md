# مسارات عمل المستخدمين (User Workflows) — UrcaShop

| البند | القيمة |
|---|---|
| الإصدار | 1.0 |
| التاريخ | 2026-12-19 |
| المرجع | [PRD.md](PRD.md) · [SRS.md](SRS.md) |

توضح هذه الوثيقة رحلة كل نوع مستخدم داخل المنصة خطوة بخطوة، مع الإشارة إلى معرّفات المتطلبات في SRS.

---

## 1. خريطة المستخدمين

```mermaid
flowchart TB
    SA["مدير المنصة<br/>urcashop.com/admin"]
    MO["صاحب المتجر<br/>store.urcashop.com/dashboard"]
    ST["موظف المتجر<br/>store.urcashop.com/dashboard"]
    CU["العميل / الزائر<br/>store.urcashop.com"]

    SA -- "يدير المتاجر والباقات" --> MO
    MO -- "يدعو ويحدد الصلاحيات" --> ST
    CU -- "يطلب" --> ST
    ST -- "ينفذ الطلب ويحدّث الحالة لحظيًا" --> CU
```

---

## 2. انضمام التاجر وإنشاء المتجر (FR-PLT-01..04)

```mermaid
flowchart TD
    A["زيارة urcashop.com"] --> B["الضغط على: أنشئ متجرك"]
    B --> C["إدخال الاسم والبريد وكلمة المرور واسم المتجر"]
    C --> D["اختيار النطاق الفرعي"]
    D --> E{"النطاق متاح وغير محجوز؟"}
    E -- "لا" --> D
    E -- "نعم" --> F["إنشاء Tenant + Domain في Central DB"]
    F --> G["حدث TenantCreated:<br/>إنشاء قاعدة بيانات المتجر + تشغيل الترحيلات"]
    G --> H["إنشاء حساب owner داخل قاعدة بيانات المتجر"]
    H --> I["تحويل التاجر إلى store.urcashop.com/dashboard"]
    I --> J["معالج الإعداد: الشعار، العملة، الشحن، طرق الدفع"]
    J --> K["إضافة أول منتج"]
    K --> L["المتجر منشور ✅"]
```

**حالات استثنائية:**
- فشل إنشاء قاعدة البيانات: يُحذف سجل المتجر ويظهر للتاجر خطأ عام، ويُسجل الخطأ للفريق.
- البريد مستخدم مسبقًا: رسالة "لديك حساب بالفعل، سجّل الدخول".

---

## 3. إدارة المنتجات والمخزون (FR-CAT, FR-INV)

```mermaid
flowchart TD
    A["لوحة التاجر ← المنتجات"] --> B["منتج جديد"]
    B --> C{"تجاوز حد الباقة؟"}
    C -- "نعم" --> C1["رسالة ترقية الباقة"]
    C -- "لا" --> D["البيانات الأساسية: الاسم، الوصف، التصنيف"]
    D --> E["الخيارات والمتغيرات: المقاس × اللون"]
    E --> F["لكل متغير: SKU، السعر، الكمية، حد التنبيه"]
    F --> G["رفع الصور"]
    G --> H{"الحالة"}
    H -- "مسودة" --> I["حفظ بدون نشر"]
    H -- "نشط" --> J["يظهر في المتجر"]
    J --> K["أي تعديل في الكمية أو السعر"]
    K --> L["بث StockUpdated / PriceChanged لزوار صفحة المنتج"]
    K --> M{"الكمية ≤ حد التنبيه؟"}
    M -- "نعم" --> N["بث LowStockDetected لموظفي المتجر"]
```

---

## 4. رحلة العميل: من التصفح حتى الاستلام

### 4.1 الشراء (FR-CRT, FR-CHK, FR-PAY)

```mermaid
flowchart TD
    A["دخول store.urcashop.com"] --> B["تصفح التصنيفات / البحث"]
    B --> C["صفحة المنتج<br/>اشتراك في قناة product.{id} لتحديث المخزون لحظيًا"]
    C --> D{"المتغير متاح؟"}
    D -- "لا" --> C
    D -- "نعم" --> E["إضافة للسلة"]
    E --> F["السلة: إعادة التحقق من السعر والمخزون"]
    F --> G{"تسجيل دخول؟"}
    G -- "ضيف" --> H["بيانات التواصل والعنوان"]
    G -- "عميل" --> H2["اختيار عنوان محفوظ"]
    H --> I["اختيار منطقة الشحن ← حساب الشحن"]
    H2 --> I
    I --> J["تطبيق كوبون اختياري"]
    J --> K["حجز المخزون 15 دقيقة"]
    K --> L{"طريقة الدفع"}
    L -- "COD" --> M["إنشاء الطلب بحالة pending"]
    L -- "Paymob / Stripe" --> N["إنشاء الطلب بحالة pending_payment<br/>والتحويل للبوابة"]
    N --> O{"Webhook من البوابة"}
    O -- "نجاح" --> P["تحويل الحالة إلى confirmed + خصم المخزون نهائيًا"]
    O -- "فشل / انتهاء المهلة" --> Q["إلغاء الطلب + تحرير الحجز"]
    M --> R["صفحة الشكر + رابط تتبع الطلب"]
    P --> R
    R --> S["بث OrderPlaced للوحة التاجر"]
```

### 4.2 تتبع الطلب لحظيًا (FR-RT-02)

```mermaid
sequenceDiagram
    autonumber
    actor C as العميل
    participant FE as صفحة تتبع الطلب
    participant RV as Reverb
    participant APP as Laravel (Tenant)
    actor S as موظف المتجر

    C->>FE: فتح صفحة الطلب #1001
    FE->>APP: POST /broadcasting/auth (tenant.demo.user.15)
    APP-->>FE: مصرح ✅ (المتجر مطابق + نفس المستخدم)
    FE->>RV: subscribe private-tenant.demo.user.15
    S->>APP: تغيير الحالة إلى shipped
    APP->>APP: حفظ الحالة + سجل الحالة (Transaction)
    APP->>RV: OrderStatusUpdated (عبر Queue بعد Commit)
    RV-->>FE: order.status-updated {status: shipped}
    FE-->>C: تحديث شريط الحالة فورًا 🚚
```

---

## 5. دورة حياة الطلب (FR-ORD-02, FR-ORD-03)

```mermaid
stateDiagram-v2
    [*] --> pending_payment: دفع إلكتروني
    [*] --> pending: الدفع عند الاستلام

    pending_payment --> confirmed: Webhook نجاح الدفع
    pending_payment --> cancelled: فشل الدفع / انتهاء المهلة

    pending --> confirmed: التاجر يؤكد
    pending --> cancelled: التاجر أو العميل يلغي

    confirmed --> processing: بدء التجهيز
    confirmed --> cancelled: إلغاء (مع استرداد إن وُجد دفع)

    processing --> shipped: تسليم لشركة الشحن
    shipped --> delivered: تم الاستلام
    shipped --> cancelled: رفض الاستلام (COD)

    delivered --> refunded: استرجاع معتمد
    cancelled --> [*]
    delivered --> [*]
    refunded --> [*]
```

| الانتقال | من يقوم به | الأثر على المخزون | الحدث اللحظي |
|---|---|---|---|
| → `pending` / `pending_payment` | النظام | حجز | `OrderPlaced` |
| → `confirmed` | التاجر / Webhook | خصم نهائي | `OrderStatusUpdated` |
| → `processing` / `shipped` / `delivered` | الموظف | — | `OrderStatusUpdated` |
| → `cancelled` | العميل (قبل processing) / الموظف / النظام | إرجاع الكمية أو تحرير الحجز | `OrderStatusUpdated` + `StockUpdated` |
| → `refunded` | owner / admin | إرجاع اختياري للمخزون | `OrderStatusUpdated` |

---

## 6. تنفيذ الطلب من جهة التاجر (FR-RT-01, FR-ORD)

```mermaid
sequenceDiagram
    autonumber
    actor CU as العميل
    participant APP as Laravel (Tenant)
    participant Q as Queue Worker
    participant RV as Reverb
    participant D as لوحة التاجر
    actor S as الموظف

    D->>RV: subscribe private-tenant.demo.orders
    CU->>APP: إتمام الشراء
    APP->>APP: إنشاء الطلب (Transaction)
    APP->>Q: OrderPlaced (afterCommit)
    Q->>RV: broadcast
    RV-->>D: order.placed {number: 1001, total: 850}
    D-->>S: 🔔 تنبيه صوتي + الطلب في أعلى القائمة
    S->>D: فتح الطلب ← تأكيد
    D->>APP: PATCH /dashboard/orders/1001 {status: confirmed}
    APP->>Q: OrderStatusUpdated
    Q->>RV: broadcast
    RV-->>D: تحديث الطلب عند باقي الموظفين
    Q-->>CU: بريد إلكتروني بالتأكيد + تحديث لحظي في صفحة الطلب
```

**قواعد العمل:**
- إذا فتح موظفان نفس الطلب، تظهر لكل منهما صورة الآخر (Presence) لتجنب التعارض (FR-RT-07).
- الموظف بدون صلاحية `orders.update` يرى الطلب للقراءة فقط.
- عند انقطاع الاتصال اللحظي تظهر شارة "غير متصل" ويُعاد تحميل قائمة الطلبات عبر HTTP بعد إعادة الاتصال (FR-RT-08).

---

## 7. الإلغاء والاسترجاع

```mermaid
flowchart TD
    A["العميل يطلب الإلغاء من صفحة الطلب"] --> B{"الحالة قبل processing؟"}
    B -- "نعم" --> C["إلغاء فوري"]
    B -- "لا" --> D["رسالة: تواصل مع المتجر"]
    C --> E{"مدفوع إلكترونيًا؟"}
    E -- "نعم" --> F["استرداد عبر البوابة"]
    E -- "لا" --> G["لا يلزم استرداد"]
    F --> H["إرجاع الكمية للمخزون"]
    G --> H
    H --> I["بث OrderStatusUpdated + StockUpdated"]

    J["طلب استرجاع بعد الاستلام"] --> K["مراجعة owner/admin"]
    K -- "موافقة" --> L["refunded + استرداد كلي/جزئي"]
    K -- "رفض" --> M["إشعار العميل بالسبب"]
```

---

## 8. إدارة الموظفين (FR-STF)

```mermaid
flowchart TD
    A["owner ← الإعدادات ← الموظفون"] --> B["دعوة موظف: البريد + الدور"]
    B --> C{"تجاوز حد الباقة؟"}
    C -- "نعم" --> C1["رسالة ترقية"]
    C -- "لا" --> D["إرسال رابط دعوة موقّع صالح 72 ساعة"]
    D --> E["الموظف يفتح الرابط على نطاق المتجر"]
    E --> F["تعيين كلمة المرور"]
    F --> G["دخول اللوحة بصلاحيات الدور فقط"]
    G --> H["اشتراك تلقائي في قناة tenant.{id}.orders"]
```

---

## 9. مدير المنصة (FR-PLT-05..08)

```mermaid
flowchart TD
    A["urcashop.com/admin"] --> B["قائمة المتاجر: الحالة، الباقة، المبيعات"]
    B --> C{"إجراء"}
    C -- "إيقاف" --> D["status = suspended<br/>زوار المتجر يرون: المتجر غير متاح"]
    C -- "تفعيل" --> E["status = active"]
    C -- "تغيير الباقة" --> F["تحديث plan وحدود الاستخدام"]
    C -- "دعم فني" --> G["انتحال هوية owner + تسجيل في Audit Log"]
    C -- "حذف / إلغاء اشتراك" --> H["تأكيد مزدوج ← الاحتفاظ بالبيانات 30 يومًا ثم حذف قاعدة البيانات والملفات نهائيًا"]
```

---

## 10. ملخص الصلاحيات حسب الشاشة

| الشاشة | super_admin | owner | admin | staff | customer | guest |
|---|---|---|---|---|---|---|
| لوحة المنصة | ✅ | — | — | — | — | — |
| إعدادات المتجر والفوترة | — | ✅ | — | — | — | — |
| إعدادات المتجر العامة | — | ✅ | ✅ | — | — | — |
| المنتجات والمخزون | — | ✅ | ✅ | حسب الصلاحية | — | — |
| الطلبات | — | ✅ | ✅ | حسب الصلاحية | طلباته فقط | رابط التتبع فقط |
| الموظفون | — | ✅ | ✅ | — | — | — |
| التقارير | — | ✅ | ✅ | — | — | — |
| واجهة المتجر والشراء | — | ✅ | ✅ | ✅ | ✅ | ✅ |
