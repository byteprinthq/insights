import { useMemo } from 'react';
import { useExtensionTranslation } from './spoken';

export type Say = (key: string, values?: Record<string, string | number>) => string;

/** The words of resources/lang/<language>/ui.php, from the build. Until they are here `waits` is true and nothing is shown, never the names of the words. */
export function useWords() {
    const { t, locale, ready } = useExtensionTranslation('ui');
    return useMemo(() => {
        const rules = new Intl.PluralRules(locale);
        /** A word that changes with the number: `key.one`, `key.few`, `key.other`. */
        const many: Say = (key, values = {}) => {
            const form = `${key}.${rules.select(Number(values.count))}`;
            const said = t(form, values);
            return said === form ? t(`${key}.other`, values) : said;
        };
        // The panel itself stays left to right in every language; an extension for languages may turn it, and then this changes nothing.
        return { t, many, locale: `${locale}-u-nu-latn`, dir: /^(ar|fa|he|ur)/.test(locale) ? ('rtl' as const) : undefined, waits: !ready };
    }, [t, locale, ready]);
}
