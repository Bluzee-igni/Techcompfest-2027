"""Unit, regression, and integration tests for ASOS & WFC Unified Product Catalog."""

import json
import sys
import unittest
from pathlib import Path

PIPELINE_DIR = Path(__file__).resolve().parent
ASOS_PIPE_DIR = PIPELINE_DIR / "pipelines" / "asos"
if str(PIPELINE_DIR) not in sys.path:
    sys.path.insert(0, str(PIPELINE_DIR))
if str(ASOS_PIPE_DIR) not in sys.path:
    sys.path.insert(0, str(ASOS_PIPE_DIR))

import classify_products as asos_classifier
from mappings import (
    CANONICAL_FIBER_TAXONOMY,
    FIBER_ALIAS_MAP,
    FIBER_DECOMPOSITION_MAP,
    KNOWN_FIBERS,
    MATERIAL_CLASS_MAP,
    MATERIAL_CLASS_VALUES,
    NON_FIBER_CANONICAL_MATERIALS,
    UNCERTAIN_CANONICAL_DECOMPOSITIONS,
    UNCERTAIN_FIBER_TERMS,
    decompose_canonical_fiber,
)
from normalize import (
    ASOS_INPUT_PATH,
    ASOS_OUTPUT_PATH,
    UNIFIED_SCHEMA_KEYS,
    WFC_INPUT_PATH,
    WFC_OUTPUT_PATH,
    clean_image_urls,
    normalize_asos_record,
    normalize_colors_shared,
    normalize_fiber_name,
    normalize_wfc_record,
    parse_material_fibers,
    parse_price_amount,
    resolve_material_fibers_with_provenance,
)
from validate import validate_unified_dataset, validate_unified_record


