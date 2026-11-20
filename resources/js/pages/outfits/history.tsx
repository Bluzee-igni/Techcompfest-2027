import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { SavedOutfitItem } from '@/types/skin-aware';
import { Sparkles, Trash2, Eye, Calendar, MapPin, AlertCircle } from 'lucide-react';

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
        if (confirm('Apakah Anda yakin ingin menghapus pakaian ini dari riwayat?')) {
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

            <div className="max-w-4xl mx-auto space-y-6">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2 mb-1">
                            <Badge variant="outline" className="text-primary border-primary/30">
                                Fitur P0: F4 Riwayat Busana
                            </Badge>
                        </div>
                        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">
                            Riwayat Busana Pilihan
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Daftar kombinasi pakaian yang pernah Anda pilih dan simpan, lengkap dengan catatan cuaca dan transparansi bahan.
                        </p>
                    </div>

                    <Link href="/planner">
                        <Button className="w-full sm:w-auto">
                            <Sparkles className="h-4 w-4 mr-2" /> Cari Rekomendasi Baru
                        </Button>
                    </Link>
                </div>

                {outfits.data.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="p-12 text-center space-y-3">
                            <p className="text-muted-foreground text-sm">
                                Belum ada kombinasi pakaian yang Anda simpan di riwayat.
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
                            <Card key={item.id} className="overflow-hidden border border-border/80 shadow-xs hover:border-border transition-colors">
                                <CardContent className="p-4 sm:p-5">
                                    <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge variant="secondary" className="text-xs capitalize">
                                                    {item.activity.replace('_', ' ')}
                                                </Badge>

                                                {item.feedback && (
                                                    <Badge
                                                        variant="outline"
                                                        className={`text-xs ${
                                                            item.feedback.comfort_status === 'comfortable'
                                                                ? 'border-emerald-500/40 text-emerald-600 dark:text-emerald-400 bg-emerald-50/40 dark:bg-emerald-950/20'
                                                                : item.feedback.comfort_status === 'uncomfortable'
                                                                ? 'border-rose-500/40 text-rose-600 dark:text-rose-400 bg-rose-50/40 dark:bg-rose-950/20'
                                                                : 'border-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {item.feedback.comfort_status === 'comfortable' && 'Check-in: Nyaman'}
                                                        {item.feedback.comfort_status === 'uncomfortable' && 'Check-in: Kurang Nyaman'}
                                                        {item.feedback.comfort_status === 'not_worn' && 'Check-in: Belum Dipakai'}
                                                    </Badge>
                                                )}

                                                {item.region && (
                                                    <span className="text-xs text-muted-foreground flex items-center gap-1">
                                                        <MapPin className="h-3 w-3" />
                                                        {item.region.village_name}, {item.region.city_name}
                                                    </span>
                                                )}

                                                {item.created_at && (
                                                    <span className="text-xs text-muted-foreground flex items-center gap-1">
                                                        <Calendar className="h-3 w-3" />
                                                        {item.created_at}
                                                    </span>
                                                )}
                                            </div>

                                            <div className="pt-2">
                                                <h4 className="font-semibold text-sm sm:text-base text-foreground">
                                                    {item.garments.map((g) => g.name).join(' + ')}
                                                </h4>
                                                <p className="text-xs text-muted-foreground mt-0.5">
                                                    Bahan:{' '}
                                                    {item.garments
                                                        .map((g) => g.material?.name || 'Belum Tercatat')
                                                        .join(', ')}
                                                </p>
                                            </div>

                                            {item.has_missing_data && (
                                                <div className="flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400 pt-1">
                                                    <AlertCircle className="h-3 w-3" />
                                                    <span>Memiliki data bahan yang belum lengkap</span>
                                                </div>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-2 sm:self-center">
                                            <Link href={`/outfits/${item.id}`}>
                                                <Button variant="outline" size="sm">
                                                    <Eye className="h-3.5 w-3.5 mr-1" /> Detail
                                                </Button>
                                            </Link>

                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => handleDelete(item.id)}
                                                className="text-muted-foreground hover:text-destructive hover:border-destructive/40"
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
