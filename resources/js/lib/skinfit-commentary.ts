import { extractProductMaterials, formatMaterialLabel } from '@/lib/material-links';
import type {
    ComfortProfileSummary,
    ComfortStatus,
    FeedbackReasonTag,
    V2ProductSummary,
} from '@/types/skin-aware';

const ACTIVITY_LABELS: Record<string, string> = {
    casual_outdoor: 'Kasual',
    campus_work: 'Kerja / Kampus',
    indoor_ac: 'Ruangan AC',
    light_exercise: 'Olahraga Ringan',
    formal: 'Formal',
};

const TRIGGER_SUMMARY_PHRASES: Record<string, string> = {
    heat_sensitive: 'mengutamakan kain yang melepas panas',
    rough_texture: 'menghindari serat bertekstur kasar',
    friction_sensitive: 'memilih bahan halus minim gesekan',
    stiff_fabric: 'memilih kain yang jatuh lentur',
    heavy_fabric: 'mengutamakan bobot kain ringan',
};

const SYNTHETIC_FIBERS = new Set([
    'polyester',
    'acrylic',
    'nylon',
    'polyamide',
    'polyurethane',
    'faux leather',
]);

const BREATHABLE_NATURAL_FIBERS = new Set([
    'cotton',
    'linen',
    'rayon',
    'viscose',
    'lyocell',
    'modal',
    'bamboo',
    'silk',
]);

const WARM_OR_TEXTURED_FIBERS = new Set(['wool', 'acrylic']);

const REASON_FEEDBACK_PHRASES: Record<FeedbackReasonTag, string> = {
    heat: 'rasa gerah atau sirkulasi udara yang kurang lega',
    texture: 'tekstur kain yang terasa kurang halus saat bersentuhan',
    friction: 'sensasi gesekan berlebih saat bergerak',
    activity: 'ruang gerak yang kurang leluasa untuk aktivitas tersebut',
    other: 'faktor kenyamanan lain sesuai catatanmu',
};

export interface WeatherContextLike {
    temperature?: number | null;
    humidity?: number | null;
    weather_desc?: string | null;
}

export interface DashboardDailyNoteInput {
    hasProfile: boolean;
    profileSummary?: ComfortProfileSummary | null;
    cityName?: string | null;
    activity: string;
}

export interface DashboardDailyNoteResult {
    title: string;
    body: string;
    tone: 'calm' | 'info' | 'prompt';
}

export interface OutfitCommentaryInput {
    products: V2ProductSummary[];
    evidence?: unknown[];
    profile?: ComfortProfileSummary | null;
    weather?: WeatherContextLike | null;
    cityName?: string | null;
    activity: string;
    isCustomized?: boolean;
}

export interface OutfitCommentaryResult {
    status: 'aligned' | 'caution';
    badge: string;
    headline: string;
    body: string;
}

export interface CheckinResponseInput {
    status: ComfortStatus | string;
    reasonTags?: (FeedbackReasonTag | string)[];
}

export interface CheckinResponseResult {
    tone: 'positive' | 'supportive' | 'neutral';
    message: string;
}

function getActivityLabel(activity: string): string {
    return ACTIVITY_LABELS[activity] ?? activity.replace(/_/g, ' ');
}

