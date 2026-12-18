export type TriggerPreference =
    | 'heat_sensitive'
    | 'rough_texture'
    | 'friction_sensitive'
    | 'stiff_fabric'
    | 'heavy_fabric'
    | 'other';

export type FitPreference =
    | 'loose'
    | 'regular'
    | 'breathable_cut'
    | 'minimal_seams';

export type GarmentCategory = 'top' | 'bottom' | 'outerwear' | 'one_piece';

export type V2ProductCategory = 'top' | 'bottom' | 'outer' | 'one_piece';

export type V2OutfitType =
    | 'top_bottom'
    | 'top_bottom_outer'
    | 'one_piece'
    | 'one_piece_outer'
    | 'top'
    | 'bottom'
    | 'outer';

export type SuitableActivity =
    | 'campus_work'
    | 'casual_outdoor'
    | 'indoor_ac'
    | 'light_exercise'
    | 'formal';

export type WeatherTag = 'hot_humid' | 'mild' | 'cool_windy' | 'rainy';

export type WeatherSourceType = 'actual' | 'fallback_mild';

export type V2RecommendationMode = 'personalized' | 'browse';

export type V2AvoidedPreferenceSafety =
    | 'guaranteed'
    | 'unsafe_unresolved_avoided_terms';

export type V2FormalVerificationStatus =
    | 'ratified'
    | 'not_ratified';

export type MaterialMatchStatus =
    | 'compatible'
    | 'partial'
    | 'avoid_recommended'
    | 'insufficient_data';

export type FeedbackComfortStatus =
    | 'comfortable'
    | 'uncomfortable'
    | 'not_worn';

export type ComfortStatus = FeedbackComfortStatus;

export type FeedbackReasonTag =
    | 'heat'
    | 'texture'
    | 'friction'
    | 'activity'
    | 'other';

export type CatalogVersion = 'v0' | 'v2';

// ============================================================
// Feedback
// ============================================================
export interface FeedbackItem {
    id: number;
    comfort_status: FeedbackComfortStatus;
    reason_tags?: FeedbackReasonTag[] | null;
}

// ============================================================
// Comfort Profile (V0 + V2 material preference fields)
// ============================================================
export interface ComfortProfile {
    id?: number;
    user_id?: number;
    trigger_preferences: TriggerPreference[];
    other_trigger_note?: string | null;
    fit_preferences: FitPreference[];
    avoided_fits?: string[];
    breathability_preference?: 'high' | 'standard' | null;
    preferred_materials?: string[];
    avoided_materials?: string[];
    preferred_colors?: string[];
    max_price?: number | null;
    strict_price_filter?: boolean;
    strict_exclude_all_layers?: boolean;
    notes?: string | null;
    default_region_code?: string | null;
    catalog_scope?: 'all' | 'unisex';
}

// ============================================================
// V0 Material/Garment types (unchanged)
// ============================================================
export interface MaterialEvaluation {
    status: MaterialMatchStatus;
    is_compatible: boolean;
    avoid_recommended: boolean;
    avoid_reason?: string | null;
    has_source_conflict: boolean;
    source_conflict_note?: string | null;
    reasons: string[];
    missing_data: MissingDataItem[];
}

export interface Material {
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
    evaluation?: MaterialEvaluation;
}

export interface Garment {
    id: number;
    name: string;
    category: GarmentCategory;
    fit_type: string;
    suitable_activities: SuitableActivity[];
    weather_tags: WeatherTag[];
    image_url?: string | null;
    material?: Material | null;
}

// ============================================================
// Regions & Weather
// ============================================================
export interface Region {
    adm4_code: string;
    village_name: string;
    district_name: string;
    city_name: string;
    province_name: string;
}

export interface WeatherSnapshotData {
    id: number;
    temperature: number;
    humidity: number;
    weather_desc: string;
    wind_speed?: number | null;
    forecast_time?: string | null;
    fetched_at?: string | null;
    source_status?: string | null;
    is_stale?: boolean;
    is_fallback?: boolean;
    attribution?: string | null;
}

