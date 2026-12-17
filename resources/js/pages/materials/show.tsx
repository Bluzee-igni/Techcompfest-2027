import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { motion, useReducedMotion } from 'motion/react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import {
    AlertCircle,
    AlertTriangle,
    CheckCircle2,
    ExternalLink,
    Info,
    ShieldAlert,
} from 'lucide-react';
import { MissingDataItem } from '@/types/skin-aware';

interface MaterialDetail {
    id: number;
    name: string;
    composition?: string | null;
    texture?: string | null;
    weight_class?: string | null;
    breathability_note?: string | null;
    care_notes?: string | null;
    image_url?: string | null;
    image_attribution?: string | null;
    description?: string | null;
    source_url?: string | null;
    source_checked_at?: string | null;
    source_conflict_note?: string | null;
    evaluation: {
        status: 'compatible' | 'partial' | 'insufficient_data' | 'avoid_recommended';
        is_compatible: boolean;
        avoid_recommended: boolean;
        avoid_reason?: string | null;
        has_source_conflict: boolean;
        source_conflict_note?: string | null;
        reasons: string[];
        missing_data: MissingDataItem[];
    };
}

interface Props {
    material: MaterialDetail;
    userTriggers: string[];
    hasComfortProfile: boolean;
}

const TEXTURE_LABELS: Record<string, string> = {
    smooth: 'Halus',
    soft: 'Lembut',
    textured: 'Bertekstur',
    rough: 'Kasar',
    stiff: 'Kaku',
};

const WEIGHT_LABELS: Record<string, string> = {
    light: 'Ringan (cocok untuk iklim tropis)',
    medium: 'Sedang',
    heavy: 'Tebal / Berat',
};

const BREATHABILITY_LABELS: Record<string, string> = {
    high: 'Tinggi (mudah melepas panas)',
    moderate: 'Sedang',
    low: 'Rendah (cenderung menahan panas)',
};

const TRIGGER_LABELS: Record<string, string> = {
    heat_sensitive: 'Mudah gerah / sensitif panas',
    rough_texture: 'Tidak nyaman pada tekstur kasar',
    friction_sensitive: 'Sensitif terhadap gesekan',
    stiff_fabric: 'Tidak nyaman pada kain kaku',
    heavy_fabric: 'Tidak nyaman pada kain tebal/berat',
    other: 'Preferensi lainnya',
};

function resolveFallbackImage(name: string, composition?: string | null): string {
    const haystack = `${name} ${composition ?? ''}`.toLowerCase();
    if (haystack.includes('poplin')) return '/images/materials/cotton-poplin.webp';
    if (haystack.includes('tc') || (haystack.includes('polyester') && haystack.includes('cotton'))) {
        return '/images/materials/poly-cotton.webp';
    }
    if (haystack.includes('linen') || haystack.includes('flax')) return '/images/materials/linen.webp';
    if (haystack.includes('tencel') || haystack.includes('lyocell')) return '/images/materials/lyocell.webp';
    if (haystack.includes('bambu') || haystack.includes('bamboo')) return '/images/materials/bamboo.webp';
    if (haystack.includes('rayon') || haystack.includes('viscose')) return '/images/materials/rayon-viscose.webp';
    if (haystack.includes('denim')) return '/images/materials/denim.webp';
    if (haystack.includes('wol') || haystack.includes('wool')) return '/images/materials/wool.webp';
    if (haystack.includes('poliester') || haystack.includes('polyester') || haystack.includes('sifon')) {
        return '/images/materials/polyester.webp';
    }

    return '/images/materials/cotton-combed.webp';
}

