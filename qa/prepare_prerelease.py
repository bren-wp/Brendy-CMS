#!/usr/bin/env python3
"""Prepare a development release from the exact staging-verified distribution."""
import argparse
import json
from pathlib import Path
import re
import shutil

from distribution_evidence import evidence, file_hash


def prepare(candidate, destination, changelog, expected, source_sha, run_number):
    candidate, destination, changelog = map(Path, (candidate, destination, changelog))
    if not re.fullmatch(r"[0-9a-f]{40}", source_sha) or not re.fullmatch(r"[1-9][0-9]*", run_number):
        raise ValueError("Invalid source revision or run number")
    if not re.fullmatch(r"[0-9a-f]{64}", expected) or evidence(candidate) != expected:
        raise ValueError("Candidate does not match staging evidence")
    info = json.loads((candidate / "distribution-manifest.json").read_text(encoding="utf-8"))
    version = info["version"]
    tag = f"v{version}-rc.{run_number}"
    if not changelog.is_file() or changelog.is_symlink():
        raise ValueError("Missing or unsafe changelog")
    destination.mkdir()
    try:
        for path in candidate.iterdir():
            with path.open("rb") as source, (destination / path.name).open("xb") as target:
                shutil.copyfileobj(source, target)
        if evidence(destination) != expected:
            raise ValueError("Copied release candidate differs")
        with (destination / "CHANGELOG.md").open("xb") as target:
            target.write(changelog.read_bytes())
        documents = {
            "RELEASE-NOTES.md": (
                f"# Brendy:CMS by Brendigo {tag}\n\n"
                "Razvojno predizdanje, nije stabilno produkcijsko izdanje.\n\n"
                f"- Verzija instalacijskog paketa: {version}\n"
                f"- Izvorni commit: `{source_sha}`\n"
                f"- Unified CI: #{run_number}\n"
                f"- Dokaz distribucije: `{expected}`\n"
                "- FULL ZIP odgovara neovisno izgrađenom i staging-testiranom kandidatu.\n"
                "- Potpuna verifikacija svih 27 produkcijskih kriterija nije potvrđena.\n"
                "- UPDATE paket nije objavljen; ne koristiti FULL ZIP za prepisivanje postojeće instalacije.\n"
            ),
            "INSTALACIJA.md": (
                "# Instalacija razvojnog predizdanja\n\n"
                "Koristiti isključivo zasebno testno okruženje i praznu bazu podataka. "
                "Preuzeti instalacijski FULL ZIP, SHA256SUMS.txt i distribution-manifest.json "
                "te provjeriti kontrolne sume prije raspakiravanja.\n\n"
                "Raspakirati ZIP izravno u prazan web root (npr. public_html namjenskog testnog hosta). "
                "Pripremiti zasebnu MariaDB/MySQL bazu i korisnika s potrebnim ovlastima. "
                "Otvoriti web stranicu i slijediti standardni instalacijski postupak. "
                "Brendy:Shop je opcionalan; ne uključuje se bez korisničkog odabira.\n\n"
                "Za postojeću instalaciju pogledati NADOGRADNJA.md.\n"
            ),
            "NADOGRADNJA.md": (
                "# Sigurna nadogradnja\n\n"
                "Ovo predizdanje ne sadrži verificirani UPDATE paket. "
                "Ne raspakiravati FULL ZIP preko postojeće instalacije. "
                "Prije bilo kakvog migracijskog testa izraditi neovisnu sigurnosnu kopiju "
                "baze, wp-content direktorija, konfiguracije i potrebnih privatnih ključeva, "
                "potvrditi da je povrat moguć te koristiti odvojeno staging okruženje. "
                "Pričekati verificirani UPDATE paket za produkcijsku nadogradnju.\n"
            ),
        }
        for name, content in documents.items():
            with (destination / name).open("x", encoding="utf-8", newline="\n") as target:
                target.write(content)
        checksums = "".join(f"{file_hash(path)}  {path.name}\n" for path in sorted(destination.iterdir()))
        with (destination / "RELEASE-SHA256SUMS.txt").open("x", encoding="ascii") as target:
            target.write(checksums)
    except BaseException:
        shutil.rmtree(destination)
        raise
    return tag


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("candidate")
    parser.add_argument("destination")
    parser.add_argument("changelog")
    parser.add_argument("expected")
    parser.add_argument("source_sha")
    parser.add_argument("run_number")
    args = parser.parse_args()
    print(prepare(args.candidate, args.destination, args.changelog, args.expected, args.source_sha, args.run_number))
