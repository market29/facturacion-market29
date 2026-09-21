import { cn } from '@/lib/utils';
import type { HTMLAttributes, TdHTMLAttributes, ThHTMLAttributes } from 'react';

export function Tabla({ className, ...p }: HTMLAttributes<HTMLTableElement>) {
    return (
        <div className="overflow-x-auto">
            <table className={cn('w-full border-y text-sm', className)} {...p} />
        </div>
    );
}

export function Th({ className, ...p }: ThHTMLAttributes<HTMLTableCellElement>) {
    return <th className={cn('eyebrow px-3 py-2.5 text-left font-normal whitespace-nowrap', className)} {...p} />;
}

export function Td({ className, ...p }: TdHTMLAttributes<HTMLTableCellElement>) {
    return <td className={cn('border-border/70 border-t px-3 py-2.5 align-middle', className)} {...p} />;
}

export function Vacio({ children }: { children: React.ReactNode }) {
    return (
        <tr>
            <td colSpan={99} className="text-muted-foreground border-t px-3 py-12 text-center text-sm">
                {children}
            </td>
        </tr>
    );
}
