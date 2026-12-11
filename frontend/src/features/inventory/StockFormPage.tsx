import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useFieldArray, useForm, useWatch } from 'react-hook-form';
import { Link, useMatch, useNavigate } from 'react-router';
import { z } from 'zod';
import { Field, SelectField } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { idempotencyKey } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { amountMessage, amountPattern } from '@/lib/money';
import {
    parseQuantity,
    quantity,
    quantityMessage,
    unitChoices,
} from '@/lib/quantity';
import { toast } from '@/stores/toast';
import {
    type StockRow,
    useInventory,
    useRecordEntry,
    useRequestAdjustment,
} from './api';
import { BranchGate } from './StockLayout';

const entryTypes = [
    ['manual_in', 'Stok masuk'],
    ['manual_out', 'Stok keluar'],
    ['waste', 'Terbuang'],
    ['expired', 'Kedaluwarsa'],
] as const;

const line = z.object({
    ingredient_id: z.string().min(1, 'Pilih bahan.'),
    direction: z.enum(['in', 'out']),
    quantity: z
        .string()
        .refine((v) => Number(parseQuantity(v)) > 0, quantityMessage),
    unit: z.string(),
    total_cost: z
        .string()
        .trim()
        .refine((v) => v === '' || amountPattern.test(v), amountMessage),
});

const schema = (adjustment: boolean) =>
    z
        .object({
            type: z.string(),
            note: z.string().trim().max(255, 'Maksimal 255 karakter.'),
            items: z.array(line).min(1),
        })
        .refine((v) => v.note !== '' || (!adjustment && v.type === 'manual_in'), {
            message: 'Tulis alasannya.',
            path: ['note'],
        })
        .superRefine((v, context) => {
            v.items.forEach((item, index) => {
                const first = v.items.findIndex(
                    (other) => other.ingredient_id === item.ingredient_id,
                );

                if (item.ingredient_id && first !== index) {
                    context.addIssue({
                        code: 'custom',
                        message: 'Bahan ini sudah ada di atas.',
                        path: ['items', index, 'ingredient_id'],
                    });
                }
            });
        });

type Values = z.infer<ReturnType<typeof schema>>;

const emptyLine = (): Values['items'][number] => ({
    ingredient_id: '',
    direction: 'out',
    quantity: '',
    unit: '',
    total_cost: '',
});

/** Records stock in or out directly, or requests an adjustment. */
export default function StockFormPage() {
    const adjustment = useMatch('/stock/adjustments/new') !== null;

    return (
        <BranchGate title={adjustment ? 'Ajukan penyesuaian' : 'Catat stok'}>
            {(branch) => (
                <Loader branchId={branch.id} adjustment={adjustment} />
            )}
        </BranchGate>
    );
}

function Loader({
    branchId,
    adjustment,
}: {
    branchId: number;
    adjustment: boolean;
}) {
    const query = useInventory(branchId);
    const back = adjustment
        ? { to: '/stock/adjustments', label: 'Penyesuaian' }
        : { to: '/stock', label: 'Stok' };

    return (
        <>
            <PageHeader
                title={adjustment ? 'Ajukan penyesuaian' : 'Catat stok'}
                back={back}
            />
            {!query.data ? (
                query.error ? (
                    <ErrorState
                        error={query.error}
                        onRetry={() => query.refetch()}
                    />
                ) : (
                    <FormSkeleton />
                )
            ) : query.data.data.length === 0 ? (
                <EmptyState
                    title="Belum ada bahan baku"
                    action={
                        <Link to="/stock" className="btn btn-primary">
                            Kembali
                        </Link>
                    }
                >
                    Tambahkan bahan baku dulu.
                </EmptyState>
            ) : (
                <StockForm
                    branchId={branchId}
                    adjustment={adjustment}
                    stock={query.data.data}
                    back={back.to}
                />
            )}
        </>
    );
}

