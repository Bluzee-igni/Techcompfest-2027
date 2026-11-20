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
    Tag,
    Layers,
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
    materials: EvaluatedMaterial[];
    filters: {
        q?: string;
        status?: string;
        texture?: string;
    };
    hasComfortProfile: boolean;
}

export default function MaterialsIndex({ materials, filters, hasComfortProfile }: Props) {
    const [search, setSearch] = useState(filters.q ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [texture, setTexture] = useState(filters.texture ?? '');

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            '/materials',
            { q: search, status, texture },
            { preserveState: true, preserveScroll: true }
        );
    };

    const handleFilterChange = (newStatus: string, newTexture: string) => {
        setStatus(newStatus);
        setTexture(newTexture);
        router.get(
            '/materials',
            { q: search, status: newStatus, texture: newTexture },
            { preserveState: true, preserveScroll: true }
        );
    };

    const getStatusBadge = (evalData: EvaluatedMaterial['evaluation']) => {
        if (evalData.avoid_recommended) {
            return (
                <Badge variant="destructive" className="bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-200 flex items-center gap-1 text-[11px]">
                    <AlertTriangle className="h-3 w-3" /> Perlu Dipertimbangkan
                </Badge>
            );
        }
        if (evalData.status === 'insufficient_data') {
            return (
                <Badge variant="outline" className="border-amber-300 bg-amber-50 text-amber-700 dark:bg-amber-950/30 dark:text-amber-300 flex items-center gap-1 text-[11px]">
                    <AlertCircle className="h-3 w-3" /> Data Belum Cukup
                </Badge>
            );
        }
        if (evalData.status === 'partial') {
            return (
                <Badge variant="secondary" className="flex items-center gap-1 text-[11px]">
                    <Info className="h-3 w-3 text-sky-500" /> Data Parsial
                </Badge>
            );
        }
        return (
            <Badge className="bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-200 flex items-center gap-1 text-[11px]">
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

            <div className="max-w-5xl mx-auto space-y-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2 mb-1">
                            <Badge variant="outline" className="text-primary border-primary/30">
                                Fitur P0: F2 Katalog Bahan
                            </Badge>
                            {hasComfortProfile ? (
                                <Badge variant="secondary" className="bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400">
                                    <ShieldCheck className="h-3 w-3 mr-1" /> Profil Terhubung
                                </Badge>
                            ) : null}
                        </div>
                        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">
                            Katalog & Karakter Bahan Pakaian
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Jelajahi spesifikasi serat tekstil, sirkulasi udara, dan verifikasi sumber rujukan independen secara transparan.
                        </p>
                    </div>
                </div>

                {/* Banner if Comfort Profile is incomplete */}
                {!hasComfortProfile && (
                    <div className="rounded-xl border border-amber-300 bg-amber-50/70 dark:bg-amber-950/30 p-4 text-xs text-amber-900 dark:text-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <Info className="h-5 w-5 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                            <div>
                                <span className="font-semibold block mb-0.5">
                                    Profil Kenyamanan Belum Lengkap:
                                </span>
                                Lengkapi profil kenyamanan agar evaluasi bahan dapat disesuaikan secara personal dengan sensitivitas suhu dan tekstur Anda.
                            </div>
                        </div>
                        <Link href="/profile/comfort">
                            <Button size="sm" variant="outline" className="border-amber-400 bg-background text-amber-900 dark:text-amber-200 text-xs shrink-0">
                                Isi Profil Kenyamanan <ArrowRight className="h-3.5 w-3.5 ml-1" />
                            </Button>
                        </Link>
                    </div>
                )}

                {/* Filter and Search Bar */}
                <Card>
                    <CardContent className="p-4 sm:p-5 space-y-3">
                        <form onSubmit={handleSearch} className="flex gap-2">
                            <div className="relative flex-1">
                                <Search className="h-4 w-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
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

                        <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-border/50 text-xs">
                            <span className="text-muted-foreground font-medium flex items-center gap-1">
                                <Filter className="h-3.5 w-3.5" /> Filter Status:
                            </span>
                            <div className="flex flex-wrap gap-1.5">
                                {[
                                    { id: '', label: 'Semua' },
                                    { id: 'compatible', label: 'Kompatibel' },
                                    { id: 'avoid_recommended', label: 'Perlu Dipertimbangkan' },
                                    { id: 'insufficient_data', label: 'Data Belum Cukup' },
                                    { id: 'conflict', label: 'Konflik Sumber' },
                                ].map((item) => (
                                    <button
                                        key={item.id}
                                        type="button"
                                        onClick={() => handleFilterChange(item.id, texture)}
                                        className={`px-2.5 py-1 rounded-lg transition-colors ${
                                            status === item.id
                                                ? 'bg-primary text-primary-foreground font-semibold'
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
                <div className="grid md:grid-cols-2 gap-4">
                    {materials.map((mat) => (
                        <Card key={mat.id} className="overflow-hidden border border-border/80 flex flex-col justify-between">
                            <CardContent className="p-4 sm:p-5 space-y-3">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <h3 className="font-semibold text-base text-foreground">
                                            {mat.name}
                                        </h3>
                                        <p className="text-xs text-muted-foreground mt-0.5">
                                            {mat.composition || 'Komposisi serat belum dicatat'}
                                        </p>
                                    </div>
                                    {getStatusBadge(mat.evaluation)}
                                </div>

                                {/* Material Attribute Badges */}
                                <div className="flex flex-wrap gap-1.5 pt-1">
                                    <Badge variant="outline" className="text-[11px] capitalize">
                                        Tekstur: {mat.texture || 'Belum Tercatat'}
                                    </Badge>
                                    <Badge variant="outline" className="text-[11px] capitalize">
                                        Bobot: {mat.weight_class || 'Belum Tercatat'}
                                    </Badge>
                                    <Badge variant="outline" className="text-[11px] capitalize">
                                        Sirkulasi: {mat.breathability_note || 'Belum Tercatat'}
                                    </Badge>
                                </div>

                                {/* Source Conflict Warning Alert */}
                                {mat.evaluation.has_source_conflict && (
                                    <div className="rounded-lg border border-amber-300 bg-amber-50 dark:bg-amber-950/30 p-2.5 text-xs text-amber-800 dark:text-amber-300 space-y-1">
                                        <div className="font-semibold flex items-center gap-1.5">
                                            <AlertTriangle className="h-3.5 w-3.5 text-amber-600 dark:text-amber-400" />
                                            Penanda Konflik Sumber:
                                        </div>
                                        <p className="text-[11px] leading-relaxed">
                                            {mat.evaluation.source_conflict_note || mat.source_conflict_note}
                                        </p>
                                    </div>
                                )}

                                {/* Missing Data Warning Alert */}
                                {mat.evaluation.missing_data.length > 0 && (
                                    <MissingDataAlert items={mat.evaluation.missing_data} />
                                )}

                                {/* Comfort Evaluation Reasons */}
                                {mat.evaluation.reasons.length > 0 && (
                                    <div className="rounded-lg bg-muted/40 p-3 text-xs space-y-1.5 border border-border/50">
                                        <span className="font-semibold text-foreground text-[11px] block">
                                            Kesesuaian Pengalaman Berpakaian:
                                        </span>
                                        <ul className="space-y-1 text-muted-foreground text-[11px]">
                                            {mat.evaluation.reasons.map((r, rIdx) => (
                                                <li key={rIdx} className="leading-relaxed flex items-start gap-1">
                                                    <span className="text-primary font-bold">&bull;</span>
                                                    <span>{r}</span>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                {mat.care_notes && (
                                    <p className="text-[11px] text-muted-foreground border-t border-border/40 pt-2">
                                        <span className="font-medium text-foreground">Saran Perawatan: </span>
                                        {mat.care_notes}
                                    </p>
                                )}
                            </CardContent>

                            {/* Source Citation Footer */}
                            <div className="px-4 py-2.5 bg-muted/25 border-t border-border/50 text-[11px] text-muted-foreground flex items-center justify-between">
                                <span>
                                    Dicek: {mat.source_checked_at || 'Data verifikasi berkala'}
                                </span>
                                {mat.source_url ? (
                                    <a
                                        href={mat.source_url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="text-primary hover:underline inline-flex items-center gap-1 font-medium"
                                    >
                                        Sumber Tekstil <ExternalLink className="h-3 w-3" />
                                    </a>
                                ) : (
                                    <span className="text-muted-foreground/70">Sumber internal</span>
                                )}
                            </div>
                        </Card>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
