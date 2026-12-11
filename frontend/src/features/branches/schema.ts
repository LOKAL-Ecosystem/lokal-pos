import { z } from 'zod';
import type { Branch, Day } from './api';

export const days: [Day, string][] = [
    ['mon', 'Senin'],
    ['tue', 'Selasa'],
    ['wed', 'Rabu'],
    ['thu', 'Kamis'],
    ['fri', 'Jumat'],
    ['sat', 'Sabtu'],
    ['sun', 'Minggu'],
];

const rate = z
    .string()
    .refine(
        (v) => /^\d+(\.\d{1,2})?$/.test(v) && Number(v) <= 100,
        'Isi angka 0 sampai 100, maksimal 2 desimal.',
    );

const hours = z
    .object({ open: z.string(), close: z.string() })
    .refine((v) => Boolean(v.open) === Boolean(v.close), {
        message: 'Isi jam buka dan tutup, atau kosongkan keduanya.',
        path: ['close'],
    });

export const branchSchema = z.object({
    code: z
        .string()
        .trim()
        .min(1, 'Kode wajib diisi.')
        .max(12, 'Maksimal 12 karakter.')
        .regex(/^[A-Za-z0-9_-]+$/, 'Hanya huruf, angka, - dan _.'),
    name: z.string().trim().min(1, 'Nama wajib diisi.'),
    address: z.string(),
    phone: z.string().max(30, 'Maksimal 30 karakter.'),
    manager_employee_id: z.string(),
    timezone: z.string(),
    is_active: z.boolean(),
    tax_rate: rate,
    tax_inclusive: z.boolean(),
    tax_on_service: z.boolean(),
    service_charge_rate: rate,
    cash_rounding: z.string(),
    cashier_discount_limit: rate,
    allow_negative_stock: z.boolean(),
    allow_open_bill: z.boolean(),
    operating_hours: z.object({
        mon: hours,
        tue: hours,
        wed: hours,
        thu: hours,
        fri: hours,
        sat: hours,
        sun: hours,
    }),
    receipt_header: z.string().max(500, 'Maksimal 500 karakter.'),
    receipt_footer: z.string().max(500, 'Maksimal 500 karakter.'),
    receipt_width: z.string(),
});

export type BranchValues = z.infer<typeof branchSchema>;

export function toForm(branch?: Branch): BranchValues {
    return {
        code: branch?.code ?? '',
        name: branch?.name ?? '',
        address: branch?.address ?? '',
        phone: branch?.phone ?? '',
        manager_employee_id: String(branch?.manager?.id ?? ''),
        timezone: branch?.timezone ?? '',
        is_active: branch?.is_active ?? true,
        tax_rate: String(Number(branch?.tax_rate ?? 0)),
        tax_inclusive: branch?.tax_inclusive ?? false,
        tax_on_service: branch?.tax_on_service ?? true,
        service_charge_rate: String(Number(branch?.service_charge_rate ?? 0)),
        cash_rounding: String(branch?.cash_rounding ?? 0),
        cashier_discount_limit: String(
            Number(branch?.cashier_discount_limit ?? 0),
        ),
        allow_negative_stock: branch?.allow_negative_stock ?? false,
        allow_open_bill: branch?.allow_open_bill ?? false,
        operating_hours: Object.fromEntries(
            days.map(([day]) => [
                day,
                {
                    open: branch?.operating_hours?.[day]?.open ?? '',
                    close: branch?.operating_hours?.[day]?.close ?? '',
                },
            ]),
        ) as BranchValues['operating_hours'],
        receipt_header: branch?.receipt_settings?.header ?? '',
        receipt_footer: branch?.receipt_settings?.footer ?? '',
        receipt_width: String(branch?.receipt_settings?.paper_width ?? 80),
    };
}

export function toPayload(values: BranchValues) {
    const { receipt_header, receipt_footer, receipt_width, ...branch } = values;

    return {
        ...branch,
        address: branch.address || null,
        phone: branch.phone || null,
        manager_employee_id: Number(branch.manager_employee_id) || null,
        timezone: branch.timezone || null,
        cash_rounding: Number(branch.cash_rounding),
        // A closed day is stored as null.
        operating_hours: Object.fromEntries(
            days.map(([day]) => [
                day,
                branch.operating_hours[day].open
                    ? branch.operating_hours[day]
                    : null,
            ]),
        ),
        receipt_settings: {
            header: receipt_header || null,
            footer: receipt_footer || null,
            paper_width: Number(receipt_width),
        },
    };
}
