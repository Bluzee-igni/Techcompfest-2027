import {
    AlertCircle,
    CheckCircle2,
    ChevronDown,
    CloudSun,
    Info,
    Wind,
} from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useState } from 'react';
import { RecommendationVisualSlot } from '@/components/editorial/visual-slots';
import { OdometerNumber } from '@/components/ux/OdometerNumber';
import { ViewportRevealSlot } from '@/components/ux/ViewportRevealSlot';
import { BRAND_CONFIG } from '@/config/brand';
import { cn } from '@/lib/utils';

type RecommendationExample = {
    id: string;
    variant: 'linen' | 'poplin' | 'tencel';
    status: 'Cocok' | 'Sebagian Cocok';
    title: string;
    combination: string;
    reasonPrefix: string;
    humidityPct?: number;
    reasonSuffix?: string;
    attributes: string;
    breathability: string;
    friction: string;
};

const EXAMPLES: RecommendationExample[] = [
    {
        id: 'linen-relaxed',
        variant: 'linen',
        status: 'Cocok',
        title: 'Linen Relaxed Set',
        combination: 'Kemeja Linen Alami • Celana Katun Potongan Relaxed',
        reasonPrefix:
            'Serat linen berongga membantu pelepasan panas tubuh di kelembapan ',
        humidityPct: 68,
        reasonSuffix: ', sementara potongan longgar mengurangi gesekan.',
        attributes: '100% Linen • Ringan • Relaxed fit',
        breathability:
            'Tinggi — serat flax berongga mempercepat pelepasan uap lembap.',
        friction:
            'Rendah — siluet relaxed mengurangi tempelan kain saat berkeringat.',
    },
    {
        id: 'poplin-breeze',
        variant: 'poplin',
        status: 'Cocok',
        title: 'Poplin Breeze Dress',
        combination: 'Gaun Kemeja Katun Poplin Organik • Lengan Longgar',
        reasonPrefix:
            'Tenunan katun poplin terasa halus di kulit dan tidak kaku saat bergerak sepanjang aktivitas kerja atau kampus.',
        attributes: 'Katun Organik • Halus • Loose fit',
        breathability:
            'Baik — anyaman tipis menjaga suhu permukaan kulit tetap sejuk.',
        friction: 'Minimal — benang sisir halus meminimalkan gesekan berulang.',
    },
    {
        id: 'tencel-fluid',
        variant: 'tencel',
        status: 'Sebagian Cocok',
        title: 'Tencel Fluid Layers',
        combination: 'Atasan Rajut Tencel Lyocell • Celana Lebar Katun',
        reasonPrefix:
            'Permukaan serat sangat licin dan lembut, namun ketebalan rajut lebih cocok untuk ruangan ber-AC dibanding luar ruangan terik.',
        attributes: 'Tencel Lyocell • Sedang • Relaxed fit',
        breathability:
            'Tinggi pada lapisan dasar; sedang bila dipakai di terik luar ruang.',
        friction:
            'Sangat rendah — permukaan lyocell licin dan ramah lipatan kulit.',
    },
];

