import { useMemo } from 'react';
import type { Forecast, Said } from './api';
import { sureKey } from './sure';
import { useWords } from './words';

const UNITS = ['B', 'KiB', 'MiB', 'GiB', 'TiB', 'PiB'];
export const MIB = 1_048_576;

/** The unit that fits, as a power of 1024. */
export const unitOf = (bytes: number) => Math.min(5, Math.max(0, Math.floor(Math.log(Math.max(1, Math.abs(bytes))) / Math.log(1024) + 1e-9)));

/** A number stands in a sentence that runs from right to left without turning around. */
const apart = (text: string) => `\u2068${text}\u2069`;

/** Numbers, times and sentences in the language of the reader. */
export function useFormat() {
    const { t, many, locale, dir, waits } = useWords();
    return useMemo(() => {
        const number = (value: number, digits = 0) => new Intl.NumberFormat(locale, { maximumFractionDigits: digits }).format(value);
        const percent = (value: number) => apart(new Intl.NumberFormat(locale, { style: 'percent', maximumFractionDigits: value > 0 && value < 9.95 ? 1 : 0 }).format(value / 100));
        const bytes = (value: number) => {
            const unit = unitOf(value);
            const size = value / 1024 ** unit;
            return apart(`${number(size, size < 9.95 && unit > 1 ? 1 : 0)} ${UNITS[unit]}`);
        };
        const rate = (value: number) => {
            const unit = unitOf(value);
            const size = value / 1024 ** unit;
            return apart(`${number(size, size < 9.95 && unit > 1 ? 1 : 0)} ${UNITS[unit]}/s`);
        };
        const unit = (value: number, name: string) => new Intl.NumberFormat(locale, { style: 'unit', unit: name, unitDisplay: 'long', maximumFractionDigits: 0 }).format(value);
        /** "45 minutes", "3 hours", "2 days" */
        const span = (minutes: number) => (minutes < 120 ? unit(minutes, 'minute') : minutes < 2880 ? unit(minutes / 60, 'hour') : unit(minutes / 1440, 'day'));
        /** Days, weeks or months: what one would say. */
        const far = (days: number) => (days < 21 ? unit(days, 'day') : days < 90 ? unit(days / 7, 'week') : unit(days / 30.4, 'month'));
        const time = (seconds: number, options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(locale, options).format(new Date(seconds * 1000));
        const moment = (seconds: number) => time(seconds, { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        const then = (weeks: number) => many('then', { count: weeks });
        const said = (one: Said, weeks: number) =>
            one.what === 'crash'
                ? many('said.crash', { count: one.count ?? 0 })
                : t(`said.${one.what}`, {
                      on: one.part ? many(`on.${one.part}`, { count: one.count ?? 0 }) : '',
                      time: span(one.minutes ?? 0),
                      percent: percent(one.percent ?? 0),
                      then: then(weeks),
                  });
        /** When something is full, and how sure that is. */
        const forecast = (one: Forecast, what: 'disk' | 'memory') => {
            if (one.state !== 'soon') return t(`full.${what}.${one.state}`);
            const late = one.late ? far(one.late) : null;
            const early = far(one.early ?? 0);
            return `${t(`full.${what}.soon`, { time: far(one.days ?? 0) })} ${t(`sure.${sureKey(one.sure!, early, late)}`, { early, late: late ?? '' })}`;
        };
        return { t, many, locale, dir, waits, number, percent, bytes, rate, span, time, moment, then, said, forecast };
    }, [t, many, locale, dir, waits]);
}
export type Format = ReturnType<typeof useFormat>;
