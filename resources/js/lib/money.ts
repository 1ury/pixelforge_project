const NANO_PER_USD = 1_000_000_000;

/**
 * Format nanodollars for display, e.g. 321_400_000 → "$0.3214".
 * Display only: the server holds the exact amounts.
 */
export function formatUsd(nano: number, decimals = 4): string {
    const smallest = 10 ** (9 - decimals);

    if (nano > 0 && nano < smallest / 2) {
        return `<$${(smallest / NANO_PER_USD).toFixed(decimals)}`;
    }

    return `$${(nano / NANO_PER_USD).toFixed(decimals)}`;
}
