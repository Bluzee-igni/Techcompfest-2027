import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Sparkles,
    History,
    ShieldCheck,
    Layers,
    ArrowRight,
    Info,
} from 'lucide-react';

export default function Dashboard() {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Dashboard',
                    href: '/dashboard',
                },
            ]}
        >
            <Head title="Dashboard" />

            <div className="mx-auto max-w-5xl space-y-6">
                {/* Hero Banner */}
                <div className="rounded-2xl border border-border/80 bg-gradient-to-br from-card via-muted/20 to-primary/5 p-6 sm:p-8">
                    <Badge
                        variant="outline"
                        className="mb-3 border-primary/30 text-primary"
                    >
                        Skin-Aware Fashion Assistant &bull; MVP P0
                    </Badge>
                    <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                        Selamat Datang di Asisten Busana Peka Kulit
                    </h1>
                    <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                        Platform kurasi pakaian cerdas berbasis preferensi
                        kenyamanan dan kondisi cuaca riil BMKG. Temukan
                        kombinasi pakaian yang paling sejuk, lembut, dan minim
                        gesekan untuk mendukung mobilitas Anda seharian.
                    </p>

                    <div className="mt-6 flex flex-wrap gap-3">
                        <Link href="/planner">
                            <Button className="shadow-xs">
                                <Sparkles className="mr-2 h-4 w-4" /> Dapatkan
                                Rekomendasi Hari Ini
                            </Button>
                        </Link>
                        <Link href="/profile/comfort">
                            <Button variant="outline">
                                <ShieldCheck className="mr-2 h-4 w-4" /> Atur
                                Profil Kenyamanan
                            </Button>
                        </Link>
                        <Link href="/materials">
                            <Button variant="ghost">
                                <Layers className="mr-2 h-4 w-4" /> Jelajahi
                                Bahan
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* 4 Core Feature Cards */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card className="flex flex-col justify-between transition-colors hover:border-primary/50">
                        <CardHeader className="pb-3">
                            <div className="mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                <Sparkles className="h-5 w-5" />
                            </div>
                            <CardTitle className="text-base font-semibold">
                                Rekomendasi Busana
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Padu padan busana cerdas berdasarkan prakiraan
                                cuaca 15 wilayah BMKG dan agenda harian.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="pt-0">
                            <Link href="/planner">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="w-full justify-between px-2 text-xs"
                                >
                                    <span>Buka Generator</span>
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>

                    <Card className="flex flex-col justify-between transition-colors hover:border-primary/50">
                        <CardHeader className="pb-3">
                            <div className="mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400">
                                <Layers className="h-5 w-5" />
                            </div>
                            <CardTitle className="text-base font-semibold">
                                Katalog Bahan
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Rincian tekstur, bobot, sirkulasi udara, penanda
                                konflik sumber, dan verifikasi independen.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="pt-0">
                            <Link href="/materials">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="w-full justify-between px-2 text-xs"
                                >
                                    <span>Lihat Bahan</span>
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>

                    <Card className="flex flex-col justify-between transition-colors hover:border-primary/50">
                        <CardHeader className="pb-3">
                            <div className="mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                <ShieldCheck className="h-5 w-5" />
                            </div>
                            <CardTitle className="text-base font-semibold">
                                Profil Kenyamanan
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Atur sensitivitas terhadap panas, bahan kaku,
                                tekstur kasar, atau potongan pakaian.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="pt-0">
                            <Link href="/profile/comfort">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="w-full justify-between px-2 text-xs"
                                >
                                    <span>Ubah Profil</span>
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>

                    <Card className="flex flex-col justify-between transition-colors hover:border-primary/50">
                        <CardHeader className="pb-3">
                            <div className="mb-2 flex h-10 w-10 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600 dark:text-sky-400">
                                <History className="h-5 w-5" />
                            </div>
                            <CardTitle className="text-base font-semibold">
                                Riwayat Busana
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Arsip kombinasi outfit tersimpan beserta catatan
                                cuaca BMKG dan check-in kenyamanan.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="pt-0">
                            <Link href="/outfits">
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="w-full justify-between px-2 text-xs"
                                >
                                    <span>Lihat Arsip</span>
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Button>
                            </Link>
                        </CardContent>
                    </Card>
                </div>

                {/* Transparency Notice */}
                <div className="flex items-start gap-3 rounded-xl border border-border/80 bg-muted/30 p-4 text-xs text-muted-foreground">
                    <Info className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                    <div>
                        <span className="mb-0.5 block font-semibold text-foreground">
                            Prinsip Explainable & Non-Medis:
                        </span>
                        Sistem tidak membuat diagnosa medis apa pun. Seluruh
                        rekomendasi berpijak pada data tekstur, sirkulasi udara,
                        bobot bahan terverifikasi, dan cuaca riil untuk
                        mengoptimalkan kenyamanan berpakaian Anda.
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
