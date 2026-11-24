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

export type SuitableActivity =
    | 'campus_work'
    | 'casual_outdoor'
    | 'indoor_ac'
    | 'light_exercise'
    | 'formal';

export type WeatherTag = 'hot_humid' | 'mild' | 'cool_windy' | 'rainy';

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

export interface FeedbackItem {
    id: number;
    comfort_status: FeedbackComfortStatus;
    reason_tags?: FeedbackReasonTag[] | null;
}

export interface ComfortProfile {
    id?: number;
    user_id?: number;
    trigger_preferences: TriggerPreference[];
    other_trigger_note?: string | null;
    fit_preferences: FitPreference[];
    notes?: string | null;
}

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
    is_fallback?: boolean;
}

export interface MissingDataItem {
    [key: string]: any;
    garment_id?: number;
    garment_name?: string;
    material_name?: string;
    missing_attributes?: string[];
    message?: string;
}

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

export interface SavedOutfitItem {
    id: number;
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
    garments: Garment[];
    reasons_count?: number;
    recommendation_reasons?: string[];
    has_missing_data?: boolean;
    missing_data?: MissingDataItem[];
    feedback?: FeedbackItem | null;
    created_at?: string;
}
