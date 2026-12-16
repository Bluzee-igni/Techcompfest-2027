import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import AppLayout from '@/layouts/app-layout';
import {
    buildMaterialSearchUrl,
    formatMaterialLabel,
} from '@/lib/material-links';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { SavedOutfitItem } from '@/types/skin-aware';
import {
    Sparkles,
    Trash2,
    Eye,
    Calendar,
    MapPin,
    AlertCircle,
    Package,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';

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
    outfits: {
        data: SavedOutfitItem[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        next_page_url: string | null;
        prev_page_url: string | null;
    };
}

export default function OutfitHistory({ outfits }: Props) {
    const shouldReduceMotion = useReducedMotion();
    const [deleteTargetId, setDeleteTargetId] = useState<number | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleDeleteConfirm = () => {
        if (deleteTargetId === null || isDeleting) return;
        setIsDeleting(true);
        router.delete(`/outfits/${deleteTargetId}`, {
            onSuccess: () => {
                setDeleteTargetId(null);
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Riwayat Busana', href: '/outfits' },
            ]}
        >
            <Head title="Riwayat Outfit — SkinFit" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            Riwayat Outfit Tersimpan
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Kombinasi pakaian yang pernah kamu simpan di SkinFit, lengkap dengan catatan cuaca saat itu.
                        </p>
                    </div>

                    {outfits.data.length > 0 && (
                        <Link href="/planner/v2">
                            <Button className="w-full sm:w-auto">
                                <Sparkles className="mr-2 h-4 w-4" /> Cari
                                Rekomendasi Baru
                            </Button>
                        </Link>
                    )}
                </div>

                {outfits.data.length === 0 ? (
                    <Card className="border-dashed">
                        <CardContent className="space-y-3 p-12 text-center">
                            <p className="text-sm text-muted-foreground">
                                Belum ada kombinasi pakaian yang Anda simpan di
                                riwayat.
                            </p>
                            <Link href="/planner/v2">
                                <Button variant="outline" size="sm">
                                    Mulai Pilih Rekomendasi Sekarang
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        <AnimatePresence mode="popLayout" initial={false}>
                            {outfits.data.map((item, idx) => (
                                <motion.div
                                    key={item.id}
                                    layout={!shouldReduceMotion}
                                    initial={
                                        shouldReduceMotion
                                            ? false
                                            : { opacity: 0, y: 10 }
                                    }
                                    animate={{
                                        opacity: 1,
                                        y: 0,
                                        transition: {
                                            duration: shouldReduceMotion ? 0 : 0.2,
                                            delay: shouldReduceMotion
                                                ? 0
                                                : Math.min(idx, 9) * 0.04,
                                            ease: [0.22, 1, 0.36, 1],
                                        },
                                    }}
                                    exit={{
                                        opacity: 0,
                                        scale: shouldReduceMotion ? 1 : 0.98,
                                        transition: {
                                            duration: shouldReduceMotion ? 0 : 0.16,
                                        },
                                    }}
                                >
                                    <Card className="overflow-hidden border border-border/80 shadow-xs transition-colors hover:border-border">
                                        <CardContent className="p-4 sm:p-5">
                                    <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge
                                                    variant="secondary"
                                                    className="text-xs"
                                                >
                                                    {ACTIVITY_LABELS[item.activity] ??
                                                        item.activity.replace(
                                                            /_/g,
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
                                                            'Check-in: Tidak Jadi Dipakai'}
                                                    </Badge>
                                                )}

                                                {item.region && (
                                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        <MapPin className="h-3 w-3" />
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
                                                        {item.v2_context?.outfit_type && (
                                                            <div className="mb-1.5">
                                                                <Badge variant="secondary" className="text-[10px]">
                                                                    {OUTFIT_TYPE_LABELS[item.v2_context.outfit_type] ?? item.v2_context.outfit_type.replace(/_/g, ' ')}
                                                                </Badge>
                                                            </div>
                                                        )}
                                                        {item.v2_product_summaries &&
                                                        item.v2_product_summaries.length > 0 ? (
                                                            <div className="space-y-1.5">
                                                                <h4 className="text-sm font-semibold text-foreground sm:text-base">
                                                                    {item.v2_product_summaries
                                                                        .map((p) => p.product_name)
                                                                        .join(' + ')}
                                                                </h4>
                                                                <div className="flex flex-wrap items-center gap-1.5">
                                                                    {Array.from(
                                                                        new Set(
                                                                            item.v2_product_summaries.flatMap(
                                                                                (p) => p.materials ?? [],
                                                                            ),
                                                                        ),
                                                                    )
                                                                        .slice(0, 4)
                                                                        .map((mat) => (
                                                                            <Link
                                                                                key={mat}
                                                                                href={buildMaterialSearchUrl(mat)}
                                                                                className="inline-flex items-center rounded-full border border-border/80 bg-secondary/60 px-2 py-0.5 text-[11px] font-medium text-foreground transition-colors hover:border-primary hover:bg-secondary"
                                                                            >
                                                                                {formatMaterialLabel(mat)}
                                                                            </Link>
                                                                        ))}
                                                                </div>
                                                            </div>
                                                        ) : (
                                                            <>
                                                                <h4 className="text-sm font-semibold text-foreground sm:text-base">
                                                                    {item.selected_v2_product_ids &&
                                                                    item.selected_v2_product_ids.length > 0
                                                                        ? `${item.selected_v2_product_ids.length} Produk Tersimpan`
                                                                        : 'Outfit Tersimpan'}
                                                                </h4>
                                                                <p className="mt-0.5 text-xs text-muted-foreground">
                                                                    Lihat detail untuk informasi produk dan komposisi bahan.
                                                                </p>
                                                            </>
                                                        )}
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
                                                    setDeleteTargetId(item.id)
                                                }
                                                className="text-muted-foreground hover:border-destructive/40 hover:text-destructive"
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                                </motion.div>
                            ))}
                        </AnimatePresence>
                    </div>
                )}

                {/* Pagination — hanya tampil jika lebih dari satu halaman */}
                {outfits.last_page > 1 && (
                    <div className="flex flex-col items-center gap-3 pt-2 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-xs text-muted-foreground">
                            {outfits.from != null && outfits.to != null
                                ? `Menampilkan ${outfits.from}–${outfits.to} dari ${outfits.total} outfit`
                                : `Total ${outfits.total} outfit`}
                        </p>
                        <div className="flex items-center gap-1.5">
                            {/* Prev */}
                            {outfits.prev_page_url ? (
                                <Link
                                    href={outfits.prev_page_url}
                                    preserveScroll
                                >
                                    <Button variant="outline" size="sm" className="h-8 w-8 p-0">
                                        <ChevronLeft className="h-4 w-4" />
                                        <span className="sr-only">Halaman sebelumnya</span>
                                    </Button>
                                </Link>
                            ) : (
                                <Button variant="outline" size="sm" disabled className="h-8 w-8 p-0">
                                    <ChevronLeft className="h-4 w-4" />
                                    <span className="sr-only">Halaman sebelumnya</span>
                                </Button>
                            )}

                            {/* Nomor halaman */}
                            {Array.from({ length: outfits.last_page }, (_, i) => i + 1).map((page) => {
                                const isActive = page === outfits.current_page;
                                const isNear =
                                    page === 1 ||
                                    page === outfits.last_page ||
                                    Math.abs(page - outfits.current_page) <= 1;

                                if (!isNear) {
                                    // Tampilkan elipsis satu kali di kiri dan satu kali di kanan
                                    const showLeftEllipsis =
                                        page === outfits.current_page - 2 &&
                                        outfits.current_page - 2 > 1;
                                    const showRightEllipsis =
                                        page === outfits.current_page + 2 &&
                                        outfits.current_page + 2 < outfits.last_page;
                                    if (showLeftEllipsis || showRightEllipsis) {
                                        return (
                                            <span key={page} className="px-1 text-xs text-muted-foreground">
                                                …
                                            </span>
                                        );
                                    }
                                    return null;
                                }

                                const pageUrl = outfits.prev_page_url
                                    ? outfits.prev_page_url.replace(/page=\d+/, `page=${page}`)
                                    : outfits.next_page_url
                                      ? outfits.next_page_url.replace(/page=\d+/, `page=${page}`)
                                      : `/outfits?page=${page}`;

                                return isActive ? (
                                    <Button
                                        key={page}
                                        variant="default"
                                        size="sm"
                                        disabled
                                        className="h-8 w-8 p-0 text-xs"
                                        aria-current="page"
                                    >
                                        {page}
                                    </Button>
                                ) : (
                                    <Link key={page} href={pageUrl} preserveScroll>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="h-8 w-8 p-0 text-xs"
                                        >
                                            {page}
                                        </Button>
                                    </Link>
                                );
                            })}

                            {/* Next */}
                            {outfits.next_page_url ? (
                                <Link
                                    href={outfits.next_page_url}
                                    preserveScroll
                                >
                                    <Button variant="outline" size="sm" className="h-8 w-8 p-0">
                                        <ChevronRight className="h-4 w-4" />
                                        <span className="sr-only">Halaman berikutnya</span>
                                    </Button>
                                </Link>
                            ) : (
                                <Button variant="outline" size="sm" disabled className="h-8 w-8 p-0">
                                    <ChevronRight className="h-4 w-4" />
                                    <span className="sr-only">Halaman berikutnya</span>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>

            <Dialog open={deleteTargetId !== null} onOpenChange={(open) => { if (!open && !isDeleting) setDeleteTargetId(null); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus catatan outfit ini?</DialogTitle>
                        <DialogDescription>
                            Catatan outfit ini akan dihapus dari riwayatmu secara permanen. Tindakan ini tidak dapat dibatalkan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="secondary" onClick={() => setDeleteTargetId(null)} disabled={isDeleting}>
                            Batal
                        </Button>
                        <Button variant="destructive" onClick={handleDeleteConfirm} disabled={isDeleting}>
                            {isDeleting ? 'Menghapus...' : 'Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
