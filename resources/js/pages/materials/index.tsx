import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import AppLayout from '@/layouts/app-layout';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import {
    Search,
    AlertTriangle,
    AlertCircle,
    CheckCircle2,
    ExternalLink,
    Info,
    HelpCircle,
} from 'lucide-react';
import { MissingDataItem } from '@/types/skin-aware';

interface EvaluatedMaterial {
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
        status:
            | 'compatible'
            | 'partial'
            | 'insufficient_data'
            | 'avoid_recommended';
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
    materials: EvaluatedMaterial[];
    filters: {
        q?: string;
        status?: string;
        texture?: string;
    };
    hasComfortProfile: boolean;
}

function resolveMaterialImage(name: string, composition?: string | null): string {
    const haystack = `${name} ${composition ?? ''}`.toLowerCase();
    if (haystack.includes('poplin')) return '/images/materials/cotton-poplin.webp';
    if (haystack.includes('campuran') || (haystack.includes('poliester') && haystack.includes('katun'))) {
        return '/images/materials/poly-cotton.webp';
    }
    if (haystack.includes('linen') || haystack.includes('flax')) return '/images/materials/linen.webp';
    if (haystack.includes('lyocell') || haystack.includes('tencel')) return '/images/materials/lyocell.webp';
    if (haystack.includes('bambu') || haystack.includes('bamboo')) return '/images/materials/bamboo.webp';
    if (haystack.includes('rayon') || haystack.includes('viscose')) return '/images/materials/rayon-viscose.webp';
    if (haystack.includes('denim')) return '/images/materials/denim.webp';
    if (haystack.includes('wol') || haystack.includes('wool')) return '/images/materials/wool.webp';
    if (haystack.includes('poliester') || haystack.includes('polyester') || haystack.includes('nilon')) {
        return '/images/materials/polyester.webp';
    }
    return '/images/materials/cotton-combed.webp';
}

