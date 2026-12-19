import { nextTick } from 'vue';

export type ErrorMatcher = string | RegExp;

function matches(key: string, matcher: ErrorMatcher): boolean {
    return matcher instanceof RegExp ? matcher.test(key) : key === matcher || key.startsWith(`${matcher}.`);
}

/** عدد أخطاء التحقق (القادمة من الخادم) التي تخص تابًا معيّنًا. */
export function countErrors(errors: Record<string, string>, matchers: ErrorMatcher[]): number {
    return Object.keys(errors).filter((key) => matchers.some((m) => matches(key, m))).length;
}

/** أول تاب يحتوي أخطاء، حسب ترتيب التابات. */
export function firstTabWithErrors(
    errors: Record<string, string>,
    tabs: { key: string; matchers: ErrorMatcher[] }[],
): string | null {
    return tabs.find((t) => countErrors(errors, t.matchers) > 0)?.key ?? null;
}

/**
 * النماذج المقسّمة لتابات تُخفي حقولًا مطلوبة، فلا يستطيع المتصفح التركيز عليها.
 * هذه الدالة تجد أول حقل غير صالح، تفتح التاب الخاص به، ثم تعرض رسالة التحقق.
 * تُرجع true إذا وُجد حقل غير صالح (أي يجب إيقاف الإرسال).
 */
export async function revealFirstInvalid(form: HTMLFormElement | null, openTab: (key: string) => void): Promise<boolean> {
    const invalid = form?.querySelector<HTMLInputElement>('input:invalid, select:invalid, textarea:invalid');

    if (!invalid) {
        return false;
    }

    const key = invalid.closest<HTMLElement>('[data-tab]')?.dataset.tab;
    if (key) {
        openTab(key);
    }

    await nextTick();
    invalid.focus();
    invalid.reportValidity();

    return true;
}
