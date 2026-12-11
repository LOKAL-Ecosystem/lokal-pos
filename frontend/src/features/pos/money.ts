import { amountPattern } from '@/lib/money';

// Whole numbers of sen, so sums on screen never drift. The server decides.
export const cents = (amount: string) => Math.round(Number(amount) * 100);
export const fromCents = (value: number) => String(value / 100);

export const isAmount = (text: string) => amountPattern.test(text.trim());

/** To the nearest step of rupiah, halves up, as the server rounds cash. */
export const roundCash = (value: number, step: number) =>
    step > 0 ? Math.round(value / (step * 100)) * step * 100 : value;