export default function MaterialsIndex({
    materials,
    filters,
    hasComfortProfile,
}: Props) {
    const shouldReduceMotion = useReducedMotion();
    const [search, setSearch] = useState(filters.q ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [texture, setTexture] = useState(filters.texture ?? '');
    const [selectedId, setSelectedId] = useState<number | null>(
        materials[0]?.id ?? null,
    );
    const [visibleCount, setVisibleCount] = useState(24);

    useEffect(() => {
        setVisibleCount(24);
    }, [materials]);

    const visibleMaterials = useMemo(
        () => materials.slice(0, visibleCount),
        [materials, visibleCount],
    );
    const remainingCount = Math.max(0, materials.length - visibleMaterials.length);

    const activeMaterial = useMemo(
        () => materials.find((m) => m.id === selectedId) ?? materials[0] ?? null,
        [materials, selectedId],
    );

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/materials',
            { q: search, status, texture },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleFilterChange = (newStatus: string, newTexture: string) => {
        setStatus(newStatus);
        setTexture(newTexture);
        router.get(
            '/materials',
            { q: search, status: newStatus, texture: newTexture },
            { preserveState: true, preserveScroll: true },
        );
    };

    const handleResetFilters = () => {
        setSearch('');
        setStatus('');
        setTexture('');
        router.get(
            '/materials',
            {},
            { preserveState: true, preserveScroll: true },
        );
    };

    const getStatusBadge = (evalData: EvaluatedMaterial['evaluation']) => {
        if (evalData.avoid_recommended) {
            return (
                <Badge
                    variant="destructive"
                    className="flex items-center gap-1 rounded-full border-rose-200 bg-rose-500/15 text-[11px] text-rose-700 dark:border-rose-900 dark:text-rose-300"
                >
                    <AlertTriangle className="h-3 w-3" /> Perlu Dipertimbangkan
                </Badge>
            );
        }
        if (evalData.status === 'insufficient_data') {
            return (
                <Badge
                    variant="outline"
                    className="flex items-center gap-1 rounded-full border-border bg-secondary text-[11px] text-muted-foreground"
                >
                    <AlertCircle className="h-3 w-3" /> Data Belum Cukup
                </Badge>
            );
        }
        if (evalData.status === 'partial') {
            return (
                <Badge
                    variant="secondary"
                    className="flex items-center gap-1 rounded-full border-amber-200 bg-amber-50 text-[11px] text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-300"
                >
                    <Info className="h-3 w-3" /> Sebagian Cocok
                </Badge>
            );
        }
        return (
            <Badge className="flex items-center gap-1 rounded-full border-emerald-200 bg-emerald-500/15 text-[11px] text-emerald-700 dark:border-emerald-800/60 dark:text-emerald-300">
                <CheckCircle2 className="h-3 w-3" /> Cocok
            </Badge>
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Panduan Bahan', href: '/materials' },
            ]}
        >
            <Head title="Panduan Bahan — SkinFit" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            Panduan Bahan SkinFit
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Cek karakter tiap kain mulai dari tingkat adem, tekstur di kulit, hingga cara merawatnya.
                        </p>
                    </div>
                    {hasComfortProfile && (
                        <Link
                            href="/profile/comfort"
                            className="text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            Sesuaikan preferensi
                        </Link>
                    )}
                </div>

                {/* Banner if Comfort Profile is incomplete */}
                {!hasComfortProfile && (
                    <div className="flex flex-col justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50/70 p-4 text-xs text-amber-900 sm:flex-row sm:items-center dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                        <div className="flex items-start gap-3">
                            <Info className="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
                            <div>
                                <span className="mb-0.5 block font-semibold">
                                    Profil Kenyamanan Belum Lengkap:
                                </span>
                                Lengkapi profil kenyamanan agar evaluasi bahan
                                dapat disesuaikan secara personal dengan
                                sensitivitas suhu dan tekstur Anda.
                            </div>
                        </div>
                        <Link href="/onboarding">
                            <Button
                                size="sm"
                                variant="outline"
                                className="shrink-0 rounded-xl border-amber-400 bg-background text-xs text-amber-900 dark:text-amber-200"
                            >
                                Mulai Kuis Profil
                            </Button>
                        </Link>
                    </div>
                )}

                {/* Search & Pill Filters matching Figma Panduan Bahan */}
                <Card className="rounded-2xl border-border/90 bg-card shadow-xs">
                    <CardContent className="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between">
                        <form onSubmit={handleSearch} className="flex flex-1 gap-2">
                            <div className="relative flex-1">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari bahan (mis. Linen, Katun, Tencel)..."
                                    className="rounded-xl bg-background/60 pl-9 text-sm"
                                />
                            </div>
                            <Button type="submit" size="sm" className="rounded-xl">
                                Cari
                            </Button>
                        </form>

                        <div className="flex flex-wrap items-center gap-1.5 text-xs">
                            {[
                                { id: '', label: 'Semua' },
                                { id: 'compatible', label: 'Cocok' },
                                { id: 'consider', label: 'Perlu Dipertimbangkan' },
                            ].map((item) => {
                                const active = status === item.id;
                                return (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onClick={() => handleFilterChange(item.id, texture)}
                                        className={`relative overflow-hidden rounded-full border px-3.5 py-1.5 font-medium transition-colors ${
                                            active
                                                ? 'border-primary text-primary-foreground'
                                                : 'border-border bg-secondary/70 text-foreground hover:bg-secondary'
                                        }`}
                                    >
                                        {active && (
                                            <motion.span
                                                layoutId={shouldReduceMotion ? undefined : 'materials-status-pill'}
                                                transition={
                                                    shouldReduceMotion
                                                        ? { duration: 0 }
                                                        : { type: 'spring', stiffness: 420, damping: 34 }
                                                }
                                                className="absolute inset-0 rounded-full bg-primary"
                                                aria-hidden="true"
                                            />
                                        )}
                                        <span className="relative z-10">{item.label}</span>
                                    </button>
                                );
                            })}
                        </div>
                    </CardContent>
                </Card>

                {/* Material Cards + Sticky Inspector Split matching Figma Container.png */}
                {materials.length === 0 ? (
                    <div className="rounded-2xl border border-border bg-card px-6 py-12 text-center">
                        {filters.q || filters.status || filters.texture ? (
                            <>
                                <p className="text-sm font-medium text-foreground">
                                    Tidak ada bahan yang sesuai dengan filter ini
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Coba ubah kata kunci atau pilih filter yang berbeda.
                                </p>
                                <button
                                    type="button"
                                    onClick={() => handleResetFilters()}
                                    className="mt-4 text-xs font-medium text-primary underline-offset-4 hover:underline"
                                >
                                    Hapus semua filter
                                </button>
                            </>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Katalog bahan belum tersedia.
                            </p>
                        )}
                    </div>
                ) : (
                    <motion.div
                        key={`materials-grid-${filters.q ?? ''}-${filters.status ?? ''}-${filters.texture ?? ''}`}
                        initial={shouldReduceMotion ? false : { opacity: 0.94 }}
                        animate={{ opacity: 1 }}
                        transition={{ duration: shouldReduceMotion ? 0 : 0.18 }}
                        className="grid gap-6 lg:grid-cols-12"
                    >
                        {/* Left Grid: Material Cards with Open-Source Texture Images */}
                        <div className="space-y-4 lg:col-span-7">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {visibleMaterials.map((mat) => {
                                const isSelected = activeMaterial?.id === mat.id;
                                const isInsufficient = mat.evaluation.status === 'insufficient_data';
                                const imageSrc = resolveMaterialImage(mat.name, mat.composition);

                                return (
                                    <Card
                                        key={mat.id}
                                        onClick={() => setSelectedId(mat.id)}
                                        className={`cursor-pointer overflow-hidden rounded-2xl border transition-all ${
                                            isSelected
                                                ? 'border-primary ring-2 ring-primary/25 shadow-sm'
                                                : 'border-border/80 hover:border-primary/40'
                                        }`}
                                    >
                                        <div className="p-3 pb-0">
                                            {isInsufficient ? (
                                                <div className="flex aspect-[16/9] w-full items-center justify-center rounded-xl bg-secondary text-muted-foreground">
                                                    <HelpCircle className="h-8 w-8 opacity-75" />
                                                </div>
                                            ) : (
                                                <div className="relative aspect-[16/9] w-full overflow-hidden rounded-xl bg-muted">
                                                    <img
                                                        src={mat.image_url || imageSrc}
                                                        alt={`Tekstur kain ${mat.name}`}
                                                        className="h-full w-full object-cover transition-transform duration-300 hover:scale-[1.03]"
                                                        loading="lazy"
                                                        onError={(e) => {
                                                            e.currentTarget.src = imageSrc;
                                                        }}
                                                    />
                                                </div>
                                            )}
                                        </div>

                                        <CardContent className="space-y-2.5 p-4">
                                            <div>{getStatusBadge(mat.evaluation)}</div>

                                            <div>
                                                <h3 className="font-editorial-serif text-lg font-semibold text-foreground">
                                                    {mat.name}
                                                </h3>
                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                    {mat.composition || 'Data komposisi serat belum tercatat'}
                                                </p>
                                            </div>

                                            <div className="flex flex-wrap gap-1.5 pt-0.5">
                                                <Badge variant="outline" className="text-[10px]">
                                                    Tekstur: {mat.texture || 'Data belum cukup'}
                                                </Badge>
                                                <Badge variant="outline" className="text-[10px]">
                                                    Sirkulasi: {mat.breathability_note || 'Data belum cukup'}
                                                </Badge>
                                            </div>

                                            <div className="flex items-center justify-between pt-1 text-xs font-semibold text-primary">
                                                <span>{isSelected ? 'Sedang ditampilkan' : 'Lihat ringkasan'}</span>
                                                <Link
                                                    href={`/materials/${mat.id}`}
                                                    onClick={(e) => e.stopPropagation()}
                                                    className="underline underline-offset-4 hover:opacity-80"
                                                >
                                                    Buka halaman bahan
                                                </Link>
                                            </div>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                            </div>
                            {remainingCount > 0 && (
                                <div className="flex justify-center pt-1">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setVisibleCount((c) => c + 24)}
                                        className="rounded-xl"
                                    >
                                        Tampilkan Lebih Banyak ({Math.min(24, remainingCount)} lagi · tersisa {remainingCount})
                                    </Button>
                                </div>
                            )}
                        </div>

                        {/* Right Column: Sticky Detail Bahan Inspector matching Figma */}
                        {activeMaterial && (
                            <div className="lg:col-span-5">
                                <Card className="sticky top-6 overflow-hidden rounded-2xl border border-border/90 bg-card shadow-xs">
                                    <AnimatePresence mode="wait" initial={false}>
                                        <motion.div
                                            key={activeMaterial.id}
                                            initial={shouldReduceMotion ? false : { opacity: 0, y: 4 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, y: -4 }}
                                            transition={{ duration: shouldReduceMotion ? 0.05 : 0.16, ease: 'easeOut' }}
                                        >
                                            <CardContent className="space-y-4 p-5 sm:p-6">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <span className="text-[11px] font-medium uppercase tracking-wider text-muted-foreground">
                                                    Detail Bahan
                                                </span>
                                                <h2 className="font-editorial-serif mt-0.5 text-2xl font-semibold text-foreground">
                                                    {activeMaterial.name}
                                                </h2>
                                            </div>
                                            {getStatusBadge(activeMaterial.evaluation)}
                                        </div>

                                        {/* Soft Blue Gray Explanation Box */}
                                        {(() => {
                                            const displayReasons = activeMaterial.evaluation.reasons.filter(
                                                (r) => !(activeMaterial.evaluation.has_source_conflict && /^catatan konflik sumber:/i.test(r)),
                                            );
                                            if (displayReasons.length === 0) return null;
                                            return (
                                                <div className="space-y-1.5 rounded-xl bg-secondary/80 p-3.5 text-xs">
                                                    <span className="block font-semibold text-foreground">
                                                        Mengapa bahan ini sesuai atau perlu diperhatikan?
                                                    </span>
                                                    <ul className="space-y-1 text-muted-foreground">
                                                        {displayReasons.map((r, rIdx) => (
                                                            <li key={rIdx} className="leading-relaxed">
                                                                &bull; {r}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            );
                                        })()}

                                        {activeMaterial.evaluation.has_source_conflict && (
                                            <div className="space-y-1 rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-800 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-300">
                                                <div className="flex items-center gap-1.5 font-semibold">
                                                    <AlertTriangle className="h-3.5 w-3.5" />
                                                    Perlu Diketahui (Perbedaan Referensi)
                                                </div>
                                                <p className="text-[11px] leading-relaxed">
                                                    {activeMaterial.evaluation.source_conflict_note ||
                                                        activeMaterial.source_conflict_note}
                                                </p>
                                            </div>
                                        )}

                                        {activeMaterial.evaluation.missing_data.length > 0 && (
                                            <MissingDataAlert items={activeMaterial.evaluation.missing_data} />
                                        )}

                                        <div className="grid grid-cols-2 gap-4 border-y border-border/60 py-3.5 text-xs">
                                            <div>
                                                <span className="block text-[11px] text-muted-foreground">Komposisi</span>
                                                <span className="font-medium text-foreground">
                                                    {activeMaterial.composition || 'Belum tersedia'}
                                                </span>
                                            </div>
                                            <div>
                                                <span className="block text-[11px] text-muted-foreground">Atribut Tekstur</span>
                                                <span className="font-medium capitalize text-foreground">
                                                    {activeMaterial.texture || 'Belum tersedia'}
                                                </span>
                                            </div>
                                            <div>
                                                <span className="block text-[11px] text-muted-foreground">Ketebalan / Bobot</span>
                                                <span className="font-medium capitalize text-foreground">
                                                    {activeMaterial.weight_class || 'Belum tersedia'}
                                                </span>
                                            </div>
                                            <div>
                                                <span className="block text-[11px] text-muted-foreground">Sirkulasi Udara</span>
                                                <span className="font-medium capitalize text-foreground">
                                                    {activeMaterial.breathability_note || 'Belum tersedia'}
                                                </span>
                                            </div>
                                        </div>

                                        {activeMaterial.care_notes && (
                                            <div className="space-y-1 text-xs">
                                                <span className="block text-[11px] font-medium text-muted-foreground">
                                                    Panduan Perawatan
                                                </span>
                                                <p className="leading-relaxed text-foreground">
                                                    {activeMaterial.care_notes}
                                                </p>
                                            </div>
                                        )}

                                        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-border/60 pt-3 text-xs">
                                            <Link
                                                href={`/materials/${activeMaterial.id}`}
                                                className="font-semibold text-primary underline underline-offset-4 hover:opacity-80"
                                            >
                                                Buka halaman detail lengkap
                                            </Link>
                                            <div className="flex items-center gap-3 text-[11px] text-muted-foreground">
                                                <span>
                                                    Dicek: {activeMaterial.source_checked_at || 'Berkala'}
                                                </span>
                                                {activeMaterial.source_url ? (
                                                    <a
                                                        href={activeMaterial.source_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 font-medium text-primary underline underline-offset-4"
                                                    >
                                                        Sumber Tekstil <ExternalLink className="h-3 w-3" />
                                                    </a>
                                                ) : (
                                                    <span>Sumber internal</span>
                                                )}
                                            </div>
                                        </div>

                                        <div className="pt-1">
                                            <Link href="/planner/v2">
                                                <Button type="button" size="sm" className="w-full rounded-xl">
                                                    Gunakan di Perencana Outfit
                                                </Button>
                                            </Link>
                                        </div>
                                    </CardContent>
                                        </motion.div>
                                    </AnimatePresence>
                                </Card>
                            </div>
                        )}
                    </motion.div>
                )}

                <p className="text-[11px] text-muted-foreground">
                    Foto tekstur kain bersumber dari koleksi CC0 Poly Haven.
                </p>
            </div>
        </AppLayout>
    );
}
