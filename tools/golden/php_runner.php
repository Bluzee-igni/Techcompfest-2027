<?php
// Dev-only golden runner. Loads UNMODIFIED Laravel source files read-only, with a minimal config() shim.
// Never bootstraps Laravel; never writes anywhere. Usage: php php_runner.php --repo=PATH --op=OP < input.json

namespace App\Models {
    // Stub carrying only the properties read by V2MaterialMatcher::componentMatchKeys().
    class V2MaterialComponent
    {
        public $base_fiber = null;
        public $canonical_material = null;
        public $material_class = null;
    }
}

namespace {
    $opts = getopt('', ['repo:', 'op:']);
    $repo = rtrim((string) ($opts['repo'] ?? ''), '/');
    $op = (string) ($opts['op'] ?? '');
    if ($repo === '' || $op === '') {
        fwrite(STDERR, "usage: --repo=PATH --op=OP\n");
        exit(2);
    }

    $GLOBALS['__material_cfg'] = require $repo.'/config/material_aliases.php';

    function config(string $key, $default = null)
    {
        $prefix = 'material_aliases.';
        if (str_starts_with($key, $prefix)) {
            return $GLOBALS['__material_cfg'][substr($key, strlen($prefix))] ?? $default;
        }

        return $default;
    }

    require_once $repo.'/app/Services/Normalization/MaterialTextNormalizer.php';
    require_once $repo.'/app/Services/Recommendation/V2/V2MaterialMatcher.php';

    $input = json_decode((string) stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $normalizer = new \App\Services\Normalization\MaterialTextNormalizer();

    switch ($op) {
        case 'version':
            $out = PHP_VERSION;
            break;
        case 'dump_config':
            $out = $GLOBALS['__material_cfg'];
            break;
        case 'normalize':
            $out = [];
            foreach ($input as $raw) {
                $out[] = $normalizer->normalize($raw);
            }
            break;
        case 'normalize_list':
            $out = [];
            foreach ($input as $list) {
                $out[] = $normalizer->normalizeList($list);
            }
            break;
        case 'match_keys':
            $method = new \ReflectionMethod(\App\Services\Recommendation\V2\V2MaterialMatcher::class, 'componentMatchKeys');
            $matcher = new \App\Services\Recommendation\V2\V2MaterialMatcher();
            $out = [];
            foreach ($input as $c) {
                $comp = new \App\Models\V2MaterialComponent();
                $comp->base_fiber = $c['base_fiber'];
                $comp->canonical_material = $c['canonical_material'];
                $comp->material_class = $c['material_class'];
                $out[] = $method->invoke($matcher, $comp);
            }
            break;
        case 'match':
            // Re-expression of V2MaterialMatcher::evaluate() L81-82 and L130 (array_intersect on lowercased terms).
            $out = [];
            foreach ($input as $c) {
                $terms = array_values(array_unique(array_map('strtolower', $c['terms'])));
                $out[] = ! empty($terms) && ! empty(array_intersect($terms, $c['keys']));
            }
            break;
        default:
            fwrite(STDERR, "unknown op\n");
            exit(2);
    }

    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
}
