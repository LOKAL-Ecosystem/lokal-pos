import { zodResolver } from '@hookform/resolvers/zod';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { useFieldArray, useForm, useWatch } from 'react-hook-form';
import { Link, useNavigate, useParams } from 'react-router';
import {
    Field,
    SelectField,
    TextAreaField,
    ToggleField,
} from '@/components/form/Field';
import { SubmitButton } from '@/components/form/SubmitButton';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { PageHeader, Section } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { applyServerErrors } from '@/lib/forms';
import { rupiah } from '@/lib/money';
import { toast } from '@/stores/toast';
import {
    type Category,
    type ModifierGroup,
    type Product,
    useCategories,
    useDeleteProduct,
    useModifierGroups,
    useProduct,
    useSaveProduct,
} from './api';
import { ProductImageSection } from './ProductImageSection';
import {
    emptyVariant,
    productSchema,
    productToForm,
    productToPayload,
    type ProductValues,
} from './schema';

export default function ProductFormPage() {
    const params = useParams();
    const id = params.id ? Number(params.id) : null;
    const product = useProduct(id);
    const categories = useCategories();
    const groups = useModifierGroups();
    const back = { to: '/products', label: 'Produk' };

    const failed = [product, categories, groups].find((q) => q.error);
    const ready =
        categories.data && groups.data && (id === null || product.data);

    if (!ready) {
        return (
            <>
                <PageHeader title="Produk" back={back} />
                {failed?.error ? (
                    <ErrorState
                        error={failed.error}
                        onRetry={() => failed.refetch()}
                    />
                ) : (
                    <FormSkeleton />
                )}
            </>
        );
    }

    return (
        <>
            <PageHeader
                title={product.data?.name ?? 'Produk baru'}
                back={back}
            />
            {categories.data.length === 0 ? (
                <EmptyState
                    title="Buat kategori dulu"
                    action={
                        <Link to="/categories" className="btn btn-primary">
                            Buka kategori
                        </Link>
                    }
                >
                    Setiap produk harus masuk ke satu kategori.
                </EmptyState>
            ) : (
                <>
                    {product.data && (
                        <ProductImageSection product={product.data} />
                    )}
                    <ProductForm
                        key={id ?? 'new'}
                        id={id}
                        product={product.data}
                        categories={categories.data}
                        groups={groups.data}
                    />
                </>
            )}
        </>
    );
}

