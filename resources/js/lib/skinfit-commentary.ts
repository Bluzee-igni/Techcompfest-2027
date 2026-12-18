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
    heat_sensitive: 'mengutamakan kain yang mudah melepas panas',
    rough_texture: 'menghindari serat bertekstur kasar',
    friction_sensitive: 'mengutamakan bahan halus agar gesekan minimal',
    stiff_fabric: 'memilih bahan yang lentur dan tidak kaku',
    heavy_fabric: 'mengutamakan bobot kain yang ringan',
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
    weather?: WeatherContextLike | null;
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
    activity: string;
    missingData?: unknown[];
    isCustomized?: boolean;
}

export interface OutfitCommentaryResult {
    status: 'aligned' | 'caution' | 'incomplete';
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

function formatWeatherPhrase(
    weather?: WeatherContextLike | null,
    cityName?: string | null,
): string {
    if (!weather || (weather.temperature == null && weather.humidity == null && !weather.weather_desc)) {
        return cityName ? `di ${cityName}` : 'sesuai cuaca setempat';
    }

    const parts: string[] = [];
    if (weather.temperature != null) {
        parts.push(`${Math.round(weather.temperature)}°C`);
    }
    if (weather.humidity != null) {
        parts.push(`kelembapan ${Math.round(weather.humidity)}% RH`);
    }
    if (weather.weather_desc) {
        parts.push(weather.weather_desc.toLowerCase());
    }

    const locationPrefix = cityName ? `di ${cityName} (` : 'saat cuaca ';
    const locationSuffix = cityName ? ')' : '';
    return `${locationPrefix}${parts.join(', ')}${locationSuffix}`;
}

export function buildDashboardDailyNote({
    hasProfile,
    profileSummary,
    weather,
    cityName,
    activity,
}: DashboardDailyNoteInput): DashboardDailyNoteResult {
    if (!hasProfile || !profileSummary) {
        return {
            title: 'Lengkapi Preferensi Kenyamananmu',
            body: 'Isi preferensi tekstur, potongan, dan pemicu kenyamanan di Profil agar catatan bahan serta penyaringan outfit lebih selaras dengan kebutuhanmu.',
            tone: 'prompt',
        };
    }

    const triggers = profileSummary.trigger_preferences ?? [];
    const avoided = profileSummary.avoided_materials ?? [];
    const fits = profileSummary.fit_preferences ?? [];
    const activityLabel = getActivityLabel(activity);
    const weatherPhrase = formatWeatherPhrase(weather, cityName);

    if (triggers.length === 0 && avoided.length === 0) {
        return {
            title: 'Catatan Asisten Hari Ini',
            body: `Karena belum ada pantangan bahan khusus pada profilmu, SkinFit membuka lebih banyak variasi serat dan potongan untuk aktivitas ${activityLabel} ${weatherPhrase}.`,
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
        focusPhrases.push('memilih potongan yang longgar agar sirkulasi tetap lega');
    }

    const focusText =
        focusPhrases.length > 0
            ? focusPhrases.join(' dan ')
            : 'menghindari bahan yang kurang nyaman bagimu';

    const temp = weather?.temperature ?? null;
    const humidity = weather?.humidity ?? null;
    const tempHint =
        activity === 'indoor_ac'
            ? 'Untuk aktivitas di ruangan ber-AC, lapisan yang lembut membantu menjaga rasa nyaman sepanjang hari.'
            : temp !== null && (temp >= 30 || (humidity !== null && humidity >= 75))
              ? 'Cuaca terasa hangat atau lembap, sehingga serat bernapas baik membantu menjaga rasa segar.'
              : 'Kombinasi disusun agar terasa nyaman dipakai beraktivitas.';

    return {
        title: 'Catatan Asisten Hari Ini',
        body: `Untuk aktivitas ${activityLabel} ${weatherPhrase}, SkinFit ${focusText}. ${tempHint}`,
        tone: 'calm',
    };
}

export function evaluateOutfitCommentary({
    products,
    evidence = [],
    profile,
    weather,
    activity,
    missingData = [],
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

    const productsWithoutMaterials: string[] = [];

    for (const prod of products) {
        const mats = extractProductMaterials(evidence, prod.product_id);
        const lowerMats = mats.map((m) => m.toLowerCase());

        if (mats.length === 0) {
            productsWithoutMaterials.push(prod.product_name);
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
                badge: 'Perlu Diperhatikan',
                headline: 'Ada bahan yang masuk daftar pantanganmu',
                body: `Catatan kecil: ${prod.product_name} mengandung ${formatMaterialLabel(matchedAvoided)} yang tercatat di daftar bahan yang ingin kamu hindari. Tetap boleh kamu pilih—terutama jika lapisan luarnya tidak menyentuh kulit—atau coba tukar ke serat seperti katun atau rayon.`,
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
                badge: 'Perlu Diperhatikan',
                headline: 'Serat sintetis bisa terasa lebih hangat',
                body: `Catatan kecil: ${prod.product_name} memakai ${formatMaterialLabel(syntheticMat)} yang cenderung kurang lega di kondisi ${weatherDetail}. Tetap boleh kamu pilih—terutama jika banyak beraktivitas di ruangan ber-AC—atau coba tukar ke serat yang lebih adem seperti katun atau rayon.`,
            };
        }

        // 3. Textured/warm fibers when sensitive to texture/stiffness
        const texturedMat = mats.find((m) =>
            WARM_OR_TEXTURED_FIBERS.has(m.toLowerCase()),
        );
        if (texturedMat && isTextureOrStiffSensitive) {
            return {
                status: 'caution',
                badge: 'Perlu Diperhatikan',
                headline: 'Periksa kelembutan permukaan serat',
                body: `Catatan kecil: ${prod.product_name} memiliki komponen ${formatMaterialLabel(texturedMat)} yang terkadang terasa bertekstur di kulit. Tetap bisa dipadukan bila bagian dalamnya berlapis lembut, atau coba ganti ke katun halus maupun lyocell.`,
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
                badge: 'Perlu Diperhatikan',
                headline: 'Luaran tambahan di suhu cukup terik',
                body: `Catatan kecil: kondisi sekitar ${Math.round(temp)}°C cukup hangat untuk memakai luaran (${prod.product_name}). Tetap nyaman bila kamu sering berpindah ke ruangan ber-AC, atau lepas slot luaran saat beraktivitas di luar.`,
            };
        }
    }

    // 5. Incomplete material disclosure check
    const hasMissingNotice = Array.isArray(missingData) && missingData.length > 0;
    if (productsWithoutMaterials.length > 0 || hasMissingNotice) {
        return {
            status: 'incomplete',
            badge: 'Info Label Terbatas',
            headline: 'Sebagian detail serat pada label belum lengkap',
            body: 'Sebagian informasi bahan dari produk di kombinasi ini belum tercatat penuh pada label sumber. Disarankan melihat detail produk sebelum memutuskan, atau memilih item yang rincian bahannya sudah lengkap.',
        };
    }

    // 6. Aligned
    const weatherText =
        temp !== null
            ? `di suhu ${Math.round(temp)}°C`
            : 'di cuaca hari ini';

    if (isCustomized) {
        return {
            status: 'aligned',
            badge: 'Padu Padan Selaras',
            headline: 'Padu padan pilihanmu tetap selaras',
            body: `Padu padanmu tetap selaras — kombinasi ini bebas dari bahan yang ingin kamu hindari dan terasa cocok untuk aktivitas ${activityLabel} ${weatherText}.`,
        };
    }

    return {
        status: 'aligned',
        badge: 'Selaras Hari Ini',
        headline: 'Pilihan bahan pas untuk aktivitasmu',
        body: `Pilihan pas untuk hari ini — komposisi kainnya mendukung preferensi kenyamananmu dan sesuai untuk aktivitas ${activityLabel} ${weatherText}.`,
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
