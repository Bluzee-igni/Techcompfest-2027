import React from 'react';
import {
    Cloud,
    CloudRain,
    Sun,
    Wind,
    Droplets,
    Thermometer,
    RefreshCw,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { WeatherSnapshotData, WeatherTag } from '@/types/skin-aware';

interface WeatherWidgetProps {
    weather: WeatherSnapshotData | null;
    weatherTag?: WeatherTag;
    regionName?: string;
    onRefresh?: () => void;
    isLoading?: boolean;
}

export function WeatherWidget({
    weather,
    weatherTag,
    regionName,
    onRefresh,
    isLoading = false,
}: WeatherWidgetProps) {
    if (!weather) {
        return (
            <Card className="border border-dashed border-border/80 bg-muted/20">
                <CardContent className="p-4 text-center text-sm text-muted-foreground">
                    Pilih wilayah untuk memuat parameter cuaca BMKG terkini.
                </CardContent>
            </Card>
        );
    }

    const getWeatherIcon = (desc: string) => {
        const lower = desc.toLowerCase();
        if (
            lower.includes('hujan') ||
            lower.includes('gerimis') ||
            lower.includes('petir')
        ) {
            return <CloudRain className="h-7 w-7 animate-pulse text-sky-500" />;
        }
        if (lower.includes('cerah')) {
            return <Sun className="h-7 w-7 text-amber-500" />;
        }
        return <Cloud className="h-7 w-7 text-slate-500" />;
    };

    const getTagBadge = (tag?: WeatherTag) => {
        switch (tag) {
            case 'hot_humid':
                return (
                    <Badge
                        variant="destructive"
                        className="border-orange-200 bg-orange-500/15 text-orange-600 dark:text-orange-400"
                    >
                        Hangat & Lembap
                    </Badge>
                );
            case 'cool_windy':
                return (
                    <Badge className="border-sky-200 bg-sky-500/15 text-sky-600 dark:text-sky-400">
                        Sejuk Berangin
                    </Badge>
                );
            case 'rainy':
                return (
                    <Badge className="border-blue-200 bg-blue-500/15 text-blue-600 dark:text-blue-400">
                        Potensi Hujan
                    </Badge>
                );
            case 'mild':
            default:
                return (
                    <Badge variant="secondary">Kondisi Seimbang (Mild)</Badge>
                );
        }
    };

    return (
        <Card className="overflow-hidden border border-border/80 bg-gradient-to-br from-card to-muted/30 shadow-sm">
            <CardContent className="p-4 sm:p-5">
                <div className="flex items-start justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="rounded-xl border border-border/60 bg-background p-2.5 shadow-sm">
                            {getWeatherIcon(weather.weather_desc)}
                        </div>
                        <div>
                            <div className="flex items-center gap-2">
                                <h4 className="text-sm font-semibold text-foreground sm:text-base">
                                    {regionName || 'Wilayah Terpilih'}
                                </h4>
                                {(weather.is_stale || weather.is_fallback) && (
                                    <Badge
                                        variant="outline"
                                        className="border-amber-300 bg-amber-50/60 px-1.5 py-0 text-[10px] text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300"
                                    >
                                        Data Cache Terakhir
                                    </Badge>
                                )}
                            </div>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                <span className="capitalize">{weather.weather_desc}</span> &bull;{' '}
                                {weather.attribution ?? 'Sumber data cuaca: BMKG'}
                                {weather.fetched_at && (
                                    <>
                                        {' '}
                                        &bull; Diperbarui{' '}
                                        {new Date(weather.fetched_at).toLocaleString('id-ID', {
                                            day: 'numeric',
                                            month: 'short',
                                            hour: '2-digit',
                                            minute: '2-digit',
                                        })}
                                    </>
                                )}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {getTagBadge(weatherTag)}
                        {onRefresh && (
                            <button
                                type="button"
                                onClick={onRefresh}
                                disabled={isLoading}
                                title="Muat ulang prakiraan cuaca BMKG"
                                className="rounded-lg p-1.5 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground disabled:opacity-50"
                            >
                                <RefreshCw
                                    className={`h-4 w-4 ${isLoading ? 'animate-spin' : ''}`}
                                />
                            </button>
                        )}
                    </div>
                </div>

                <div className="mt-4 grid grid-cols-3 gap-2 border-t border-border/50 pt-3 text-xs text-muted-foreground">
                    <div className="flex items-center gap-1.5">
                        <Thermometer className="h-4 w-4 text-rose-500" />
                        <div>
                            <span className="block text-sm font-semibold text-foreground">
                                {Math.round(weather.temperature)}°C
                            </span>
                            <span>Suhu Terasa</span>
                        </div>
                    </div>

                    <div className="flex items-center gap-1.5">
                        <Droplets className="h-4 w-4 text-sky-500" />
                        <div>
                            <span className="block text-sm font-semibold text-foreground">
                                {weather.humidity}%
                            </span>
                            <span>Kelembapan</span>
                        </div>
                    </div>

                    <div className="flex items-center gap-1.5">
                        <Wind className="h-4 w-4 text-emerald-500" />
                        <div>
                            <span className="block text-sm font-semibold text-foreground">
                                {weather.wind_speed != null
                                    ? `${weather.wind_speed} km/j`
                                    : '—'}
                            </span>
                            <span>Kecepatan Angin</span>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
