import React from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { ShieldCheck, RotateCcw, Save, Sparkles, Info } from 'lucide-react';
import { ComfortProfile, TriggerPreference, FitPreference } from '@/types/skin-aware';

interface Props {
    profile: ComfortProfile | null;
}

export default function ComfortProfileEdit({ profile }: Props) {
    const { data, setData, put, processing, errors, recentlySuccessful } = useForm({
        trigger_preferences: (profile?.trigger_preferences ?? []) as TriggerPreference[],
        other_trigger_note: profile?.other_trigger_note ?? '',
        fit_preferences: (profile?.fit_preferences ?? ['loose', 'breathable_cut']) as FitPreference[],
        notes: profile?.notes ?? '',
    });

    const triggerOptions: { id: TriggerPreference; title: string; desc: string }[] = [
        {
            id: 'heat_sensitive',
            title: 'Peka Suhu Hangat / Gerah',
            desc: 'Cenderung mudah gerah, mengutamakan kain dengan sirkulasi udara tinggi dan bobot ringan.',
        },
        {
            id: 'rough_texture',
            title: 'Sensitif Tekstur Kasar',
            desc: 'Kurang nyaman dengan jalinan kain berserat kasar atau wol berbulu tebal di kulit.',
        },
        {
            id: 'friction_sensitive',
            title: 'Sensitif Gesekan Pakaian',
            desc: 'Menghindari pakaian yang terlalu menekan atau bergesekan kuat saat tubuh banyak bergerak.',
        },
        {
            id: 'stiff_fabric',
            title: 'Sensitif Bahan Kaku',
            desc: 'Lebih menyukai bahan yang jatuh lemas mengikuti tubuh dibanding kain kaku berstruktur.',
        },
        {
            id: 'heavy_fabric',
            title: 'Sensitif Bobot Berat',
            desc: 'Menghindari kain berbobot tebal yang membebani bahu dan tubuh saat beraktivitas seharian.',
        },
        {
            id: 'other',
            title: 'Preferensi Khusus Lainnya',
            desc: 'Catatan personal tambahan mengenai kebiasaan atau preferensi busana Anda.',
        },
    ];

    const fitOptions: { id: FitPreference; title: string; desc: string }[] = [
        {
            id: 'loose',
            title: 'Potongan Longgar (Loose Fit)',
            desc: 'Memberi ruang sirkulasi udara luas antara kain dan kulit.',
        },
        {
            id: 'regular',
            title: 'Potongan Standar (Regular Fit)',
            desc: 'Siluet pas tanpa terlalu ketat maupun terlalu longgar.',
        },
        {
            id: 'breathable_cut',
            title: 'Pola Sirkulasi Udara Baik',
            desc: 'Bukaan leher atau lengan yang mendukung pertukaran hawa alami.',
        },
        {
            id: 'minimal_seams',
            title: 'Jahitan Halus / Minimal',
            desc: 'Mengurangi gesekan keliman jahitan tebal di area persendian.',
        },
    ];

    const toggleTrigger = (id: TriggerPreference) => {
        if (data.trigger_preferences.includes(id)) {
            setData(
                'trigger_preferences',
                data.trigger_preferences.filter((item) => item !== id)
            );
        } else {
            setData('trigger_preferences', [...data.trigger_preferences, id]);
        }
    };

    const toggleFit = (id: FitPreference) => {
        if (data.fit_preferences.includes(id)) {
            setData(
                'fit_preferences',
                data.fit_preferences.filter((item) => item !== id)
            );
        } else {
            setData('fit_preferences', [...data.fit_preferences, id]);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/profile/comfort');
    };

    const handleReset = () => {
        if (confirm('Apakah Anda yakin ingin mereset seluruh preferensi kenyamanan ini?')) {
            router.delete('/profile/comfort');
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Profil Kenyamanan', href: '/comfort-profile' },
            ]}
        >
            <Head title="Profil Kenyamanan Berpakaian" />

            <div className="max-w-4xl mx-auto space-y-6">
                <div>
                    <div className="flex items-center gap-2 mb-1">
                        <Badge variant="outline" className="text-primary border-primary/30">
                            F1: Preferensi Kenyamanan Pribadi
                        </Badge>
                    </div>
                    <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">
                        Profil Preferensi Kenyamanan
                    </h1>
                    <p className="text-sm text-muted-foreground mt-1 max-w-2xl">
                        Atur pemicu kenyamanan dan potongan busana favorit Anda. Sistem menggunakan data ini secara transparan untuk menyaring rekomendasi pakaian harian yang paling nyaman.
                    </p>
                </div>

                <div className="rounded-xl border border-sky-200 dark:border-sky-900 bg-sky-50/60 dark:bg-sky-950/20 p-4 text-xs text-sky-900 dark:text-sky-200 flex items-start gap-3">
                    <Info className="h-5 w-5 text-sky-600 dark:text-sky-400 shrink-0 mt-0.5" />
                    <div>
                        <span className="font-semibold block mb-0.5">Prinsip Keselamatan & Transparansi:</span>
                        Aplikasi ini murni asisten rekomendasi preferensi berpakaian (non-medis). Seluruh pertimbangan bahan dijelaskan secara terbuka dan data profil Anda sepenuhnya berada di bawah kendali Anda.
                    </div>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Trigger Preferences Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg flex items-center gap-2">
                                <ShieldCheck className="h-5 w-5 text-primary" /> Pemicu Kenyamanan Kulit & Kain
                            </CardTitle>
                            <CardDescription>
                                Pilih kondisi atau karakter bahan pakaian yang biasanya membuat Anda merasa kurang nyaman saat beraktivitas:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid sm:grid-cols-2 gap-3">
                                {triggerOptions.map((opt) => {
                                    const isChecked = data.trigger_preferences.includes(opt.id);
                                    return (
                                        <div
                                            key={opt.id}
                                            onClick={() => toggleTrigger(opt.id)}
                                            className={`rounded-xl border p-3.5 transition-all cursor-pointer flex items-start gap-3 ${
                                                isChecked
                                                    ? 'border-primary bg-primary/5 shadow-xs'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <Checkbox
                                                checked={isChecked}
                                                onCheckedChange={() => toggleTrigger(opt.id)}
                                                className="mt-0.5"
                                            />
                                            <div>
                                                <Label className="font-semibold text-sm cursor-pointer text-foreground block">
                                                    {opt.title}
                                                </Label>
                                                <p className="text-xs text-muted-foreground mt-0.5 leading-relaxed">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            {data.trigger_preferences.includes('other') && (
                                <div className="pt-2">
                                    <Label htmlFor="other_trigger_note" className="text-xs font-medium">
                                        Catatan Pemicu Khusus:
                                    </Label>
                                    <Input
                                        id="other_trigger_note"
                                        value={data.other_trigger_note}
                                        onChange={(e) => setData('other_trigger_note', e.target.value)}
                                        placeholder="Contoh: Mudah gatal saat memakai label pakaian berbahan plastik keras"
                                        className="mt-1"
                                    />
                                    {errors.other_trigger_note && (
                                        <p className="text-xs text-destructive mt-1">{errors.other_trigger_note}</p>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Fit Preferences Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg flex items-center gap-2">
                                <Sparkles className="h-5 w-5 text-primary" /> Preferensi Potongan & Siluet Busana
                            </CardTitle>
                            <CardDescription>
                                Tentukan gaya potongan pakaian yang paling mendukung sirkulasi udara dan kebebasan gerak Anda:
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid sm:grid-cols-2 gap-3">
                                {fitOptions.map((opt) => {
                                    const isChecked = data.fit_preferences.includes(opt.id);
                                    return (
                                        <div
                                            key={opt.id}
                                            onClick={() => toggleFit(opt.id)}
                                            className={`rounded-xl border p-3.5 transition-all cursor-pointer flex items-start gap-3 ${
                                                isChecked
                                                    ? 'border-primary bg-primary/5 shadow-xs'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <Checkbox
                                                checked={isChecked}
                                                onCheckedChange={() => toggleFit(opt.id)}
                                                className="mt-0.5"
                                            />
                                            <div>
                                                <Label className="font-semibold text-sm cursor-pointer text-foreground block">
                                                    {opt.title}
                                                </Label>
                                                <p className="text-xs text-muted-foreground mt-0.5 leading-relaxed">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Additional Notes Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Catatan Tambahan Pengalaman Berpakaian</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <textarea
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                rows={3}
                                placeholder="Tuliskan pengalaman atau preferensi kenyamanan tambahan Anda (misalnya lebih menyukai kain katun organik untuk cuaca panas)..."
                                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:outline-hidden focus-visible:ring-1 focus-visible:ring-ring"
                            />
                            {errors.notes && <p className="text-xs text-destructive mt-1">{errors.notes}</p>}
                        </CardContent>
                    </Card>

                    {/* Action Buttons */}
                    <div className="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
                        {profile?.id && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handleReset}
                                className="w-full sm:w-auto text-muted-foreground hover:text-destructive"
                            >
                                <RotateCcw className="h-4 w-4 mr-2" /> Reset Profil Kenyamanan
                            </Button>
                        )}

                        <div className="flex items-center gap-3 w-full sm:w-auto sm:ml-auto">
                            {recentlySuccessful && (
                                <span className="text-xs text-emerald-600 font-medium">
                                    Berhasil disimpan!
                                </span>
                            )}
                            <Button type="submit" disabled={processing} className="w-full sm:w-auto">
                                <Save className="h-4 w-4 mr-2" /> Simpan Preferensi Kenyamanan
                            </Button>
                        </div>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