function ProductForm({
    id,
    product,
    categories,
    groups,
}: {
    id: number | null;
    product?: Product;
    categories: Category[];
    groups: ModifierGroup[];
}) {
    const navigate = useNavigate();
    const save = useSaveProduct(id);
    const remove = useDeleteProduct();
    const [confirming, setConfirming] = useState(false);

    const {
        register,
        handleSubmit,
        control,
        setValue,
        getValues,
        setError,
        reset,
        formState: { errors, isDirty },
    } = useForm<ProductValues>({
        resolver: zodResolver(productSchema),
        defaultValues: productToForm(product),
    });
    const variants = useFieldArray({ control, name: 'variants' });
    const values = useWatch({ control, name: 'variants' });
    const selected = useWatch({ control, name: 'modifier_group_ids' });

    const makeDefault = (index: number) => {
        variants.fields.forEach((_, i) =>
            setValue(`variants.${i}.is_default`, i === index, {
                shouldDirty: true,
            }),
        );
    };

    const removeVariant = (index: number) => {
        const wasDefault = getValues(`variants.${index}.is_default`);
        variants.remove(index);

        if (wasDefault) {
            setValue('variants.0.is_default', true);
        }
    };

    const submit = handleSubmit((form) => {
        save.mutate(productToPayload(form), {
            onSuccess: ({ data }) => {
                toast.success('Produk disimpan.');
                // New variants now have ids; saving again must not add them.
                reset(productToForm(data));

                if (id === null) {
                    navigate(`/products/${data.id}`, { replace: true });
                }
            },
            onError: (error) => applyServerErrors(error, setError),
        });
    });

    const listError =
        errors.variants?.message ?? errors.variants?.root?.message;

    return (
        <form onSubmit={submit} noValidate>
            <Section title="Informasi">
                <Field
                    label="Nama produk"
                    error={errors.name?.message}
                    {...register('name')}
                />
                <div className="grid gap-4 sm:grid-cols-[1fr_12rem]">
                    <SelectField
                        label="Kategori"
                        error={errors.category_id?.message}
                        {...register('category_id')}
                    >
                        <option value="">Pilih kategori</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </SelectField>
                    <Field
                        label="Kode produk"
                        hint="Opsional."
                        error={errors.code?.message}
                        {...register('code')}
                    />
                </div>
                <TextAreaField
                    label="Deskripsi"
                    error={errors.description?.message}
                    {...register('description')}
                />
                <ToggleField
                    label="Perlu disiapkan di bar atau dapur"
                    hint="Matikan untuk barang siap jual seperti air botol."
                    {...register('needs_preparation')}
                />
                <ToggleField
                    label="Produk aktif"
                    hint="Produk nonaktif tidak muncul di menu cabang mana pun."
                    {...register('is_active')}
                />
            </Section>

            <Section
                title="Varian dan harga"
                description="Harga pusat berlaku di semua cabang, kecuali cabang mengaturnya sendiri."
            >
                {variants.fields.map((field, index) => {
                    const error = errors.variants?.[index];

                    return (
                        <fieldset
                            key={field.id}
                            className="border-base-300 rounded-box grid gap-3 border p-4 sm:grid-cols-2"
                        >
                            <legend className="sr-only">
                                Varian {index + 1}
                            </legend>
                            <Field
                                label="Nama varian"
                                error={error?.name?.message}
                                {...register(`variants.${index}.name`)}
                            />
                            <Field
                                label="SKU"
                                hint="Opsional."
                                error={error?.sku?.message}
                                {...register(`variants.${index}.sku`)}
                            />
                            <Field
                                label="Harga jual"
                                inputMode="decimal"
                                error={error?.price?.message}
                                {...register(`variants.${index}.price`)}
                            />
                            <Field
                                label="Modal"
                                inputMode="decimal"
                                hint="Opsional. Dipakai selama belum ada resep."
                                error={error?.manual_cost?.message}
                                {...register(`variants.${index}.manual_cost`)}
                            />
                            <div className="flex flex-wrap items-center gap-x-6 sm:col-span-2">
                                <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="default-variant"
                                        className="radio radio-primary radio-sm"
                                        checked={
                                            values[index]?.is_default ?? false
                                        }
                                        onChange={() => makeDefault(index)}
                                    />
                                    Pilihan utama
                                </label>
                                <label className="flex min-h-11 cursor-pointer items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        className="checkbox checkbox-primary checkbox-sm"
                                        {...register(
                                            `variants.${index}.is_active`,
                                        )}
                                    />
                                    Aktif
                                </label>
                                {variants.fields.length > 1 && (
                                    <button
                                        type="button"
                                        className="btn btn-ghost btn-sm text-error ml-auto"
                                        onClick={() => removeVariant(index)}
                                    >
                                        <Trash2 className="size-4" aria-hidden />
                                        Hapus varian
                                    </button>
                                )}
                            </div>
                        </fieldset>
                    );
                })}
                {listError && <p className="text-error text-sm">{listError}</p>}
                <button
                    type="button"
                    className="btn btn-outline btn-primary w-fit"
                    onClick={() => variants.append(emptyVariant())}
                >
                    <Plus className="size-4" aria-hidden />
                    Tambah varian
                </button>
            </Section>

            <Section
                title="Resep"
                description="Bahan yang terpakai per porsi, perkiraan modal, dan margin."
            >
                {id === null ? (
                    <p className="text-sm">
                        Simpan produk dulu, lalu atur resepnya.
                    </p>
                ) : isDirty ? (
                    // Leaving now would lose the changes above.
                    <p className="text-sm">
                        Simpan perubahan produk sebelum membuka resep.
                    </p>
                ) : (
                    <Link
                        to={`/products/${id}/recipe`}
                        className="btn btn-outline btn-primary w-fit"
                    >
                        Atur resep
                    </Link>
                )}
            </Section>

            <Section
                title="Tambahan"
                description="Pilihan yang ditawarkan kasir saat menjual produk ini."
            >
                {groups.length === 0 && (
                    <p className="text-sm">
                        Belum ada grup tambahan.{' '}
                        <Link to="/modifiers" className="link">
                            Buat di tab Tambahan
                        </Link>
                        .
                    </p>
                )}
                {groups.map((group) => (
                    <label
                        key={group.id}
                        className="flex min-h-11 cursor-pointer items-center gap-3"
                    >
                        <input
                            type="checkbox"
                            className="checkbox checkbox-primary"
                            checked={selected.includes(group.id)}
                            onChange={(event) =>
                                setValue(
                                    'modifier_group_ids',
                                    event.target.checked
                                        ? [...selected, group.id]
                                        : selected.filter((g) => g !== group.id),
                                    { shouldDirty: true },
                                )
                            }
                        />
                        <span>
                            <span className="block font-medium">
                                {group.name}
                            </span>
                            <span className="block text-sm">
                                {group.modifiers
                                    .map((m) =>
                                        Number(m.price) > 0
                                            ? `${m.name} (+${rupiah(m.price)})`
                                            : m.name,
                                    )
                                    .join(', ')}
                            </span>
                        </span>
                    </label>
                ))}
            </Section>

            <div className="border-base-300 bg-base-100 sticky bottom-0 flex justify-between gap-2 border-t py-3">
                {id !== null && (
                    <button
                        type="button"
                        className="btn btn-ghost text-error"
                        onClick={() => setConfirming(true)}
                    >
                        Hapus produk
                    </button>
                )}
                <div className="ml-auto">
                    <SubmitButton
                        pending={save.isPending}
                        disabled={id !== null && !isDirty}
                    >
                        Simpan produk
                    </SubmitButton>
                </div>
            </div>

            <ConfirmDialog
                open={confirming}
                title="Hapus produk?"
                confirmLabel="Hapus"
                pending={remove.isPending}
                onClose={() => setConfirming(false)}
                onConfirm={() =>
                    id !== null &&
                    remove.mutate(id, {
                        onSuccess: () => {
                            toast.success('Produk dihapus.');
                            navigate('/products', { replace: true });
                        },
                        onSettled: () => setConfirming(false),
                    })
                }
            >
                {product?.name} hilang dari menu semua cabang. Riwayat penjualan
                tetap tersimpan.
            </ConfirmDialog>
        </form>
    );
}
