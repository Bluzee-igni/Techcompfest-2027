#!/usr/bin/env python3
"""Generate frozen golden fixtures from the REAL Laravel code (read-only).

Usage: SKINFIT_LARAVEL_REPO=/path/to/laravel uv run python tools/golden/generate_golden.py <cmd>
cmd: inventory | taxonomy | normalize | list | decompose | match | fuzz | dataset | all
Never invoked by pytest. Refuses to run unless Laravel sources equal the recorded baseline blobs.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import random
from pathlib import Path
from typing import Any

import common as c


def _inv() -> dict[str, Any]:
    return c.read_fixture("laravel_source_inventory.json")


def registry_terms(inv: dict[str, Any]) -> dict[str, list[str]]:
    cfg = inv["config"]
    return {
        "canonical": sorted(cfg["canonical_taxonomy"]),
        "aliases_en": sorted(cfg["aliases"]),
        "aliases_id": sorted(cfg["indonesian_aliases"]),
        "uncertain": sorted(cfg["uncertain_terms"]),
    }


def cmd_inventory(repo: Path) -> None:
    cfg = c.run_php(repo, "dump_config", None)
    maps = c.run_mappings(repo, "dump", None)
    c.write_fixture(
        "laravel_source_inventory.json",
        {
            "header": c.header(repo, "generate_golden.py inventory", php=True),
            "config": cfg,
            "mappings": maps,
        },
    )


def cmd_taxonomy(repo: Path) -> None:
    del repo
    inv = _inv()
    raw = c.taxonomy_bytes(inv)
    c.DATA_DIR.mkdir(parents=True, exist_ok=True)
    (c.DATA_DIR / "material_taxonomy.json").write_bytes(raw)
    data = json.loads(raw)
    manifest = {
        "manifest_schema": "skinfit_material_taxonomy_manifest_v1",
        "taxonomy_version": data["taxonomy_version"],
        "file": "material_taxonomy.json",
        "sha256": hashlib.sha256(raw).hexdigest(),
        "ownership": "laravel",
        "entry_counts": {
            "canonical_taxonomy": len(data["canonical_taxonomy"]),
            "material_class_map": len(data["material_class_map"]),
            "aliases_en": len(data["aliases_en"]),
            "aliases_id": len(data["aliases_id"]),
            "uncertain_terms": len(data["uncertain_terms"]),
            "uncertain_canonical_decompositions": len(data["uncertain_canonical_decompositions"]),
            "non_fiber_materials": len(data["non_fiber_materials"]),
            "decompositions": len(data["decompositions"]),
            "material_classes": len(data["material_classes"]),
        },
        "baseline": c.BASELINE,
    }
    text = json.dumps(manifest, indent=2, sort_keys=True, ensure_ascii=False) + "\n"
    (c.DATA_DIR / "material_taxonomy.manifest.json").write_text(text, encoding="utf-8")


def normalize_cases(inv: dict[str, Any]) -> list[str]:
    t = registry_terms(inv)
    cases: list[str] = [*t["canonical"], *t["aliases_en"], *t["aliases_id"], *t["uncertain"]]
    cases += [
        "  ReCyClEd   NyLoN\u2122  \t",
        "SPANDEX\u00ae",
        "  Katun   Organik\n",
        "TENCEL   LYOCELL\u2122",
        "\u00a0Katun\u00a0",
        "\u0000cotton\u0000",
        "cotton\u000b",
        "cotton\f",
        "cotton\u0085",
        "COTTON",
        "CoTtOn",
        " \tMERINO\nWOOL ",
        "KATUN",
        "Wol Merino",
        "cotton\u2122",
        "\u2122cotton\u00ae",
        "co\u2122tton",
        "cotton \u00ae",
        "cotton\u200b",
        "PU",
        "Pu",
        "pU",
        "Real Leather",
        "VEGAN   LEATHER",
        "\u00c9COTTON",
        "\u0130NEK",
        "\u03a3A\u03a3",
        "ca\u00dfe",
        "cotton\u3000",
        "cotton\r\n",
        "\tpolyester\t",
        "Merino  Wool",
        "recycled\u00a0cotton",
        "Lurex Metallic Fibre",
        "METALLISED FIBRES",
        "polyestr",
        "polyster",
        "poliesterx",
        "coton",
        "katunn",
        "spandx",
        "nyln",
        "wooll",
        "akrilk",
        "viskosa",
        "elstane",
        "linnen",
        "cottn",
        "lycra",
        "lycra elastane",
        "elastic",
        "bamboo",
        "wood",
        "metal",
        "aluminium",
        "glass",
        "plastic",
        "polycarbonate",
        "canvas",
        "shell",
        "tbc",
        "eva",
        "pineapple leaf",
        "span",
        "polyacrylate",
        "metallised fibre mixed",
        "100% cotton",
        "cotton blend",
        "denim",
        "lace",
        "",
        " ",
        "\t\n",
        "\u2122",
        "\u00ae\u2122",
        "\u0000",
        "\u00a0",
        "fiber",
        "uncertain",
        "hide",
        "synthetic_material",
        "other_material",
        "tencel modal",
        "lyocell tencel",
        "0",
        "123",
        "unknown",
        "null",
    ]
    return cases


def list_cases(inv: dict[str, Any]) -> list[list[Any]]:
    t = registry_terms(inv)
    every = [*t["canonical"], *t["aliases_en"], *t["aliases_id"], *t["uncertain"]]
    lists: list[list[Any]] = [
        ["  Katun  "],
        ["Spandex", "Lycra"],
        ["poliester", "Tencel"],
        ["cotton", "polyestr"],
        ["cotton", "COTTON\u2122", "Katun"],
        ["Wol Merino", "Tencel Lyocell"],
        [],
        [""],
        ["   "],
        ["", "   ", None, 123, True, False, "Katun"],
        [None],
        [[]],
        [{}],
        [{"a": 1}],
        [1.5],
        [2.0],
        ["polyethylene"],
        ["polyethersulfone", "cotton"],
        ["polyethylene", "polyethylene"],
        ["fiber"],
        ["uncertain", "cotton"],
        ["Tencel", "Tencel"],
        ["lycra", "Lycra", "LYCRA"],
        ["recycled polyester", "recycled polyester"],
        ["merino wool", "katun organik", "sutra", "nilon"],
        ["Cotton", "  cotton ", "COTTON"],
        ["\u2122"],
        ["lycra", "", "cotton"],
        [True],
        [False],
        [0],
        ["0"],
        ["unknown"],
        ["Faux Leather", "Real Leather", "Vegan Leather", "PU"],
        [-1],
        [[1, 2]],
        [None, None],
        ["\u00a0"],
        ["polyester", None, "nylon", 5],
        every,
    ]
    rnd = random.Random(20261211)
    junk = ["lycra", "", "  ", "COTTON", "xyz", "Tencel", None, 7, "poliester", "polyestr"]
    for _ in range(15):
        lists.append([rnd.choice(every + junk) for _ in range(rnd.randint(1, 8))])
    return lists


def decompose_cases(inv: dict[str, Any]) -> list[Any]:
    maps = inv["mappings"]
    cases: list[Any] = [*sorted(maps["MATERIAL_CLASS_MAP"]), *sorted(maps["FIBER_ALIAS_MAP"])]
    cases += [
        "Polyester",
        "  Polyester  ",
        "POLYESTER\u2122",
        "Spandex ",
        "katun",
        "coton",
        "lycra",
        "",
        "   ",
        None,
        123,
        True,
        ["cotton"],
        {"a": 1},
        "  Recycled   Nylon ",
        "\u00a0cotton",
        "cotton\u200b",
        "Tencel",
        "TENCEL LYOCELL",
        "Real  Leather",
        "wol",
    ]
    return cases


def match_components(inv: dict[str, Any]) -> list[dict[str, Any]]:
    del inv
    spec: list[tuple[Any, Any, Any]] = [
        ("cotton", "cotton", "fiber"),
        ("cotton", "organic cotton", "fiber"),
        ("cotton", "recycled cotton", "fiber"),
        ("cotton", "waxed cotton", "fiber"),
        ("wool", "merino wool", "fiber"),
        ("wool", "wool", "fiber"),
        ("polyester", "polyester", "fiber"),
        ("polyester", "recycled polyester", "fiber"),
        ("polyamide", "polyamide", "fiber"),
        ("nylon", "nylon", "fiber"),
        ("nylon", "recycled nylon", "fiber"),
        ("viscose", "viscose", "fiber"),
        ("rayon", "rayon", "fiber"),
        ("elastane", "elastane", "fiber"),
        (None, "leather", "hide"),
        (None, "faux leather", "synthetic_material"),
        (None, "polyurethane", "synthetic_material"),
        (None, "metallic fibres", "composite_material"),
        (None, "polyethylene", "uncertain"),
        (None, "tencel", "fiber"),
        (None, "fleece", "fabric_or_construction"),
        ("0", "cotton", "fiber"),
        ("", "x", "fiber"),
        (None, None, None),
        ("", "", ""),
        ("COTTON", "Organic Cotton", "FIBER"),
        ("\u00c9", "cotton", "fiber"),
        ("cotton", "cotton", "cotton"),
        (123, "cotton", "fiber"),
        (0, "cotton", "fiber"),
        ("fiber", "x", "fiber"),
        ("00", "00", "00"),
        (" cotton ", "cotton", "fiber"),
        ("\u00c9COTTON", "\u00e9cotton", "fiber"),
        (None, "unknown", "uncertain"),
        (True, "cotton", "fiber"),
        (False, "cotton", "fiber"),
        ("cotton", None, "fiber"),
        (None, None, "fiber"),
        ("0.0", "0", "0"),
        ("silk", "silk", "fiber"),
        ("hemp", "hemp", None),
    ]
    return [{"base_fiber": b, "canonical_material": m, "material_class": k} for b, m, k in spec]


def fuzz_corpus(inv: dict[str, Any]) -> list[str]:
    t = registry_terms(inv)
    terms = [*t["canonical"], *t["aliases_en"], *t["aliases_id"], *t["uncertain"]]
    rnd = random.Random(20261211)
    ws = [
        " ",
        "  ",
        "\t",
        "\n",
        "\r",
        "\f",
        "\v",
        "\u00a0",
        "\u0000",
        "\u200b",
        "\u3000",
        "\u2003",
        "\u0085",
        "\u2028",
    ]
    marks = ["\u2122", "\u00ae", "", "", ""]
    uni = [
        "\u00e9",
        "\u00c9",
        "\u0130",
        "\u0131",
        "\u00df",
        "\u1e9e",
        "\u03a3",
        "\u03c2",
        "\u01c5",
        "\ufb01",
        "\u00c5",
        "\u00f1",
        "\u65e5\u672c",
        "\U0001f600",
    ]

    def flip(s: str) -> str:
        return "".join(ch.upper() if rnd.random() < 0.5 else ch for ch in s)

    out: list[str] = []
    for i in range(500):
        mode = rnd.randrange(6)
        term = rnd.choice(terms)
        if mode == 0:
            s = rnd.choice(ws) + flip(term) + rnd.choice(ws)
        elif mode == 1:
            s = term + rnd.choice(ws + ["-", "/", ",", "&"]) + rnd.choice(terms)
        elif mode == 2:
            k = rnd.randint(0, len(term))
            s = term[:k] + rnd.choice(marks + ws) + term[k:]
        elif mode == 3:
            s = "".join(
                rnd.choice(uni + ws + list("abcxyz019%-")) for _ in range(rnd.randint(1, 12))
            )
        elif mode == 4:
            s = rnd.choice(uni) + term + rnd.choice(uni)
        else:
            s = (flip(term) + rnd.choice(ws)) * rnd.randint(2, 50)
        if i % 100 == 0:
            s = (term + " ") * rnd.randint(500, 1500)
        out.append(s)
    return out


def _fixture(
    repo: Path,
    name: str,
    gen: str,
    inputs: list[Any],
    outputs: list[Any],
    extra: dict[str, Any] | None = None,
) -> None:
    cases = [{"input": i, "expected": o} for i, o in zip(inputs, outputs, strict=True)]
    body: dict[str, Any] = {
        "header": c.header(repo, f"generate_golden.py {gen}", php=True),
        "cases": cases,
    }
    body.update(extra or {})
    c.write_fixture(name, body)


def cmd_normalize(repo: Path) -> None:
    ins = normalize_cases(_inv())
    _fixture(
        repo, "material_normalize_golden.json", "normalize", ins, c.run_php(repo, "normalize", ins)
    )


def cmd_list(repo: Path) -> None:
    ins = list_cases(_inv())
    _fixture(
        repo,
        "material_normalize_list_golden.json",
        "list",
        ins,
        c.run_php(repo, "normalize_list", ins),
    )


def cmd_decompose(repo: Path) -> None:
    ins = decompose_cases(_inv())
    head = c.header(repo, "generate_golden.py decompose", php=False)
    outs = c.run_mappings(repo, "decompose", ins)
    cases = [{"input": i, "expected": o} for i, o in zip(ins, outs, strict=True)]
    c.write_fixture("decompose_golden.json", {"header": head, "cases": cases})


def cmd_match(repo: Path) -> None:
    comps = match_components(_inv())
    keys = c.run_php(repo, "match_keys", comps)
    cases = [{"input": i, "expected": o} for i, o in zip(comps, keys, strict=True)]
    term_sets: list[list[str]] = [
        ["cotton"],
        ["organic cotton"],
        ["wool"],
        ["merino wool"],
        ["polyamide"],
        ["nylon"],
        ["viscose"],
        ["rayon"],
        ["COTTON"],
        ["fiber"],
        ["uncertain"],
        ["\u00c9"],
        ["\u00e9cotton"],
        [""],
        [],
        ["cotton", "cotton"],
        ["leather"],
        ["faux leather"],
        ["polyurethane"],
        ["synthetic_material"],
    ]
    probe_keys = [
        k
        for k, comp in zip(keys, comps, strict=True)
        if comp["canonical_material"]
        in {
            "cotton",
            "organic cotton",
            "recycled cotton",
            "waxed cotton",
            "merino wool",
            "wool",
            "polyamide",
            "nylon",
            "viscose",
            "rayon",
            "leather",
            "faux leather",
        }
        and comp["base_fiber"] != "0"
    ]
    pairs = [{"terms": t, "keys": k} for t in term_sets for k in probe_keys]
    res = c.run_php(repo, "match", pairs)
    matrix = [{"input": p, "expected": r} for p, r in zip(pairs, res, strict=True)]
    c.write_fixture(
        "match_keys_golden.json",
        {
            "header": c.header(repo, "generate_golden.py match", php=True),
            "cases": cases,
            "match_matrix": matrix,
        },
    )


def cmd_fuzz(repo: Path) -> None:
    ins = fuzz_corpus(_inv())
    _fixture(repo, "differential_fuzz_corpus.json", "fuzz", ins, c.run_php(repo, "normalize", ins))


def cmd_dataset(repo: Path) -> None:
    """Delegate to the single streaming G6 generator (memory-safe, full header)."""
    import extract_dataset_tuples as ext  # noqa: PLC0415  (dev-only sibling tool)

    body = ext.summarize(repo / ext.DATASET_REL)
    header = c.header(repo, "extract_dataset_tuples.py", php=True)
    body["header"] = {**header, **body["header"]}
    ext.add_php_match_keys(repo, body)
    c.write_fixture(ext.FIXTURE_NAME, body)


COMMANDS = {
    "inventory": cmd_inventory,
    "taxonomy": cmd_taxonomy,
    "normalize": cmd_normalize,
    "list": cmd_list,
    "decompose": cmd_decompose,
    "match": cmd_match,
    "fuzz": cmd_fuzz,
    "dataset": cmd_dataset,
}


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("cmd", choices=[*COMMANDS, "all"])
    args = parser.parse_args()
    repo = c.laravel_repo()
    c.verify_baseline(repo)
    for name in COMMANDS if args.cmd == "all" else [args.cmd]:
        COMMANDS[name](repo)
        print(f"generated: {name}")


if __name__ == "__main__":
    main()
