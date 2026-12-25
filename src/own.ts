/**
 * The time of one's own as the panel takes it, from the two fields in seconds. Null: there is no such stretch. A later end than now is now, and nothing is
 * kept from before 1970: the panel would answer both with a sentence about numbers.
 */
export function own(start: number, end: number, now: number): { from: number; to: number } | null {
    return start < end && start <= now - 600 ? { from: Math.max(1, Math.floor(start)), to: Math.floor(Math.min(end, now)) } : null;
}
