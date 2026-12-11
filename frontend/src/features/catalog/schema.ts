import { z } from 'zod';
import { amountMessage, amountPattern, toInput } from '@/lib/money';
import type { ModifierGroup, Product } from './api';

const amount = z.string().trim().regex(amountPattern, amountMessage);
const optionalAmount = z
    .string()
    .trim()
    .refine((v) => v === '' || amountPattern.test(v), amountMessage);

export const productSchema = z.object({
    name: z.string().trim().min(1, 'Nama wajib diisi.'),
    category_id: z.string().min(1, 'Pilih kategori.'),
    code: z.string().max(40, 'Maksimal 40 karakter.'),
    description: z.string().max(1000, 'Maksimal 1000 karakter.'),
    needs_preparation: z.boolean(),
    is_active: z.boolean(),
    modifier_group_ids: z.array(z.number()),
    variants: z
        .array(
            z.object({
                // Not "id": useFieldArray reserves that name for its own key.
                variant_id: z.number().nullable(),
                name: z.string().trim().min(1, 'Nama varian wajib diisi.'),
                sku: z.string().max(40, 'Maksimal 40 karakter.'),
                price: amount,
                manual_cost: optionalAmount,
                is_default: z.boolean(),
                is_active: z.boolean(),
            }),
        )
        .min(1, 'Minimal satu varian.'),
});

export type ProductValues = z.infer<typeof productSchema>;

export const emptyVariant = (name = '', isDefault = false) => ({
    variant_id: null,
    name,
    sku: '',
    price: '',
    manual_cost: '',
    is_default: isDefault,
    is_active: true,
});

export function productToForm(product?: Product): ProductValues {
    return {
        name: product?.name ?? '',
        category_id: String(product?.category.id ?? ''),
        code: product?.code ?? '',
        description: product?.description ?? '',
        needs_preparation: product?.needs_preparation ?? true,
        is_active: product?.is_active ?? true,
        modifier_group_ids: product?.modifier_group_ids ?? [],
        variants: product?.variants.map((v) => ({
            variant_id: v.id,
            name: v.name,
            sku: v.sku ?? '',
            price: toInput(v.price),
            manual_cost: toInput(v.manual_cost),
            is_default: v.is_default,
            is_active: v.is_active,
        })) ?? [emptyVariant('Reguler', true)],
    };
}

export function productToPayload(values: ProductValues) {
    return {
        ...values,
        category_id: Number(values.category_id),
        code: values.code || null,
        description: values.description || null,
        variants: values.variants.map(({ variant_id, ...variant }) => ({
            ...variant,
            ...(variant_id === null ? {} : { id: variant_id }),
            sku: variant.sku || null,
            manual_cost: variant.manual_cost || null,
        })),
    };
}

const count = z
    .string()
    .regex(/^\d+$/, 'Isi angka bulat.')
    .refine((v) => Number(v) <= 20, 'Maksimal 20.');

export const groupSchema = z
    .object({
        name: z.string().trim().min(1, 'Nama wajib diisi.'),
        min_select: count,
        max_select: count.refine((v) => Number(v) >= 1, 'Minimal 1.'),
        modifiers: z
            .array(
                z.object({
                    modifier_id: z.number().nullable(),
                    name: z
                        .string()
                        .trim()
                        .min(1, 'Nama pilihan wajib diisi.'),
                    price: amount,
                    is_active: z.boolean(),
                }),
            )
            .min(1, 'Minimal satu pilihan.'),
    })
    .refine((v) => Number(v.min_select) <= Number(v.max_select), {
        message: 'Tidak boleh lebih dari maksimal.',
        path: ['min_select'],
    });

export type GroupValues = z.infer<typeof groupSchema>;

export const emptyModifier = () => ({
    modifier_id: null,
    name: '',
    price: '0',
    is_active: true,
});

export function groupToForm(group?: ModifierGroup): GroupValues {
    return {
        name: group?.name ?? '',
        min_select: String(group?.min_select ?? 0),
        max_select: String(group?.max_select ?? 1),
        modifiers: group?.modifiers.map((m) => ({
            modifier_id: m.id,
            name: m.name,
            price: toInput(m.price),
            is_active: m.is_active,
        })) ?? [emptyModifier()],
    };
}

export function groupToPayload(values: GroupValues) {
    return {
        name: values.name,
        min_select: Number(values.min_select),
        max_select: Number(values.max_select),
        modifiers: values.modifiers.map(({ modifier_id, ...modifier }) => ({
            ...modifier,
            ...(modifier_id === null ? {} : { id: modifier_id }),
        })),
    };
}