// ============================================================
// Missing Data
// ============================================================
export type MissingDataItem = {
    [key: string]: string | number | boolean | string[] | null | undefined;
    garment_id?: number;
    garment_name?: string;
    material_name?: string;
    missing_attributes?: string[];
    message?: string;
};

// ============================================================
// V0 Recommendation types (unchanged — backward compatible)
// ============================================================
export interface RecommendationItem {
    garments: Garment[];
    headline: string;
    reasons: string[];
    missing_data: MissingDataItem[];
    missing_data_notices: string[];
}

export interface RecommendationPayload {
    region_code: string;
    weather: WeatherSnapshotData;
    weather_tag: WeatherTag;
    activity: SuitableActivity;
    exclude_garment_ids?: number[];
    recommendations: RecommendationItem[];
}

// ============================================================
// V2 Material component (from v2_material_components table)
// ============================================================
export interface V2MaterialComponent {
    canonical_material: string;
    base_fiber: string;
    percentage: number | null;
    sourcing_modifier: string | null;
    treatment_modifier: string | null;
    fiber_variant_modifier: string | null;
}

// ============================================================
// V2 Material section (from v2_material_sections table)
// ============================================================
export interface V2MaterialSection {
    section_id: string;
    section_name: string;
    section_role: string | null;
    contact_likelihood: string | null;
    components: V2MaterialComponent[];
}

// ============================================================
// V2 Product summary (in recommendation response — no sections)
// ============================================================
export interface V2ProductSummary {
    product_id: string;
    product_name: string;
    category: V2ProductCategory;
    subcategory?: string | null;
    brand: string | null;
    price_amount: number | null;
    price_currency: string | null;
    material_eligibility: string | null;
    formal_verification_status: V2FormalVerificationStatus;
    source_url: string | null;
    image_urls: string[] | null;
}

// ============================================================
// V2 Product detail (in outfit show response — with sections)
// ============================================================
export interface V2ProductDetail {
    product_id: string;
    product_name: string;
    category: V2ProductCategory;
    brand: string | null;
    price_amount: number | null;
    material_eligibility: string | null;
    formal_verification_status: V2FormalVerificationStatus;
    source_url?: string | null;
    image_urls: string[] | null;
    sections: V2MaterialSection[];
}

// ============================================================
// V2 Verification notice
// ============================================================
export interface V2VerificationNotice {
    status: 'verified_eligible' | 'valid_unverified';
    formal_verification: 'ratified' | 'not_ratified';
    message: string;
}

// ============================================================
// V2 Recommendation item (one outfit combination)
// ============================================================
export interface V2RecommendationItem {
    outfit_type: V2OutfitType;
    products: V2ProductSummary[];
    headline: string;
    reasons: string[];
    warnings: string[];
    missing_data_notices: string[];
    avoided_preference_safety: V2AvoidedPreferenceSafety;
    verification_notice: V2VerificationNotice;
    evidence: unknown[];
}

// ============================================================
// V2 Recommendation response root (POST /planner/v2/recommendations)
// ============================================================
export interface V2RecommendationResponse {
    status: 'success' | 'empty' | 'profile_incomplete';
    mode: V2RecommendationMode;
    region_code: string | null;
    weather: {
        region_code: string;
        temperature: number | null;
        humidity: number | null;
        weather_desc: string | null;
        wind_speed: number | null;
        fetched_at?: string | null;
        source_status: string;
        is_stale: boolean;
        attribution?: string | null;
    } | null;
    weather_tag: WeatherTag;
    weather_source_type: WeatherSourceType;
    activity: SuitableActivity;
    avoided_preference_safety: V2AvoidedPreferenceSafety;
    unresolved_material_terms: Array<{
        raw_input: string;
        normalization_status: string;
        taxonomy_status: string;
        source_field: string;
    }>;
    recommendations: V2RecommendationItem[];
    // present on status=empty
    limiting_factors?: string[];
    suggestions?: string[];
    // present on status=profile_incomplete
    message?: string;
    // ranking engine used: 'python' = AI-ranked, 'v2' | 'v2_fallback' = rule-based
    ranking_source?: 'python' | 'v2' | 'v2_fallback' | string;
}

