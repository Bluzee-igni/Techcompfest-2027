<?php

namespace App\Services\Catalog;

use App\Models\Garment;
use App\Models\V2Product;

class CatalogAttributeNormalizer
{
    public const UNKNOWN = 'unknown';

    /**
     * Conservative structured formality cues (only explicit garment/style tokens; never guessed).
     *
     * @var array<string, list<string>>
     */
    private const FORMALITY_TOKENS = [
        'formal' => ['formal', 'suit', 'blazer', 'tailored', 'tuxedo', 'evening', 'dress shirt', 'workwear'],
        'smart_casual' => ['smart casual', 'smart_casual', 'office', 'chino', 'poplin', 'oxford', 'cardigan', 'polo'],
        'casual' => ['casual', 'lounge', 'hoodie', 'sweatshirt', 't-shirt', 'tee', 'jogger', 'sweatpant', 'sport', 'activewear', 'street'],
    ];

    public function __construct(
        protected WarmthWeatherCalculator $warmthCalculator
    ) {}

    /**
     * Normalize a V2 catalog product to the complete 12-attribute PRD AI-3 contract.
     *
     * @return array{
     *     attributes: array<string, mixed>,
     *     attribute_sources: array<string, 'catalog'|'computed'|'unknown'>,
     *     missing_data: list<array{product_id: string, product_name: string, attribute: string, status: 'unknown', reason: string}>
     * }
     */
    public function normalizeV2Product(V2Product $product, ?string $weatherTag = null): array
    {
        $missing = [];
        $sources = [];

        $category = $this->knownOrUnknown($product->category);
        $sources['category'] = $category === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($category === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'category', 'Kategori produk tidak tercatat pada katalog.');
        }

