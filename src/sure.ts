/** Which sentence says how sure a forecast is, from the earliest and latest time as they are written. */
export const sureKey = (sure: 'good' | 'fair' | 'poor', early: string, late: string | null): string =>
    late === null ? 'open' : late === early ? 'plain' : sure;