export default function RecommendationShowcase() {
    const shouldReduceMotion = useReducedMotion();
    const [expandedIds, setExpandedIds] = useState<Record<string, boolean>>({});

    const toggleDetails = (id: string) => {
        setExpandedIds((prev) => ({
            ...prev,
            [id]: !prev[id],
        }));
    };

    const containerVariants = {
        hidden: { opacity: 0 },
        visible: {
            opacity: 1,
            transition: {
                staggerChildren: shouldReduceMotion ? 0 : 0.1,
            },
        },
    };

    const itemVariants = {
        hidden: { opacity: 0, y: shouldReduceMotion ? 0 : 18 },
        visible: {
            opacity: 1,
            y: 0,
            transition: {
                duration: shouldReduceMotion ? 0.05 : 0.48,
                ease: [0.22, 1, 0.36, 1] as const,
            },
        },
    };

    return (
        <section
            id="fitur"
            className="flex min-h-[85svh] scroll-mt-24 items-center border-t border-[#E6E1D6] bg-[#F4F0E7] py-24 lg:py-32"
        >
            <div className="mx-auto w-full max-w-[1440px] px-6 sm:px-10 lg:px-14 xl:px-20">
                <div className="flex flex-col justify-between gap-6 md:flex-row md:items-end">
                    <div className="max-w-3xl">
                        <h2 className="font-editorial-serif text-[clamp(2rem,2.75vw,2.85rem)] leading-[1.12] font-semibold tracking-tight text-balance text-[#1B2436]">
                            Contoh Rekomendasi yang Dapat Dijelaskan
                        </h2>
                        <p className="mt-4 text-base leading-relaxed text-[#5B6577] lg:text-lg">
                            Lihat bagaimana kami memadukan preferensi kenyamanan
                            dengan kondisi cuaca Jakarta Selatan (
                            <span className="font-semibold text-[#1B2436]">
                                <OdometerNumber value={29} suffix="°C" />
                            </span>
                            , Cerah Berawan).
                        </p>
                    </div>

                    <div className="inline-flex w-fit items-center gap-2 rounded-full border border-[#E6E1D6] bg-white px-4 py-2 text-xs font-medium text-[#1B2436] shadow-xs">
                        <CloudSun
                            className="size-3.5 text-[#5B6577]"
                            aria-hidden="true"
                        />
                        <span>{BRAND_CONFIG.attributionText}</span>
                    </div>
                </div>

                {/* Keep mobile cards at 84vw so the next card peeks ~15% to signal horizontal scrolling. */}
                <motion.div
                    variants={containerVariants}
                    initial="hidden"
                    whileInView="visible"
                    viewport={{ once: true, amount: 0.22 }}
                    className="no-scrollbar -mx-6 mt-12 flex snap-x snap-mandatory gap-5 overflow-x-auto px-6 pb-4 sm:-mx-10 sm:px-10 md:mx-0 md:grid md:grid-cols-3 md:gap-6 md:overflow-visible md:px-0 md:pb-0 lg:gap-8"
                >
                    {EXAMPLES.map((item, idx) => {
                        const isCompatible = item.status === 'Cocok';
                        const isExpanded = Boolean(expandedIds[item.id]);

                        return (
                            <motion.article
                                key={item.id}
                                variants={itemVariants}
                                className="editorial-card-elevation editorial-card-elevation-hover flex w-[84vw] max-w-[360px] shrink-0 snap-start flex-col justify-between rounded-3xl border border-[#E6E1D6] bg-white p-6 transition-shadow duration-300 md:w-auto md:max-w-none lg:p-7"
                            >
                                <div>
                                    <ViewportRevealSlot
                                        delayMs={180 + idx * 45}
                                        skeletonClassName="rounded-2xl"
                                    >
                                        <RecommendationVisualSlot
                                            variant={item.variant}
                                        />
                                    </ViewportRevealSlot>

                                    <div className="mt-6 flex items-center justify-between gap-2">
                                        <span
                                            className={cn(
                                                'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold',
                                                isCompatible
                                                    ? 'border-[#CBE5D4] bg-[#ECF6EF] text-[#1E5B3A]'
                                                    : 'border-[#EED8AE] bg-[#FDF5E6] text-[#7A5114]',
                                            )}
                                        >
                                            {isCompatible ? (
                                                <CheckCircle2
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                            ) : (
                                                <AlertCircle
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                            )}
                                            {item.status}
                                        </span>
                                    </div>

                                    <h3 className="font-editorial-serif mt-3.5 text-xl font-semibold text-[#1B2436] lg:text-2xl">
                                        {item.title}
                                    </h3>
                                    <p className="mt-1 text-xs font-medium text-[#5B6577]">
                                        {item.combination}
                                    </p>

                                    <p className="mt-3.5 text-sm leading-relaxed text-[#5B6577]">
                                        {item.reasonPrefix}
                                        {item.humidityPct !== undefined && (
                                            <span className="font-semibold text-[#1B2436]">
                                                <OdometerNumber
                                                    value={item.humidityPct}
                                                    suffix="%"
                                                />
                                            </span>
                                        )}
                                        {item.reasonSuffix}
                                    </p>
                                </div>

                                <div className="mt-6 border-t border-[#E6E1D6] pt-4">
                                    <p className="text-xs leading-relaxed text-[#5B6577]">
                                        <span className="font-semibold text-[#1B2436]">
                                            Atribut:
                                        </span>{' '}
                                        {item.attributes}
                                    </p>

                                    <button
                                        type="button"
                                        aria-expanded={isExpanded}
                                        onClick={() => toggleDetails(item.id)}
                                        className="mt-3 inline-flex min-h-9 items-center gap-1.5 text-xs font-semibold text-[#1B2436] underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-[#1B2436] focus-visible:outline-none"
                                    >
                                        <span>
                                            {isExpanded
                                                ? 'Tutup detail bahan'
                                                : 'Lihat detail bahan'}
                                        </span>
                                        <ChevronDown
                                            className={cn(
                                                'size-3.5 transition-transform duration-200',
                                                isExpanded && 'rotate-180',
                                            )}
                                            aria-hidden="true"
                                        />
                                    </button>

                                    <AnimatePresence initial={false}>
                                        {isExpanded && (
                                            <motion.div
                                                initial={{
                                                    opacity: 0,
                                                    height: 0,
                                                }}
                                                animate={{
                                                    opacity: 1,
                                                    height: 'auto',
                                                }}
                                                exit={{ opacity: 0, height: 0 }}
                                                transition={{
                                                    duration: shouldReduceMotion
                                                        ? 0.05
                                                        : 0.22,
                                                    ease: 'easeOut',
                                                }}
                                                className="overflow-hidden"
                                            >
                                                <div className="mt-3 space-y-2 rounded-2xl border border-[#E6E1D6] bg-[#FFFEFA] p-3.5 text-xs leading-relaxed text-[#5B6577]">
                                                    <p className="flex items-start gap-2">
                                                        <Wind
                                                            className="mt-0.5 size-3.5 shrink-0 text-[#1E5B3A]"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            <strong className="text-[#1B2436]">
                                                                Sirkulasi udara:
                                                            </strong>{' '}
                                                            {item.breathability}
                                                        </span>
                                                    </p>
                                                    <p className="flex items-start gap-2">
                                                        <Info
                                                            className="mt-0.5 size-3.5 shrink-0 text-[#244B73]"
                                                            aria-hidden="true"
                                                        />
                                                        <span>
                                                            <strong className="text-[#1B2436]">
                                                                Potensi gesekan:
                                                            </strong>{' '}
                                                            {item.friction}
                                                        </span>
                                                    </p>
                                                </div>
                                            </motion.div>
                                        )}
                                    </AnimatePresence>
                                </div>
                            </motion.article>
                        );
                    })}
                </motion.div>
            </div>
        </section>
    );
}
