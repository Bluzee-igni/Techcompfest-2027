import React from 'react';
import { AlertCircle } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { MissingDataItem } from '@/types/skin-aware';

interface MissingDataAlertProps {
    items?: MissingDataItem[];
    notices?: string[];
}

const NON_MATERIAL_FIELDS = new Set([
    'fit_type',
    'price_amount',
    'price_currency',
    'price',
    'brand',
]);

export function isActualMaterialMissingNotice(notice: string): boolean {
    const lower = notice.toLowerCase();
    if (
        lower.includes('fit_type') ||
        lower.includes('atribut potongan') ||
        lower.includes('informasi harga') ||
        lower.includes('mata uang') ||
        lower.includes('price_')
    ) {
        return false;
    }

    return true;
}

export function MissingDataAlert({ items, notices }: MissingDataAlertProps) {
    const materialItems = (items ?? []).filter(
        (item) =>
            !NON_MATERIAL_FIELDS.has(String(item.field ?? '').toLowerCase()) &&
            typeof item.message === 'string' &&
            item.message.trim() !== '' &&
            isActualMaterialMissingNotice(item.message),
    );

    const allNotices = [
        ...(notices ?? []).filter(isActualMaterialMissingNotice),
        ...(materialItems.map((i) => i.message).filter(Boolean) as string[]),
    ];

    if (allNotices.length === 0) {
        return null;
    }

    return (
        <Alert
            variant="default"
            className="border-amber-300/80 bg-amber-50/70 text-amber-900 dark:border-amber-800/70 dark:bg-amber-950/20 dark:text-amber-200"
        >
            <AlertCircle className="h-4 w-4 text-amber-600 dark:text-amber-400" />
            <AlertTitle className="text-xs font-semibold text-amber-800 dark:text-amber-300">
                Data Bahan Belum Lengkap
            </AlertTitle>
            <AlertDescription className="mt-1 space-y-1 text-xs text-amber-800 dark:text-amber-300/90">
                <p>
                    Sebagian detail serat kain belum tercatat di katalog sumber:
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
