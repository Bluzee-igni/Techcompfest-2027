import React from 'react';
import { ExternalLink, Tag, ShieldAlert } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Garment } from '@/types/skin-aware';

interface GarmentCardProps {
    garment: Garment;
    showCareNotes?: boolean;
}

export function GarmentCard({ garment, showCareNotes = false }: GarmentCardProps) {
    const material = garment.material;

    const getTextureBadge = (texture?: string | null) => {
        if (!texture) {
            return (
                <Badge variant="outline" className="border-amber-300 text-amber-700 dark:text-amber-400 text-[11px]">
                    Tekstur belum tercatat
                </Badge>
            );
        }
        const label =
            texture === 'smooth'
                ? 'Halus'
                : texture === 'soft'
                ? 'Lembut'
                : texture === 'textured'
                ? 'Bertekstur'
                : texture === 'rough'
                ? 'Kasar'
                : 'Kaku';
        return <Badge variant="secondary" className="text-[11px]">{label}</Badge>;
    };

    const getCategoryLabel = (category: string) => {
        switch (category) {
            case 'top':
                return 'Atasan (Top)';
            case 'bottom':
                return 'Bawahan (Bottom)';
            case 'outerwear':
                return 'Luaran (Outerwear)';
            case 'one_piece':
                return 'Terusan (One-Piece)';
            default:
                return category;
        }
    };

    return (
        <div className="rounded-xl border border-border/80 bg-card p-3 sm:p-4 text-card-foreground shadow-xs flex flex-col justify-between">
            <div>
                <div className="flex items-center justify-between gap-2 mb-2">
                    <span className="text-[11px] font-medium text-muted-foreground uppercase tracking-wider">
                        {getCategoryLabel(garment.category)}
                    </span>
                    <Badge variant="outline" className="text-[10px] capitalize">
                        {garment.fit_type} fit
                    </Badge>
                </div>

                <h5 className="font-semibold text-sm sm:text-base text-foreground line-clamp-1">
                    {garment.name}
                </h5>

                <div className="mt-2 space-y-1 text-xs">
                    <div className="flex items-center gap-1.5 text-muted-foreground">
                        <Tag className="h-3.5 w-3.5" />
                        <span className="font-medium text-foreground">
                            {material?.name || 'Bahan Belum Dicatat'}
                        </span>
                    </div>

                    {material?.composition ? (
                        <p className="text-muted-foreground text-[11px] pl-5">
                            {material.composition}
                        </p>
                    ) : (
                        <p className="text-amber-600 dark:text-amber-400 text-[11px] pl-5 flex items-center gap-1">
                            <ShieldAlert className="h-3 w-3" /> Komposisi belum cukup
                        </p>
                    )}
                </div>

                <div className="flex flex-wrap gap-1.5 mt-3 pt-2 border-t border-border/40">
                    {getTextureBadge(material?.texture)}
                    {material?.weight_class && (
                        <Badge variant="outline" className="text-[11px]">
                            Bobot: {material.weight_class}
                        </Badge>
                    )}
                    {material?.breathability_note && (
                        <Badge variant="outline" className="text-[11px]">
                            Napas: {material.breathability_note}
                        </Badge>
                    )}
                </div>

                {showCareNotes && material?.care_notes && (
                    <div className="mt-3 p-2 rounded-lg bg-muted/40 text-[11px] text-muted-foreground">
                        <span className="font-medium text-foreground block mb-0.5">Saran Perawatan:</span>
                        {material.care_notes}
                    </div>
                )}
            </div>

            {material?.source_url && (
                <div className="mt-3 pt-2 border-t border-border/40 flex justify-end">
                    <a
                        href={material.source_url}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-[11px] text-primary hover:underline"
                    >
                        Sumber Bahan Terverifikasi <ExternalLink className="h-3 w-3" />
                    </a>
                </div>
            )}
        </div>
    );
}
