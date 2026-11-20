import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import {
    Search,
    Filter,
    ShieldCheck,
    AlertTriangle,
    AlertCircle,
    CheckCircle2,
    ExternalLink,
    ArrowRight,
    Info,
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

export default function MaterialsIndex({
    materials,
    filters,
    hasComfortProfile,
}: Props) {
    const [search, setSearch] = useState(filters.q ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [texture, setTexture] = useState(filters.texture ?? '');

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

    const getStatusBadge = (evalData: EvaluatedMaterial['evaluation']) => {
        if (evalData.avoid_recommended) {
            return (
                <Badge
                    variant="destructive"
                    className="flex items-center gap-1 border-rose-200 bg-rose-500/15 text-[11px] text-rose-600 dark:text-rose-400"
                >
                    <AlertTriangle className="h-3 w-3" /> Perlu Dipertimbangkan
                </Badge>
            );
        }
        if (evalData.status === 'insufficient_data') {
            return (
                <Badge
                    variant="outline"
                    className="flex items-center gap-1 border-amber-300 bg-amber-50 text-[11px] text-amber-700 dark:bg-amber-950/30 dark:text-amber-300"
                >
                    <AlertCircle className="h-3 w-3" /> Data Belum Cukup
                </Badge>
            );
        }
        if (evalData.status === 'partial') {
            return (
                <Badge
                    variant="secondary"
                    className="flex items-center gap-1 text-[11px]"
                >
                    <Info className="h-3 w-3 text-sky-500" /> Data Parsial
                </Badge>
            );
        }
        return (
            <Badge className="flex items-center gap-1 border-emerald-200 bg-emerald-500/15 text-[11px] text-emerald-700 dark:text-emerald-400">
                <CheckCircle2 className="h-3 w-3" /> Kompatibel
            </Badge>
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Katalog Bahan', href: '/materials' },
            ]}
        >
            <Head title="Katalog & Pencocokan Bahan" />

            <div className="mx-auto max-w-5xl space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge
                                variant="outline"
                                className="border-primary/30 text-primary"
                            >
                                Fitur P0: F2 Katalog Bahan
                            </Badge>
                            {hasComfortProfile ? (
                                <Badge
                                    variant="secondary"
                                    className="bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400"
                                >
                                    <ShieldCheck className="mr-1 h-3 w-3" />{' '}
                                    Profil Terhubung
                                </Badge>
                            ) : null}
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Katalog & Karakter Bahan Pakaian
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Jelajahi spesifikasi serat tekstil, sirkulasi udara,
                            dan verifikasi sumber rujukan independen secara
                            transparan.
                        </p>
                    </div>
                </div>

                {/* Banner if Comfort Profile is incomplete */}
                {!hasComfortProfile && (
                    <div className="flex flex-col justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50/70 p-4 text-xs text-amber-900 sm:flex-row sm:items-center dark:bg-amber-950/30 dark:text-amber-200">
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
                        <Link href="/profile/comfort">
                            <Button
                                size="sm"
                                variant="outline"
                                className="shrink-0 border-amber-400 bg-background text-xs text-amber-900 dark:text-amber-200"
                            >
                                Isi Profil Kenyamanan{' '}
                                <ArrowRight className="ml-1 h-3.5 w-3.5" />
                            </Button>
                        </Link>
                    </div>
                )}

                {/* Filter and Search Bar */}
                <Card>
                    <CardContent className="space-y-3 p-4 sm:p-5">
                        <form onSubmit={handleSearch} className="flex gap-2">
                            <div className="relative flex-1">
                                <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama bahan atau komposisi serat (contoh: Katun Combed, Linen, Rayon)..."
                                    className="pl-9 text-sm"
                                />
                            </div>
                            <Button type="submit" size="sm">
                                Cari
                            </Button>
                        </form>

                        <div className="flex flex-wrap items-center gap-2 border-t border-border/50 pt-2 text-xs">
                            <span className="flex items-center gap-1 font-medium text-muted-foreground">
                                <Filter className="h-3.5 w-3.5" /> Filter
                                Status:
                            </span>
                            <div className="flex flex-wrap gap-1.5">
                                {[
                                    { id: '', label: 'Semua' },
                                    { id: 'compatible', label: 'Kompatibel' },
                                    {
                                        id: 'avoid_recommended',
                                        label: 'Perlu Dipertimbangkan',
                                    },
                                    {
                                        id: 'insufficient_data',
                                        label: 'Data Belum Cukup',
                                    },
                                    { id: 'conflict', label: 'Konflik Sumber' },
                                ].map((item) => (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onClick={() =>
                                            handleFilterChange(item.id, texture)
                                        }
                                        className={`rounded-lg px-2.5 py-1 transition-colors ${
                                            status === item.id
                                                ? 'bg-primary font-semibold text-primary-foreground'
                                                : 'bg-muted/50 text-muted-foreground hover:bg-muted'
                                        }`}
                                    >
                                        {item.label}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Material Cards Grid */}
                <div className="grid gap-4 md:grid-cols-2">
                    {materials.map((mat) => (
                        <Card
                            key={mat.id}
                            className="flex flex-col justify-between overflow-hidden border border-border/80"
                        >
                            <CardContent className="space-y-3 p-4 sm:p-5">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 className="text-base font-semibold text-foreground">
                                            {mat.name}
                                        </h3>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            {mat.composition ||
                                                'Komposisi serat belum dicatat'}
                                        </p>
                                    </div>
                                    {getStatusBadge(mat.evaluation)}
                                </div>

                                {/* Material Attribute Badges */}
                                <div className="flex flex-wrap gap-1.5 pt-1">
                                    <Badge
                                        variant="outline"
                                        className="text-[11px] capitalize"
                                    >
                                        Tekstur:{' '}
                                        {mat.texture || 'Belum Tercatat'}
                                    </Badge>
                                    <Badge
                                        variant="outline"
                                        className="text-[11px] capitalize"
                                    >
                                        Bobot:{' '}
                                        {mat.weight_class || 'Belum Tercatat'}
                                    </Badge>
                                    <Badge
                                        variant="outline"
                                        className="text-[11px] capitalize"
                                    >
                                        Sirkulasi:{' '}
                                        {mat.breathability_note ||
                                            'Belum Tercatat'}
                                    </Badge>
                                </div>

                                {/* Source Conflict Warning Alert */}
                                {mat.evaluation.has_source_conflict && (
                                    <div className="space-y-1 rounded-lg border border-amber-300 bg-amber-50 p-2.5 text-xs text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                                        <div className="flex items-center gap-1.5 font-semibold">
                                            <AlertTriangle className="h-3.5 w-3.5 text-amber-600 dark:text-amber-400" />
                                            Penanda Konflik Sumber:
                                        </div>
                                        <p className="text-[11px] leading-relaxed">
                                            {mat.evaluation
                                                .source_conflict_note ||
                                                mat.source_conflict_note}
                                        </p>
                                    </div>
                                )}

                                {/* Missing Data Warning Alert */}
                                {mat.evaluation.missing_data.length > 0 && (
                                    <MissingDataAlert
                                        items={mat.evaluation.missing_data}
                                    />
                                )}

                                {/* Comfort Evaluation Reasons */}
                                {mat.evaluation.reasons.length > 0 && (
                                    <div className="space-y-1.5 rounded-lg border border-border/50 bg-muted/40 p-3 text-xs">
                                        <span className="block text-[11px] font-semibold text-foreground">
                                            Kesesuaian Pengalaman Berpakaian:
                                        </span>
                                        <ul className="space-y-1 text-[11px] text-muted-foreground">
                                            {mat.evaluation.reasons.map(
                                                (r, rIdx) => (
                                                    <li
                                                        key={rIdx}
                                                        className="flex items-start gap-1 leading-relaxed"
                                                    >
                                                        <span className="font-bold text-primary">
                                                            &bull;
                                                        </span>
                                                        <span>{r}</span>
                                                    </li>
                                                ),
                                            )}
                                        </ul>
                                    </div>
                                )}

                                {mat.care_notes && (
                                    <p className="border-t border-border/40 pt-2 text-[11px] text-muted-foreground">
                                        <span className="font-medium text-foreground">
                                            Saran Perawatan:{' '}
                                        </span>
                                        {mat.care_notes}
                                    </p>
                                )}
                            </CardContent>

                            {/* Source Citation Footer */}
                            <div className="flex items-center justify-between border-t border-border/50 bg-muted/25 px-4 py-2.5 text-[11px] text-muted-foreground">
                                <span>
                                    Dicek:{' '}
                                    {mat.source_checked_at ||
                                        'Data verifikasi berkala'}
                                </span>
                                {mat.source_url ? (
                                    <a
                                        href={mat.source_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                                    >
                                        Sumber Tekstil{' '}
                                        <ExternalLink className="h-3 w-3" />
                                    </a>
                                ) : (
                                    <span className="text-muted-foreground/70">
                                        Sumber internal
                                    </span>
                                )}
                            </div>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
