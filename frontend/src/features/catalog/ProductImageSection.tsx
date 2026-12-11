import { useState } from 'react';
import { Section } from '@/components/ui/PageHeader';
import { ApiError } from '@/lib/api';
import { toast } from '@/stores/toast';
import { type Product, useProductImage } from './api';
import { Thumbnail } from './Thumbnail';

const maxBytes = 2 * 1024 * 1024;

/** Saved on its own, as soon as a file is chosen. */
export function ProductImageSection({ product }: { product: Product }) {
    const image = useProductImage(product.id);
    const [tooLarge, setTooLarge] = useState(false);
    const error = tooLarge
        ? 'Ukuran gambar maksimal 2 MB.'
        : image.error instanceof ApiError
          ? image.error.errors.image?.[0]
          : undefined;

    const choose = (file: File | undefined) => {
        setTooLarge((file?.size ?? 0) > maxBytes);

        if (file && file.size <= maxBytes) {
            image.mutate(file, {
                onSuccess: () => toast.success('Gambar disimpan.'),
            });
        }
    };

    return (
        <Section title="Gambar" description="JPG, PNG, atau WebP, maksimal 2 MB.">
            <div className="flex flex-wrap items-center gap-4">
                <Thumbnail url={product.image_url} className="size-24" />
                <div className="flex flex-col items-start gap-2">
                    <input
                        type="file"
                        className="file-input file-input-primary w-full max-w-xs"
                        accept="image/jpeg,image/png,image/webp"
                        aria-label="Pilih gambar produk"
                        disabled={image.isPending}
                        onChange={(event) => {
                            choose(event.target.files?.[0]);
                            // Choosing the same file again must fire again.
                            event.target.value = '';
                        }}
                    />
                    {product.image_url && (
                        <button
                            type="button"
                            className="btn btn-ghost btn-sm text-error"
                            disabled={image.isPending}
                            onClick={() =>
                                image.mutate(null, {
                                    onSuccess: () =>
                                        toast.success('Gambar dihapus.'),
                                })
                            }
                        >
                            Hapus gambar
                        </button>
                    )}
                </div>
            </div>
            {error && <p className="text-error text-sm">{error}</p>}
        </Section>
    );
}
