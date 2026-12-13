import { BrandMark } from '@/components/ui/BrandMark';
import type { ReactNode } from 'react';

export function AuthLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <main className="bg-base-200 flex min-h-dvh items-center justify-center p-4">
            <div className="card card-border bg-base-100 w-full max-w-sm">
                <div className="card-body gap-4">
                    <div className="flex items-center gap-2 font-medium">
                        <BrandMark />
                        Lokal POS
                    </div>
                    <h1 className="text-[1.75rem] leading-tight font-medium tracking-tight">
                        {title}
                    </h1>
                    {children}
                </div>
            </div>
        </main>
    );
}
