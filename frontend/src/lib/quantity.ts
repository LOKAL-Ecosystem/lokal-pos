const format = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 });

export const quantity = (value: string | number, unit: string) =>
    `${format.format(Number(value))} ${unit}`;

/** What may be typed for each base unit. */
export const unitChoices: Record<string, string[]> = {
    g: ['g', 'kg'],
    ml: ['ml', 'l'],
    pcs: ['pcs'],
};

export const quantityMessage =
    'Isi angka tanpa titik ribuan; desimal pakai koma, mis. 1250 atau 0,5.';

/**
 * The value to send, or null if it cannot be read safely. "1.250" is refused:
 * an Indonesian writer means 1250, a computer reads 1.25.
 */
export function parseQuantity(text: string): string | null {
    const value = text.trim();

    if (/^[1-9]\d{0,2}(\.\d{3})+$/.test(value)) {
        return null;
    }

    return /^\d+([.,]\d{1,3})?$/.test(value) ? value.replace(',', '.') : null;
}

/** "250.500" from the API becomes "250,5" in an input. */
export const quantityInput = (value: string | null) =>
    value === null ? '' : String(Number(value)).replace('.', ',');
