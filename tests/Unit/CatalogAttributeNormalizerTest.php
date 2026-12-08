<?php

namespace Tests\Unit;

use App\Models\Garment;
use App\Models\Material;
use App\Models\V2MaterialComponent;
use App\Models\V2MaterialSection;
use App\Models\V2Product;
use App\Services\Catalog\CatalogAttributeNormalizer;
use App\Services\Catalog\WarmthWeatherCalculator;
use Illuminate\Database\Eloquent\Collection;
use Tests\TestCase;

class CatalogAttributeNormalizerTest extends TestCase
{
    public function test_warmth_enum_is_strict_and_never_guesses_on_unknown_inputs(): void
    {
        $calc = new WarmthWeatherCalculator;

        $this->assertSame('light', $calc->calculateWarmth('light', 'high', 'top'));
        $this->assertSame('moderate', $calc->calculateWarmth('light', 'high', 'outer'));
        $this->assertSame('moderate', $calc->calculateWarmth('medium', 'high', 'top'));
        $this->assertSame('warm', $calc->calculateWarmth('heavy', 'moderate', 'outer'));
        $this->assertSame('warm', $calc->calculateWarmth('medium', 'low', 'top'));

        // Unknown weight or breathability MUST strictly return 'unknown'
        $this->assertSame('unknown', $calc->calculateWarmth('unknown', 'unknown', 'outer'));
        $this->assertSame('unknown', $calc->calculateWarmth(null, 'high', 'top'));
        $this->assertSame('unknown', $calc->calculateWarmth('light', null, 'top'));

        // Weather suitability matches enum strictly
        $this->assertSame('suitable', $calc->calculateWeatherSuitability('light', 'hot_humid'));
        $this->assertSame('unsuitable', $calc->calculateWeatherSuitability('warm', 'hot_humid'));
        $this->assertSame('suitable', $calc->calculateWeatherSuitability('warm', 'cool_windy'));
        $this->assertSame('unknown', $calc->calculateWeatherSuitability('unknown', 'hot_humid'));
        $this->assertSame('unknown', $calc->calculateWeatherSuitability('light', null));
    }

    public function test_v2_product_normalization_marks_missing_attributes_unknown_without_guessing(): void
    {
        $normalizer = new CatalogAttributeNormalizer(new WarmthWeatherCalculator);

        $product = new V2Product([
            'product_id' => 'asos_999',
            'product_name' => 'Cotton T-Shirt',
            'category' => 'top',
            'subcategory' => 't-shirts',
            'price_amount' => 25.0,
            'price_currency' => null,
            'color_families' => ['white'],
            'fit_type' => null,
            'pattern' => null,
            'style_tags' => [],
        ]);

        $section = new V2MaterialSection([
            'section_id' => 'sec_01',
            'section_name' => 'main',
            'section_role' => 'primary_shell',
            'contact_likelihood' => 'likely_direct',
        ]);
        $section->setRelation('components', new Collection([
            new V2MaterialComponent([
                'canonical_material' => 'cotton',
                'percentage' => 100.0,
            ]),
        ]));
        $product->setRelation('sections', new Collection([$section]));

        $result = $normalizer->normalizeV2Product($product, 'hot_humid');

        // All 12 PRD attributes exist
        $expectedKeys = [
            'category', 'color', 'color_family', 'pattern', 'formality', 'fit_type',
            'material', 'texture', 'weight_class', 'breathability', 'warmth', 'weather_suitability',
        ];
        $this->assertSame($expectedKeys, array_keys($result['attributes']));

        // Available catalog attributes
        $this->assertSame('top', $result['attributes']['category']);
        $this->assertSame(['white'], $result['attributes']['color_family']);
        $this->assertSame(['cotton'], $result['attributes']['material']);
        $this->assertSame('casual', $result['attributes']['formality']);
        $this->assertSame('computed', $result['attribute_sources']['formality']);

        // Unknown physical/missing attributes are NEVER fabricated
        $this->assertSame('unknown', $result['attributes']['fit_type']);
        $this->assertSame('unknown', $result['attributes']['pattern']);
        $this->assertSame('unknown', $result['attributes']['texture']);
        $this->assertSame('unknown', $result['attributes']['weight_class']);
        $this->assertSame('unknown', $result['attributes']['breathability']);
        $this->assertSame('unknown', $result['attributes']['warmth']);
        $this->assertSame('unknown', $result['attributes']['weather_suitability']);
        $this->assertContains($result['attributes']['warmth'], WarmthWeatherCalculator::WARMTH_VALUES);

        $missingAttrs = array_column($result['missing_data'], 'attribute');
        $this->assertContains('fit_type', $missingAttrs);
        $this->assertContains('texture', $missingAttrs);
        $this->assertContains('weight_class', $missingAttrs);
        $this->assertContains('breathability', $missingAttrs);
        $this->assertContains('warmth', $missingAttrs);
        $this->assertContains('price_currency', $missingAttrs);
    }

    public function test_v0_garment_with_verified_material_computes_warmth_and_weather_suitability(): void
    {
        $normalizer = new CatalogAttributeNormalizer(new WarmthWeatherCalculator);

        $material = new Material([
            'name' => 'Katun Combed 30s',
            'composition' => '100% Cotton Combed 30s',
            'texture' => 'smooth',
            'weight_class' => 'light',
            'breathability_note' => 'high',
        ]);
        $garment = new Garment([
            'name' => 'Kemeja Katun',
            'category' => 'top',
            'fit_type' => 'loose',
            'suitable_activities' => ['casual_outdoor'],
        ]);
        $garment->id = 1;
        $garment->setRelation('material', $material);

        $result = $normalizer->normalizeV0Garment($garment, 'hot_humid');

        $this->assertSame('light', $result['attributes']['warmth']);
        $this->assertSame('computed', $result['attribute_sources']['warmth']);
        $this->assertSame('suitable', $result['attributes']['weather_suitability']);
        $this->assertSame('computed', $result['attribute_sources']['weather_suitability']);
        $this->assertSame('smooth', $result['attributes']['texture']);
        $this->assertSame('unknown', $result['attributes']['pattern']);
    }
}
