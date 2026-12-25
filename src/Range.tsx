import { Button } from '@pterodactyl/sdk';
import { useId, useState } from 'react';
import type { Asked } from './api';
import { own } from './own';
import { Picks } from './ui';
import { useWords } from './words';

const field = (time: Date) => new Date(time.getTime() - time.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);

/** Which time all charts below show. One row above them, for all of them at once. */
export function Range({ asked, onAsk, year }: { asked: Asked; onAsk: (asked: Asked) => void; year?: boolean }) {
    const { t } = useWords();
    const id = useId();
    const [mine, setMine] = useState(asked.range === 'own');
    const [from, setFrom] = useState(() => field(new Date(Date.now() - 3 * 86_400_000)));
    const [to, setTo] = useState(() => field(new Date()));
    const chosen = own(new Date(from).getTime() / 1000, new Date(to).getTime() / 1000, Date.now() / 1000);
    const wrong = !chosen;
    const ranges = ['hour', 'day', 'week', 'month', ...(year ? (['year'] as const) : []), 'own'] as const;
    return (
        <div className='insix-range'>
            <Picks
                label={t('range.name')}
                options={ranges.map((value) => ({ value, label: t(`range.${value}`) }))}
                picked={mine ? 'own' : asked.range}
                onPick={(range) => {
                    setMine(range === 'own');
                    if (range !== 'own') onAsk({ range });
                }}
            />
            {mine && (
                <form
                    className='insix-own'
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (chosen) onAsk({ range: 'own', ...chosen });
                    }}
                >
                    <label htmlFor={`${id}-from`}>{t('range.from')}</label>
                    <input id={`${id}-from`} type='datetime-local' value={from} max={to} onChange={(event) => setFrom(event.target.value)} required />
                    <label htmlFor={`${id}-to`}>{t('range.to')}</label>
                    <input id={`${id}-to`} type='datetime-local' value={to} min={from} onChange={(event) => setTo(event.target.value)} required />
                    <Button type='submit' disabled={wrong}>
                        {t('range.show')}
                    </Button>
                    {wrong && (
                        <p role='alert' className='insix-wrong'>
                            {t('range.wrong')}
                        </p>
                    )}
                </form>
            )}
        </div>
    );
}