// ============================================================
// V2 Save outfit request payload (POST /outfits/v2)
// ============================================================
export interface V2SaveOutfitPayload {
    v2_product_ids: string[];
    outfit_type: V2OutfitType;
    region_code: string | null;
    activity: SuitableActivity;
    mode: V2RecommendationMode;
    weather_source_type: WeatherSourceType;
    weather_tag: WeatherTag | null;
    weather_snapshot_id: number | null;
    recommendation_reasons: string[];
    missing_data: unknown[];
}

// ============================================================
// V2 Save outfit response
// ============================================================
export interface V2SaveOutfitResponse {
    status: 'created' | 'existing';
    outfit_id: number;
    catalog_version: CatalogVersion;
    selected_v2_product_ids: string[];
    v2_context: Record<string, unknown> | null;
}

export interface V2UpdateOutfitResponse {
    outfit_id: number;
    status: 'updated';
    message: string;
    catalog_version: CatalogVersion;
    selected_v2_product_ids: string[];
    v2_context: Record<string, unknown> | null;
}

export interface SavedWardrobeCandidate {
    product: V2ProductSummary;
    reasons?: string[];
    evidence?: unknown[];
    materials?: string[];
    source_outfit_id: number;
    source_activity: string;
}

export type SavedWardrobeCandidatesByCategory = Record<
    V2ProductCategory,
    SavedWardrobeCandidate[]
>;

export interface EditingOutfitInfo {
    id: number;
    activity: SuitableActivity;
    region_code: string | null;
    has_feedback: boolean;
    updated_at: string | null;
    mode: V2RecommendationMode;
    weather_source_type: WeatherSourceType;
    weather_tag: WeatherTag | null;
    weather_snapshot_id: number | null;
    weather?: {
        temperature: number | null;
        humidity: number | null;
        weather_desc: string | null;
    } | null;
}

export interface ComfortProfileSummary {
    trigger_preferences: string[];
    fit_preferences: string[];
    breathability_preference?: string | null;
    preferred_materials?: string[];
    avoided_materials?: string[];
    default_region_code?: string | null;
    catalog_scope?: 'all' | 'unisex';
    updated_at?: string | null;
}

// ============================================================
// V2 Context (stored in outfits.v2_context)
// ============================================================
export interface V2OutfitContext {
    outfit_type: V2OutfitType;
    mode?: V2RecommendationMode;
    weather_source_type?: WeatherSourceType;
    weather_tag?: WeatherTag | null;
    verification_status?: string;
}

export interface V2HistoryProductSummary {
    product_id: string;
    product_name: string;
    category: V2ProductCategory | string;
    image_url?: string | null;
    materials?: string[];
}

// ============================================================
// Saved outfit item (history list — V0 + V2)
// ============================================================
export interface SavedOutfitItem {
    id: number;
    catalog_version: CatalogVersion;
    activity: SuitableActivity;
    region?: {
        adm4_code: string;
        village_name: string;
        city_name: string;
        province_name?: string;
    } | null;
    weather?: {
        temperature: number;
        humidity: number;
        weather_desc: string;
        wind_speed?: number | null;
    } | null;
    // V0 fields
    garments: Garment[];
    // V2 fields
    selected_v2_product_ids?: string[];
    v2_product_summaries?: V2HistoryProductSummary[];
    v2_context?: V2OutfitContext | null;
    // Shared
    reasons_count?: number;
    recommendation_reasons?: string[];
    has_missing_data?: boolean;
    missing_data?: (MissingDataItem | string)[];
    feedback?: FeedbackItem | null;
    created_at?: string;
}

// ============================================================
// Saved outfit detail (show page — V0 + V2)
// ============================================================
export interface SavedOutfitDetail extends SavedOutfitItem {
    v2_products?: V2ProductDetail[];
}

// ============================================================
// Unresolved material term (for warning display)
// ============================================================
export interface UnresolvedMaterialTerm {
    raw_input: string;
    normalization_status: string;
    taxonomy_status: string;
    source_field: 'preferred_materials' | 'avoided_materials';
}
