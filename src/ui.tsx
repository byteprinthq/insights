import type { KeyboardEvent } from 'react';
import { arrow } from './arrows';
import { Button, httpErrorToHuman, Spinner } from '@pterodactyl/sdk';
import type { ReactNode } from 'react';
import { useWords } from './words';

/** Loading and "did not work", the same everywhere. */
export function Pending({ error, again }: { error: unknown; again: () => void }) {
    const { t } = useWords();
    return error ? (
        <div role='alert' className='insix-problem'>
            <p>{httpErrorToHuman(error)}</p>
            <Button isSecondary color='grey' onClick={again}>
                {t('again')}
            </Button>
        </div>
    ) : (
        <div className='insix-waiting'>
            <Spinner />
        </div>
    );
}

/** One of a few, side by side. */
export function Picks<T extends string | number>({ label, options, picked, onPick }: { label: string; options: { value: T; label: string }[]; picked: T; onPick: (value: T) => void }) {
    const key = (event: KeyboardEvent<HTMLDivElement>) => {
        const buttons = [...event.currentTarget.querySelectorAll('button')];
        const at = buttons.indexOf(event.target as HTMLButtonElement);
        const next = at < 0 ? null : arrow(event.key, at, buttons.length, getComputedStyle(event.currentTarget).direction === 'rtl');
        if (next === null) return;
        event.preventDefault();
        buttons[next]!.focus();
        onPick(options[next]!.value);
    };
    // One stop for Tab, the arrows move within: the chosen one, or the first while none of them is chosen.
    const stop = options.some(({ value }) => value === picked) ? picked : options[0]?.value;
    return (
        <div role='radiogroup' aria-label={label} className='insix-picks' onKeyDown={key}>
            {options.map(({ value, label }) => (
                <button key={value} type='button' role='radio' aria-checked={value === picked} tabIndex={value === stop ? 0 : -1} data-on={value === picked || undefined} onClick={() => onPick(value)}>
                    {label}
                </button>
            ))}
        </div>
    );
}

export const Toggle = ({ on, onChange, children }: { on: boolean; onChange: (on: boolean) => void; children: ReactNode }) => (
    <button type='button' className='insix-toggle' aria-pressed={on} data-on={on || undefined} onClick={() => onChange(!on)}>
        {children}
    </button>
);

/** A box with a heading of our own, in normal letters. */
export const Panel = ({ title, side, children, className = '' }: { title?: string; side?: ReactNode; children: ReactNode; className?: string }) => (
    <section className={`insix-panel ${className}`} aria-label={title}>
        {title !== undefined && (
            <header className='insix-top'>
                <h2>{title}</h2>
                {side}
            </header>
        )}
        {children}
    </section>
);
