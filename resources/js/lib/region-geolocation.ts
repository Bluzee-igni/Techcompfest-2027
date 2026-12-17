import type { Region } from '@/types/skin-aware';

export interface RegionCoordinates {
    lat: number;
    lng: number;
}

export interface NearestRegionMatch {
    region: Region;
    distanceKm: number;
}

export type GeolocationErrorCode =
    | 'UNSUPPORTED'
    | 'INSECURE_CONTEXT'
    | 'PERMISSION_DENIED'
    | 'POSITION_UNAVAILABLE'
    | 'TIMEOUT'
    | 'NO_MATCH';

export class GeolocationDetectionError extends Error {
    constructor(
        public readonly code: GeolocationErrorCode,
        message: string,
    ) {
        super(message);
        this.name = 'GeolocationDetectionError';
    }
}

/**
 * Koordinat referensi (lat, lng) untuk 27 kode wilayah adm4_code di regions.json.
 * Digunakan murni di browser untuk menghitung jarak terdekat tanpa mengirim koordinat ke server.
 */
export const REGION_COORDINATES: Record<string, RegionCoordinates> = {
    '33.74.10.1001': { lat: -7.0558, lng: 110.4408 }, // Kota Semarang - Tembalang
    '33.74.11.1001': { lat: -7.0642, lng: 110.4150 }, // Kota Semarang - Banyumanik
    '35.15.08.2001': { lat: -7.4478, lng: 112.7183 }, // Kabupaten Sidoarjo - Sidoarjo
    '35.78.01.1001': { lat: -7.2654, lng: 112.7393 }, // Kota Surabaya - Tegalsari
    '31.71.03.1001': { lat: -6.1754, lng: 106.8272 }, // Kota Jakarta Pusat - Gambir
    '31.74.07.1001': { lat: -6.2433, lng: 106.7981 }, // Kota Jakarta Selatan - Kebayoran Baru
    '32.73.01.1001': { lat: -6.8915, lng: 107.6107 }, // Kota Bandung - Coblong
    '34.71.01.1001': { lat: -7.7918, lng: 110.3712 }, // Kota Yogyakarta - Danurejan
    '35.73.01.1001': { lat: -7.9778, lng: 112.6349 }, // Kota Malang - Klojen
    '73.71.01.1001': { lat: -5.1376, lng: 119.4098 }, // Kota Makassar - Ujung Pandang
    '51.71.01.1001': { lat: -8.6705, lng: 115.2028 }, // Kota Denpasar - Denpasar Barat
    '12.71.01.1001': { lat: 3.5833, lng: 98.6850 }, // Kota Medan - Medan Kota
    '33.72.01.1001': { lat: -7.5561, lng: 110.8228 }, // Kota Surakarta - Banjarsari
    '32.71.01.1001': { lat: -6.5971, lng: 106.7949 }, // Kota Bogor - Bogor Tengah
    '32.76.03.1001': { lat: -6.3702, lng: 106.8190 }, // Kota Depok - Beji
    '36.71.01.1001': { lat: -6.1783, lng: 106.6319 }, // Kota Tangerang - Tangerang
    '32.75.01.1001': { lat: -6.2458, lng: 107.0189 }, // Kota Bekasi - Bekasi Timur
    '16.71.04.1001': { lat: -2.9877, lng: 104.7366 }, // Kota Palembang - Ilir Barat Satu
    '64.71.04.1001': { lat: -1.2583, lng: 116.8467 }, // Kota Balikpapan - Balikpapan Tengah
    '61.71.05.1001': { lat: -0.0263, lng: 109.3325 }, // Kota Pontianak - Pontianak Kota
    '63.71.05.1001': { lat: -3.3186, lng: 114.5944 }, // Kota Banjarmasin - Banjarmasin Tengah
    '71.71.04.1001': { lat: 1.4822, lng: 124.8414 }, // Kota Manado - Wenang
    '13.71.03.1001': { lat: -0.9389, lng: 100.3543 }, // Kota Padang - Padang Barat
    '14.71.02.1001': { lat: 0.5177, lng: 101.4478 }, // Kota Pekanbaru - Pekanbaru Kota
    '21.71.10.1001': { lat: 1.1301, lng: 104.0529 }, // Kota Batam - Batam Kota
    '64.72.01.1001': { lat: -0.5681, lng: 117.1636 }, // Kota Samarinda - Palaran
    '52.71.02.1001': { lat: -8.5833, lng: 116.1167 }, // Kota Mataram - Mataram
};

