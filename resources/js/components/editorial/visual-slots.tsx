import { LazyImage } from '@/components/ux/LazyImage';
import { cn } from '@/lib/utils';

type SlotProps = {
    className?: string;
};

/**
 * Drop-in hero illustration slot.
 * Replace fallback by placing final asset at: public/images/hero-showcase.webp
 */
export function HeroVisualSlot({ className }: SlotProps) {
    return (
        <div
            className={cn(
                'editorial-card-elevation overflow-hidden rounded-3xl border border-[#E6E1D6] bg-white',
                className,
            )}
        >
            <LazyImage
                src="/images/hero-showcase.webp"
                alt="Pratinjau kombinasi busana katun dan linen lembut"
                aspectClass="aspect-[5/4] min-h-[340px] sm:min-h-[420px] lg:min-h-[500px] xl:min-h-[540px]"
                priority
                className="rounded-3xl bg-white"
                fallback={
                    <div
                        className="flex h-full w-full items-center justify-center bg-[#FFFFFF]"
                        aria-hidden="true"
                    />
                }
            />
        </div>
    );
}

/**
 * Drop-in auth editorial showcase slot.
 * Replace fallback by placing final asset at: public/images/auth-showcase.webp
 */
export function AuthVisualSlot({ className }: SlotProps) {
    return (
        <div
            className={cn(
                'editorial-card-elevation overflow-hidden rounded-3xl border border-[#E6E1D6] bg-[#FFFEFA]',
                className,
            )}
        >
            <LazyImage
                src="/images/auth-showcase.webp"
                alt="Ilustrasi tekstil lembut dan kombinasi pakaian nyaman"
                aspectClass="aspect-[4/3]"
                priority
                className="rounded-3xl bg-[#FFFEFA]"
                fallback={
                    <div
                        className="flex h-full w-full items-center justify-center bg-[#FFFEFA]"
                        aria-hidden="true"
                    />
                }
            />
        </div>
    );
}

type RecommendationVariant = 'linen' | 'poplin' | 'tencel';

const variantVisualMeta: Record<
    RecommendationVariant,
    { src: string; alt: string }
> = {
    linen: {
        src: '/images/rec-linen.webp',
        alt: 'Ilustrasi kombinasi Linen Relaxed Set berwarna krem alami',
    },
    poplin: {
        src: '/images/rec-poplin.webp',
        alt: 'Ilustrasi kombinasi Poplin Breeze Dress bernuansa biru lembut',
    },
    tencel: {
        src: '/images/rec-tencel.webp',
        alt: 'Ilustrasi kombinasi Tencel Fluid Layers dengan serat lembut',
    },
};

/**
 * Drop-in recommendation preview slot.
 * Replace fallback by placing final asset at: public/images/rec-{variant}.webp
 */
export function RecommendationVisualSlot({
    variant,
    className,
}: {
    variant: RecommendationVariant;
    className?: string;
}) {
    const meta = variantVisualMeta[variant];

    return (
        <LazyImage
            src={meta.src}
            alt={meta.alt}
            aspectClass="aspect-[4/3]"
            className={cn(
                'rounded-2xl border border-[#E6E1D6]/70 bg-[#FFFEFA]',
                className,
            )}
            fallback={
                <div
                    className="h-full w-full bg-[#FFFEFA]"
                    aria-hidden="true"
                />
            }
        />
    );
}