class TestSharedNormalizersAndAuditRegressions(unittest.TestCase):
    def test_price_parsing(self) -> None:
        self.assertEqual(parse_price_amount("49.99"), 49.99)
        self.assertEqual(parse_price_amount("Now  38.25"), 38.25)
        self.assertEqual(parse_price_amount("From  35.00"), 35.0)
        self.assertEqual(parse_price_amount(28.99), 28.99)
        self.assertIsNone(parse_price_amount("N/A"))
        self.assertIsNone(parse_price_amount("0"))
        self.assertIsNone(parse_price_amount(-5))
        self.assertIsNone(parse_price_amount(None))
        self.assertIsNone(parse_price_amount(True))

    def test_aud01_material_extraction_priority_and_fibers(self) -> None:
        # asos_122677136: Main: 100% Polyester must win over "fabric: ... Lining: 92% Duck Down, 8% Feather"
        self.assertEqual(
            parse_material_fibers(
                "Smooth woven fabric: padded for warmthLining: 92% Duck Down, 8% Feather, Main: 100% Polyester."
            ),
            [{"fiber": "polyester", "percentage": 100}],
        )
        # asos_126452123: modacrylic must be recognized
        self.assertEqual(
            parse_material_fibers(
                "Faux fur: super-soft synthetic fabricLining: 55% Polyester, 45% Viscose, Main: 78% Modacrylic, 22% Polyester."
            ),
            [{"fiber": "modacrylic", "percentage": 78}, {"fiber": "polyester", "percentage": 22}],
        )
        # wfc_7820057247883: pbt must be recognized
        self.assertEqual(
            parse_material_fibers("37% Acrylic, 28% Polyamide, 20% Pbt, 15% Polyester"),
            [
                {"fiber": "acrylic", "percentage": 37},
                {"fiber": "polyamide", "percentage": 28},
                {"fiber": "pbt", "percentage": 20},
                {"fiber": "polyester", "percentage": 15},
            ],
        )
        # wfc_7819287625867: modifiers between % and fiber
        self.assertEqual(
            parse_material_fibers("Made with a 100% synthetic vegan leather upper."),
            [{"fiber": "faux leather", "percentage": 100}],
        )
        # Additional fibers: merino wool, waxed cotton, thermoplastic polyurethane, polyethersulfone
        self.assertEqual(parse_material_fibers("Main: 100% Merino wool."), [{"fiber": "merino wool", "percentage": 100}])
        self.assertEqual(parse_material_fibers("Main: 100% Waxed Cotton."), [{"fiber": "waxed cotton", "percentage": 100}])
        self.assertEqual(
            parse_material_fibers("Main: 100% Thermoplastic Polyurethane."),
            [{"fiber": "thermoplastic polyurethane", "percentage": 100}],
        )
        self.assertEqual(
            parse_material_fibers("Main: 100% Polyethersulfone."),
            [{"fiber": "polyethersulfone", "percentage": 100}],
        )
        # Preserve general labels like 'other fibres' and allow partial sums without forcing 100%
        self.assertEqual(
            parse_material_fibers("Main: 80% Other fibres, 20% Wool."),
            [{"fiber": "other fibres", "percentage": 80}, {"fiber": "wool", "percentage": 20}],
        )
        # No percentage -> empty list (never fabricate numbers)
        self.assertEqual(parse_material_fibers("Polyester, Spandex"), [])
        self.assertEqual(parse_material_fibers("120% Cotton"), [])

    def test_aud02_aud05_aud08_asos_brand_extraction(self) -> None:
        cases = [
            (
                "Only exclusive quilted coat in black",
                "https://www.asos.com/only/only-exclusive-quilted-coat/prd/1",
                "Coats & Jackets by OnlyExclusive to ASOSFixed hood",
                "Only",
            ),
            (
                "The North Face Training mountain jacket in black",
                "https://www.asos.com/the-north-face/tnf-training/prd/2",
                "Jacket by The North FaceTraining is now in session",
                "The North Face",
            ),
            (
                "Vans Jacket with lining in black",
                "https://www.asos.com/vans/vans-jacket/prd/3",
                "Coats & Jackets by VansJacket upgrade: check",
                "Vans",
            ),
            (
                "Bershka corset top in black",
                "https://www.asos.com/bershka/bershka-corset/prd/4",
                "Top by BershkaCorset style",
                "Bershka",
            ),
            (
                "& Other Stories relaxed short coat in check",
                "https://www.asos.com/other-stories/coat/prd/5",
                "Coats & Jackets by & Other StoriesStand out, stay warm",
                "& Other Stories",
            ),
            (
                "Mamalicious Maternity gilet in black",
                "https://www.asos.com/mama-licious/gilet/prd/6",
                "Coats & Jackets by Mama.liciousLow-key layering",
                "Mama.licious",
            ),
            (
                "Topshop Petite trench coat in stone",
                "https://www.asos.com/topshop-petite/trench/prd/7",
                "Petite coat by Topshop PetiteThat new-coat feeling",
                "Topshop",
            ),
            (
                "River Island Plus blazer in navy",
                "https://www.asos.com/river-island-plus/blazer/prd/8",
                "Plus-size blazer by River Island PlusThrow on",
                "River Island",
            ),
        ]
        for idx, (name, url, pd, expected_brand) in enumerate(cases, start=1):
            rec = {
                "category": "outer",
                "data": {
                    "sku": f"99900{idx}",
                    "url": url,
                    "name": name,
                    "price": "40.00",
                    "color": "Black",
                    "images": "['https://images.asos-media.com/test.jpg']",
                },
                "extracted": {"Product Details": pd, "About Me": "Main: 100% Polyester."},
            }
            unified, err = normalize_asos_record(rec)
            self.assertIsNone(err)
            assert unified is not None
            self.assertEqual(unified["brand"], expected_brand)

    def test_aud03_wfc_html_and_narrative_cleaning(self) -> None:
        # wfc_7820060229771 pattern: raw HTML inside supplier_description
        wfc_html_item = {
            "id": "7820060229771",
            "title": "Chic Double Layered Ruffle Sleeve Sweater Top",
            "url": "https://livostyle.com/products/test-sweater",
            "product_type": "Sweater",
            "category": {"name": "Sweaters", "full_path": "Apparel & Accessories > Clothing > Sweaters"},
            "price": {"min_usd": 32.0, "currency": "USD"},
            "variants": [{"options": {"Color": "Mustard"}}],
            "metafields": {
                "material": "Acrylic, Polyamide, PBT",
                "care": "Machine wash cold",
                "supplier_description": (
                    "<p>Warm knit top.</p><h3>Care</h3><ul><li><strong>Composition:</strong> "
                    "40% Acrylic, 32% Polyamide, 28% PBT</li><li><strong>Care:</strong> "
                    "Machine wash cold, tumble dry low</li></ul>"
                ),
            },
            "description": "A mustard sweater top with double-layered ruffle sleeves.",
            "featured_image_url": "https://cdn.example.com/sweater.webp",
            "images": [],
        }
        unified, err = normalize_wfc_record(wfc_html_item)
        self.assertIsNone(err)
        assert unified is not None
        self.assertEqual(unified["material_composition_raw"], "40% Acrylic, 32% Polyamide, 28% PBT")
        self.assertNotIn("<", unified["material_composition_raw"] or "")
        self.assertEqual(
            unified["material_fibers"],
            [
                {"fiber": "acrylic", "percentage": 40},
                {"fiber": "polyamide", "percentage": 32},
                {"fiber": "pbt", "percentage": 28},
            ],
        )

        # wfc_7820088934539 pattern: truncated "100% Premium" in description, full in supplier_description
        wfc_fallback_item = {
            "id": "7820088934539",
            "title": "Floral & Stripe Dolman Sleeve Top",
            "url": "https://livostyle.com/products/test-cotton",
            "product_type": "Top",
            "category": {"name": "Clothing Tops", "full_path": "Apparel & Accessories > Clothing > Clothing Tops"},
            "price": {"min_usd": 24.0, "currency": "USD"},
            "variants": [{"options": {"Color": "Ivory"}}],
            "metafields": {
                "material": "Cotton",
                "supplier_description": "<p>Crafted from luxurious 100% premium cotton, this top feels soft.</p>",
            },
            "description": "A relaxed top. Why you'll reach for it 100% Premium — holds shape through washes.",
            "featured_image_url": "https://cdn.example.com/top.webp",
            "images": [],
        }
        unified_fb, err_fb = normalize_wfc_record(wfc_fallback_item)
        self.assertIsNone(err_fb)
        assert unified_fb is not None
        self.assertEqual(unified_fb["material_fibers"], [{"fiber": "cotton", "percentage": 100}])
        self.assertEqual(unified_fb["material_composition_raw"], "100% premium cotton")

    def test_aud04_one_piece_taxonomy_and_exclusions(self) -> None:
        # Verified dress recovers into one_piece, while night dress and beach dress stay excluded
        dress_rec = {
            "row_number": 99991,
            "data": {"name": "ASOS DESIGN midi shirt dress in sage"},
            "extracted": {"Product Details": "Dresses by ASOS DESIGN"},
        }
        night_rec = {
            "row_number": 99992,
            "data": {"name": "ASOS DESIGN satin night dress in black"},
            "extracted": {"Product Details": "Nightwear by ASOS DESIGN"},
        }
        beach_rec = {
            "row_number": 99993,
            "data": {"name": "River Island kaftan beach dress in purple"},
            "extracted": {"Product Details": "Swimwear & Beachwear by River Island"},
        }
        self.assertEqual(asos_classifier.classify(dress_rec), ("accepted", "one_piece"))
        self.assertEqual(asos_classifier.classify(night_rec), ("excluded", None))
        self.assertEqual(asos_classifier.classify(beach_rec), ("excluded", None))

    def test_aud06_color_mapping_and_non_color_exclusions(self) -> None:
        raw, fam = normalize_colors_shared([
            "BLACK", "Mink", "Birch", "Mushroom", "Oat", "Burgandy", "Royal", "Moss", "Hazelnut", "Mono"
        ])
        self.assertEqual(
            fam,
            ["black", "neutral", "red", "blue", "green", "brown", "multicolor"],
        )
        self.assertEqual(len(raw), 10)

        # Non-color descriptors and pattern names must NOT be mapped to color families
        raw_nc, fam_nc = normalize_colors_shared(["Medium", "Dark", "Light", "Check", "Plaid", "Leopard Print"])
        self.assertEqual(raw_nc, ["Medium", "Dark", "Light", "Check", "Plaid", "Leopard Print"])
        self.assertEqual(fam_nc, [])

    def test_aud07_pattern_mapping_and_construction_exclusions(self) -> None:
        def _make_wfc(pat: str) -> dict:
            return {
                "id": "888",
                "title": "Test Blouse",
                "url": "https://livostyle.com/products/888",
                "category": {"name": "Blouses", "full_path": "Apparel & Accessories > Clothing > Blouses"},
                "price": {"min_usd": 20.0, "currency": "USD"},
                "variants": [],
                "metafields": {"pattern": pat},
                "images": [],
            }

        self.assertEqual(normalize_wfc_record(_make_wfc("Gingham"))[0]["pattern"], "plaid")
        self.assertEqual(normalize_wfc_record(_make_wfc("Check Plaid"))[0]["pattern"], "plaid")
        self.assertEqual(normalize_wfc_record(_make_wfc("Snake print"))[0]["pattern"], "animal_print")
        self.assertEqual(normalize_wfc_record(_make_wfc("Chevron"))[0]["pattern"], "geometric")
        self.assertEqual(normalize_wfc_record(_make_wfc("Star Print"))[0]["pattern"], "printed")
        # Material/construction attributes must map to None, not pattern
        for construction in ("Openwork", "Mesh", "Eyelet", "Melange", "Sequin", "Woven"):
            self.assertIsNone(normalize_wfc_record(_make_wfc(construction))[0]["pattern"])

    def test_image_url_parsing_and_deduplication(self) -> None:
        raw_str = "['https://example.com/a.jpg', 'not-a-url', 'https://example.com/a.jpg', 'https://example.com/b.jpg']"
        self.assertEqual(
            clean_image_urls(raw_str),
            ["https://example.com/a.jpg", "https://example.com/b.jpg"],
        )

    def test_aud10_validator_quality_warnings_non_fatal(self) -> None:
        sample = {
            "product_id": "wfc_1",
            "source_dataset": "wfc",
            "source_url": "https://example.com/p/1",
            "product_name": "Test Sweater",
            "category": "outer",
            "subcategory": "sweater",
            "brand": None,
            "price_amount": 30.0,
            "price_currency": "USD",
            "colors_raw": ["Black"],
            "color_families": ["black"],
            "fit_type": "regular",
            "pattern": "solid",
            "style_tags": [],
            "seasons": [],
            "description": "<p>Warm sweater</p>",
            "material_composition_raw": "Care: Machine wash cold, 80% Acrylic",
            "material_fibers": [{"fiber": "acrylic", "percentage": 80}],
            "care_notes": "Machine wash cold",
            "material_id": None,
            "image_urls": ["https://example.com/img.jpg"],
            "provenance_checked_at": None,
        }
        report = validate_unified_dataset([sample], expected_source="wfc")
        self.assertTrue(report["passed"])  # Quality warnings are non-fatal
        self.assertEqual(report["quality_warnings"]["partial_fiber_composition_count"], 1)
        self.assertEqual(report["quality_warnings"]["raw_html_in_text_count"], 1)
        self.assertEqual(report["quality_warnings"]["long_or_care_in_composition_count"], 1)

    def test_material_taxonomy_aliases_distinct_and_uncertain_terms(self) -> None:
        # 1. Approved aliases map to exact same canonical name (case + whitespace insensitive)
        alias_cases = [
            ("Spandex", "elastane"),
            ("  SPANDEX  ", "elastane"),
            ("Elastane", "elastane"),
            ("Metallised  Fibres", "metallic fibres"),
            ("Metallic Fibers", "metallic fibres"),
            ("Metallized Fiber", "metallic fibres"),
            ("Real Leather", "leather"),
            ("Vegan Leather", "faux leather"),
            ("Tencel   Lyocell", "lyocell"),
        ]
        for raw, expected in alias_cases:
            res = normalize_fiber_name(raw)
            self.assertEqual(res["canonical_fiber"], expected)
            self.assertTrue(res["is_known"])

        # 2. Distinct fibers must NEVER merge into unrelated categories (incl. faux suede != suede)
        self.assertEqual(normalize_fiber_name("Faux Suede")["canonical_fiber"], "faux suede")
        self.assertEqual(normalize_fiber_name("Faux Suede")["status"], "canonical")
        self.assertEqual(normalize_fiber_name("Suede")["canonical_fiber"], "suede")
        self.assertEqual(normalize_fiber_name("Organic Cotton")["canonical_fiber"], "organic cotton")
        self.assertEqual(normalize_fiber_name("Waxed Cotton")["canonical_fiber"], "waxed cotton")
        self.assertEqual(normalize_fiber_name("Merino Wool")["canonical_fiber"], "merino wool")
        self.assertEqual(normalize_fiber_name("Modacrylic")["canonical_fiber"], "modacrylic")

        # 3. Standalone promoted fibers normalize as canonical while remaining uncertain terms stay flagged
        for canonical_promoted in ("Rayon", "Nylon"):
            res = normalize_fiber_name(canonical_promoted)
            self.assertEqual(res["canonical_fiber"], canonical_promoted.lower())
            self.assertEqual(res["status"], "canonical")
            self.assertTrue(res["is_known"])

        for uncertain in ("Tencel", "Thermoplastic Polyurethane", "Fleece", "Other Fibres", "Other Materials"):
            res = normalize_fiber_name(uncertain)
            self.assertEqual(res["canonical_fiber"], uncertain.lower())
            self.assertEqual(res["status"], "uncertain_review")
            self.assertTrue(res["is_known"])

        # 4. Unrecognized fiber names are preserved verbatim without guessing
        unknown = normalize_fiber_name("  Pineapple   Leaf ")
        self.assertEqual(unknown["raw_fiber"], "Pineapple Leaf")
        self.assertEqual(unknown["canonical_fiber"], "pineapple leaf")
        self.assertEqual(unknown["status"], "unrecognized")
        self.assertFalse(unknown["is_known"])

    def test_material_taxonomy_compositions_preserve_percentages_order_and_provenance(self) -> None:
        # Single-fiber compositions with canonical aliases
        self.assertEqual(parse_material_fibers("100% Spandex"), [{"fiber": "elastane", "percentage": 100}])
        self.assertEqual(parse_material_fibers("Main: 100% Real leather."), [{"fiber": "leather", "percentage": 100}])
        self.assertEqual(parse_material_fibers("Main: 100% Tencel lyocell."), [{"fiber": "lyocell", "percentage": 100}])
        self.assertEqual(parse_material_fibers("100% synthetic faux suede"), [{"fiber": "faux suede", "percentage": 100}])

        # Blend compositions preserve ALL components, order, and percentages (incl. rayon+viscose & nylon+polyamide)
        rv = parse_material_fibers("Main: 55% Rayon, 45% Viscose.")
        self.assertEqual(rv, [{"fiber": "rayon", "percentage": 55}, {"fiber": "viscose", "percentage": 45}])
        np_blend = parse_material_fibers("Fine knitMain: 61% Viscose, 20% Nylon, 19% Polyamide.")
        self.assertEqual(
            np_blend,
            [
                {"fiber": "viscose", "percentage": 61},
                {"fiber": "nylon", "percentage": 20},
                {"fiber": "polyamide", "percentage": 19},
            ],
        )
        # Regional spelling & alias blend retains component order and percentages
        self.assertEqual(
            parse_material_fibers("Main: 89% Polyamide, 8% Polyester, 3% Metallised fibres."),
            [
                {"fiber": "polyamide", "percentage": 89},
                {"fiber": "polyester", "percentage": 8},
                {"fiber": "metallic fibres", "percentage": 3},
            ],
        )
        self.assertEqual(
            parse_material_fibers("95% Polyester, 5% Spandex"),
            [{"fiber": "polyester", "percentage": 95}, {"fiber": "elastane", "percentage": 5}],
        )

        # Provenance helper separates raw_fiber, canonical_fiber, percentage, status without mutating input
        source_fibers = [
            {"fiber": "Spandex", "percentage": 5},
            {"fiber": "Rayon", "percentage": 90},
            {"fiber": "Tencel", "percentage": 5},
        ]
        snapshot = [dict(x) for x in source_fibers]
        prov = resolve_material_fibers_with_provenance(source_fibers)
        self.assertEqual(source_fibers, snapshot)
        self.assertEqual(
            prov,
            [
                {"raw_fiber": "Spandex", "canonical_fiber": "elastane", "percentage": 5, "status": "mapped_alias"},
                {"raw_fiber": "Rayon", "canonical_fiber": "rayon", "percentage": 90, "status": "canonical"},
                {"raw_fiber": "Tencel", "canonical_fiber": "tencel", "percentage": 5, "status": "uncertain_review"},
            ],
        )

        # Normalization never alters source record dict or leaves high-elastane values altered
        raw_rec = {
            "category": "one_piece",
            "data": {
                "sku": "999888",
                "url": "https://www.asos.com/brand/dress/prd/999888",
                "name": "Brand dress in black",
                "price": "50.00",
                "color": "Black",
                "images": "['https://images.asos-media.com/test.jpg']",
            },
            "extracted": {
                "Product Details": "Dresses by Brand",
                "About Me": "Main: 95% Elastane, 5% Polyester.",
            },
        }
        rec_copy = json.loads(json.dumps(raw_rec))
        unified, err = normalize_asos_record(raw_rec)
        self.assertIsNone(err)
        self.assertEqual(raw_rec, rec_copy)
        assert unified is not None
        self.assertEqual(unified["material_fibers"], [{"fiber": "elastane", "percentage": 95}, {"fiber": "polyester", "percentage": 5}])

    def test_stage10_approved_tokens_and_rejected_collision_or_ambiguous_terms(self) -> None:
        # 1. Newly approved canonicals & verified zero-collision aliases
        expected_cases = [
            ("Main: 92% Cotton, 8% Flax.", [{"fiber": "cotton", "percentage": 92}, {"fiber": "linen", "percentage": 8}]),
            (
                "Main: 56% Polyester, 35% Lurex metallic fibre, 9% Elastane.",
                [
                    {"fiber": "polyester", "percentage": 56},
                    {"fiber": "metallic fibres", "percentage": 35},
                    {"fiber": "elastane", "percentage": 9},
                ],
            ),
            ("Main: 68% Cellulose Acetate, 32% Viscose.", [{"fiber": "acetate", "percentage": 68}, {"fiber": "viscose", "percentage": 32}]),
            ("Main: 100% Polyvinylchloride.", [{"fiber": "pvc", "percentage": 100}]),
            (
                "Main: 52% Viscose, 28% polybutylene terephthalate, 20% Nylon.",
                [
                    {"fiber": "viscose", "percentage": 52},
                    {"fiber": "pbt", "percentage": 28},
                    {"fiber": "nylon", "percentage": 20},
                ],
            ),
            ("Body: 92% Polyacrylic, 8% Spandex.", [{"fiber": "acrylic", "percentage": 92}, {"fiber": "elastane", "percentage": 8}]),
            ("Main: 93% Cotton, 7% Recycled Elastane.", [{"fiber": "cotton", "percentage": 93}, {"fiber": "recycled elastane", "percentage": 7}]),
            (
                "Wool-rich knitMain: 60% Wool, 27% Polyamide, 10% YAK, 3% Elastane.",
                [
                    {"fiber": "wool", "percentage": 60},
                    {"fiber": "polyamide", "percentage": 27},
                    {"fiber": "yak", "percentage": 10},
                    {"fiber": "elastane", "percentage": 3},
                ],
            ),
            ("Main: 65% Polyester, 35% Polyethylene.", [{"fiber": "polyester", "percentage": 65}, {"fiber": "polyethylene", "percentage": 35}]),
            # asos_123128807 bugfix: Main: 100% Polyethylene must win over Backing/Lining: 100% Polyester
            (
                "Woven fabric: sequin embellishedBacking: 100% Polyester, Lining: 100% Polyester, Main: 100% Polyethylene.",
                [{"fiber": "polyethylene", "percentage": 100}],
            ),
            ("50% PU / 50% polyester", [{"fiber": "polyurethane", "percentage": 50}, {"fiber": "polyester", "percentage": 50}]),
        ]
        for raw_text, expected in expected_cases:
            self.assertEqual(parse_material_fibers(raw_text), expected, msg=raw_text)

        # 2. Collision-blocked trademark/descriptor/non-fiber/ambiguous tokens MUST stay unmapped
        # asos_121184336: adding lycra elastane would collide with Elastane in the same Main clause
        self.assertEqual(
            parse_material_fibers("Stretch, plain-woven fabricMain: 75% Polyester, 19% Lycra elastane, 6% Elastane."),
            [{"fiber": "polyester", "percentage": 75}, {"fiber": "elastane", "percentage": 6}],
        )
        # asos_128138941: elastic collides with Elastane in the same Main clause
        self.assertEqual(
            parse_material_fibers("Main: 68% Elastic, 32% Elastane."),
            [{"fiber": "elastane", "percentage": 32}],
        )
        for rejected in ("Wood", "Aluminium", "Metal", "Polycarbonate", "Bamboo", "Canvas", "Shell", "TBC", "Polyacrylate", "Metallised fibre mixed", "Span"):
            info = normalize_fiber_name(rejected)
            self.assertFalse(info["is_known"], msg=f"Token {rejected!r} must remain excluded")

    def test_stage10_wfc_selective_source_recovery_and_exclusions(self) -> None:
        def _make_wfc(pid: str, desc: str, supp: str, meta: str = "Polyester, Spandex") -> dict:
            return {
                "id": pid,
                "title": "Test Garment",
                "url": f"https://livostyle.com/products/{pid}",
                "product_type": "Top",
                "category": {"name": "Clothing Tops", "full_path": "Apparel & Accessories > Clothing > Clothing Tops"},
                "price": {"min_usd": 35.0, "currency": "USD"},
                "variants": [{"options": {"Color": "Black"}}],
                "metafields": {"material": meta, "supplier_description": supp},
                "description": desc,
                "featured_image_url": "https://cdn.example.com/item.webp",
                "images": [],
            }

        # 1. Decimal-strip recovery (wfc_7820120981643 pattern)
        u_dec, err = normalize_wfc_record(
            _make_wfc(
                "7820120981643",
                "Fabric & care 5% Polyester, 5% Spandex. Machine wash cold.",
                "<p>Material: 98.5% Polyester, 1.5% Spandex</p>",
            )
        )
        self.assertIsNone(err)
        assert u_dec is not None
        self.assertEqual(u_dec["material_composition_raw"], "98.5% Polyester, 1.5% Spandex")
        self.assertEqual(u_dec["material_fibers"], [{"fiber": "polyester", "percentage": 98.5}, {"fiber": "elastane", "percentage": 1.5}])

        # 2. Decimal-strip + Self:/Contrast: boundary preservation (wfc_7820144279691 pattern)
        u_self, _ = normalize_wfc_record(
            _make_wfc(
                "7820144279691",
                "Fabric & care 2% Cotton, 8% Polyester, 100% Polyester.",
                "<p><strong>Material:</strong> Self: 91.2% Cotton, 8.8% Polyester; Contrast: 100% Polyester.</p>",
                meta="Cotton, Polyester",
            )
        )
        assert u_self is not None
        self.assertEqual(u_self["material_composition_raw"], "91.2% Cotton, 8.8% Polyester")
        self.assertEqual(u_self["material_fibers"], [{"fiber": "cotton", "percentage": 91.2}, {"fiber": "polyester", "percentage": 8.8}])

        # 3. Phrase truncation recovery (wfc_7820141068427 & wfc_7830696231051 patterns)
        u_met, _ = normalize_wfc_record(
            _make_wfc(
                "7820141068427",
                "Fabric & care 70% Polyamide, 30% Metallized.",
                "<ul><li>Fabric: 70% Polyamide, 30% Metallized Fibers</li></ul>",
                meta="Knit",
            )
        )
        assert u_met is not None
        self.assertEqual(u_met["material_fibers"], [{"fiber": "polyamide", "percentage": 70}, {"fiber": "metallic fibres", "percentage": 30}])

        u_pu, _ = normalize_wfc_record(
            _make_wfc(
                "7830696231051",
                "Fabric & care 50% Polyester.",
                "<p>Material composition: 50% PU / 50% Polyester</p>",
                meta="Polyester, Leather",
            )
        )
        assert u_pu is not None
        self.assertEqual(u_pu["material_composition_raw"], "50% PU / 50% Polyester")
        self.assertEqual(u_pu["material_fibers"], [{"fiber": "polyurethane", "percentage": 50}, {"fiber": "polyester", "percentage": 50}])

        # 4. Non-recovery guards MUST leave duplicate-fiber (wfc_7820147622027) and multi-panel (wfc_7821994492043) unresolved
        u_dup_src, _ = normalize_wfc_record(
            _make_wfc(
                "7820147622027",
                "Fabric & care 59% Recycled, 21% Polyester, 11% Polyester, 8% Wool.",
                "<p>Material: 59% Recycled Polyester, 21% Polyester, 11% Polyester, 8% Wool, 1% Spandex</p>",
                meta="Polyester, Spandex, Wool",
            )
        )
        assert u_dup_src is not None
        self.assertEqual(sum(x["percentage"] for x in u_dup_src["material_fibers"]), 29)

        u_panel, _ = normalize_wfc_record(
            _make_wfc(
                "7821994492043",
                "Fabric & care 85% Recycled, 15% Spandex, 88% Polyester, 12% Spandex.",
                "<ul><li>Top: 85% Recycled Nylon, 15% Spandex</li><li>Bottom: 88% Polyester, 12% Spandex</li></ul>",
                meta="Polyester, Spandex, Nylon",
            )
        )
        assert u_panel is not None
        self.assertEqual(sum(x["percentage"] for x in u_panel["material_fibers"]), 15)

        # 5. Validator structurally rejects intra-record duplicate canonical fibers
        bad_dup_record = dict(u_pu)
        bad_dup_record["material_fibers"] = [{"fiber": "polyester", "percentage": 65}, {"fiber": "polyester", "percentage": 35}]
        errs = validate_unified_record(bad_dup_record, expected_source="wfc")
        self.assertTrue(any("duplicate canonical fiber" in e for e in errs))

    def test_stage12_2_1_taxonomy_inventory_and_material_classes(self) -> None:
        # 1. Exact Stage 12.5A taxonomy inventory & mutual disjointness
        self.assertEqual(len(CANONICAL_FIBER_TAXONOMY), 50)
        self.assertEqual(len(FIBER_ALIAS_MAP), 24)
        self.assertEqual(len(UNCERTAIN_FIBER_TERMS), 5)
        self.assertEqual(len(KNOWN_FIBERS), 79)
        self.assertEqual(set(KNOWN_FIBERS), CANONICAL_FIBER_TAXONOMY | set(FIBER_ALIAS_MAP) | set(UNCERTAIN_FIBER_TERMS))
        self.assertTrue(CANONICAL_FIBER_TAXONOMY.isdisjoint(set(FIBER_ALIAS_MAP)))
        self.assertTrue(CANONICAL_FIBER_TAXONOMY.isdisjoint(set(UNCERTAIN_FIBER_TERMS)))

        # 2. Classification & decomposition tables cover every canonical/uncertain term cleanly
        self.assertEqual(len(MATERIAL_CLASS_VALUES), 9)
        self.assertEqual(set(MATERIAL_CLASS_MAP), CANONICAL_FIBER_TAXONOMY | set(UNCERTAIN_FIBER_TERMS))
        self.assertEqual(set(MATERIAL_CLASS_MAP.values()), set(MATERIAL_CLASS_VALUES))
        self.assertEqual(len(FIBER_DECOMPOSITION_MAP), 8)
        self.assertEqual(len(UNCERTAIN_CANONICAL_DECOMPOSITIONS), 2)
        self.assertEqual(len(NON_FIBER_CANONICAL_MATERIALS), 12)

        for table in (FIBER_DECOMPOSITION_MAP, UNCERTAIN_CANONICAL_DECOMPOSITIONS, NON_FIBER_CANONICAL_MATERIALS):
            self.assertTrue(set(table).issubset(CANONICAL_FIBER_TAXONOMY))
        self.assertTrue(set(FIBER_DECOMPOSITION_MAP).isdisjoint(set(UNCERTAIN_CANONICAL_DECOMPOSITIONS)))
        self.assertTrue(set(FIBER_DECOMPOSITION_MAP).isdisjoint(set(NON_FIBER_CANONICAL_MATERIALS)))
        self.assertTrue(set(UNCERTAIN_CANONICAL_DECOMPOSITIONS).isdisjoint(set(NON_FIBER_CANONICAL_MATERIALS)))

        for spec in FIBER_DECOMPOSITION_MAP.values():
            base = spec["base_fiber"]
            self.assertIn(base, CANONICAL_FIBER_TAXONOMY)
            self.assertEqual(MATERIAL_CLASS_MAP[base], "fiber")

        # 3. Exhaustive base_fiber invariant across all 55 terms + 24 aliases
        for term in set(MATERIAL_CLASS_MAP) | set(FIBER_ALIAS_MAP):
            res = decompose_canonical_fiber(term)
            self.assertNotIn("finish_or_grade_modifier", res)
            if res["base_fiber"] is not None:
                self.assertEqual(res["material_class"], "fiber", msg=term)
                self.assertIn(res["decomposition_status"], {"exact_base", "decomposed"}, msg=term)
                self.assertIn(res["taxonomy_status"], {"canonical", "mapped_alias"}, msg=term)
            else:
                self.assertIn(res["decomposition_status"], {"non_fiber", "uncertain"}, msg=term)

        # 4. Representative verification for all 9 selected material classes
        class_examples = [
            ("  Polyester  ", "polyester", "fiber", "polyester", "canonical", "exact_base"),
            ("leather", "leather", "hide", None, "canonical", "non_fiber"),
            ("duck down", "duck down", "plumage", None, "canonical", "non_fiber"),
            ("rubber", "rubber", "elastomer", None, "canonical", "non_fiber"),
            ("faux leather", "faux leather", "synthetic_material", None, "canonical", "non_fiber"),
            ("metallic fibres", "metallic fibres", "composite_material", None, "canonical", "non_fiber"),
            ("fleece", "fleece", "fabric_or_construction", None, "uncertain_review", "uncertain"),
            ("other fibres", "other fibres", "other_material", None, "uncertain_review", "uncertain"),
            ("polyethylene", "polyethylene", "uncertain", None, "canonical", "uncertain"),
        ]
        for raw, canon, mclass, base, tstatus, dstatus in class_examples:
            res = decompose_canonical_fiber(raw)
            self.assertEqual(
                res,
                {
                    "canonical_fiber": canon,
                    "material_class": mclass,
                    "base_fiber": base,
                    "sourcing_modifier": None,
                    "treatment_modifier": None,
                    "fiber_variant_modifier": None,
                    "taxonomy_status": tstatus,
                    "decomposition_status": dstatus,
                },
                msg=raw,
            )

        # Determinism & immutability of returned dict
        plain_poly = decompose_canonical_fiber("  Polyester  ")
        plain_poly["base_fiber"] = "MUTATED"
        self.assertEqual(decompose_canonical_fiber("polyester")["base_fiber"], "polyester")

    def test_stage12_2_1_non_fiber_base_exclusion_modifiers_and_uncertain_terms(self) -> None:
        # 1. All 12 audited terms + additional synthetic coatings & aliases MUST have base_fiber=None
        expected_non_fiber_and_ambiguous = [
            ("leather", "leather", "hide", "canonical", "non_fiber"),
            ("suede", "suede", "hide", "canonical", "non_fiber"),
            ("faux leather", "faux leather", "synthetic_material", "canonical", "non_fiber"),
            ("faux suede", "faux suede", "synthetic_material", "canonical", "non_fiber"),
            ("down", "down", "plumage", "canonical", "non_fiber"),
            ("duck down", "duck down", "plumage", "canonical", "non_fiber"),
            ("feather", "feather", "plumage", "canonical", "non_fiber"),
            ("latex", "latex", "elastomer", "canonical", "non_fiber"),
            ("rubber", "rubber", "elastomer", "canonical", "non_fiber"),
            ("metallic fibres", "metallic fibres", "composite_material", "canonical", "non_fiber"),
            ("polyurethane", "polyurethane", "synthetic_material", "canonical", "non_fiber"),
            ("pvc", "pvc", "synthetic_material", "canonical", "non_fiber"),
            ("fleece", "fleece", "fabric_or_construction", "uncertain_review", "uncertain"),
            ("thermoplastic polyurethane", "thermoplastic polyurethane", "uncertain", "uncertain_review", "uncertain"),
            ("polyethylene", "polyethylene", "uncertain", "canonical", "uncertain"),
            ("polyethersulfone", "polyethersulfone", "uncertain", "canonical", "uncertain"),
            # Aliases resolving to non-fiber canonicals must also keep base_fiber=None
            ("Real Leather", "leather", "hide", "mapped_alias", "non_fiber"),
            ("Vegan Leather", "faux leather", "synthetic_material", "mapped_alias", "non_fiber"),
            ("PU", "polyurethane", "synthetic_material", "mapped_alias", "non_fiber"),
            ("Polyvinylchloride", "pvc", "synthetic_material", "mapped_alias", "non_fiber"),
            ("Lurex metallic fibre", "metallic fibres", "composite_material", "mapped_alias", "non_fiber"),
        ]
        for raw, canon, mclass, tstatus, dstatus in expected_non_fiber_and_ambiguous:
            res = decompose_canonical_fiber(raw)
            self.assertEqual(res["canonical_fiber"], canon, msg=raw)
            self.assertEqual(res["material_class"], mclass, msg=raw)
            self.assertIsNone(res["base_fiber"], msg=raw)
            self.assertIsNone(res["sourcing_modifier"], msg=raw)
            self.assertIsNone(res["treatment_modifier"], msg=raw)
            self.assertIsNone(res["fiber_variant_modifier"], msg=raw)
            self.assertEqual(res["taxonomy_status"], tstatus, msg=raw)
            self.assertEqual(res["decomposition_status"], dstatus, msg=raw)

        # 2. Sourcing, treatment, and fiber_variant modifiers are separated cleanly
        modifier_cases = [
            ("recycled polyester", "polyester", "recycled", None, None),
            ("recycled polyamide", "polyamide", "recycled", None, None),
            ("recycled nylon", "nylon", "recycled", None, None),
            ("recycled cotton", "cotton", "recycled", None, None),
            ("organic cotton", "cotton", "organic", None, None),
            ("recycled elastane", "elastane", "recycled", None, None),
            ("waxed cotton", "cotton", None, "waxed", None),
            ("merino wool", "wool", None, None, "merino"),
        ]
        for raw, base, sourcing, treatment, variant in modifier_cases:
            res = decompose_canonical_fiber(raw)
            self.assertEqual(
                res,
                {
                    "canonical_fiber": raw,
                    "material_class": "fiber",
                    "base_fiber": base,
                    "sourcing_modifier": sourcing,
                    "treatment_modifier": treatment,
                    "fiber_variant_modifier": variant,
                    "taxonomy_status": "canonical",
                    "decomposition_status": "decomposed",
                },
                msg=raw,
            )

        # 3. Stage 12.5A promotion: nylon, recycled nylon, and rayon are canonical without aliasing polyamide/viscose
        res_nylon = decompose_canonical_fiber("nylon")
        self.assertEqual(
            res_nylon,
            {
                "canonical_fiber": "nylon",
                "material_class": "fiber",
                "base_fiber": "nylon",
                "sourcing_modifier": None,
                "treatment_modifier": None,
                "fiber_variant_modifier": None,
                "taxonomy_status": "canonical",
                "decomposition_status": "exact_base",
            },
        )
        res_rayon = decompose_canonical_fiber("rayon")
        self.assertEqual(
            res_rayon,
            {
                "canonical_fiber": "rayon",
                "material_class": "fiber",
                "base_fiber": "rayon",
                "sourcing_modifier": None,
                "treatment_modifier": None,
                "fiber_variant_modifier": None,
                "taxonomy_status": "canonical",
                "decomposition_status": "exact_base",
            },
        )
        res_rec_nylon = decompose_canonical_fiber("recycled nylon")
        self.assertEqual(
            res_rec_nylon,
            {
                "canonical_fiber": "recycled nylon",
                "material_class": "fiber",
                "base_fiber": "nylon",
                "sourcing_modifier": "recycled",
                "treatment_modifier": None,
                "fiber_variant_modifier": None,
                "taxonomy_status": "canonical",
                "decomposition_status": "decomposed",
            },
        )
        res_polyamide = decompose_canonical_fiber("polyamide")
        res_rec_polyamide = decompose_canonical_fiber("recycled polyamide")
        self.assertEqual(res_polyamide["base_fiber"], "polyamide")
        self.assertEqual(res_polyamide["decomposition_status"], "exact_base")
        self.assertEqual(res_rec_polyamide["base_fiber"], "polyamide")
        self.assertEqual(res_rec_polyamide["sourcing_modifier"], "recycled")
        self.assertEqual(res_rec_polyamide["decomposition_status"], "decomposed")

        # 4. All 5 remaining uncertain terms remain uncertain_review with base_fiber=None
        for unc in UNCERTAIN_FIBER_TERMS:
            res = decompose_canonical_fiber(unc)
            self.assertEqual(res["canonical_fiber"], unc)
            self.assertEqual(res["material_class"], MATERIAL_CLASS_MAP[unc])
            self.assertIsNone(res["base_fiber"])
            self.assertEqual(res["taxonomy_status"], "uncertain_review")
            self.assertEqual(res["decomposition_status"], "uncertain")

        # 5. Unrecognized strings & near-miss terms MUST NOT use fuzzy matching or prefix stripping
        for unk in ("pineapple leaf", "bamboo", "polyestr", "lycra elastane", "recycled wool", "waxed linen", "merino cashmere"):
            res = decompose_canonical_fiber(unk)
            self.assertEqual(
                res,
                {
                    "canonical_fiber": unk,
                    "material_class": "uncertain",
                    "base_fiber": None,
                    "sourcing_modifier": None,
                    "treatment_modifier": None,
                    "fiber_variant_modifier": None,
                    "taxonomy_status": "unrecognized",
                    "decomposition_status": "unsupported",
                },
                msg=unk,
            )

        # 6. Empty and invalid non-string inputs
        for bad in ("", "   ", "\t\n", None, 0, 123, True, ["cotton"], {"fiber": "cotton"}):
            self.assertEqual(
                decompose_canonical_fiber(bad),
                {
                    "canonical_fiber": None,
                    "material_class": None,
                    "base_fiber": None,
                    "sourcing_modifier": None,
                    "treatment_modifier": None,
                    "fiber_variant_modifier": None,
                    "taxonomy_status": "invalid",
                    "decomposition_status": "unsupported",
                },
                msg=repr(bad),
            )

    def test_stage12_2_1_same_base_fiber_cooccurrence_and_non_collision(self) -> None:
        # 1. Cotton + organic cotton and cotton + waxed cotton without collision
        cotton_blend = parse_material_fibers("Main: 50% Cotton, 50% Organic Cotton.")
        self.assertEqual(
            cotton_blend,
            [{"fiber": "cotton", "percentage": 50}, {"fiber": "organic cotton", "percentage": 50}],
        )
        c_plain = decompose_canonical_fiber(cotton_blend[0]["fiber"])
        c_org = decompose_canonical_fiber(cotton_blend[1]["fiber"])
        c_wax = decompose_canonical_fiber("waxed cotton")
        self.assertEqual(c_plain["base_fiber"], "cotton")
        self.assertEqual(c_org["base_fiber"], "cotton")
        self.assertEqual(c_wax["base_fiber"], "cotton")
        self.assertEqual(len({c_plain["canonical_fiber"], c_org["canonical_fiber"], c_wax["canonical_fiber"]}), 3)
        self.assertEqual(c_org["sourcing_modifier"], "organic")
        self.assertEqual(c_wax["treatment_modifier"], "waxed")

        # 2. Wool + merino wool without collision
        w_plain = decompose_canonical_fiber("wool")
        w_merino = decompose_canonical_fiber("merino wool")
        self.assertEqual(w_plain["base_fiber"], "wool")
        self.assertEqual(w_merino["base_fiber"], "wool")
        self.assertNotEqual(w_plain["canonical_fiber"], w_merino["canonical_fiber"])
        self.assertEqual(w_merino["fiber_variant_modifier"], "merino")

        # 3. Polyamide + recycled polyamide vs co-occurring nylon + polyamide without collision or silent merge
        polyamide_blend = parse_material_fibers("Main: 68% Polyamide, 29% Recycled Polyamide, 3% Elastane.")
        self.assertEqual(
            polyamide_blend,
            [
                {"fiber": "polyamide", "percentage": 68},
                {"fiber": "recycled polyamide", "percentage": 29},
                {"fiber": "elastane", "percentage": 3},
            ],
        )
        p_plain = decompose_canonical_fiber(polyamide_blend[0]["fiber"])
        p_rec = decompose_canonical_fiber(polyamide_blend[1]["fiber"])
        self.assertEqual(p_plain["base_fiber"], "polyamide")
        self.assertEqual(p_rec["base_fiber"], "polyamide")
        self.assertNotEqual(p_plain["canonical_fiber"], p_rec["canonical_fiber"])
        self.assertEqual(p_rec["sourcing_modifier"], "recycled")

        nylon_polyamide_blend = parse_material_fibers("Fine knitMain: 61% Viscose, 20% Nylon, 19% Polyamide.")
        self.assertEqual(
            nylon_polyamide_blend,
            [
                {"fiber": "viscose", "percentage": 61},
                {"fiber": "nylon", "percentage": 20},
                {"fiber": "polyamide", "percentage": 19},
            ],
        )
        self.assertEqual(decompose_canonical_fiber("nylon")["base_fiber"], "nylon")
        self.assertEqual(decompose_canonical_fiber("polyamide")["base_fiber"], "polyamide")

        rayon_viscose_blend = parse_material_fibers("Main: 55% Rayon, 45% Viscose.")
        self.assertEqual(
            rayon_viscose_blend,
            [
                {"fiber": "rayon", "percentage": 55},
                {"fiber": "viscose", "percentage": 45},
            ],
        )
        self.assertEqual(decompose_canonical_fiber("rayon")["base_fiber"], "rayon")
        self.assertEqual(decompose_canonical_fiber("viscose")["base_fiber"], "viscose")

        # 4. Elastane (incl. alias Spandex) + recycled elastane and leather + faux leather
        el_blend = parse_material_fibers("Main: 90% Cotton, 5% Elastane, 5% Recycled Elastane.")
        self.assertEqual(len(el_blend), 3)
        self.assertEqual(sum(x["percentage"] for x in el_blend), 100)
        e_plain = decompose_canonical_fiber("elastane")
        e_alias = decompose_canonical_fiber("Spandex")
        e_rec = decompose_canonical_fiber("recycled elastane")
        self.assertEqual(e_plain["base_fiber"], "elastane")
        self.assertEqual(e_alias["canonical_fiber"], "elastane")
        self.assertEqual(e_alias["taxonomy_status"], "mapped_alias")
        self.assertEqual(e_rec["base_fiber"], "elastane")
        self.assertEqual(e_rec["sourcing_modifier"], "recycled")
        self.assertNotEqual(e_plain["canonical_fiber"], e_rec["canonical_fiber"])

        leather_d = decompose_canonical_fiber("Real Leather")
        faux_d = decompose_canonical_fiber("Vegan Leather")
        self.assertEqual(leather_d["canonical_fiber"], "leather")
        self.assertEqual(leather_d["material_class"], "hide")
        self.assertIsNone(leather_d["base_fiber"])
        self.assertEqual(faux_d["canonical_fiber"], "faux leather")
        self.assertEqual(faux_d["material_class"], "synthetic_material")
        self.assertIsNone(faux_d["base_fiber"])

    def test_stage12_5b_trademark_symbol_normalization_and_preservation(self) -> None:
        # 1. Explicit trademarked phrases resolve via existing aliases while preserving raw text
        for raw, expected_canon in (
            ("TENCEL™ Lyocell", "lyocell"),
            ("TENCEL® Lyocell", "lyocell"),
            ("Spandex®", "elastane"),
        ):
            res = normalize_fiber_name(raw)
            self.assertEqual(res["raw_fiber"], raw)
            self.assertEqual(res["canonical_fiber"], expected_canon)
            self.assertEqual(res["status"], "mapped_alias")

            dec = decompose_canonical_fiber(raw)
            self.assertEqual(dec["canonical_fiber"], expected_canon)
            self.assertEqual(dec["base_fiber"], expected_canon)
            self.assertEqual(dec["taxonomy_status"], "mapped_alias")
            self.assertEqual(dec["decomposition_status"], "exact_base")

        # 2. Bare trademarked TENCEL remains uncertain without guessing Lyocell vs Modal
        bare_norm = normalize_fiber_name("TENCEL™")
        self.assertEqual(bare_norm["raw_fiber"], "TENCEL™")
        self.assertEqual(bare_norm["canonical_fiber"], "tencel")
        self.assertEqual(bare_norm["status"], "uncertain_review")

        bare_dec = decompose_canonical_fiber("TENCEL™")
        self.assertEqual(bare_dec["canonical_fiber"], "tencel")
        self.assertIsNone(bare_dec["base_fiber"])
        self.assertEqual(bare_dec["taxonomy_status"], "uncertain_review")
        self.assertEqual(bare_dec["decomposition_status"], "uncertain")

        # 3. Percentage phrase extraction keeps existing non-trademark behavior intact
        self.assertEqual(parse_material_fibers("100% TENCEL™ Lyocell"), [{"fiber": "lyocell", "percentage": 100}])
        self.assertEqual(parse_material_fibers("100% TENCEL™"), [{"fiber": "tencel", "percentage": 100}])
        self.assertEqual(
            parse_material_fibers("95% Cotton, 5% Spandex®"),
            [{"fiber": "cotton", "percentage": 95}, {"fiber": "elastane", "percentage": 5}],
        )
        self.assertEqual(parse_material_fibers("100% Tencel"), [{"fiber": "tencel", "percentage": 100}])
        self.assertEqual(parse_material_fibers("100% Tencel Lyocell"), [{"fiber": "lyocell", "percentage": 100}])
        self.assertEqual(
            parse_material_fibers("60% Cotton, 40% Polyester"),
            [{"fiber": "cotton", "percentage": 60}, {"fiber": "polyester", "percentage": 40}],
        )


