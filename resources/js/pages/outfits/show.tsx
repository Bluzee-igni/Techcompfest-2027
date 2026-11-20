import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { GarmentCard } from '@/components/skin-aware/garment-card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import { SavedOutfitItem, ComfortStatus, FeedbackReasonTag } from '@/types/skin-aware';
import {
    ArrowLeft,
    Trash2,
    Calendar,
    MapPin,
    CloudSun,
    ShieldCheck,
    CheckCircle2,
    AlertTriangle,
    HelpCircle,
    Info,
    RotateCcw,
} from 'lucide-react';

interface Props {
    outfit: SavedOutfitItem;
}

const REASON_OPTIONS: { id: FeedbackReasonTag; label: string; desc: string }[] = [
    { id: 'heat', label: 'Terlalu Gerah / Panas', desc: 'Sirkulasi udara kurang memadai atau suhu meningkat' },
    { id: 'texture', label: 'Tekstur Menusuk / Kasar', desc: 'Permukaan serat terasa menggesek kulit' },
    { id: 'friction', label: 'Gesekan Berlebih', desc: 'Terasa menjepit atau bergesekan saat bergerak aktif' },
    { id: 'activity', label: 'Kurang Fleksibel', desc: 'Potongan pakaian membatasi ruang gerak aktivitas' },
    { id: 'other', label: 'Faktor Lainnya', desc: 'Pengalaman kenyamanan subjektif lainnya' },
];

