"""Unit and integration tests for ASOS + WFC Unified Catalog integration."""

import json
import sys
import tempfile
import unittest
from pathlib import Path

SRC_DIR = Path(__file__).resolve().parents[2] / "src"
if str(SRC_DIR) not in sys.path:
    sys.path.insert(0, str(SRC_DIR))

from skinfit_ai.etl.integrate import (
    DUPLICATE_CANDIDATES_PATH,
    INTEGRATION_SUMMARY_PATH,
    MATERIAL_REVIEW_QUEUE_PATH,
    UNIFIED_CATALOG_PATH,
    build_material_review_queue,
    integrate_datasets,
    integrate_records,
)
from skinfit_ai.etl.mappings import UNIFIED_SCHEMA_KEYS
from skinfit_ai.etl.normalize import ASOS_OUTPUT_PATH, WFC_OUTPUT_PATH
from skinfit_ai.etl.validate import validate_unified_dataset, validate_unified_record


def _make_record(
    *,
    product_id: str,
    source_dataset: str,
    source_url: str,
    product_name: str,
    category: str = "one_piece",
    subcategory: str | None = "dress",
    brand: str | None = None,
    price_amount: float | None = 45.0,
    price_currency: str | None = None,
    colors_raw: list[str] | None = None,
    color_families: list[str] | None = None,
    fit_type: str | None = None,
    pattern: str | None = None,
    style_tags: list[str] | None = None,
    seasons: list[str] | None = None,
    description: str | None = "Clean product description.",
    material_composition_raw: str | None = "100% Cotton",
    material_fibers: list[dict] | None = None,
    care_notes: str | None = "Machine wash cold",
    image_urls: list[str] | None = None,
) -> dict:
    return {
        "product_id": product_id,
        "source_dataset": source_dataset,
        "source_url": source_url,
        "product_name": product_name,
        "category": category,
        "subcategory": subcategory,
        "brand": brand,
        "price_amount": price_amount,
        "price_currency": price_currency,
        "colors_raw": colors_raw if colors_raw is not None else ["Black"],
        "color_families": color_families if color_families is not None else ["black"],
        "fit_type": fit_type,
        "pattern": pattern,
        "style_tags": style_tags if style_tags is not None else [],
        "seasons": seasons if seasons is not None else [],
        "description": description,
        "material_composition_raw": material_composition_raw,
        "material_fibers": (
            material_fibers
            if material_fibers is not None
            else [{"fiber": "cotton", "percentage": 100}]
        ),
        "care_notes": care_notes,
        "material_id": None,
        "image_urls": image_urls if image_urls is not None else [f"https://img.example.com/{product_id}.jpg"],
        "provenance_checked_at": None,
    }