class TestDatasetNormalizersWithRealisticSamples(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        with ASOS_INPUT_PATH.open("r", encoding="utf-8") as f:
            cls.asos_records = json.load(f)
        with WFC_INPUT_PATH.open("r", encoding="utf-8") as f:
            cls.wfc_records = json.load(f)

    def test_asos_realistic_samples_conform_to_unified_schema(self) -> None:
        for rec in self.asos_records[:10]:
            unified, err = normalize_asos_record(rec)
            self.assertIsNone(err)
            assert unified is not None
            self.assertEqual(list(unified.keys()), UNIFIED_SCHEMA_KEYS)
            self.assertIsNone(unified["price_currency"])
            self.assertIsNone(unified["fit_type"])
            self.assertIsNone(unified["pattern"])
            self.assertEqual(unified["style_tags"], [])
            self.assertEqual(unified["seasons"], [])
            self.assertEqual(validate_unified_record(unified, expected_source="asos"), [])

    def test_asos_audit_benchmark_records(self) -> None:
        by_sku = {str((r.get("data") or {}).get("sku")): r for r in self.asos_records}
        for sku, expected_fibers in [
            ("122677136", [{"fiber": "polyester", "percentage": 100}]),
            ("126452123", [{"fiber": "modacrylic", "percentage": 78}, {"fiber": "polyester", "percentage": 22}]),
        ]:
            if sku in by_sku:
                unified, err = normalize_asos_record(by_sku[sku])
                self.assertIsNone(err)
                assert unified is not None
                self.assertEqual(unified["material_fibers"], expected_fibers)

    def test_wfc_realistic_samples_and_audit_benchmarks(self) -> None:
        by_id = {str(r.get("id")): r for r in self.wfc_records}
        for rec in self.wfc_records[:10]:
            unified, err = normalize_wfc_record(rec)
            self.assertIsNone(err)
            assert unified is not None
            self.assertEqual(list(unified.keys()), UNIFIED_SCHEMA_KEYS)
            self.assertIsNone(unified["brand"])  # Never use vendor='Trendsi'
            self.assertEqual(validate_unified_record(unified, expected_source="wfc"), [])

        if "7820060229771" in by_id:
            u, _ = normalize_wfc_record(by_id["7820060229771"])
            assert u is not None
            self.assertNotIn("<", u["material_composition_raw"] or "")
            self.assertEqual(sum(x["percentage"] for x in u["material_fibers"]), 100)

    def test_full_normalized_outputs_uniqueness_and_validity(self) -> None:
        total_high_elastane = 0
        for source_name, path in [("asos", ASOS_OUTPUT_PATH), ("wfc", WFC_OUTPUT_PATH)]:
            if not path.exists():
                self.skipTest(f"{path} not generated yet")
            with path.open("r", encoding="utf-8") as f:
                records = json.load(f)
            report = validate_unified_dataset(records, expected_source=source_name)
            self.assertTrue(report["passed"], f"{source_name} failed validation: {report['sample_errors']}")
            self.assertEqual(len(report["duplicate_product_ids"]), 0)
            self.assertEqual(report["quality_warnings"]["raw_html_in_text_count"], 0)
            total_high_elastane += report["quality_warnings"]["high_elastane_review_count"]
        self.assertEqual(total_high_elastane, 18)


if __name__ == "__main__":
    unittest.main()