export function buildDashboardDailyNote({
    hasProfile,
    profileSummary,
    cityName,
    activity,
}: DashboardDailyNoteInput): DashboardDailyNoteResult {
    if (!hasProfile || !profileSummary) {
        return {
            title: 'Profil belum lengkap',
            body: 'Isi preferensi tekstur dan pemicu nyamannya di Profil agar penyaringan kain lebih selaras dengan kebutuhanmu.',
            tone: 'prompt',
        };
    }

    const triggers = profileSummary.trigger_preferences ?? [];
    const avoided = profileSummary.avoided_materials ?? [];
    const fits = profileSummary.fit_preferences ?? [];
    const activityLabel = getActivityLabel(activity);
    const cityLabel = cityName?.trim() || 'wilayah aktifmu';

    if (triggers.length === 0 && avoided.length === 0) {
        return {
            title: 'Catatan Asisten Hari Ini',
            body: `Tanpa pantangan bahan di ${cityLabel}, SkinFit membuka lebih banyak variasi serat untuk aktivitas ${activityLabel}.`,
            tone: 'info',
        };
    }

    const focusPhrases: string[] = [];
    for (const trig of triggers) {
        const phrase = TRIGGER_SUMMARY_PHRASES[trig];
        if (phrase && !focusPhrases.includes(phrase)) {
            focusPhrases.push(phrase);
        }
        if (focusPhrases.length >= 2) break;
    }

    if (fits.includes('loose') && focusPhrases.length < 2) {
        focusPhrases.push('potongan longgar');
    }

    const focusText =
        focusPhrases.length > 0
            ? focusPhrases.join(' dan ')
            : 'menghindari bahan pantanganmu';

    return {
        title: 'Catatan Asisten Hari Ini',
        body: `Untuk aktivitas ${activityLabel} di ${cityLabel}, SkinFit ${focusText} agar tetap nyaman sepanjang hari.`,
        tone: 'calm',
    };
}

export function evaluateOutfitCommentary({
    products,
    evidence = [],
    profile,
    weather,
    cityName,
    activity,
    isCustomized = false,
}: OutfitCommentaryInput): OutfitCommentaryResult {
    const activityLabel = getActivityLabel(activity);
    const temp = weather?.temperature ?? null;
    const humidity = weather?.humidity ?? null;
    const triggers = profile?.trigger_preferences ?? [];
    const avoidedTerms = (profile?.avoided_materials ?? [])
        .map((m) => m.trim().toLowerCase())
        .filter(Boolean);

    const isHeatSensitive =
        triggers.includes('heat_sensitive') || profile?.breathability_preference === 'high';
    const isTextureOrStiffSensitive =
        triggers.includes('rough_texture') || triggers.includes('stiff_fabric');
    const isWarmOrHumid =
        (temp !== null && temp >= 30) || (humidity !== null && humidity >= 75);

    for (const prod of products) {
        const mats = extractProductMaterials(evidence, prod.product_id);
        const lowerMats = mats.map((m) => m.toLowerCase());

        if (mats.length === 0) {
            continue;
        }

        // 1. Direct avoided_materials check
        const matchedAvoided = mats.find((m) => {
            const lower = m.toLowerCase();
            return avoidedTerms.some(
                (av) => lower.includes(av) || av.includes(lower),
            );
        });
        if (matchedAvoided) {
            return {
                status: 'caution',
                badge: 'Catatan Bahan & Cuaca',
                headline: 'Ada bahan yang masuk daftar pantanganmu',
                body: `Catatan kecil: ${prod.product_name} memakai ${formatMaterialLabel(matchedAvoided)} yang tercatat di daftar bahan yang ingin kamu hindari. Tetap boleh kamu pilih—terutama jika tidak menyentuh kulit langsung—atau tukar ke katun dan rayon.`,
            };
        }

        // 2. Synthetic dominant fibers in warm/humid or high-breathability scenarios
        const syntheticMat = mats.find((m) => SYNTHETIC_FIBERS.has(m.toLowerCase()));
        const hasNaturalBalance = lowerMats.some((m) =>
            BREATHABLE_NATURAL_FIBERS.has(m),
        );
        if (
            syntheticMat &&
            !hasNaturalBalance &&
            (isWarmOrHumid ||
                activity === 'light_exercise' ||
                (activity === 'casual_outdoor' && isHeatSensitive) ||
                (isHeatSensitive && activity !== 'indoor_ac'))
        ) {
            const weatherDetail =
                temp !== null
                    ? `${Math.round(temp)}°C${humidity != null ? ` (${Math.round(humidity)}% RH)` : ''}`
                    : activityLabel;
            return {
                status: 'caution',
                badge: 'Catatan Bahan & Cuaca',
                headline: 'Serat sintetis terasa lebih hangat',
                body: `${prod.product_name} memakai ${formatMaterialLabel(syntheticMat)} yang cenderung kurang lega di kondisi ${weatherDetail}. Tetap boleh kamu pilih—terutama untuk ruangan ber-AC—atau coba tukar ke katun dan rayon.`,
            };
        }

        // 3. Textured/warm fibers when sensitive to texture/stiffness
        const texturedMat = mats.find((m) =>
            WARM_OR_TEXTURED_FIBERS.has(m.toLowerCase()),
        );
        if (texturedMat && isTextureOrStiffSensitive) {
            return {
                status: 'caution',
                badge: 'Catatan Bahan & Cuaca',
                headline: 'Perhatikan tekstur permukaan kain',
                body: `${prod.product_name} mengandung ${formatMaterialLabel(texturedMat)} yang terkadang terasa bertekstur. Tetap nyaman bila dipadukan dengan lapisan dalam lembut, atau coba tukar ke katun halus maupun lyocell.`,
            };
        }

        // 4. Outer layer on very hot outdoor conditions
        const normCategory = prod.category.toLowerCase();
        if (
            (normCategory === 'outer' || normCategory === 'outerwear') &&
            temp !== null &&
            temp >= 31 &&
            activity !== 'indoor_ac'
        ) {
            return {
                status: 'caution',
                badge: 'Catatan Bahan & Cuaca',
                headline: 'Luaran tambahan di cuaca terik',
                body: `Cuaca sekitar ${Math.round(temp)}°C cukup hangat untuk memakai ${prod.product_name}. Tetap pas bila kamu beraktivitas di ruangan ber-AC, atau lepas luaran saat berada di luar ruangan.`,
            };
        }
    }

    const locationDetail = cityName?.trim()
        ? temp !== null
            ? `di ${cityName.trim()} (${Math.round(temp)}°C)`
            : `di ${cityName.trim()}`
        : temp !== null
          ? `di suhu ${Math.round(temp)}°C`
          : 'untuk cuaca hari ini';

    if (isCustomized) {
        return {
            status: 'aligned',
            badge: 'Padu Padan Pas',
            headline: 'Padu padan pilihanmu tetap selaras',
            body: `Kombinasi pilihan ini tetap selaras dengan preferensimu serta nyaman untuk aktivitas ${activityLabel} ${locationDetail}.`,
        };
    }

    return {
        status: 'aligned',
        badge: 'Selaras dengan Profil',
        headline: 'Pilihan bahan dan potongan mendukung kenyamanan',
        body: `Komposisi kain dan potongan kombinasi ini sesuai preferensi nyamannya serta cocok untuk aktivitas ${activityLabel} ${locationDetail}.`,
    };
}

