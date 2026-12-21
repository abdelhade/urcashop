<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Tabs, { type TabItem } from '@/Components/Tabs.vue';
import { countErrors, firstTabWithErrors, revealFirstInvalid, type ErrorMatcher } from '@/composables/useTabbedForm';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';

interface CategoryItem {
    id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    sort_order: number;
    is_active: boolean;
    products_count: number;
    parent?: { id: number; name: string } | null;
}

const props = defineProps<{
    categories: CategoryItem[];
    rootCategories: { id: number; name: string }[];
}>();

const editingId = ref<number | null>(null);

const form = useForm({
    name: '',
    slug: '',
    parent_id: '' as number | '',
    description: '',
    sort_order: 0,
    is_active: true,
});

function startEdit(cat: CategoryItem) {
    editingId.value = cat.id;
    form.name = cat.name;
    form.slug = cat.slug;
    form.parent_id = cat.parent_id ?? '';
    form.description = cat.description ?? '';
    form.sort_order = cat.sort_order;
    form.is_active = cat.is_active;
}

function resetForm() {
    editingId.value = null;
    tab.value = 'basic';
    form.reset();
    form.clearErrors();
}

const tabDefs: { key: string; label: string; matchers: ErrorMatcher[] }[] = [
    { key: 'basic', label: 'الأساسيات', matchers: ['name', 'slug'] },
    { key: 'structure', label: 'التنظيم', matchers: ['parent_id', 'sort_order'] },
    { key: 'display', label: 'العرض', matchers: ['description', 'is_active'] },
];
const tab = ref('basic');
const formEl = ref<HTMLFormElement | null>(null);
const tabs = computed<TabItem[]>(() =>
    tabDefs.map((t) => ({ key: t.key, label: t.label, errors: countErrors(form.errors, t.matchers) })),
);
watch(
    () => form.errors,
    (errors) => {
        const key = firstTabWithErrors(errors, tabDefs);
        if (key) tab.value = key;
    },
);

const inputCls = 'w-full rounded-md border border-k-300 bg-surface px-2.5 py-1.5 text-xs focus:border-c-500 focus:outline-none';
const labelCls = 'mb-1 block text-[14px] font-bold text-k-700';
const errCls = 'mt-0.5 text-[14px] text-m-600';

