export function money(value) {
    if (value === null || value === undefined) return 'Pending';
    const amount = BigInt(value);
    const absolute = amount < 0n ? -amount : amount;
    const fraction = (absolute % 1_000_000_000n).toString().padStart(9, '0').replace(/0+$/, '').padEnd(2, '0');
    return `${amount < 0n ? '-' : ''}$${absolute / 1_000_000_000n}.${fraction}`;
}
export const dateTime = (value) => value ? new Date(value).toLocaleString() : '—';