function StockForm({
    branchId,
    adjustment,
    stock,
    back,
}: {
    branchId: number;
    adjustment: boolean;
    stock: StockRow[];
    back: string;
}) {
    const navigate = useNavigate();
    const record = useRecordEntry(branchId);
    const request = useRequestAdjustment(branchId);
    // One key per form: sending the same data twice records it once.
    const [key] = useState(idempotencyKey);
    const {
        register,
        handleSubmit,
        control,
        setValue,
        setError,
        formState: { errors },
    } = useForm<Values>({
        resolver: zodResolver(schema(adjustment)),
        defaultValues: { type: 'manual_in', note: '', items: [emptyLine()] },
    });
    const lines = useFieldArray({ control, name: 'items' });
    const type = useWatch({ control, name: 'type' });
    const items = useWatch({ control, name: 'items' });
    const buying = !adjustment && type === 'manual_in';

    const done = {
        onSuccess: () => {
            toast.success(
                adjustment ? 'Pengajuan dikirim.' : 'Stok dicatat.',
            );
            navigate(back);
        },
        onError: (error: Error) => applyServerErrors(error, setError),
    };

    const submit = handleSubmit((values) => {
        const rows = values.items.map((item) => {
            const amount = parseQuantity(item.quantity) as string;

            return {
                ingredient_id: Number(item.ingredient_id),
                unit: item.unit,
                quantity:
                    adjustment && item.direction === 'out'
                        ? `-${amount}`
                        : amount,
                ...(buying ? { total_cost: item.total_cost || null } : {}),
            };
        });

        if (adjustment) {
            request.mutate({ reason: values.note, items: rows }, done);
        } else {
            record.mutate(
                {
                    key,
                    body: {
                        type: values.type,
                        note: values.note || null,
                        items: rows,
                    },
                },
                done,
            );
        }
    });

    return (
        <form onSubmit={submit} noValidate>
            <Section
                title={adjustment ? 'Alasan' : 'Jenis'}
                description={
                    adjustment
                        ? 'Stok baru berubah setelah pengajuan disetujui.'
                        : 'Langsung mengubah stok.'
                }
            >
                {!adjustment && (
                    <SelectField label="Jenis pencatatan" {...register('type')}>
                        {entryTypes.map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </SelectField>
                )}
                <Field
                    label={adjustment ? 'Alasan penyesuaian' : 'Catatan'}
                    hint={buying ? 'Opsional, mis. nama pemasok.' : undefined}
                    // The server calls it "reason" for adjustments.
                    error={
                        errors.note?.message ??
                        (errors as { reason?: { message?: string } }).reason
                            ?.message
                    }
                    {...register('note')}
                />
            </Section>

            <Section title="Bahan">
                {lines.fields.map((field, index) => {
                    const error = errors.items?.[index];
                    const chosen = stock.find(
                        (s) =>
                            String(s.ingredient_id) ===
                            items[index]?.ingredient_id,
                    );

                    return (
                        <fieldset
                            key={field.id}
                            className="border-base-300 rounded-box grid grid-cols-2 gap-3 border p-4"
                        >
                            <legend className="sr-only">
                                Bahan {index + 1}
                            </legend>
                            <div className="col-span-2">
                                <SelectField
                                    label="Bahan"
                                    hint={
                                        chosen &&
                                        `Stok sekarang ${quantity(chosen.quantity, chosen.unit)}`
                                    }
                                    error={error?.ingredient_id?.message}
                                    {...register(
                                        `items.${index}.ingredient_id`,
                                        {
                                            onChange: (event) =>
                                                setValue(
                                                    `items.${index}.unit`,
                                                    stock.find(
                                                        (s) =>
                                                            String(
                                                                s.ingredient_id,
                                                            ) ===
                                                            event.target.value,
                                                    )?.unit ?? '',
                                                ),
                                        },
                                    )}
                                >
                                    <option value="">Pilih bahan</option>
                                    {stock.map((s) => (
                                        <option
                                            key={s.ingredient_id}
                                            value={s.ingredient_id}
                                        >
                                            {s.name}
                                        </option>
                                    ))}
                                </SelectField>
                            </div>
                            {adjustment && (
                                <div className="col-span-2">
                                    <SelectField
                                        label="Arah"
                                        {...register(`items.${index}.direction`)}
                                    >
                                        <option value="out">Kurangi stok</option>
                                        <option value="in">Tambah stok</option>
                                    </SelectField>
                                </div>
                            )}
                            <Field
                                label="Jumlah"
                                inputMode="decimal"
                                error={error?.quantity?.message}
                                {...register(`items.${index}.quantity`)}
                            />
                            <SelectField
                                label="Satuan"
                                error={error?.unit?.message}
                                // Re-mounted when the choices change.
                                key={chosen?.unit ?? 'none'}
                                disabled={!chosen}
                                {...register(`items.${index}.unit`)}
                            >
                                {(unitChoices[chosen?.unit ?? ''] ?? []).map(
                                    (unit) => (
                                        <option key={unit} value={unit}>
                                            {unit}
                                        </option>
                                    ),
                                )}
                            </SelectField>
                            {buying && (
                                <div className="col-span-2">
                                    <Field
                                        label="Total harga beli"
                                        inputMode="decimal"
                                        hint="Opsional. Dipakai untuk menghitung harga rata-rata."
                                        error={error?.total_cost?.message}
                                        {...register(
                                            `items.${index}.total_cost`,
                                        )}
                                    />
                                </div>
                            )}
                            {lines.fields.length > 1 && (
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error col-span-2 justify-self-end"
                                    onClick={() => lines.remove(index)}
                                >
                                    <Trash2 className="size-4" aria-hidden />
                                    Hapus baris
                                </button>
                            )}
                        </fieldset>
                    );
                })}
                <button
                    type="button"
                    className="btn btn-outline btn-primary w-fit"
                    onClick={() => lines.append(emptyLine())}
                >
                    <Plus className="size-4" aria-hidden />
                    Tambah bahan
                </button>
            </Section>

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex justify-end border-t py-3">
                <SubmitButton pending={record.isPending || request.isPending}>
                    {adjustment ? 'Kirim pengajuan' : 'Simpan'}
                </SubmitButton>
            </div>
        </form>
    );
}
