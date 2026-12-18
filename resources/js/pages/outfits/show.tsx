import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import AppLayout from '@/layouts/app-layout';
import { MorphButton } from '@/components/ux/MorphButton';
import {
    buildMaterialSearchUrl,
    formatMaterialLabel,
} from '@/lib/material-links';
import { buildCheckinResponse } from '@/lib/skinfit-commentary';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { GarmentCard } from '@/components/skin-aware/garment-card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import {
    SavedOutfitDetail,
    ComfortStatus,
    FeedbackReasonTag,
    V2ProductDetail,
    V2MaterialSection,
} from '@/types/skin-aware';
import {
    Trash2,
    Calendar,
    MapPin,
    CloudSun,
    ShieldCheck,
    CheckCircle2,
    AlertTriangle,
    HelpCircle,
    Info,
    Package,
    Layers,
    SlidersHorizontal,
} from 'lucide-react';

function humanizeSavedReason(reason: string): string {
    return reason
        .replace(/\(primary_shell,\s*kontak:\s*likely_direct\)/gi, '(lapisan utama, menyentuh kulit langsung)')
        .replace(/\(primary_shell,\s*kontak:\s*possible_direct\)/gi, '(lapisan utama, berpotensi menyentuh kulit)')
        .replace(/\(primary_shell,\s*kontak:\s*unlikely_direct\)/gi, '(lapisan luar, tidak menyentuh kulit langsung)')
        .replace(/\blikely_direct\b/gi, 'menyentuh kulit langsung')
        .replace(/\bpossible_direct\b/gi, 'berpotensi menyentuh kulit')
        .replace(/\bunlikely_direct\b/gi, 'lapisan luar / tidak langsung')
        .replace(/\bprimary_shell\b/gi, 'lapisan utama')
        .replace(/\btrim_or_detail\b/gi, 'detail aksen');
}

const ACTIVITY_LABELS: Record<string, string> = {
    casual_outdoor: 'Kasual Luar Ruangan',
    campus_work: 'Kampus / Bekerja',
    indoor_ac: 'Ruangan Ber-AC',
    light_exercise: 'Olahraga Ringan',
    formal: 'Pertemuan Formal',
};

const OUTFIT_TYPE_LABELS: Record<string, string> = {
    top_bottom: 'Atasan & Bawahan',
    top_bottom_outer: 'Atasan, Bawahan & Luaran',
    one_piece: 'Terusan',
    one_piece_outer: 'Terusan & Luaran',
    top: 'Atasan',
    bottom: 'Bawahan',
    outer: 'Luaran',
};

interface Props {
    outfit: SavedOutfitDetail;
}

const REASON_OPTIONS: { id: FeedbackReasonTag; label: string; desc: string }[] =
    [
        {
            id: 'heat',
            label: 'Terlalu Gerah / Panas',
            desc: 'Sirkulasi udara kurang memadai atau suhu meningkat',
        },
        {
            id: 'texture',
            label: 'Tekstur Menusuk / Kasar',
            desc: 'Permukaan serat terasa menggesek kulit',
        },
        {
            id: 'friction',
            label: 'Gesekan / Lecet',
            desc: 'Terasa menjepit, bergesekan, atau memicu lecet saat bergerak aktif',
        },
        {
            id: 'activity',
            label: 'Kurang Fleksibel',
            desc: 'Potongan pakaian membatasi ruang gerak aktivitas',
        },
        {
            id: 'other',
            label: 'Faktor Lainnya',
            desc: 'Pengalaman kenyamanan subjektif lainnya',
        },
    ];

