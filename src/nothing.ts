/** Why a list of the busiest is empty: nothing is known, or it is known and zero on every server. */
export const nothing = (known: (number | null)[]): 'busiest.none' | 'busiest.zero' =>
    known.some((value) => value !== null) ? 'busiest.zero' : 'busiest.none';
