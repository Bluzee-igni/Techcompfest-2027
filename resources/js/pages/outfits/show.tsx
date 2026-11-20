import React from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { GarmentCard } from '@/components/skin-aware/garment-card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import { SavedOutfitItem } from '@/types/skin-aware';
import { ArrowLeft, Trash2, Calendar, MapPin, CloudSun, ShieldCheck } from 'lucide-react';

interface Props {
    outfit: SavedOutfitItem;
}

export default function OutfitShow({ outfit }: Props) {
    const handleDelete = () => {
        if (confirm('Apakah Anda yakin ingin menghapus pakaian ini dari riwayat?')) {
            router.delete(`/outfits/history/${outfit.id}`);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Riwayat Busana', href: '/outfits/history' },
                { title: `Outfit #${outfit.id}`, href: `/outfits/history/${outfit.id}` },
            ]}
        >
            <Head title={`Detail Outfit #${outfit.id}`} />

            <div className="max-w-4xl mx-auto space-y-6">
                {/* Top Navigation */}
                <div className="flex items-center justify-between gap-4">
                    <Link href="/outfits/history">
                        <Button variant="outline" size="sm">
                            <ArrowLeft className="h-4 w-4 mr-1.5" /> Kembali ke Riwayat
                        </Button>
                    </Link>

                    <Button
                        variant="outline"
                        size="sm"
                        onClick={handleDelete}
                        className="text-muted-foreground hover:text-destructive hover:border-destructive/40"
                    >
                        <Trash2 className="h-4 w-4 mr-1.5" /> Hapus Busana
                    </Button>
                </div>

                {/* Main Overview Card */}
                <Card>
                    <CardHeader className="pb-3">
                        <div className="flex flex-wrap items-center gap-2 mb-1.5">
                            <Badge variant="default" className="capitalize">
                                {outfit.activity.replace('_', ' ')}
                            </Badge>
                            {outfit.region && (
                                <Badge variant="outline" className="text-xs">
                                    <MapPin className="h-3 w-3 mr-1" />
                                    {outfit.region.village_name}, {outfit.region.city_name}
                                </Badge>
                            )}
                            {outfit.created_at && (
                                <Badge variant="secondary" className="text-xs">
                                    <Calendar className="h-3 w-3 mr-1" />
                                    {outfit.created_at}
                                </Badge>
                            )}
                        </div>

                        <CardTitle className="text-xl sm:text-2xl font-bold text-foreground">
                            Kombinasi Busana Terpilih
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {/* Weather Record if snapshot available */}
                        {outfit.weather && (
                            <div className="rounded-xl border border-border/80 bg-muted/30 p-3.5 flex items-center justify-between gap-3 text-xs">
                                <div className="flex items-center gap-2">
                                    <CloudSun className="h-5 w-5 text-primary" />
                                    <div>
                                        <span className="font-semibold text-foreground">
                                            Cuaca Saat Disimpan:
                                        </span>
                                        <span className="text-muted-foreground ml-1.5">
                                            {outfit.weather.weather_desc} ({Math.round(outfit.weather.temperature)}°C, kelembapan {outfit.weather.humidity}%)
                                        </span>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Garments Breakdown */}
                        <div>
                            <h4 className="font-semibold text-sm text-foreground mb-3">
                                Rincian Pakaian & Spesifikasi Bahan:
                            </h4>
                            <div className="grid sm:grid-cols-2 gap-3">
                                {outfit.garments.map((garment) => (
                                    <GarmentCard key={garment.id} garment={garment} showCareNotes={true} />
                                ))}
                            </div>
                        </div>

                        {/* Explainability Reasons */}
                        {outfit.recommendation_reasons && outfit.recommendation_reasons.length > 0 && (
                            <div className="rounded-xl bg-muted/40 p-4 border border-border/60 space-y-2 text-xs">
                                <h5 className="font-semibold text-foreground flex items-center gap-1.5">
                                    <ShieldCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                    Alasan Transparansi Rekomendasi:
                                </h5>
                                <ul className="space-y-1 text-muted-foreground">
                                    {outfit.recommendation_reasons.map((reason, idx) => (
                                        <li key={idx} className="flex items-start gap-1.5 leading-relaxed">
                                            <span className="text-primary font-bold">&bull;</span>
                                            <span>{reason}</span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        {/* Missing Data Alert */}
                        {outfit.missing_data && outfit.missing_data.length > 0 && (
                            <MissingDataAlert items={outfit.missing_data} />
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