async function submit() {
    if (await revealFirstInvalid(formEl.value, (key) => (tab.value = key))) {
        return;
    }
    const payload = {
        ...form.data(),
        parent_id: form.parent_id === '' ? null : form.parent_id,
    };

    if (editingId.value) {
        form.transform(() => payload).put(`/dashboard/categories/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        });
    } else {
        form.transform(() => payload).post('/dashboard/categories', {
            preserveScroll: true,
            onSuccess: () => resetForm(),
        });
    }
}

function removeCategory(cat: CategoryItem) {
    if (confirm(`هل أنت متأكد من حذف التصنيف "${cat.name}"؟`)) {
        router.delete(`/dashboard/categories/${cat.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <Head title="التصنيفات" />

    <DashboardLayout>
        <div>
            <h1 class="text-base font-extrabold text-k-900">إدارة التصنيفات</h1>
            <p class="text-xs text-k-500 mt-0.5">نظم منتجات متجرك في تصنيفات رئيسية وفرعية</p>
        </div>

        <div class="grid lg:grid-cols-12 gap-3 items-start">
            <!-- Form (tabs) -->
            <form
                ref="formEl"
                novalidate
                class="overflow-hidden rounded-lg border border-k-200 bg-surface lg:col-span-4"
                @submit.prevent="submit"
            >
                <div class="px-4 pt-3 pb-2">
                    <h2 class="text-sm font-extrabold text-k-900">{{ editingId ? 'تعديل التصنيف' : 'تصنيف جديد' }}</h2>
                </div>

                <Tabs v-model="tab" :tabs="tabs">
                    <template #basic>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">اسم التصنيف</label>
                                <input v-model="form.name" type="text" required placeholder="ملابس رجالي" :class="inputCls" />
                                <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">الرابط المختصر (Slug - اختياري)</label>
                                <input v-model="form.slug" type="text" dir="ltr" placeholder="mens-wear" :class="[inputCls, 'font-mono']" />
                                <p v-if="form.errors.slug" :class="errCls">{{ form.errors.slug }}</p>
                            </div>
                        </div>
                    </template>

                    <template #structure>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">التصنيف الأب (اختياري)</label>
                                <select v-model="form.parent_id" :class="inputCls">
                                    <option value="">— تصنيف رئيسي —</option>
                                    <option v-for="root in props.rootCategories.filter((r) => r.id !== editingId)" :key="root.id" :value="root.id">
                                        {{ root.name }}
                                    </option>
                                </select>
                                <p v-if="form.errors.parent_id" :class="errCls">{{ form.errors.parent_id }}</p>
                            </div>
                            <div>
                                <label :class="labelCls">ترتيب العرض</label>
                                <input v-model.number="form.sort_order" type="number" min="0" :class="[inputCls, 'w-24']" />
                                <p v-if="form.errors.sort_order" :class="errCls">{{ form.errors.sort_order }}</p>
                            </div>
                        </div>
                    </template>

                    <template #display>
                        <div class="space-y-2.5">
                            <div>
                                <label :class="labelCls">الوصف</label>
                                <textarea v-model="form.description" rows="3" :class="inputCls"></textarea>
                                <p v-if="form.errors.description" :class="errCls">{{ form.errors.description }}</p>
                            </div>
                            <label class="flex items-center gap-2 text-xs font-semibold text-k-700">
                                <input v-model="form.is_active" type="checkbox" class="rounded border-k-300 text-c-600" />
                                <span>تصنيف نشط في المتجر</span>
                            </label>
                        </div>
                    </template>

                    <template #footer="{ prev, next, isFirst, isLast }">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5">
                                <button v-if="!isFirst" type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1.5 text-xs font-bold text-k-700 hover:bg-k-100" @click="prev">→</button>
                                <button v-if="!isLast" type="button" class="rounded-md bg-kd-800 px-3 py-1.5 text-xs font-bold text-white hover:bg-kd-900" @click="next">التالي ←</button>
                                <button v-if="editingId" type="button" class="rounded-md border border-k-300 bg-surface px-3 py-1.5 text-xs font-semibold text-k-600" @click="resetForm">إلغاء</button>
                            </div>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="rounded-md bg-c-500 px-4 py-1.5 text-xs font-bold text-white hover:bg-c-600 disabled:opacity-50"
                            >
                                {{ editingId ? 'حفظ التعديلات' : 'إضافة التصنيف' }}
                            </button>
                        </div>
                    </template>
                </Tabs>
            </form>

            <!-- Table -->
            <div class="lg:col-span-8 bg-surface rounded-lg border border-k-200 overflow-hidden">
                <div v-if="categories.length === 0" class="p-10 text-center text-sm text-k-400">
                    لا توجد تصنيفات بعد. أضف أول تصنيف من النموذج الجانبي.
                </div>
                <table v-else class="w-full text-xs">
                    <thead class="bg-k-50 text-xs text-k-500 border-b border-k-200">
                        <tr>
                            <th class="text-right px-3 py-1.5 font-bold">التصنيف</th>
                            <th class="text-right px-3 py-1.5 font-bold">التصنيف الأب</th>
                            <th class="text-center px-3 py-1.5 font-bold">المنتجات</th>
                            <th class="text-center px-3 py-1.5 font-bold">الحالة</th>
                            <th class="text-left px-3 py-1.5 font-bold">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-k-100">
                        <tr v-for="cat in categories" :key="cat.id" class="hover:bg-k-50/70">
                            <td class="px-3 py-1.5">
                                <div class="font-bold text-k-900">{{ cat.name }}</div>
                                <div class="text-xs text-k-400 font-mono">{{ cat.slug }}</div>
                            </td>
                            <td class="px-3 py-1.5 text-xs text-k-600">
                                {{ cat.parent?.name || '—' }}
                            </td>
                            <td class="px-3 py-1.5 text-center font-semibold">{{ cat.products_count }}</td>
                            <td class="px-3 py-1.5 text-center">
                                <span
                                    class="px-2 py-0.5 rounded-full text-[14px] font-bold"
                                    :class="cat.is_active ? 'bg-c-50 text-c-700' : 'bg-k-100 text-k-500'"
                                >
                                    {{ cat.is_active ? 'نشط' : 'مخفي' }}
                                </span>
                            </td>
                            <td class="px-3 py-1.5 text-left"><div class="flex items-center justify-end gap-3">
                                <button
                                    type="button"
                                    @click="startEdit(cat)"
                                    class="text-xs font-bold text-c-600 hover:underline"
                                >
                                    تعديل
                                </button>
                                <button
                                    type="button"
                                    @click="removeCategory(cat)"
                                    class="text-xs font-bold text-m-600 hover:underline"
                                >
                                    حذف
                                </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </DashboardLayout>
</template>
