import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { SavedOutfitItem } from '@/types/skin-aware';
import {
    Sparkles,
    Trash2,
    Eye,
    Calendar,
    MapPin,
    AlertCircle,
    Package,
} from 'lucide-react';

interface Props {
    outfits: {
        data: SavedOutfitItem[];
        current_page: number;
        last_page: number;
        total: number;
    };
}

export default function OutfitHistory({ outfits }: Props) {
    const handleDelete = (id: number) => {
        if (
            confirm(
                'Apakah Anda yakin ingin menghapus pakaian ini dari riwayat?',
            )
        ) {
            router.delete(`/outfits/${id}`);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Riwayat Busana', href: '/outfits' },
            ]}
        >
            <Head title="Riwayat Busana Tersimpan" />

            <div className="mx-auto max-w-4xl space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge
                                variant="outline"
                                className="border-primary/30 text-primary"
                            >
                                Fitur P0: F4 Riwayat Busana
                            </Badge>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Riwayat Busana Pilihan
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Daftar kombinasi pakaian yang pernah Anda pilih dan
                            simpan, lengkap dengan catatan cuaca dan
                            transparansi bahan.
                        </p>
                    </div>

                    <Link href="/planner">
                        <Button className="w-full sm:w-auto">
                            <Sparkles className="mr-2 h-4 w-4" /> Cari
                            Rekomendasi Baru
                        </Button>
                    </Link>
                </div>

                {outfits.data.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="space-y-3 p-12 text-center">
                            <p className="text-sm text-muted-foreground">
                                Belum ada kombinasi pakaian yang Anda simpan di
                                riwayat.
                            </p>
                            <Link href="/planner">
                                <Button variant="outline" size="sm">
                                    Mulai Pilih Rekomendasi Sekarang
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {outfits.data.map((item) => (
                            <Card
                                key={item.id}
                                className="overflow-hidden border border-border/80 shadow-xs transition-colors hover:border-border"
                            >
                                <CardContent className="p-4 sm:p-5">
                                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant="secondary"
                                                    className="text-xs capitalize"
                                                >
                                                    {item.activity.replace(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </Badge>

                                                {item.feedback && (
                                                    <Badge
                                                        variant="outline"
                                                        className={`text-xs ${
                                                            item.feedback
                                                                .comfort_status ===
                                                            'comfortable'
                                                                ? 'border-emerald-500/40 bg-emerald-50/40 text-emerald-600 dark:bg-emerald-950/20 dark:text-emerald-400'
                                                                : item.feedback
                                                                        .comfort_status ===
                                                                    'uncomfortable'
                                                                  ? 'border-rose-500/40 bg-rose-50/40 text-rose-600 dark:bg-rose-950/20 dark:text-rose-400'
                                                                  : 'border-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {item.feedback
                                                            .comfort_status ===
                                                            'comfortable' &&
                                                            'Check-in: Nyaman'}
                                                        {item.feedback
                                                            .comfort_status ===
                                                            'uncomfortable' &&
                                                            'Check-in: Kurang Nyaman'}
                                                        {item.feedback
                                                            .comfort_status ===
                                                            'not_worn' &&
                                                            'Check-in: Belum Dipakai'}
                                                    </Badge>
                                                )}

                                                {item.region && (
                                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        <MapPin className="h-3 w-3" />
                                                        {
                                                            item.region
                                                                .village_name
                                                        }
                                                        ,{' '}
                                                        {item.region.city_name}
                                                    </span>
                                                )}

                                                {item.created_at && (
                                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        <Calendar className="h-3 w-3" />
                                                        {item.created_at}
                                                    </span>
                                                )}
                                            </div>

                                            <div className="pt-2">
                                                {/* V2 outfit card body */}
                                                {item.catalog_version === 'v2' ? (
                                                    <>
                                                        <div className="flex items-center gap-1.5 mb-1">
                                                            <Badge variant="outline" className="text-[10px] border-blue-300 text-blue-600">
                                                                Katalog V2
                                                            </Badge>
                                                            {item.v2_context?.outfit_type && (
                                                                <Badge variant="secondary" className="text-[10px] capitalize">
                                                                    {item.v2_context.outfit_type.replace(/_/g, ' ')}
                                                                </Badge>
                                                            )}
                                                        </div>
                                                        <h4 className="text-sm font-semibold text-foreground sm:text-base">
                                                            {item.selected_v2_product_ids && item.selected_v2_product_ids.length > 0
                                                                ? `${item.selected_v2_product_ids.length} Produk V2 Tersimpan`
                                                                : 'Outfit V2'}
                                                        </h4>
                                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                                            Lihat detail untuk informasi produk dan komposisi bahan.
                                                        </p>
                                                    </>
                                                ) : (
                                                    /* V0 outfit card body */
                                                    <>
                                                        <h4 className="text-sm font-semibold text-foreground sm:text-base">
                                                            {item.garments
                                                                .map((g) => g.name)
                                                                .join(' + ')}
                                                        </h4>
                                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                                            Bahan:{' '}
                                                            {item.garments
                                                                .map(
                                                                    (g) =>
                                                                        g.material
                                                                            ?.name ||
                                                                        'Belum Tercatat',
                                                                )
                                                                .join(', ')}
                                                        </p>
                                                    </>
                                                )}
                                            </div>

                                            {item.has_missing_data && (
                                                <div className="flex items-center gap-1 pt-1 text-[11px] text-amber-600 dark:text-amber-400">
                                                    <AlertCircle className="h-3 w-3" />
                                                    <span>
                                                        Memiliki data bahan yang
                                                        belum lengkap
                                                    </span>
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-2 sm:self-center">
                                            <Link href={`/outfits/${item.id}`}>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Eye className="mr-1 h-3.5 w-3.5" />{' '}
                                                    Detail
                                                </Button>
                                            </Link>

                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    handleDelete(item.id)
                                                }
                                                className="text-muted-foreground hover:border-destructive/40 hover:text-destructive"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
