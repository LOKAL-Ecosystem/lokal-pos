import { useState } from 'react';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { Dialog } from '@/components/ui/Dialog';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { amountMessage, amountPattern, rupiah, toInput } from '@/lib/money';
import { useCan } from '@/lib/permissions';
import { toast } from '@/stores/toast';
import { type Level, useLevels, useSaveLevel } from './api';
import { CustomerTabs } from './CustomersLayout';

export default function LevelsPage() {
    const can = useCan();
    const query = useLevels();
    const [editing, setEditing] = useState<Level | null>(null);

    return (
        <>
            <PageHeader title="Pelanggan" />
            <CustomerTabs />
            {query.error ? (
                <ErrorState
                    error={query.error}
                    onRetry={() => query.refetch()}
                />
            ) : !query.data ? (
                <FormSkeleton />
            ) : (
                <div className="flex flex-col gap-6">
                    <p className="max-w-2xl">
                        Pelanggan mendapat 1 poin untuk setiap{' '}
                        {rupiah(String(query.data.rules.earn_per))} belanja
                        bersih (tanpa pajak dan biaya layanan), dikalikan
                        pengali tingkatnya. 1 poin bernilai{' '}
                        {rupiah(String(query.data.rules.point_value))} potongan
                        dan boleh membayar paling banyak{' '}
                        {query.data.rules.max_share}% dari tagihan.
                    </p>
                    <ul className="grid gap-3 md:grid-cols-3">
                        {query.data.levels.map((level) => (
                            <li
                                key={level.id}
                                className="border-base-300 bg-base-100 rounded-box border p-4"
                            >
                                <h2 className="text-lg font-semibold">
                                    {level.name}
                                </h2>
                                <p className="mt-1 text-sm">
                                    {level.position === 1
                                        ? 'Semua pelanggan baru'
                                        : `Total belanja ${rupiah(level.min_spend)} atau lebih`}
                                </p>
                                <p className="mt-1">
                                    Poin{' '}
                                    {level.points_multiplier.replace('.', ',')}×
                                </p>
                                {can('loyalty.manage') && (
                                    <button
                                        type="button"
                                        className="btn btn-sm mt-3"
                                        onClick={() => setEditing(level)}
                                    >
                                        Ubah
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            <Dialog
                open={editing !== null}
                title={`Ubah tingkat ${editing?.name ?? ''}`}
                onClose={() => setEditing(null)}
            >
                {editing && (
                    <LevelForm
                        level={editing}
                        onDone={() => setEditing(null)}
                    />
                )}
            </Dialog>
        </>
    );
}

function LevelForm({ level, onDone }: { level: Level; onDone: () => void }) {
    const save = useSaveLevel();
    const [name, setName] = useState(level.name);
    const [spend, setSpend] = useState(toInput(level.min_spend));
    const [multiplier, setMultiplier] = useState(level.points_multiplier);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = () => {
        const found: Record<string, string> = {};

        if (name.trim() === '') {
            found.name = 'Nama wajib diisi.';
        }

        if (!amountPattern.test(spend)) {
            found.min_spend = amountMessage;
        }

        if (!/^\d+(\.\d{1,2})?$/.test(multiplier)) {
            found.points_multiplier = 'Isi angka, mis. 1.25.';
        }

        setErrors(found);

        if (Object.keys(found).length > 0) {
            return;
        }

        save.mutate(
            {
                id: level.id,
                body: {
                    name: name.trim(),
                    min_spend: spend,
                    points_multiplier: multiplier,
                },
            },
            {
                onSuccess: () => {
                    toast.success('Tingkat disimpan.');
                    onDone();
                },
                onError: (error) => {
                    if (error instanceof ApiError) {
                        setErrors({
                            name: error.errors.name?.[0] ?? '',
                            min_spend: error.errors.min_spend?.[0] ?? '',
                            points_multiplier:
                                error.errors.points_multiplier?.[0] ?? '',
                        });
                    }
                },
            },
        );
    };

    return (
        <form
            noValidate
            className="flex flex-col gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
        >
            <Field
                label="Nama"
                value={name}
                error={errors.name}
                maxLength={60}
                onChange={(e) => setName(e.target.value)}
            />
            <Field
                label="Total belanja minimal (Rp)"
                inputMode="numeric"
                value={spend}
                error={errors.min_spend}
                disabled={level.position === 1}
                hint={
                    level.position === 1
                        ? 'Tingkat pertama selalu dimulai dari Rp0.'
                        : 'Harus di antara batas tingkat sebelum dan sesudahnya.'
                }
                onChange={(e) => setSpend(e.target.value)}
            />
            <Field
                label="Pengali poin"
                inputMode="decimal"
                value={multiplier}
                error={errors.points_multiplier}
                onChange={(e) => setMultiplier(e.target.value)}
            />
            <SubmitButton pending={save.isPending}>Simpan</SubmitButton>
        </form>
    );
}
