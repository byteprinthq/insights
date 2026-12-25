/** Which choice of a row an arrow key goes to, as in any group of radio buttons; in a language read from the right, left is forward. Null: not our key. */
export const arrow = (key: string, at: number, count: number, rtl: boolean): number | null => {
    if (key === 'Home') return 0;
    if (key === 'End') return count - 1;
    const forward = key === 'ArrowDown' || key === (rtl ? 'ArrowLeft' : 'ArrowRight');
    const back = key === 'ArrowUp' || key === (rtl ? 'ArrowRight' : 'ArrowLeft');
    return forward ? (at + 1) % count : back ? (at + count - 1) % count : null;
};