export default function OutfitShow({ outfit }: Props) {
    const existingFeedback = outfit.feedback;

    const { data, setData, post, processing } = useForm({
        outfit_id: outfit.id,
        comfort_status: (existingFeedback?.comfort_status as ComfortStatus) || ('comfortable' as ComfortStatus),
        reason_tags: (existingFeedback?.reason_tags as FeedbackReasonTag[]) || ([] as FeedbackReasonTag[]),
    });

    const [isEditingFeedback, setIsEditingFeedback] = useState(!existingFeedback);

    const handleDeleteOutfit = () => {
        if (confirm('Apakah Anda yakin ingin menghapus pakaian ini dari riwayat?')) {
            router.delete(`/outfits/${outfit.id}`);
        }
    };

    const handleToggleReason = (tag: FeedbackReasonTag) => {
        if (data.reason_tags.includes(tag)) {
            setData(
                'reason_tags',
                data.reason_tags.filter((t) => t !== tag)
            );
        } else {
            setData('reason_tags', [...data.reason_tags, tag]);
        }
    };

    const handleFeedbackSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/feedback', {
            preserveScroll: true,
            onSuccess: () => {
                setIsEditingFeedback(false);
            },
        });
    };

    const handleDeleteFeedback = () => {
        if (!existingFeedback) return;
        if (confirm('Hapus catatan check-in ini?')) {
            router.delete(`/feedback/${existingFeedback.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    setIsEditingFeedback(true);
                },
            });
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Riwayat Busana', href: '/outfits' },
                { title: `Outfit #${outfit.id}`, href: `/outfits/${outfit.id}` },
            ]}
        >
            <Head title={`Detail Outfit #${outfit.id}`} />

            <div className="max-w-4xl mx-auto space-y-6">
                {/* Top Navigation */}
                <div className="flex items-center justify-between gap-4">
                    <Link href="/outfits">
                        <Button variant="outline" size="sm">
                            <ArrowLeft className="h-4 w-4 mr-1.5" /> Kembali ke Riwayat
                        </Button>
                    </Link>

                    <Button
                        variant="outline"
                        size="sm"
                        onClick={handleDeleteOutfit}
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

                {/* Feature P1-Ready: F5 Check-in Kenyamanan */}
                <Card className="border border-border/80 shadow-xs">
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Badge variant="outline" className="text-primary border-primary/30">
                                    Fitur F5 (P1 Ready)
                                </Badge>
                                <span className="text-xs text-muted-foreground font-medium">
                                    Check-in Pengalaman Berpakaian
                                </span>
                            </div>

                            {existingFeedback && !isEditingFeedback && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setIsEditingFeedback(true)}
                                    className="text-xs h-7"
                                >
                                    Ubah Check-in
                                </Button>
                            )}
                        </div>

                        <CardTitle className="text-lg font-bold text-foreground">
                            Bagaimana Pengalaman Kenyamanan Anda?
                        </CardTitle>
                        <CardDescription className="text-xs text-muted-foreground">
                            Bagikan evaluasi pemakaian kombinasi pakaian ini. Check-in ini murni untuk catatan pribadi Anda dan tidak akan mengubah profil kenyamanan secara otomatis.
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-4 pt-1">
                        {!isEditingFeedback && existingFeedback ? (
                            <div className="rounded-xl border border-border/60 bg-muted/20 p-4 space-y-3">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        {existingFeedback.comfort_status === 'comfortable' && (
                                            <Badge className="bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-200">
                                                <CheckCircle2 className="h-3.5 w-3.5 mr-1" /> Nyaman Dipakai
                                            </Badge>
                                        )}
                                        {existingFeedback.comfort_status === 'uncomfortable' && (
                                            <Badge variant="destructive" className="bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-200">
                                                <AlertTriangle className="h-3.5 w-3.5 mr-1" /> Kurang Nyaman
                                            </Badge>
                                        )}
                                        {existingFeedback.comfort_status === 'not_worn' && (
                                            <Badge variant="secondary">
                                                <HelpCircle className="h-3.5 w-3.5 mr-1" /> Tidak Jadi Dipakai
                                            </Badge>
                                        )}
                                    </div>

                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={handleDeleteFeedback}
                                        className="h-7 text-xs text-muted-foreground hover:text-destructive"
                                    >
                                        <Trash2 className="h-3 w-3 mr-1" /> Hapus Check-in
                                    </Button>
                                </div>

                                {existingFeedback.reason_tags && existingFeedback.reason_tags.length > 0 && (
                                    <div className="text-xs text-muted-foreground space-y-1">
                                        <span className="font-semibold text-foreground">Faktor yang dicatat:</span>
                                        <div className="flex flex-wrap gap-1.5 pt-0.5">
                                            {existingFeedback.reason_tags.map((tag) => {
                                                const opt = REASON_OPTIONS.find((r) => r.id === tag);
                                                return (
                                                    <Badge key={tag} variant="outline" className="text-[11px] bg-background">
                                                        {opt?.label || tag}
                                                    </Badge>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                <p className="text-[11px] text-muted-foreground flex items-center gap-1.5 pt-1">
                                    <Info className="h-3.5 w-3.5 text-muted-foreground/70 shrink-0" />
                                    <span>Kamu dapat memperbarui preferensi kenyamanan di menu Profil jika pemicu kenyamananmu bertambah.</span>
                                </p>
                            </div>
                        ) : (
                            <form onSubmit={handleFeedbackSubmit} className="space-y-4">
                                {/* Comfort status buttons */}
                                <div className="space-y-2">
                                    <label className="text-xs font-semibold text-foreground">
                                        Status Kenyamanan Pemakaian:
                                    </label>
                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                        <button
                                            type="button"
                                            onClick={() => setData('comfort_status', 'comfortable')}
                                            className={`p-3 rounded-xl border text-left flex items-start gap-2.5 transition-all ${
                                                data.comfort_status === 'comfortable'
                                                    ? 'border-emerald-500 bg-emerald-500/10 text-foreground font-semibold shadow-xs'
                                                    : 'border-border/80 bg-card hover:bg-muted/40 text-muted-foreground'
                                            }`}
                                        >
                                            <CheckCircle2 className={`h-4 w-4 mt-0.5 shrink-0 ${data.comfort_status === 'comfortable' ? 'text-emerald-600 dark:text-emerald-400' : ''}`} />
                                            <div>
                                                <div className="text-xs font-medium">Nyaman Dipakai</div>
                                                <div className="text-[11px] text-muted-foreground font-normal">Sesuai ekspektasi aktivitas</div>
                                            </div>
                                        </button>

                                        <button
                                            type="button"
                                            onClick={() => setData('comfort_status', 'uncomfortable')}
                                            className={`p-3 rounded-xl border text-left flex items-start gap-2.5 transition-all ${
                                                data.comfort_status === 'uncomfortable'
                                                    ? 'border-rose-500 bg-rose-500/10 text-foreground font-semibold shadow-xs'
                                                    : 'border-border/80 bg-card hover:bg-muted/40 text-muted-foreground'
                                            }`}
                                        >
                                            <AlertTriangle className={`h-4 w-4 mt-0.5 shrink-0 ${data.comfort_status === 'uncomfortable' ? 'text-rose-600 dark:text-rose-400' : ''}`} />
                                            <div>
                                                <div className="text-xs font-medium">Kurang Nyaman</div>
                                                <div className="text-[11px] text-muted-foreground font-normal">Terdapat kendala kenyamanan</div>
                                            </div>
                                        </button>

                                        <button
                                            type="button"
                                            onClick={() => setData('comfort_status', 'not_worn')}
                                            className={`p-3 rounded-xl border text-left flex items-start gap-2.5 transition-all ${
                                                data.comfort_status === 'not_worn'
                                                    ? 'border-primary bg-primary/10 text-foreground font-semibold shadow-xs'
                                                    : 'border-border/80 bg-card hover:bg-muted/40 text-muted-foreground'
                                            }`}
                                        >
                                            <HelpCircle className={`h-4 w-4 mt-0.5 shrink-0 ${data.comfort_status === 'not_worn' ? 'text-primary' : ''}`} />
                                            <div>
                                                <div className="text-xs font-medium">Tidak Jadi Dipakai</div>
                                                <div className="text-[11px] text-muted-foreground font-normal">Rencana berganti atau batal</div>
                                            </div>
                                        </button>
                                    </div>
                                </div>

                                {/* Optional reason tags */}
                                <div className="space-y-2 pt-1">
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs font-semibold text-foreground">
                                            Faktor Pengalaman (Opsional):
                                        </label>
                                        <span className="text-[11px] text-muted-foreground">
                                            Boleh dikosongkan
                                        </span>
                                    </div>

                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        {REASON_OPTIONS.map((opt) => {
                                            const isSelected = data.reason_tags.includes(opt.id);
                                            return (
                                                <button
                                                    key={opt.id}
                                                    type="button"
                                                    onClick={() => handleToggleReason(opt.id)}
                                                    className={`p-2.5 rounded-lg border text-left text-xs transition-colors flex items-start justify-between gap-2 ${
                                                        isSelected
                                                            ? 'border-primary/50 bg-primary/5 text-foreground font-medium'
                                                            : 'border-border/70 hover:bg-muted/30 text-muted-foreground'
                                                    }`}
                                                >
                                                    <div>
                                                        <div className="font-medium text-foreground">{opt.label}</div>
                                                        <div className="text-[11px] text-muted-foreground mt-0.5">{opt.desc}</div>
                                                    </div>
                                                    <span className={`h-3.5 w-3.5 rounded border flex items-center justify-center shrink-0 mt-0.5 ${
                                                        isSelected ? 'bg-primary border-primary text-primary-foreground' : 'border-border'
                                                    }`}>
                                                        {isSelected && '✓'}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                {/* Bottom actions */}
                                <div className="flex items-center justify-between pt-2">
                                    <div className="text-[11px] text-muted-foreground flex items-center gap-1.5">
                                        <Info className="h-3.5 w-3.5 shrink-0" />
                                        <span>Feedback tersimpan; kamu dapat memperbarui preferensi jika diperlukan.</span>
                                    </div>

                                    <div className="flex items-center gap-2">
                                        {existingFeedback && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setIsEditingFeedback(false)}
                                                className="text-xs"
                                            >
                                                Batal
                                            </Button>
                                        )}

                                        <Button type="submit" size="sm" disabled={processing}>
                                            {processing ? 'Menyimpan...' : 'Simpan Check-in'}
                                        </Button>
                                    </div>
                                </div>
                            </form>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
