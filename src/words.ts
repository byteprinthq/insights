import { http, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';

type Texts = { [key: string]: string | Texts };
export type Say = (key: string, values?: Record<string, string | number>) => string;

const GROUP = 'ext-insights::ui';
const load = async (language: string): Promise<Texts> =>
    (await http.get<Record<string, Record<string, Texts>>>('/locales/locale.json', { params: { locale: language, namespace: GROUP } })).data[language]?.[GROUP] ?? {};

const find = (texts: Texts | undefined, key: string) => {
    const found = key.split('.').reduce<string | Texts | undefined>((at, part) => (typeof at === 'object' ? at[part] : undefined), texts);
    return typeof found === 'string' ? found : undefined;
};

/**
 * The words of resources/lang/<language>/ui.php, asked for by the page itself, one language at a time: for any language but English the panel asks for two
 * in one request ("de+en"), and its own route refuses that. Until they are here `waits` is true and nothing is shown, never the names of the words.
 */
export function useWords() {
    const { locale } = useExtensionTranslation('ui');
    const language = locale.toLowerCase().slice(0, 2);
    const { data, isError } = useQuery({
        queryKey: ['insights', 'words', language],
        // English stands in for what the reader's language does not have.
        queryFn: () => Promise.all([load(language).catch((): Texts => ({})), load('en')]),
        retry: 5,
        staleTime: Infinity,
        gcTime: Infinity,
    });
    return useMemo(() => {
        const t: Say = (key, values = {}) => {
            const text = data && (find(data[0], key) ?? find(data[1], key));
            return text === undefined ? (data || isError ? key : '') : text.replace(/\{\{([\w.-]+)\}\}/g, (all, name: string) => String(values[name] ?? all));
        };
        const rules = new Intl.PluralRules(locale);
        /** A word that changes with the number: `key.one`, `key.few`, `key.other`. */
        const many: Say = (key, values = {}) => {
            const form = `${key}.${rules.select(Number(values.count))}`;
            return t(data && find(data[0], form) !== undefined ? form : `${key}.other`, values);
        };
        // The panel itself stays left to right in every language; an extension for languages may turn it, and then this changes nothing.
        return { t, many, locale: `${locale}-u-nu-latn`, dir: /^(ar|fa|he|ur)/.test(locale) ? ('rtl' as const) : undefined, waits: !data && !isError };
    }, [data, isError, locale]);
}