class TestDatasetIntegrationRules(unittest.TestCase):
    def test_empty_inputs(self) -> None:
        unified, dups, summary = integrate_records([], [])
        self.assertEqual(unified, [])
        self.assertEqual(dups["counts"]["total_candidates"], 0)
        self.assertEqual(summary["input_counts"], {"asos": 0, "wfc": 0, "total": 0})
        self.assertEqual(summary["output_counts"]["total_integrated"], 0)
        self.assertTrue(summary["output_counts"]["accounting_balanced"])
        self.assertTrue(summary["validation_report"]["passed"])

    def test_single_empty_dataset(self) -> None:
        asos_only = [
            _make_record(
                product_id="asos_101",
                source_dataset="asos",
                source_url="https://www.asos.com/brand/item/prd/101",
                product_name="Test Brand cotton tee in white",
                category="top",
                brand="Test Brand",
            )
        ]
        u1, _, s1 = integrate_records(asos_only, [])
        self.assertEqual(len(u1), 1)
        self.assertEqual(s1["output_counts"]["by_source"], {"asos": 1, "wfc": 0})
        self.assertTrue(s1["validation_report"]["passed"])

        wfc_only = [
            _make_record(
                product_id="wfc_201",
                source_dataset="wfc",
                source_url="https://livostyle.com/products/201",
                product_name="Ribbed Midi Dress",
                price_currency="USD",
                fit_type="regular",
                pattern="solid",
                style_tags=["casual"],
                seasons=["summer"],
            )
        ]
        u2, _, s2 = integrate_records([], wfc_only)
        self.assertEqual(len(u2), 1)
        self.assertEqual(s2["output_counts"]["by_source"], {"asos": 0, "wfc": 1})
        self.assertTrue(s2["validation_report"]["passed"])

    def test_null_attributes_preserved_without_guessing(self) -> None:
        asos_rec = _make_record(
            product_id="asos_301",
            source_dataset="asos",
            source_url="https://www.asos.com/item/prd/301",
            product_name="No Brand Minimalist Shirt",
            category="top",
            brand=None,
            price_currency=None,
            colors_raw=["Stone"],
            color_families=[],
            fit_type=None,
            pattern=None,
            style_tags=[],
            seasons=[],
            material_composition_raw=None,
            material_fibers=[],
            care_notes=None,
        )
        unified, _, _ = integrate_records([asos_rec], [])
        out = unified[0]
        self.assertEqual(list(out.keys()), UNIFIED_SCHEMA_KEYS)
        for nullable_key in (
            "brand",
            "price_currency",
            "fit_type",
            "pattern",
            "material_composition_raw",
            "care_notes",
            "material_id",
            "provenance_checked_at",
        ):
            self.assertIsNone(out[nullable_key])
        for list_key in ("color_families", "style_tags", "seasons", "material_fibers"):
            self.assertEqual(out[list_key], [])

    def test_exact_source_url_match_strong_candidate_retained(self) -> None:
        # Exact same URL but distinct product names/categories/materials -> strong candidate, keep both.
        rec_a = _make_record(
            product_id="asos_401",
            source_dataset="asos",
            source_url="https://example.com/products/shared-listing",
            product_name="Cotton Oversized Shirt in White",
            category="top",
            brand="Brand A",
            material_fibers=[{"fiber": "cotton", "percentage": 100}],
        )
        rec_b = _make_record(
            product_id="wfc_402",
            source_dataset="wfc",
            source_url="https://www.example.com/products/shared-listing/",
            product_name="Pleated Satin Skirt in Black",
            category="bottom",
            price_currency="USD",
            material_fibers=[{"fiber": "polyester", "percentage": 100}],
        )
        unified, dups, summary = integrate_records([rec_a], [rec_b])
        self.assertEqual(len(unified), 2)
        self.assertEqual(summary["output_counts"]["excluded_confirmed_duplicates"], 0)
        self.assertEqual(dups["counts"]["strong_candidate"], 1)
        self.assertEqual(dups["counts"]["confirmed_duplicate"], 0)
        cand = dups["candidates"][0]
        self.assertEqual(cand["match_rule"], "exact_source_url")
        self.assertEqual(cand["action"], "retained_for_review")

    def test_confirmed_duplicate_excluded_with_accounting(self) -> None:
        rec_rich = _make_record(
            product_id="asos_501",
            source_dataset="asos",
            source_url="https://example.com/products/item-501",
            product_name="Linen Blend Relaxed Blazer",
            category="outer",
            brand="Studio Brand",
            care_notes="Dry clean only",
            material_fibers=[{"fiber": "linen", "percentage": 55}, {"fiber": "viscose", "percentage": 45}],
            image_urls=["https://img.example.com/501.jpg"],
        )
        rec_sparse = _make_record(
            product_id="wfc_501",
            source_dataset="wfc",
            source_url="https://www.example.com/products/item-501/",
            product_name="Linen Blend Relaxed Blazer",
            category="outer",
            brand=None,
            care_notes=None,
            material_fibers=[{"fiber": "linen", "percentage": 55}, {"fiber": "viscose", "percentage": 45}],
            image_urls=["https://img.example.com/501.jpg"],
        )
        unified, dups, summary = integrate_records([rec_rich], [rec_sparse])
        self.assertEqual(len(unified), 1)
        self.assertEqual(unified[0]["product_id"], "asos_501")
        self.assertEqual(dups["counts"]["confirmed_duplicate"], 1)
        self.assertEqual(summary["output_counts"]["excluded_confirmed_duplicates"], 1)
        self.assertTrue(summary["output_counts"]["accounting_balanced"])
        self.assertEqual(dups["excluded_records"][0]["product_id"], "wfc_501")
        self.assertEqual(dups["excluded_records"][0]["duplicate_of"], "asos_501")

    def test_similar_name_different_products_not_confirmed(self) -> None:
        asos_dress = _make_record(
            product_id="asos_601",
            source_dataset="asos",
            source_url="https://www.asos.com/yas/yas-floral-long-sleeve-maxi-dress/prd/1",
            product_name="Y.A.S floral long sleeve maxi dress in multi",
            category="one_piece",
            brand="Y.A.S",
            price_amount=75.0,
            color_families=["multicolor"],
            material_fibers=[{"fiber": "viscose", "percentage": 100}],
        )
        wfc_dress = _make_record(
            product_id="wfc_602",
            source_dataset="wfc",
            source_url="https://livostyle.com/products/floral-long-sleeve-maxi-dress",
            product_name="Floral Long Sleeve Maxi Dress",
            category="one_piece",
            brand=None,
            price_amount=49.99,
            price_currency="USD",
            color_families=["orange", "black"],
            material_fibers=[{"fiber": "polyester", "percentage": 100}],
        )
        unified, dups, summary = integrate_records([asos_dress], [wfc_dress])
        self.assertEqual(len(unified), 2)
        self.assertEqual(dups["counts"]["confirmed_duplicate"], 0)
        self.assertEqual(dups["counts"]["weak_candidate"], 1)
        self.assertEqual(dups["candidates"][0]["match_rule"], "cross_dataset_name_similarity")
        self.assertEqual(dups["candidates"][0]["action"], "retained_for_review")
        self.assertTrue(summary["validation_report"]["passed"])

    def test_cross_dataset_attribute_differences_preserved(self) -> None:
        asos_top = _make_record(
            product_id="asos_701",
            source_dataset="asos",
            source_url="https://www.asos.com/topshop/shirt/prd/701",
            product_name="Topshop Poplin Shirt in White",
            category="top",
            subcategory="shirts",
            brand="Topshop",
            price_amount=36.0,
            price_currency=None,
            fit_type=None,
            pattern=None,
            style_tags=[],
            seasons=[],
        )
        wfc_shoes = _make_record(
            product_id="wfc_702",
            source_dataset="wfc",
            source_url="https://livostyle.com/products/loafers-702",
            product_name="Classic Penny Loafers",
            category="shoes",
            subcategory="flats",
            brand=None,
            price_amount=58.0,
            price_currency="USD",
            fit_type="regular",
            pattern="solid",
            style_tags=["classic", "work outfit"],
            seasons=["all_season"],
        )
        unified, _, summary = integrate_records([asos_top], [wfc_shoes])
        by_id = {r["product_id"]: r for r in unified}
        self.assertEqual(by_id["asos_701"]["brand"], "Topshop")
        self.assertIsNone(by_id["asos_701"]["price_currency"])
        self.assertEqual(by_id["wfc_702"]["category"], "shoes")
        self.assertIsNone(by_id["wfc_702"]["brand"])
        self.assertEqual(by_id["wfc_702"]["price_currency"], "USD")
        self.assertEqual(by_id["wfc_702"]["style_tags"], ["classic", "work outfit"])
        self.assertEqual(by_id["wfc_702"]["seasons"], ["all_season"])
        self.assertEqual(summary["category_distribution"]["by_source"]["wfc"]["shoes"], 1)

    def test_reproducibility_repeated_runs_and_input_order(self) -> None:
        asos_list = [
            _make_record(
                product_id="asos_801",
                source_dataset="asos",
                source_url="https://www.asos.com/a/801",
                product_name="Item Alpha",
                category="top",
                brand="Alpha",
            ),
            _make_record(
                product_id="asos_802",
                source_dataset="asos",
                source_url="https://www.asos.com/a/802",
                product_name="Item Beta",
                category="bottom",
                brand="Beta",
            ),
        ]
        wfc_list = [
            _make_record(
                product_id="wfc_901",
                source_dataset="wfc",
                source_url="https://livostyle.com/products/901",
                product_name="Floral Maxi Dress",
                category="one_piece",
                price_currency="USD",
            )
        ]

        with tempfile.TemporaryDirectory() as tmp1, tempfile.TemporaryDirectory() as tmp2:
            dir1, dir2 = Path(tmp1), Path(tmp2)
            a_p1, w_p1 = dir1 / "asos.json", dir1 / "wfc.json"
            a_p2, w_p2 = dir2 / "asos.json", dir2 / "wfc.json"
            a_p1.write_text(json.dumps(asos_list), encoding="utf-8")
            w_p1.write_text(json.dumps(wfc_list), encoding="utf-8")
            a_p2.write_text(json.dumps(list(reversed(asos_list))), encoding="utf-8")
            w_p2.write_text(json.dumps(wfc_list), encoding="utf-8")

            integrate_datasets(a_p1, w_p1, dir1 / "out")
            integrate_datasets(a_p2, w_p2, dir2 / "out")

            for fname in (
                "unified_catalog.json",
                "duplicate_candidates.json",
                "integration_summary.json",
                "material_review_queue.json",
            ):
                self.assertEqual(
                    (dir1 / "out" / fname).read_bytes(),
                    (dir2 / "out" / fname).read_bytes(),
                )

    def test_build_material_review_queue_buckets(self) -> None:
        sample_records = [
            _make_record(
                product_id="asos_el_100",
                source_dataset="asos",
                source_url="https://www.asos.com/a/100",
                product_name="High Elastane Dress",
                material_composition_raw="Main: 100% Elastane.",
                material_fibers=[{"fiber": "elastane", "percentage": 100}],
            ),
            _make_record(
                product_id="wfc_el_60",
                source_dataset="wfc",
                source_url="https://livostyle.com/products/60",
                product_name="Bodycon Dress",
                price_currency="USD",
                material_composition_raw="60% Elastane, 40% Polyester",
                material_fibers=[{"fiber": "elastane", "percentage": 60}, {"fiber": "polyester", "percentage": 40}],
            ),
            _make_record(
                product_id="wfc_over_100",
                source_dataset="wfc",
                source_url="https://livostyle.com/products/over100",
                product_name="Maxi Dress",
                price_currency="USD",
                material_composition_raw="95% Polyester, 50% Spandex",
                material_fibers=[{"fiber": "polyester", "percentage": 95}],
            ),
            _make_record(
                product_id="wfc_dup_poly",
                source_dataset="wfc",
                source_url="https://livostyle.com/products/duppoly",
                product_name="Plaid Shirt",
                price_currency="USD",
                material_composition_raw="65% polyester, 35% polyester",
                material_fibers=[{"fiber": "polyester", "percentage": 65}],
            ),
        ]
        rq = build_material_review_queue(sample_records)
        self.assertEqual(rq["counts"]["high_elastane_ge_50"], 2)
        self.assertEqual(rq["counts"]["high_elastane_strong_input_error"], 1)
        self.assertEqual(rq["counts"]["high_elastane_structurally_valid_unusual"], 1)
        self.assertEqual(rq["counts"]["wfc_source_sum_over_100"], 1)
        self.assertEqual(rq["counts"]["wfc_duplicate_fiber_in_source"], 1)
        self.assertEqual(rq["counts"]["total_unique_products"], 4)