const EARTH_RADIUS_KM = 6371;

function toRadians(degrees: number): number {
    return (degrees * Math.PI) / 180;
}

export function haversineDistanceKm(
    from: RegionCoordinates,
    to: RegionCoordinates,
): number {
    const dLat = toRadians(to.lat - from.lat);
    const dLng = toRadians(to.lng - from.lng);
    const lat1 = toRadians(from.lat);
    const lat2 = toRadians(to.lat);

    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(lat1) *
            Math.cos(lat2) *
            Math.sin(dLng / 2) *
            Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));

    return EARTH_RADIUS_KM * c;
}

export function findNearestRegion(
    lat: number,
    lng: number,
    candidateRegions: Region[],
): NearestRegionMatch | null {
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
        return null;
    }

    let bestRegion: Region | null = null;
    let bestDistance = Number.POSITIVE_INFINITY;

    for (const region of candidateRegions) {
        const coords = REGION_COORDINATES[region.adm4_code];
        if (!coords) {
            continue;
        }

        const distance = haversineDistanceKm({ lat, lng }, coords);
        if (distance < bestDistance) {
            bestDistance = distance;
            bestRegion = region;
        }
    }

    if (!bestRegion) {
        return null;
    }

    const roundedDistance =
        bestDistance < 10
            ? Math.max(1, Math.round(bestDistance * 10) / 10)
            : Math.round(bestDistance);

    return {
        region: bestRegion,
        distanceKm: roundedDistance,
    };
}

export function deduplicateRegionsByCity(
    regions: Region[],
    selectedAdm4Code?: string,
): Region[] {
    return Array.from(
        regions
            .reduce((map, reg) => {
                const prev = map.get(reg.city_name);
                if (!prev || reg.adm4_code === selectedAdm4Code) {
                    map.set(reg.city_name, reg);
                }
                return map;
            }, new Map<string, Region>())
            .values(),
    );
}

export function detectNearestRegion(
    candidateRegions: Region[],
): Promise<NearestRegionMatch> {
    return new Promise((resolve, reject) => {
        if (
            typeof window !== 'undefined' &&
            window.isSecureContext === false &&
            window.location.hostname !== 'localhost' &&
            window.location.hostname !== '127.0.0.1'
        ) {
            reject(
                new GeolocationDetectionError(
                    'INSECURE_CONTEXT',
                    'Deteksi lokasi memerlukan koneksi HTTPS yang aman.',
                ),
            );
            return;
        }

        if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
            reject(
                new GeolocationDetectionError(
                    'UNSUPPORTED',
                    'Browser ini tidak mendukung deteksi lokasi perangkat.',
                ),
            );
            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                const match = findNearestRegion(
                    position.coords.latitude,
                    position.coords.longitude,
                    candidateRegions,
                );

                if (!match) {
                    reject(
                        new GeolocationDetectionError(
                            'NO_MATCH',
                            'Wilayah BMKG terdekat belum tersedia di daftar pilihan.',
                        ),
                    );
                    return;
                }

                resolve(match);
            },
            (error) => {
                if (error.code === error.PERMISSION_DENIED) {
                    reject(
                        new GeolocationDetectionError(
                            'PERMISSION_DENIED',
                            'Izin lokasi ditolak. Aktifkan izin lokasi browser atau pilih kota secara manual.',
                        ),
                    );
                    return;
                }

                if (error.code === error.POSITION_UNAVAILABLE) {
                    reject(
                        new GeolocationDetectionError(
                            'POSITION_UNAVAILABLE',
                            'Lokasi perangkat saat ini tidak tersedia. Coba pilih kota secara manual.',
                        ),
                    );
                    return;
                }

                if (error.code === error.TIMEOUT) {
                    reject(
                        new GeolocationDetectionError(
                            'TIMEOUT',
                            'Permintaan lokasi melebihi batas waktu. Coba lagi atau pilih kota secara manual.',
                        ),
                    );
                    return;
                }

                reject(
                    new GeolocationDetectionError(
                        'POSITION_UNAVAILABLE',
                        'Gagal mendeteksi lokasi perangkat. Silakan pilih kota secara manual.',
                    ),
                );
            },
            {
                enableHighAccuracy: false,
                timeout: 8000,
                maximumAge: 300000,
            },
        );
    });
}
