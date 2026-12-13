import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { Link } from 'react-router';

export function PageHeader({
    title,
    back,
    actions,
}: {
    title: string;
    back?: { to: string; label: string };
    actions?: ReactNode;
}) {
    return (
        <header className="mb-6 flex flex-col gap-2">
            {back && (
                <Link
                    to={back.to}
                    className="link link-hover flex w-fit items-center gap-1 text-sm"
                >
                    <ArrowLeft className="size-4" aria-hidden />
                    {back.label}
                </Link>
            )}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-[1.75rem] leading-tight font-medium tracking-tight">
                    {title}
                </h1>
                {actions}
            </div>
        </header>
    );
}

/** A titled block of a form or detail page. */
export function Section({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children: ReactNode;
}) {
    return (
        <section className="border-base-300 grid gap-4 border-t py-8 first:border-t-0 first:pt-0 lg:grid-cols-[16rem_minmax(0,36rem)] lg:gap-10">
            <div>
                <h2 className="font-semibold">{title}</h2>
                {description && <p className="mt-1 text-sm">{description}</p>}
            </div>
            <div className="flex flex-col gap-4">{children}</div>
        </section>
    );
}