class TestFullUnifiedCatalogIntegration(unittest.TestCase):
    def test_full_unified_catalog_outputs_integrity(self) -> None:
        if not UNIFIED_CATALOG_PATH.exists():
            self.skipTest(f"{UNIFIED_CATALOG_PATH} not generated yet")

        asos_src = json.loads(ASOS_OUTPUT_PATH.read_text(encoding="utf-8"))
        wfc_src = json.loads(WFC_OUTPUT_PATH.read_text(encoding="utf-8"))
        unified = json.loads(UNIFIED_CATALOG_PATH.read_text(encoding="utf-8"))
        dup_payload = json.loads(DUPLICATE_CANDIDATES_PATH.read_text(encoding="utf-8"))
        summary = json.loads(INTEGRATION_SUMMARY_PATH.read_text(encoding="utf-8"))
        review_queue = json.loads(MATERIAL_REVIEW_QUEUE_PATH.read_text(encoding="utf-8"))

        # Exact accounting and zero unintended drops
        self.assertEqual(len(asos_src), 27148)
        self.assertEqual(len(wfc_src), 1949)
        self.assertEqual(len(unified), len(asos_src) + len(wfc_src) - len(dup_payload["excluded_records"]))
        self.assertTrue(summary["output_counts"]["accounting_balanced"])

        # Complete traceability back to source product_id and source_url
        src_map = {r["product_id"]: (r["source_dataset"], r["source_url"]) for r in asos_src + wfc_src}
        for rec in unified:
            self.assertEqual(list(rec.keys()), UNIFIED_SCHEMA_KEYS)
            self.assertIn(rec["product_id"], src_map)
            self.assertEqual((rec["source_dataset"], rec["source_url"]), src_map[rec["product_id"]])
            self.assertEqual(validate_unified_record(rec), [])

        report = validate_unified_dataset(
            unified, expected_source=None, total_processed=len(asos_src) + len(wfc_src), failed_count=0
        )
        self.assertTrue(report["passed"], report["sample_errors"])
        self.assertEqual(len(report["duplicate_product_ids"]), 0)
        self.assertEqual(len(report["duplicate_source_urls"]), 0)
        self.assertEqual(dup_payload["counts"]["confirmed_duplicate"], 0)
        self.assertEqual(dup_payload["counts"]["strong_candidate"], 0)
        self.assertEqual(dup_payload["counts"]["weak_candidate"], 6)
        self.assertEqual(review_queue["counts"]["high_elastane_ge_50"], 18)
        self.assertEqual(review_queue["counts"]["wfc_source_sum_over_100"], 5)
        self.assertEqual(review_queue["counts"]["wfc_duplicate_fiber_in_source"], 2)
        self.assertEqual(review_queue["counts"]["wfc_unresolved_multi_panel"], 1)
        dup_ids = {x["product_id"] for x in review_queue["queues"]["wfc_duplicate_fiber_in_source"]}
        self.assertIn("wfc_8166986350731", dup_ids)


if __name__ == "__main__":
    unittest.main()