export function buildCheckinResponse({
    status,
    reasonTags = [],
}: CheckinResponseInput): CheckinResponseResult {
    if (status === 'comfortable') {
        return {
            tone: 'positive',
            message:
                'Senang mendengarnya! Kombinasi nyaman ini tersimpan di riwayat sebagai referensi pribadimu untuk cuaca dan aktivitas serupa.',
        };
    }

    if (status === 'not_worn') {
        return {
            tone: 'neutral',
            message:
                'Oke, rencana yang berubah atau tidak jadi dipakai dicatat rapi di riwayat tanpa memengaruhi profil kenyamanan maupun preferensi bahanmu.',
        };
    }

    const mappedReasons = reasonTags
        .map((tag) => REASON_FEEDBACK_PHRASES[tag as FeedbackReasonTag])
        .filter(Boolean);

    const detailPhrase =
        mappedReasons.length > 0
            ? ` terutama terkait ${mappedReasons.join(', ')}`
            : '';

    return {
        tone: 'supportive',
        message: `Terima kasih sudah mencatat pengalamanmu${detailPhrase}. Catatan ini disimpan untuk refleksimu tanpa mengubah profil utama secara otomatis—kamu bisa menyesuaikan preferensi kapan saja di menu Profil Kenyamanan.`,
    };
}