export default function MaterialShow({ material, userTriggers, hasComfortProfile }: Props) {
    const shouldReduceMotion = useReducedMotion();
    const fallbackSrc = resolveFallbackImage(material.name, material.composition);
    const { evaluation } = material;

    const statusBadge = (() => {
        if (evaluation.avoid_recommended || evaluation.status === 'avoid_recommended') {
            return (
                <Badge variant="destructive" className="gap-1.5">
                    <ShieldAlert className="h-3.5 w-3.5" />
                    Disarankan Dihindari
                </Badge>
            );
        }
        if (evaluation.status === 'compatible') {
            return (
                <Badge className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700">
                    <CheckCircle2 className="h-3.5 w-3.5" />
                    Sesuai Profil Kenyamananmu
                </Badge>
            );
        }
        if (evaluation.status === 'partial') {
            return (
                <Badge variant="secondary" className="gap-1.5 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
                    <AlertTriangle className="h-3.5 w-3.5" />
                    Cocok Sebagian
                </Badge>
            );
        }

        return (
            <Badge variant="outline" className="gap-1.5">
                <AlertCircle className="h-3.5 w-3.5" />
                Data Belum Cukup
            </Badge>
        );
    })();

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Panduan Bahan', href: '/materials' },
                { title: material.name, href: `/materials/${material.id}` },
            ]}
        >
            <Head title={`${material.name} — Panduan Bahan`} />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                <div className="flex justify-end">
                    {statusBadge}
                </div>

                {/* Hero Card with Open-Source Textile Image */}
                <motion.div
                    initial={shouldReduceMotion ? false : { opacity: 0, y: 8 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: shouldReduceMotion ? 0 : 0.22, ease: [0.22, 1, 0.36, 1] }}
                >
                <Card className="overflow-hidden rounded-2xl border border-border/80 bg-card p-0 shadow-xs">
                    <div className="grid grid-cols-1 items-center gap-6 p-5 sm:p-6 md:grid-cols-12">
                        <div className="relative aspect-[4/3] w-full overflow-hidden rounded-xl bg-muted md:col-span-4 md:aspect-square">
                            <img
                                src={material.image_url || fallbackSrc}
                                alt={`Ilustrasi tekstur kain ${material.name}`}
                                className="h-full w-full object-cover"
                                onError={(e) => {
                                    e.currentTarget.src = fallbackSrc;
                                }}
                            />
                            <div className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/75 to-transparent px-3 py-2 text-[10px] text-white/90">
                                {material.image_url && material.image_attribution
                                    ? material.image_attribution
                                    : 'Foto tekstur kain CC0 Poly Haven'}
                            </div>
                        </div>

                        <CardContent className="space-y-4 p-0 md:col-span-8">
                            <div>
                                <h1 className="font-editorial-serif mt-1 text-2xl font-semibold text-foreground sm:text-3xl">
                                    {material.name}
                                </h1>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {material.composition || 'Komposisi serat belum tercatat di katalog.'}
                                </p>
                            </div>

                            {material.description && (
                                <p className="text-sm leading-relaxed text-foreground/90">
                                    {material.description}
                                </p>
                            )}

                            <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                <div className="rounded-xl border border-border/70 bg-secondary/50 p-3">
                                    <span className="block text-[11px] text-muted-foreground">Tekstur</span>
                                    <span className="mt-0.5 block text-xs font-semibold text-foreground">
                                        {material.texture ? (TEXTURE_LABELS[material.texture] ?? material.texture) : 'Belum tercatat'}
                                    </span>
                                </div>
                                <div className="rounded-xl border border-border/70 bg-secondary/50 p-3">
                                    <span className="block text-[11px] text-muted-foreground">Bobot Kain</span>
                                    <span className="mt-0.5 block text-xs font-semibold text-foreground">
                                        {material.weight_class ? (WEIGHT_LABELS[material.weight_class] ?? material.weight_class) : 'Belum tercatat'}
                                    </span>
                                </div>
                                <div className="rounded-xl border border-border/70 bg-secondary/50 p-3">
                                    <span className="block text-[11px] text-muted-foreground">Sirkulasi Udara</span>
                                    <span className="mt-0.5 block text-xs font-semibold text-foreground">
                                        {material.breathability_note
                                            ? (BREATHABILITY_LABELS[material.breathability_note] ?? material.breathability_note)
                                            : 'Belum tercatat'}
                                    </span>
                                </div>
                            </div>
                        </CardContent>
                    </div>
                </Card>
                </motion.div>

                {/* Explicit Warning Block: Why Avoided / Restricted for User Profile */}
                {(evaluation.avoid_recommended || evaluation.avoid_reason) && (
                    <Card className="rounded-2xl border-destructive/40 bg-destructive/5 shadow-xs">
                        <CardContent className="space-y-2 p-5">
                            <div className="flex items-center gap-2 text-sm font-semibold text-destructive">
                                <ShieldAlert className="h-4 w-4 shrink-0" />
                                Mengapa Bahan Ini Disarankan Dihindari untuk Profilmu
                            </div>
                            <p className="text-sm leading-relaxed text-foreground">
                                {evaluation.avoid_reason ||
                                    'Karakteristik bahan ini berbenturan dengan batas kenyamanan yang kamu tandai di Profil Kenyamanan.'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Catatan: Penilaian ini murni berdasarkan preferensi kenyamanan yang kamu atur sendiri, bukan diagnosis medis atau larangan mutlak.
                            </p>
                        </CardContent>
                    </Card>
                )}

                {/* Personalized Profile Evaluation */}
                <motion.div
                    initial={shouldReduceMotion ? false : { opacity: 0, y: 8 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: shouldReduceMotion ? 0 : 0.22, delay: shouldReduceMotion ? 0 : 0.06, ease: [0.22, 1, 0.36, 1] }}
                >
                <Card className="rounded-2xl border border-border/80 bg-card shadow-xs">
                    <CardContent className="space-y-4 p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold text-foreground">
                                Penyesuaian dengan Profil Kenyamananmu
                            </h2>
                            <Link
                                href="/profile/comfort"
                                className="text-xs font-medium text-primary underline underline-offset-4 hover:opacity-80"
                            >
                                {hasComfortProfile ? 'Ubah profil kenyamanan' : 'Atur profil kenyamanan'}
                            </Link>
                        </div>

                        {hasComfortProfile && userTriggers.length > 0 && (
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="text-xs text-muted-foreground">Preferensi aktifmu:</span>
                                {userTriggers.map((trigger) => (
                                    <Badge key={trigger} variant="secondary" className="text-[11px]">
                                        {TRIGGER_LABELS[trigger] ?? trigger}
                                    </Badge>
                                ))}
                            </div>
                        )}

                        {(() => {
                            const displayReasons = evaluation.reasons.filter(
                                (r) => !(evaluation.has_source_conflict && /^catatan konflik sumber:/i.test(r)),
                            );
                            return displayReasons.length > 0 ? (
                                <ul className="space-y-2 rounded-xl bg-secondary/60 p-4 text-sm text-foreground">
                                    {displayReasons.map((reason, idx) => (
                                        <li key={idx} className="leading-relaxed">
                                            &bull; {reason}
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada alasan pencocokan khusus. Lengkapi Profil Kenyamanan agar sistem dapat menilai bahan ini secara personal.
                                </p>
                            );
                        })()}

                        {evaluation.has_source_conflict && evaluation.source_conflict_note && (
                            <div className="flex items-start gap-2.5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-950 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                <div>
                                    <span className="font-semibold">Perlu Diketahui (Perbedaan Referensi): </span>
                                    {evaluation.source_conflict_note}
                                </div>
                            </div>
                        )}

                        {evaluation.missing_data.length > 0 && (
                            <MissingDataAlert items={evaluation.missing_data} />
                        )}
                    </CardContent>
                </Card>
                </motion.div>

                {/* Care Notes & Open Source Reference */}
                <motion.div
                    initial={shouldReduceMotion ? false : { opacity: 0, y: 8 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: shouldReduceMotion ? 0 : 0.22, delay: shouldReduceMotion ? 0 : 0.12, ease: [0.22, 1, 0.36, 1] }}
                >
                <Card className="rounded-2xl border border-border/80 bg-card shadow-xs">
                    <CardContent className="space-y-4 p-6">
                        {material.care_notes && (
                            <div>
                                <h2 className="text-sm font-semibold text-foreground">
                                    Panduan Perawatan Kain
                                </h2>
                                <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                    {material.care_notes}
                                </p>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-4 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1.5">
                                <Info className="h-3.5 w-3.5" />
                                Terakhir diperiksa: {material.source_checked_at || 'Berkala'}
                            </span>
                            {material.source_url ? (
                                <a
                                    href={material.source_url}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1 font-medium text-primary underline underline-offset-4 hover:opacity-80"
                                >
                                    Buka Referensi Terbuka <ExternalLink className="h-3.5 w-3.5" />
                                </a>
                            ) : (
                                <span>Referensi internal terkurasi</span>
                            )}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border/60 pt-4">
                            <Link href="/materials" className="text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground">
                                Kembali ke Katalog Bahan
                            </Link>
                            <Link href="/planner/v2">
                                <Button type="button" size="sm" className="rounded-xl">
                                    Gunakan di Perencana Outfit
                                </Button>
                            </Link>
                        </div>
                    </CardContent>
                </Card>
                </motion.div>
            </div>
        </AppLayout>
    );
}
