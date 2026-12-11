import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useFieldArray, useForm } from 'react-hook-form';
import { Link, useNavigate, useParams } from 'react-router';
import { Field } from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import { applyServerErrors } from '@/lib/forms';
import { toast } from '@/stores/toast';
import {
    type ModifierGroup,
    useDeleteModifierGroup,
    useModifierGroups,
    useSaveModifierGroup,
} from './api';
import {
    emptyModifier,
    groupSchema,
    groupToForm,
    groupToPayload,
    type GroupValues,
} from './schema';

const back = { to: '/modifiers', label: 'Tambahan' };

export default function ModifierGroupFormPage() {
    const params = useParams();
    const id = params.id ? Number(params.id) : null;
    const query = useModifierGroups();
    const group = query.data?.find((g) => g.id === id);

    if (id !== null && !group) {
        return (
            <>
                <PageHeader title="Tambahan" back={back} />
                {query.error ? (
                    <ErrorState
                        error={query.error}
                        onRetry={() => query.refetch()}
                    />
                ) : query.isFetching ? (
                    <FormSkeleton />
                ) : (
                    <ErrorState
                        error={new ApiError(404, '', 'not_found')}
                    />
                )}
            </>
        );
    }

    return (
        <>
            <PageHeader title={group?.name ?? 'Grup baru'} back={back} />
            <GroupForm key={id ?? 'new'} id={id} group={group} />
        </>
    );
}

function GroupForm({
    id,
    group,
}: {
    id: number | null;
    group?: ModifierGroup;
}) {
    const navigate = useNavigate();
    const save = useSaveModifierGroup(id);
    const remove = useDeleteModifierGroup();
    const [confirming, setConfirming] = useState(false);
    const {
        register,
        handleSubmit,
        control,
        setError,
        reset,
        formState: { errors, isDirty },
    } = useForm<GroupValues>({
        resolver: zodResolver(groupSchema),
        defaultValues: groupToForm(group),
    });
    const modifiers = useFieldArray({ control, name: 'modifiers' });

    const submit = handleSubmit((values) => {
        save.mutate(groupToPayload(values), {
            onSuccess: ({ data }) => {
                toast.success('Grup tambahan disimpan.');
                reset(groupToForm(data));

                if (id === null) {
                    navigate('/modifiers', { replace: true });
                }
            },
            onError: (error) => applyServerErrors(error, setError),
        });
    });

    const listError =
        errors.modifiers?.message ?? errors.modifiers?.root?.message;

    return (
        <form onSubmit={submit} noValidate>
            <Section
                title="Aturan"
                description="Minimal 0 berarti boleh dilewati. Maksimal 1 berarti pilih salah satu."
            >
                <Field
                    label="Nama grup"
                    error={errors.name?.message}
                    {...register('name')}
                />
                <div className="grid grid-cols-2 gap-4">
                    <Field
                        label="Minimal pilih"
                        inputMode="numeric"
                        error={errors.min_select?.message}
                        {...register('min_select')}
                    />
                    <Field
                        label="Maksimal pilih"
                        inputMode="numeric"
                        error={errors.max_select?.message}
                        {...register('max_select')}
                    />
                </div>
            </Section>

            <Section title="Pilihan">
                {modifiers.fields.map((field, index) => (
                    <fieldset
                        key={field.id}
                        className="border-base-300 rounded-box grid gap-3 border p-4 sm:grid-cols-[1fr_10rem]"
                    >
                        <legend className="sr-only">Pilihan {index + 1}</legend>
                        <Field
                            label="Nama pilihan"
                            error={errors.modifiers?.[index]?.name?.message}
                            {...register(`modifiers.${index}.name`)}
                        />
                        <Field
                            label="Harga tambahan"
                            inputMode="decimal"
                            error={errors.modifiers?.[index]?.price?.message}
                            {...register(`modifiers.${index}.price`)}
                        />
                        <div className="flex items-center justify-between sm:col-span-2">
                            <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="checkbox checkbox-primary checkbox-sm"
                                    {...register(`modifiers.${index}.is_active`)}
                                />
                                Aktif
                            </label>
                            {modifiers.fields.length > 1 && (
                                <button
                                    type="button"
                                    className="btn btn-ghost btn-sm text-error"
                                    onClick={() => modifiers.remove(index)}
                                >
                                    <Trash2 className="size-4" aria-hidden />
                                    Hapus pilihan
                                </button>
                            )}
                        </div>
                    </fieldset>
                ))}
                {listError && <p className="text-error text-sm">{listError}</p>}
                <button
                    type="button"
                    className="btn btn-outline btn-primary w-fit"
                    onClick={() => modifiers.append(emptyModifier())}
                >
                    <Plus className="size-4" aria-hidden />
                    Tambah pilihan
                </button>
            </Section>

            {id !== null && (
                <Section
                    title="Resep"
                    description="Bahan yang ditambah atau diganti oleh tiap pilihan."
                >
                    {isDirty ? (
                        <p className="text-sm">
                            Simpan perubahan grup sebelum membuka resep.
                        </p>
                    ) : (
                        <Link
                            to={`/modifiers/${id}/recipe`}
                            className="btn btn-outline btn-primary w-fit"
                        >
                            Atur resep
                        </Link>
                    )}
                </Section>
            )}

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex justify-between gap-2 border-t py-3">
                {id !== null && (
                    <button
                        type="button"
                        className="btn btn-ghost text-error"
                        onClick={() => setConfirming(true)}
                    >
                        Hapus grup
                    </button>
                )}
                <div className="ml-auto">
                    <SubmitButton
                        pending={save.isPending}
                        disabled={id !== null && !isDirty}
                    >
                        Simpan grup
                    </SubmitButton>
                </div>
            </div>

            <ConfirmDialog
                open={confirming}
                title="Hapus grup tambahan?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setConfirming(false)}
                onConfirm={() =>
                    id !== null &&
                    remove.mutate(id, {
                        onSuccess: () => {
                            toast.success('Grup dihapus.');
                            navigate('/modifiers', { replace: true });
                        },
                        onSettled: () => setConfirming(false),
                    })
                }
            >
                {group?.name} dilepas dari {group?.products_count ?? 0} produk
                yang memakainya.
            </ConfirmDialog>
        </form>
    );
}
