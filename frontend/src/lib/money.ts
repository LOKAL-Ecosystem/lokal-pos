const format = new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    minimumFractionDigits: 0,
    maximumFractionDigits: 2,
});

/** Display only: amounts travel as strings and are calculated on the server. */
export const rupiah = (amount: string) => format.format(Number(amount));

/** "22000.00" from the API becomes "22000" in an input. */
export const toInput = (amount: string | null | undefined) =>
    amount === null || amount === undefined ? '' : String(Number(amount));

export const amountPattern = /^\d+(\.\d{1,2})?$/;
export const amountMessage = 'Isi angka tanpa pemisah ribuan, mis. 22000.';
