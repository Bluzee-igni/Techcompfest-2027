const MATERIAL_LABELS: Record<string, string> = {
    cotton: 'Katun',
    polyester: 'Poliester',
    linen: 'Linen',
    viscose: 'Viscose / Rayon',
    rayon: 'Rayon',
    lyocell: 'Tencel Lyocell',
    modal: 'Modal',
    bamboo: 'Bambu',
    wool: 'Wol',
    acrylic: 'Akrilik',
    nylon: 'Nilon',
    polyamide: 'Poliamida',
    elastane: 'Elastane',
    spandex: 'Spandex',
    silk: 'Sutra',
    leather: 'Kulit',
    'faux leather': 'Kulit Sintetis',
    polyurethane: 'Poliuretan',
};

export function formatMaterialLabel(canonicalMaterial: string): string {
    const key = canonicalMaterial.trim().toLowerCase();
    if (MATERIAL_LABELS[key]) {
        return MATERIAL_LABELS[key];
    }

    return canonicalMaterial
        .trim()
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (ch) => ch.toUpperCase());
}

export function buildMaterialSearchUrl(canonicalMaterial?: string | null): string {
    const trimmed = typeof canonicalMaterial === 'string' ? canonicalMaterial.trim() : '';
    if (!trimmed || trimmed.toLowerCase() === 'unknown') {
        return '/materials';
    }

    return `/materials?q=${encodeURIComponent(trimmed)}`;
}

export function extractProductMaterials(evidence: unknown[], productId: string): string[] {
    if (!Array.isArray(evidence) || !productId) {
        return [];
    }

    const seen = new Set<string>();
    const results: string[] = [];

    for (const entry of evidence) {
        if (!entry || typeof entry !== 'object') {
            continue;
        }
        const record = entry as Record<string, unknown>;
        if (record.product_id !== productId) {
            continue;
        }
        const mat = typeof record.canonical_material === 'string' ? record.canonical_material.trim() : '';
        if (!mat || mat.toLowerCase() === 'unknown') {
            continue;
        }
        const lower = mat.toLowerCase();
        if (!seen.has(lower)) {
            seen.add(lower);
            results.push(mat);
        }
    }

    return results;
}
