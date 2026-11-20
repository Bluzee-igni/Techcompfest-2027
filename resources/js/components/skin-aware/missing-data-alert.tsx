import React from 'react';
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { MissingDataItem } from '@/types/skin-aware';

interface MissingDataAlertProps {
    items?: MissingDataItem[];
    notices?: string[];
}

export function MissingDataAlert({ items, notices }: MissingDataAlertProps) {
    const allNotices = [
        ...(notices ?? []),
        ...((items ?? []).map((i) => i.message).filter(Boolean) as string[]),
    ];

    if (allNotices.length === 0) {
        return null;
    }

    return (
        <Alert
            variant="default"
            className="border-amber-300/80 bg-amber-50/70 text-amber-900 dark:bg-amber-950/20 dark:text-amber-200"
        >
            <AlertCircle className="h-4 w-4 text-amber-600 dark:text-amber-400" />
            <AlertTitle className="text-xs font-semibold text-amber-800 dark:text-amber-300">
                Data Bahan Belum Cukup
            </AlertTitle>
            <AlertDescription className="mt-1 space-y-1 text-xs text-amber-700/90 dark:text-amber-300/90">
                <p>
                    Sistem mendeteksi atribut serat kain yang belum tercatat
                    lengkap di basis data. Rekomendasi tetap ditampilkan secara
                    transparan tanpa perkiraan semu:
                </p>
                <ul className="list-inside list-disc space-y-0.5 pt-0.5">
                    {allNotices.map((notice, idx) => (
                        <li key={idx} className="leading-relaxed">
                            {notice}
                        </li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