export default function OutfitShow({ outfit }: Props) {
    const shouldReduceMotion = useReducedMotion();
    const existingFeedback = outfit.feedback;
    const primaryMaterialQuery =
        outfit.catalog_version === 'v2'
            ? outfit.v2_products
                  ?.flatMap((p) => p.sections)
                  .flatMap((s) => s.components)
                  .find((c) => c.canonical_material && c.canonical_material !== 'unknown')
                  ?.canonical_material ?? null
            : outfit.garments?.[0]?.material?.name ?? null;

    const { data, setData, post, processing } = useForm({
        outfit_id: outfit.id,
        comfort_status:
            (existingFeedback?.comfort_status as ComfortStatus) ||
            ('comfortable' as ComfortStatus),
        reason_tags:
            (existingFeedback?.reason_tags as FeedbackReasonTag[]) ||
            ([] as FeedbackReasonTag[]),
    });

    const [isEditingFeedback, setIsEditingFeedback] =
        useState(!existingFeedback);
    const [showDeleteOutfitDialog, setShowDeleteOutfitDialog] = useState(false);
    const [showDeleteFeedbackDialog, setShowDeleteFeedbackDialog] = useState(false);

    const savedCheckinResponse = existingFeedback
        ? buildCheckinResponse({
              status: existingFeedback.comfort_status,
              reasonTags: existingFeedback.reason_tags ?? [],
          })
        : null;

    const draftCheckinResponse = buildCheckinResponse({
        status: data.comfort_status,
        reasonTags: data.reason_tags,
    });

    const handleDeleteOutfit = () => {
        router.delete(`/outfits/${outfit.id}`);
    };

    const handleDeleteFeedback = () => {
        if (!existingFeedback) return;
        router.delete(`/feedback/${existingFeedback.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setIsEditingFeedback(true);
            },
        });
    };

    const handleToggleReason = (tag: FeedbackReasonTag) => {
        if (data.reason_tags.includes(tag)) {
            setData(
                'reason_tags',
                data.reason_tags.filter((t) => t !== tag),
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

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Riwayat Busana', href: '/outfits' },
                {
                    title: `Outfit #${outfit.id}`,
                    href: `/outfits/${outfit.id}`,
                },
            ]}
        >
            <Head title={`Detail Outfit #${outfit.id}`} />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Top Navigation */}
                <div className="flex items-center justify-between gap-4">
                    <Link
                        href="/outfits"
                        className="text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                    >
                        Kembali ke Riwayat
                    </Link>

                    <div className="flex flex-wrap items-center gap-2">
                        {outfit.catalog_version === 'v2' && (
                            <Link href={`/outfits/${outfit.id}/customize`}>
                                <Button variant="default" size="sm">
                                    <SlidersHorizontal className="mr-1.5 h-4 w-4" />
                                    Ubah / Mix &amp; Match
                                </Button>
                            </Link>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setShowDeleteOutfitDialog(true)}
                            className="text-muted-foreground hover:border-destructive/40 hover:text-destructive"
                        >
                            <Trash2 className="mr-1.5 h-4 w-4" /> Hapus Busana
                        </Button>
                    </div>
                </div>

                {/* Main Overview Card */}
                <Card>
                    <CardHeader className="pb-3">
                        <div className="mb-1.5 flex flex-wrap items-center gap-2">
                            <Badge variant="default">
                                {ACTIVITY_LABELS[outfit.activity] ?? outfit.activity.replace(/_/g, ' ')}
                            </Badge>
                            {outfit.region && (
                                <Badge variant="outline" className="text-xs">
                                    <MapPin className="mr-1 h-3 w-3" />
                                    {outfit.region.city_name}
                                </Badge>
                            )}
                            {outfit.created_at && (
                                <Badge variant="secondary" className="text-xs">
                                    <Calendar className="mr-1 h-3 w-3" />
                                    {outfit.created_at}
                                </Badge>
                            )}
                        </div>

                        <CardTitle className="text-xl font-bold text-foreground sm:text-2xl">
                            Kombinasi Busana Terpilih
                        </CardTitle>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {/* Weather Record if snapshot available */}
                        {outfit.weather && (
                            <div className="flex items-center justify-between gap-3 rounded-xl border border-border/80 bg-muted/30 p-3.5 text-xs">
                                <div className="flex items-center gap-2">
                                    <CloudSun className="h-5 w-5 text-primary" />
                                    <div>
                                        <span className="font-semibold text-foreground">
                                            Cuaca Saat Disimpan:
                                        </span>
                                        <span className="ml-1.5 text-muted-foreground">
                                            {outfit.weather.weather_desc} (
                                            {Math.round(
                                                outfit.weather.temperature,
                                            )}
                                            °C, kelembapan{' '}
                                            {outfit.weather.humidity}%)
                                        </span>
                                    </div>
                                </div>
                            </div>
                        )}

                        {/* Garments / Products Breakdown */}
                        <div>
                            <h4 className="mb-3 text-sm font-semibold text-foreground">
                                Rincian Pakaian &amp; Spesifikasi Bahan:
                            </h4>

                            {outfit.catalog_version === 'v2' && outfit.v2_products && outfit.v2_products.length > 0 ? (
                                /* V2 Product rendering */
                                <div className="space-y-4">
                                    {outfit.v2_context?.outfit_type && (
                                        <div className="text-xs font-medium text-muted-foreground">
                                            {OUTFIT_TYPE_LABELS[outfit.v2_context.outfit_type] ?? outfit.v2_context.outfit_type.replace(/_/g, ' ')}
                                        </div>
                                    )}
                                    <div className="grid gap-4 sm:grid-cols-2 md:grid-cols-3">
                                        {outfit.v2_products.map((product) => (
                                            <div key={product.product_id} className="rounded-xl border border-border/70 bg-card p-4 space-y-3">
                                                {product.image_urls && product.image_urls.length > 0 ? (
                                                    <div className="relative flex aspect-[3/4] w-full items-center justify-center overflow-hidden rounded-lg bg-secondary/45 p-2">
                                                        <img
                                                            src={product.image_urls[0]}
                                                            alt={product.product_name}
                                                            className="h-full w-full object-contain"
                                                            loading="lazy"
                                                            onError={(e) => { (e.target as HTMLImageElement).style.display = 'none'; }}
                                                        />
                                                    </div>
                                                ) : (
                                                    <div className="flex aspect-[3/4] w-full items-center justify-center rounded-lg bg-secondary/45">
                                                        <Package className="h-8 w-8 text-muted-foreground/40" />
                                                    </div>
                                                )}
                                                <div className="space-y-1">
                                                    <span className="text-sm font-semibold text-foreground leading-tight">{product.product_name}</span>
                                                    {product.brand && <div className="text-xs text-muted-foreground">{product.brand}</div>}
                                                    <div className="flex flex-wrap gap-1.5">
                                                        <Badge variant="outline" className="text-[10px]">
                                                            {{
                                                                top: 'Atasan',
                                                                bottom: 'Bawahan',
                                                                outer: 'Luaran',
                                                                outerwear: 'Luaran',
                                                                one_piece: 'Terusan',
                                                            }[product.category.toLowerCase()] ?? product.category}
                                                        </Badge>
                                                        {product.formal_verification_status === 'ratified'
                                                            ? <Badge variant="default" className="text-[10px]">Terverifikasi</Badge>
                                                            : <Badge variant="secondary" className="text-[10px]">Komposisi dari klaim vendor</Badge>
                                                        }
                                                    </div>
                                                </div>
                                                {product.sections.length > 0 && (
                                                    <div className="space-y-2 border-t border-border/40 pt-3">
                                                        <div className="text-xs font-semibold text-foreground">Komposisi Bahan:</div>
                                                        {product.sections.map((section, si) => (
                                                            <div key={si} className="text-xs space-y-1">
                                                                <div className="flex items-center gap-1.5 font-medium text-foreground">
                                                                    <span>{section.section_name}</span>
                                                                    {section.contact_likelihood && (
                                                                        <Badge variant="outline" className="text-[10px]">
                                                                            {{
                                                                                likely_direct: 'Kontak langsung dengan kulit',
                                                                                possible_direct: 'Berpotensi menyentuh kulit',
                                                                                unlikely_direct: 'Lapisan luar / tidak langsung',
                                                                                unknown: 'Kontak kulit belum diketahui',
                                                                            }[section.contact_likelihood.toLowerCase()] ?? section.contact_likelihood}
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                                <div className="flex flex-wrap gap-1.5 pt-1">
                                                                    {section.components.map((comp, ci) => {
                                                                        const hasKnownMaterial =
                                                                            Boolean(comp.canonical_material) &&
                                                                            comp.canonical_material.toLowerCase() !== 'unknown';
                                                                        const label = formatMaterialLabel(comp.canonical_material);
                                                                        const suffix = [
                                                                            comp.percentage != null ? `${comp.percentage}%` : null,
                                                                            comp.sourcing_modifier,
                                                                            comp.treatment_modifier,
                                                                        ]
                                                                            .filter(Boolean)
                                                                            .join(' · ');

                                                                        if (!hasKnownMaterial) {
                                                                            return (
                                                                                <span
                                                                                    key={ci}
                                                                                    className="inline-flex items-center rounded-full border border-border/70 bg-muted/40 px-2.5 py-0.5 text-[11px] text-muted-foreground"
                                                                                >
                                                                                    {label}
                                                                                    {suffix ? ` (${suffix})` : ''}
                                                                                </span>
                                                                            );
                                                                        }

                                                                        return (
                                                                            <Link
                                                                                key={ci}
                                                                                href={buildMaterialSearchUrl(comp.canonical_material)}
                                                                                className="inline-flex items-center gap-1 rounded-full border border-border/80 bg-secondary/70 px-2.5 py-0.5 text-[11px] font-medium text-foreground transition-colors hover:border-primary hover:bg-secondary"
                                                                            >
                                                                                <span>
                                                                                    {label}
                                                                                    {suffix ? ` (${suffix})` : ''}
                                                                                </span>
                                                                            </Link>
                                                                        );
                                                                    })}
                                                                </div>
                                                            </div>
                                                        ))}
                                                    </div>
                                                )}

                                                {product.source_url && /^https?:\/\//i.test(product.source_url) && (
                                                    <div className="border-t border-border/50 pt-2.5">
                                                        <a
                                                            href={product.source_url}
                                                            target="_blank"
                                                            rel="noopener noreferrer"
                                                            className="inline-block text-xs font-medium text-primary underline underline-offset-4 hover:opacity-80"
                                                        >
                                                            Lihat produk asli
                                                        </a>
                                                    </div>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ) : outfit.catalog_version !== 'v2' ? (
                                /* V0 garments rendering */
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {outfit.garments.map((garment) => (
                                        <GarmentCard
                                            key={garment.id}
                                            garment={garment}
                                            showCareNotes={true}
                                        />
                                    ))}
                                </div>
                            ) : (
                                /* V2 outfit but product detail not available */
                                <div className="rounded-xl border border-dashed border-border/60 p-6 text-center text-xs text-muted-foreground">
                                    <Package className="mx-auto mb-2 h-8 w-8 text-muted-foreground/40" />
                                    <p>Informasi produk tidak tersedia.</p>
                                </div>
                            )}
                        </div>

                        {/* Explainability Reasons */}
                        {outfit.recommendation_reasons &&
                            outfit.recommendation_reasons.length > 0 && (
                                <div className="space-y-2 rounded-xl border border-border/60 bg-muted/40 p-4 text-xs">
                                    <h5 className="flex items-center gap-1.5 font-semibold text-foreground">
                                        <ShieldCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                        Kenapa Outfit Ini Cocok:
                                    </h5>
                                    <ul className="space-y-1 text-muted-foreground">
                                        {outfit.recommendation_reasons
                                            .filter((r) => !/batas anggaran|harga/i.test(r))
                                            .map((reason, idx) => (
                                                <li
                                                    key={idx}
                                                    className="flex items-start gap-1.5 leading-relaxed"
                                                >
                                                    <span className="font-bold text-primary">
                                                        &bull;
                                                    </span>
                                                    <span>{humanizeSavedReason(reason)}</span>
                                                </li>
                                            ))}
                                    </ul>
                                </div>
                            )}

                        {/* Missing Data Alert */}
                        {outfit.missing_data &&
                            outfit.missing_data.length > 0 && (
                                <MissingDataAlert
                                    items={outfit.missing_data.filter(
                                        (m): m is Exclude<typeof m, string> =>
                                            typeof m === 'object' && m !== null,
                                    )}
                                    notices={outfit.missing_data.filter(
                                        (m): m is string =>
                                            typeof m === 'string',
                                    )}
                                />
                            )}
                    </CardContent>
                </Card>

                {/* Feature P1-Ready: F5 Check-in Kenyamanan */}
                <Card className="border border-border/80 shadow-xs">
                    <CardHeader className="pb-3">
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <Badge
                                    variant="outline"
                                    className="border-primary/30 text-primary"
                                >
                                    Check-in Kenyamanan
                                </Badge>
                                <span className="text-xs font-medium text-muted-foreground">
                                    Evaluasi Pemakaian
                                </span>
                            </div>

                            {existingFeedback && !isEditingFeedback && (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => setIsEditingFeedback(true)}
                                    className="h-7 text-xs"
                                >
                                    Ubah Check-in
                                </Button>
                            )}
                        </div>

                        <CardTitle className="text-lg font-bold text-foreground">
                            Bagaimana Pengalaman Kenyamanan Anda?
                        </CardTitle>
                        <CardDescription className="text-xs text-muted-foreground">
                            Bagikan evaluasi pemakaian kombinasi pakaian ini.
                            Check-in ini murni untuk catatan pribadi Anda dan
                            tidak akan mengubah profil kenyamanan secara
                            otomatis.
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-4 pt-1">
                        <AnimatePresence mode="wait" initial={false}>
                            {!isEditingFeedback && existingFeedback ? (
                                <motion.div
                                    key="feedback-summary"
                                    initial={shouldReduceMotion ? false : { opacity: 0, y: 6 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, y: -4 }}
                                    transition={{ duration: shouldReduceMotion ? 0.05 : 0.2, ease: [0.22, 1, 0.36, 1] }}
                                    className="space-y-4"
                                >
                                    <div className="space-y-3 rounded-xl border border-border/60 bg-secondary/50 p-4">
                                        <div className="flex items-center justify-between">
                                            <div className="flex items-center gap-2">
                                                {existingFeedback.comfort_status ===
                                                    'comfortable' && (
                                                    <Badge className="border-emerald-200 bg-emerald-500/15 text-emerald-700 dark:text-emerald-400">
                                                        <CheckCircle2 className="mr-1 h-3.5 w-3.5" />{' '}
                                                        Nyaman Dipakai
                                                    </Badge>
                                                )}
                                                {existingFeedback.comfort_status ===
                                                    'uncomfortable' && (
                                                    <Badge
                                                        variant="destructive"
                                                        className="border-rose-200 bg-rose-500/15 text-rose-600 dark:text-rose-400"
                                                    >
                                                        <AlertTriangle className="mr-1 h-3.5 w-3.5" />{' '}
                                                        Kurang Nyaman
                                                    </Badge>
                                                )}
                                                {existingFeedback.comfort_status ===
                                                    'not_worn' && (
                                                    <Badge variant="secondary">
                                                        <HelpCircle className="mr-1 h-3.5 w-3.5" />{' '}
                                                        Tidak Jadi Dipakai
                                                    </Badge>
                                                )}
                                            </div>

                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() => setShowDeleteFeedbackDialog(true)}
                                                className="h-7 text-xs text-muted-foreground hover:text-destructive"
                                            >
                                                <Trash2 className="mr-1 h-3 w-3" />{' '}
                                                Hapus Check-in
                                            </Button>
                                        </div>

                                        {existingFeedback.reason_tags &&
                                            existingFeedback.reason_tags.length > 0 && (
                                                <div className="space-y-1 text-xs text-muted-foreground">
                                                    <span className="font-semibold text-foreground">
                                                        Faktor yang dicatat:
                                                    </span>
                                                    <div className="flex flex-wrap gap-1.5 pt-0.5">
                                                        {existingFeedback.reason_tags.map(
                                                            (tag) => {
                                                                const opt =
                                                                    REASON_OPTIONS.find(
                                                                        (r) =>
                                                                            r.id ===
                                                                            tag,
                                                                    );
                                                                return (
                                                                    <Badge
                                                                        key={tag}
                                                                        variant="outline"
                                                                        className="bg-background text-[11px]"
                                                                    >
                                                                        {opt?.label ||
                                                                            tag}
                                                                    </Badge>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                </div>
                                            )}

                                        {savedCheckinResponse && (
                                            <div
                                                className={`flex items-start gap-2 rounded-lg border px-3 py-2.5 text-xs ${
                                                    savedCheckinResponse.tone === 'positive'
                                                        ? 'border-emerald-300/70 bg-emerald-50/60 text-emerald-950 dark:border-emerald-800/60 dark:bg-emerald-950/30 dark:text-emerald-100'
                                                        : savedCheckinResponse.tone === 'supportive'
                                                          ? 'border-amber-300/70 bg-amber-50/60 text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-100'
                                                          : 'border-border/70 bg-background/70 text-muted-foreground'
                                                }`}
                                            >
                                                <Info className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                                <span className="leading-relaxed">
                                                    {savedCheckinResponse.message}
                                                </span>
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex flex-col gap-3 rounded-xl border border-border/80 bg-secondary/40 p-4 text-xs">
                                        <div>
                                            <p className="font-semibold text-foreground">
                                                Langkah selanjutnya dari hasil review ini:
                                            </p>
                                            <p className="mt-0.5 text-muted-foreground">
                                                Pelajari detail karakter serat kain, sesuaikan batas sensitivitasmu, atau susun kombinasi pengganti.
                                            </p>
                                        </div>
                                        <div className="flex flex-row flex-nowrap items-center gap-2 overflow-x-auto">
                                            <Link href={buildMaterialSearchUrl(primaryMaterialQuery)} className="shrink-0">
                                                <Button type="button" size="sm" variant="outline" className="whitespace-nowrap rounded-xl bg-card">
                                                    <Layers className="mr-1.5 h-3.5 w-3.5" />
                                                    Pelajari Bahan
                                                </Button>
                                            </Link>
                                            <Link href="/profile/comfort" className="shrink-0">
                                                <Button type="button" size="sm" variant="outline" className="whitespace-nowrap rounded-xl bg-card">
                                                    Sesuaikan Profil
                                                </Button>
                                            </Link>
                                            <Link href="/planner/v2" className="shrink-0">
                                                <Button type="button" size="sm" className="whitespace-nowrap rounded-xl">
                                                    Cari Outfit Lain
                                                </Button>
                                            </Link>
                                        </div>
                                    </div>
                                </motion.div>
                            ) : (
                                <motion.form
                                    key="feedback-form"
                                    initial={shouldReduceMotion ? false : { opacity: 0, y: 6 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, y: -4 }}
                                    transition={{ duration: shouldReduceMotion ? 0.05 : 0.2, ease: [0.22, 1, 0.36, 1] }}
                                    onSubmit={handleFeedbackSubmit}
                                    className="space-y-4"
                                >
                                    {/* Comfort status buttons */}
                                    <div className="space-y-2">
                                        <label className="text-xs font-semibold text-foreground">
                                            Status Kenyamanan Pemakaian:
                                        </label>
                                        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.98 }}
                                                type="button"
                                                onClick={() =>
                                                    setData(
                                                        'comfort_status',
                                                        'comfortable',
                                                    )
                                                }
                                                className={`flex items-start gap-2.5 rounded-xl border p-3 text-left transition-all ${
                                                    data.comfort_status ===
                                                    'comfortable'
                                                        ? 'border-emerald-500 bg-emerald-500/10 font-semibold text-foreground shadow-xs'
                                                        : 'border-border/80 bg-card text-muted-foreground hover:bg-muted/40'
                                                }`}
                                            >
                                                <CheckCircle2
                                                    className={`mt-0.5 h-4 w-4 shrink-0 ${data.comfort_status === 'comfortable' ? 'text-emerald-600 dark:text-emerald-400' : ''}`}
                                                />
                                                <div>
                                                    <div className="text-xs font-medium">
                                                        Nyaman Dipakai
                                                    </div>
                                                    <div className="text-[11px] font-normal text-muted-foreground">
                                                        Sesuai ekspektasi aktivitas
                                                    </div>
                                                </div>
                                            </motion.button>

                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.98 }}
                                                type="button"
                                                onClick={() =>
                                                    setData(
                                                        'comfort_status',
                                                        'uncomfortable',
                                                    )
                                                }
                                                className={`flex items-start gap-2.5 rounded-xl border p-3 text-left transition-all ${
                                                    data.comfort_status ===
                                                    'uncomfortable'
                                                        ? 'border-rose-500 bg-rose-500/10 font-semibold text-foreground shadow-xs'
                                                        : 'border-border/80 bg-card text-muted-foreground hover:bg-muted/40'
                                                }`}
                                            >
                                                <AlertTriangle
                                                    className={`mt-0.5 h-4 w-4 shrink-0 ${data.comfort_status === 'uncomfortable' ? 'text-rose-600 dark:text-rose-400' : ''}`}
                                                />
                                                <div>
                                                    <div className="text-xs font-medium">
                                                        Kurang Nyaman
                                                    </div>
                                                    <div className="text-[11px] font-normal text-muted-foreground">
                                                        Terdapat kendala kenyamanan
                                                    </div>
                                                </div>
                                            </motion.button>

                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.98 }}
                                                type="button"
                                                onClick={() =>
                                                    setData(
                                                        'comfort_status',
                                                        'not_worn',
                                                    )
                                                }
                                                className={`flex items-start gap-2.5 rounded-xl border p-3 text-left transition-all ${
                                                    data.comfort_status ===
                                                    'not_worn'
                                                        ? 'border-primary bg-primary/10 font-semibold text-foreground shadow-xs'
                                                        : 'border-border/80 bg-card text-muted-foreground hover:bg-muted/40'
                                                }`}
                                            >
                                                <HelpCircle
                                                    className={`mt-0.5 h-4 w-4 shrink-0 ${data.comfort_status === 'not_worn' ? 'text-primary' : ''}`}
                                                />
                                                <div>
                                                    <div className="text-xs font-medium">
                                                        Tidak Jadi Dipakai
                                                    </div>
                                                    <div className="text-[11px] font-normal text-muted-foreground">
                                                        Rencana berganti atau batal
                                                    </div>
                                                </div>
                                            </motion.button>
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

                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                            {REASON_OPTIONS.map((opt) => {
                                                const isSelected =
                                                    data.reason_tags.includes(
                                                        opt.id,
                                                    );
                                                return (
                                                    <motion.button
                                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                                        key={opt.id}
                                                        type="button"
                                                        onClick={() =>
                                                            handleToggleReason(
                                                                opt.id,
                                                            )
                                                        }
                                                        className={`flex items-start justify-between gap-2 rounded-lg border p-2.5 text-left text-xs transition-colors ${
                                                            isSelected
                                                                ? 'border-primary/50 bg-primary/5 font-medium text-foreground'
                                                                : 'border-border/70 text-muted-foreground hover:bg-muted/30'
                                                        }`}
                                                    >
                                                        <div>
                                                            <div className="font-medium text-foreground">
                                                                {opt.label}
                                                            </div>
                                                            <div className="mt-0.5 text-[11px] text-muted-foreground">
                                                                {opt.desc}
                                                            </div>
                                                        </div>
                                                        <motion.span
                                                            animate={
                                                                shouldReduceMotion
                                                                    ? undefined
                                                                    : { scale: isSelected ? 1 : 0.9 }
                                                            }
                                                            transition={{ duration: 0.14 }}
                                                            className={`mt-0.5 flex h-3.5 w-3.5 shrink-0 items-center justify-center rounded border ${
                                                                isSelected
                                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                                    : 'border-border'
                                                            }`}
                                                        >
                                                            {isSelected && '✓'}
                                                        </motion.span>
                                                    </motion.button>
                                                );
                                            })}
                                        </div>
                                    </div>

                                    {/* Reactive Assistant Check-in Response */}
                                    <div
                                        className={`flex items-start gap-2 rounded-xl border px-3.5 py-2.5 text-xs transition-colors ${
                                            draftCheckinResponse.tone === 'positive'
                                                ? 'border-emerald-300/70 bg-emerald-50/60 text-emerald-950 dark:border-emerald-800/60 dark:bg-emerald-950/30 dark:text-emerald-100'
                                                : draftCheckinResponse.tone === 'supportive'
                                                  ? 'border-amber-300/70 bg-amber-50/60 text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-100'
                                                  : 'border-border/70 bg-secondary/45 text-muted-foreground'
                                        }`}
                                    >
                                        <Info className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                        <span className="leading-relaxed">
                                            {draftCheckinResponse.message}
                                        </span>
                                    </div>

                                    {/* Bottom actions */}
                                    <div className="flex items-center justify-between pt-2">
                                        <div className="flex items-center gap-1.5 text-[11px] text-muted-foreground">
                                            <Info className="h-3.5 w-3.5 shrink-0" />
                                            <span>
                                                Feedback tersimpan; kamu dapat
                                                memperbarui preferensi jika
                                                diperlukan.
                                            </span>
                                        </div>

                                        <div className="flex items-center gap-2">
                                            {existingFeedback && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        setIsEditingFeedback(false)
                                                    }
                                                    className="text-xs"
                                                >
                                                    Batal
                                                </Button>
                                            )}

                                            <MorphButton
                                                type="submit"
                                                status={processing ? 'loading' : 'idle'}
                                                loadingLabel="Menyimpan..."
                                                disabled={processing}
                                                className="min-h-9 px-4 py-1.5 text-xs"
                                            >
                                                Simpan Check-in
                                            </MorphButton>
                                        </div>
                                    </div>
                                </motion.form>
                            )}
                        </AnimatePresence>
                    </CardContent>
                </Card>
            </div>

            {/* Dialog: hapus outfit */}
            <Dialog open={showDeleteOutfitDialog} onOpenChange={setShowDeleteOutfitDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus outfit ini dari riwayat?</DialogTitle>
                        <DialogDescription>
                            Catatan outfit ini beserta data cuaca dan komposisi bahan yang tersimpan akan dihapus secara permanen. Tindakan ini tidak dapat dibatalkan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="secondary" onClick={() => setShowDeleteOutfitDialog(false)}>
                            Batal
                        </Button>
                        <Button variant="destructive" onClick={handleDeleteOutfit}>
                            Hapus
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Dialog: hapus catatan kenyamanan */}
            <Dialog open={showDeleteFeedbackDialog} onOpenChange={setShowDeleteFeedbackDialog}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus catatan kenyamanan ini?</DialogTitle>
                        <DialogDescription>
                            Catatan kenyamanan yang kamu isi untuk outfit ini akan dihapus. Kamu bisa mengisinya kembali kapan saja.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="secondary" onClick={() => setShowDeleteFeedbackDialog(false)}>
                            Batal
                        </Button>
                        <Button variant="destructive" onClick={() => { handleDeleteFeedback(); setShowDeleteFeedbackDialog(false); }}>
                            Hapus
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