        // Raw marketing color is not stored as a separate column in v2_products (only canonical color_families).
        $color = self::UNKNOWN;
        $sources['color'] = 'unknown';
        $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'color', 'Label warna spesifik mentah tidak disimpan pada tabel produk V2; gunakan color_family.');

        $rawFamilies = is_array($product->color_families)
            ? array_values(array_filter(array_map(static fn ($c) => is_string($c) ? strtolower(trim($c)) : '', $product->color_families)))
            : [];
        if (empty($rawFamilies)) {
            $colorFamily = [self::UNKNOWN];
            $sources['color_family'] = 'unknown';
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'color_family', 'Kelompok warna tidak tersedia pada katalog sumber.');
        } else {
            $colorFamily = $rawFamilies;
            $sources['color_family'] = 'catalog';
        }

        $pattern = $this->knownOrUnknown($product->pattern);
        $sources['pattern'] = $pattern === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($pattern === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'pattern', 'Atribut pola/motif (pattern) tidak tersedia pada katalog sumber.');
        }

        $formality = $this->deriveFormality($product->subcategory, $product->style_tags ?? [], null);
        $sources['formality'] = $formality === self::UNKNOWN ? 'unknown' : 'computed';
        if ($formality === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'formality', 'Tingkat formalitas tidak tercatat secara eksplisit pada katalog.');
        }

        $fitType = $this->knownOrUnknown($product->fit_type);
        $sources['fit_type'] = $fitType === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($fitType === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'fit_type', 'Atribut potongan (fit_type) tidak tersedia pada katalog sumber.');
        }

        $materialSummary = $this->extractV2Materials($product);
        if (empty($materialSummary)) {
            $material = self::UNKNOWN;
            $sources['material'] = 'unknown';
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'material', 'Komposisi material terstruktur tidak tersedia.');
        } else {
            $material = $materialSummary;
            $sources['material'] = 'catalog';
        }

        // Physical comfort attributes are NEVER inferred from photos or fiber names on V2 e-commerce records.
        $texture = self::UNKNOWN;
        $sources['texture'] = 'unknown';
        $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'texture', 'Data tekstur aktual kain tidak tersedia pada katalog V2 (tidak disimpulkan dari foto/nama serat).');

        $weightClass = self::UNKNOWN;
        $sources['weight_class'] = 'unknown';
        $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'weight_class', 'Data bobot/ketebalan kain (GSM/weight_class) tidak tersedia pada katalog V2.');

        $breathability = self::UNKNOWN;
        $sources['breathability'] = 'unknown';
        $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'breathability', 'Data sirkulasi udara (breathability) kain tidak tersedia pada katalog V2.');

        $warmth = $this->warmthCalculator->calculateWarmth($weightClass, $breathability, $category);
        $sources['warmth'] = $warmth === self::UNKNOWN ? 'unknown' : 'computed';
        if ($warmth === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'warmth', 'Nilai warmth tidak dapat dihitung karena weight_class dan breathability belum tersedia.');
        }

        $weatherSuitability = $this->warmthCalculator->calculateWeatherSuitability($warmth, $weatherTag);
        $sources['weather_suitability'] = $weatherSuitability === self::UNKNOWN ? 'unknown' : 'computed';
        if ($weatherSuitability === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'weather_suitability', 'Kesesuaian cuaca termal kain berstatus unknown karena warmth atau konteks cuaca belum lengkap.');
        }

        if ($product->price_amount !== null && $this->knownOrUnknown($product->price_currency) === self::UNKNOWN) {
            $missing[] = $this->missingEntry($product->product_id, $product->product_name, 'price_currency', 'Mata uang harga produk tidak tercatat pada katalog sumber.');
        }

        return [
            'attributes' => [
                'category' => $category,
                'color' => $color,
                'color_family' => $colorFamily,
                'pattern' => $pattern,
                'formality' => $formality,
                'fit_type' => $fitType,
                'material' => $material,
                'texture' => $texture,
                'weight_class' => $weightClass,
                'breathability' => $breathability,
                'warmth' => $warmth,
                'weather_suitability' => $weatherSuitability,
            ],
            'attribute_sources' => $sources,
            'missing_data' => $missing,
        ];
    }

    /**
     * Normalize a V0 baseline Garment to the same 12-attribute PRD AI-3 contract.
     *
     * @return array{
     *     attributes: array<string, mixed>,
     *     attribute_sources: array<string, 'catalog'|'computed'|'unknown'>,
     *     missing_data: list<array{product_id: string, product_name: string, attribute: string, status: 'unknown', reason: string}>
     * }
     */
    public function normalizeV0Garment(Garment $garment, ?string $weatherTag = null): array
    {
        $pid = 'v0_garment_'.$garment->id;
        $missing = [];
        $sources = [];

        $category = $this->knownOrUnknown($garment->category);
        $sources['category'] = $category === self::UNKNOWN ? 'unknown' : 'catalog';

        // V0 baseline garments table does not store color, color_family, or pattern columns.
        foreach (['color', 'pattern'] as $untracked) {
            $sources[$untracked] = 'unknown';
            $missing[] = $this->missingEntry($pid, $garment->name, $untracked, "Atribut {$untracked} belum tercatat pada katalog baseline V0.");
        }
        $sources['color_family'] = 'unknown';
        $missing[] = $this->missingEntry($pid, $garment->name, 'color_family', 'Kelompok warna belum tercatat pada katalog baseline V0.');

        $formality = $this->deriveFormality(null, $garment->suitable_activities ?? [], null);
        $sources['formality'] = $formality === self::UNKNOWN ? 'unknown' : 'computed';
        if ($formality === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'formality', 'Tingkat formalitas tidak tercatat eksplisit.');
        }

        $fitType = $this->knownOrUnknown($garment->fit_type);
        $sources['fit_type'] = $fitType === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($fitType === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'fit_type', 'Atribut fit_type belum tercatat.');
        }

        $mat = $garment->material;
        $material = $this->knownOrUnknown($mat?->composition);
        $sources['material'] = $material === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($material === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'material', 'Komposisi bahan belum tercatat.');
        }

        $texture = $this->knownOrUnknown($mat?->texture);
        $sources['texture'] = $texture === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($texture === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'texture', 'Tekstur permukaan bahan belum tercatat.');
        }

        $weightClass = $this->knownOrUnknown($mat?->weight_class);
        $sources['weight_class'] = $weightClass === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($weightClass === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'weight_class', 'Kelas bobot kain belum tercatat.');
        }

        $breathability = $this->knownOrUnknown($mat?->breathability_note);
        $sources['breathability'] = $breathability === self::UNKNOWN ? 'unknown' : 'catalog';
        if ($breathability === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'breathability', 'Informasi breathability bahan belum tercatat.');
        }

        $warmth = $this->warmthCalculator->calculateWarmth($weightClass, $breathability, $category);
        $sources['warmth'] = $warmth === self::UNKNOWN ? 'unknown' : 'computed';
        if ($warmth === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'warmth', 'Warmth tidak dapat dihitung karena weight_class atau breathability belum tercatat.');
        }

        $weatherSuitability = $this->warmthCalculator->calculateWeatherSuitability($warmth, $weatherTag);
        $sources['weather_suitability'] = $weatherSuitability === self::UNKNOWN ? 'unknown' : 'computed';
        if ($weatherSuitability === self::UNKNOWN) {
            $missing[] = $this->missingEntry($pid, $garment->name, 'weather_suitability', 'Weather suitability tidak dapat dihitung karena warmth atau cuaca tidak tersedia.');
        }

        return [
            'attributes' => [
                'category' => $category,
                'color' => self::UNKNOWN,
                'color_family' => [self::UNKNOWN],
                'pattern' => self::UNKNOWN,
                'formality' => $formality,
                'fit_type' => $fitType,
                'material' => $material,
                'texture' => $texture,
                'weight_class' => $weightClass,
                'breathability' => $breathability,
                'warmth' => $warmth,
                'weather_suitability' => $weatherSuitability,
            ],
            'attribute_sources' => $sources,
            'missing_data' => $missing,
        ];
    }

    /**
     * @param  array<int, mixed>  $structuredTags
     */
    protected function deriveFormality(?string $subcategory, array $structuredTags, ?string $explicitFormality): string
    {
        if ($explicitFormality !== null && $this->knownOrUnknown($explicitFormality) !== self::UNKNOWN) {
            return strtolower(trim($explicitFormality));
        }

        $haystackParts = [];
        if (is_string($subcategory) && trim($subcategory) !== '') {
            $haystackParts[] = strtolower(trim($subcategory));
        }
        foreach ($structuredTags as $tag) {
            if (is_string($tag) && trim($tag) !== '') {
                $haystackParts[] = strtolower(trim($tag));
            }
        }

        if (empty($haystackParts)) {
            return self::UNKNOWN;
        }

        $haystack = ' '.implode(' ', $haystackParts).' ';
        $matchedLevels = [];

        foreach (self::FORMALITY_TOKENS as $level => $tokens) {
            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $matchedLevels[] = $level;
                    break;
                }
            }
        }

        // Only emit formality when unambiguous (single formality tier matched)
        $unique = array_values(array_unique($matchedLevels));

        return count($unique) === 1 ? $unique[0] : self::UNKNOWN;
    }

    /**
     * @return list<string>
     */
    protected function extractV2Materials(V2Product $product): array
    {
        if (! $product->relationLoaded('sections')) {
            return [];
        }

        $materials = [];
        foreach ($product->sections as $section) {
            foreach ($section->components as $comp) {
                if (is_string($comp->canonical_material) && trim($comp->canonical_material) !== '') {
                    $materials[] = strtolower(trim($comp->canonical_material));
                }
            }
        }

        return array_values(array_unique($materials));
    }

    protected function knownOrUnknown(?string $value): string
    {
        if (! is_string($value)) {
            return self::UNKNOWN;
        }

        $norm = strtolower(trim($value));

        return ($norm === '' || $norm === self::UNKNOWN) ? self::UNKNOWN : $norm;
    }

    /**
     * @return array{product_id: string, product_name: string, attribute: string, status: 'unknown', reason: string}
     */
    protected function missingEntry(string $productId, string $productName, string $attribute, string $reason): array
    {
        return [
            'product_id' => $productId,
            'product_name' => $productName,
            'attribute' => $attribute,
            'status' => self::UNKNOWN,
            'reason' => $reason,
        ];
    }
}
