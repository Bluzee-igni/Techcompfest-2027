import React from 'react';
import { Cloud, CloudRain, Sun, Wind, Droplets, Thermometer, RefreshCw } from 'lucide-react';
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
        if (lower.includes('hujan') || lower.includes('gerimis') || lower.includes('petir')) {
            return <CloudRain className="h-7 w-7 text-sky-500 animate-pulse" />;
        }
        if (lower.includes('cerah')) {
            return <Sun className="h-7 w-7 text-amber-500" />;
        }
        return <Cloud className="h-7 w-7 text-slate-500" />;
    };

    const getTagBadge = (tag?: WeatherTag) => {
        switch (tag) {
            case 'hot_humid':
                return <Badge variant="destructive" className="bg-orange-500/15 text-orange-600 dark:text-orange-400 border-orange-200">Hangat & Lembap</Badge>;
            case 'cool_windy':
                return <Badge className="bg-sky-500/15 text-sky-600 dark:text-sky-400 border-sky-200">Sejuk Berangin</Badge>;
            case 'rainy':
                return <Badge className="bg-blue-500/15 text-blue-600 dark:text-blue-400 border-blue-200">Potensi Hujan</Badge>;
            case 'mild':
            default:
                return <Badge variant="secondary">Kondisi Seimbang (Mild)</Badge>;
        }
    };

    return (
        <Card className="overflow-hidden border border-border/80 shadow-sm bg-gradient-to-br from-card to-muted/30">
            <CardContent className="p-4 sm:p-5">
                <div className="flex items-start justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="rounded-xl bg-background p-2.5 shadow-sm border border-border/60">
                            {getWeatherIcon(weather.weather_desc)}
                        </div>
                        <div>
                            <div className="flex items-center gap-2">
                                <h4 className="font-semibold text-foreground text-sm sm:text-base">
                                    {regionName || 'Wilayah Terpilih'}
                                </h4>
                                {weather.is_fallback && (
                                    <Badge variant="outline" className="text-[10px] text-muted-foreground px-1.5 py-0">
                                        Data Tersimpan
                                    </Badge>
                                )}
                            </div>
                            <p className="text-xs text-muted-foreground capitalize mt-0.5">
                                {weather.weather_desc} &bull; BMKG Open Data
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
                                className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground transition-colors disabled:opacity-50"
                            >
                                <RefreshCw className={`h-4 w-4 ${isLoading ? 'animate-spin' : ''}`} />
                            </button>
                        )}
                    </div>
                </div>

                <div className="grid grid-cols-3 gap-2 mt-4 pt-3 border-t border-border/50 text-xs text-muted-foreground">
                    <div className="flex items-center gap-1.5">
                        <Thermometer className="h-4 w-4 text-rose-500" />
                        <div>
                            <span className="block font-semibold text-foreground text-sm">
                                {Math.round(weather.temperature)}°C
                            </span>
                            <span>Suhu Terasa</span>
                        </div>
                    </div>

                    <div className="flex items-center gap-1.5">
                        <Droplets className="h-4 w-4 text-sky-500" />
                        <div>
                            <span className="block font-semibold text-foreground text-sm">
                                {weather.humidity}%
                            </span>
                            <span>Kelembapan</span>
                        </div>
                    </div>

                    <div className="flex items-center gap-1.5">
                        <Wind className="h-4 w-4 text-emerald-500" />
                        <div>
                            <span className="block font-semibold text-foreground text-sm">
                                {weather.wind_speed ?? 10} km/j
                            </span>
                            <span>Kecepatan Angin</span>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    );
}
