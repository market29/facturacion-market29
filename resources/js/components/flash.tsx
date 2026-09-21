import { Alert, AlertDescription } from '@/components/ui/alert';
import type { SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2, XCircle } from 'lucide-react';
import { useEffect, useState } from 'react';

export function Flash() {
    const { flash } = usePage<SharedData>().props;
    const msg = flash?.error ?? flash?.ok;
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        if (!msg) return;
        setVisible(true);
        const t = setTimeout(() => setVisible(false), 8000);
        return () => clearTimeout(t);
    }, [msg, flash]);

    if (!msg || !visible) return null;
    const error = Boolean(flash?.error);
    return (
        <div className="fixed top-4 right-4 z-50 max-w-md">
            <Alert variant={error ? 'destructive' : 'default'} className={error ? '' : 'border-lime/50 bg-card'}>
                {error ? <XCircle className="h-4 w-4" /> : <CheckCircle2 className="text-lime-dark dark:text-lime h-4 w-4" />}
                <AlertDescription className="break-words">{msg}</AlertDescription>
            </Alert>
        </div>
    );
}
