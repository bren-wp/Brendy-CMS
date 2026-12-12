#!/usr/bin/env python3
"""Exercise installation packaging without using the production distribution."""
import hashlib
import importlib.util
import json
import pathlib
import re
import subprocess
import tempfile
import unittest
import zipfile
import sys

sys.path.insert(0, str(pathlib.Path(__file__).parents[1]))
from candidate_install import extract_candidate
from distribution_evidence import evidence
from prepare_prerelease import prepare
from commerce_distribution import commerce_files
from source_layout import verified_snapshot

SPEC = importlib.util.spec_from_file_location("candidate", pathlib.Path(__file__).parents[1] / "build-release-candidate.py")
CANDIDATE = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(CANDIDATE)


class CandidateTests(unittest.TestCase):
    def setUp(self):
        temp = tempfile.TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.base = pathlib.Path(temp.name)
        self.root = self.base / "cms"
        self.root.mkdir()
        self.output = self.base / "dist"
        files = {
            "index.php": b"index",
            "wp-admin/install.php": b"install",
            "wp-includes/version.php": b"core",
            "license.txt": b"license",
            "wp-content/mu-plugins/brendy-cms.php": b"identity",
            "wp-content/mu-plugins/brendy-cms/workspace.php": b"const BRENDY_DISTRIBUTION_VERSION = '2.0.2';",
            "BRENDY-VERIFIKACIJA.md": b"development verification",
        }
        for name, data in files.items():
            path = self.root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
        self.manifest = {"version": "2.0.2", "files": {name: hashlib.sha256(data).hexdigest() for name, data in files.items()}}
        subprocess.run(["git", "init", "-q", str(self.base)], check=True)
        subprocess.run(["git", "-C", str(self.base), "add", "cms"], check=True)

    def test_repository_component_versions_match_distribution(self):
        repository = pathlib.Path(__file__).resolve().parents[2]
        manifest = json.loads((repository / "qa/manifest.json").read_text(encoding="utf-8"))
        version = manifest["version"]
        self.assertRegex(version, r"^[0-9]+\.[0-9]+\.[0-9]+$")
        self.assertTrue(manifest["build"].startswith(version + "-development"))
        modules = repository / "wp-content/mu-plugins"
        workspace = modules / "brendy-cms/workspace.php"
        self.assertIn(f"const BRENDY_DISTRIBUTION_VERSION = '{version}';", workspace.read_text(encoding="utf-8"))
        baseline = (modules / "brendy-cms/integrity-manifest.php").read_text(encoding="utf-8")
        self.assertIn(f"'version' => '{version}'", baseline)
        starter = repository / "wp-content/themes/brendy-starter"
        headers = [modules / "brendy-cms.php", starter / "style.css"]
        for slug in ("contact", "faq", "hours", "notice", "reading", "sitemap"):
            headers.append(repository / f"wp-content/plugins/brendy-{slug}/brendy-{slug}.php")
        for path in headers:
            with self.subTest(path=path):
                match = re.search(r"^\s*\*?\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)\s*$",
                                  path.read_text(encoding="utf-8"), re.M)
                self.assertIsNotNone(match)
                self.assertEqual(match.group(1), version)
        for path, handle in ((modules / "brendy-cms/identity.php", "brendy-identity"),
                             (starter / "functions.php", "brendy-starter")):
            lines = [line for line in path.read_text(encoding="utf-8").splitlines()
                     if f"wp_enqueue_style( '{handle}'," in line]
            self.assertTrue(lines)
            self.assertTrue(all(f"'{version}'" in line for line in lines), path)

    def test_root_installable_deterministic_candidate(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        other = CANDIDATE.build(self.root, self.base / "other", self.manifest)
        self.assertEqual(package.read_bytes(), other.read_bytes())
        with zipfile.ZipFile(package) as archive:
            self.assertEqual(set(archive.namelist()), set(self.manifest["files"]) - {"BRENDY-VERIFIKACIJA.md"})
            self.assertIsNone(archive.testzip())
        self.assertEqual(package.with_suffix(".zip.sha256").read_text().split()[0], hashlib.sha256(package.read_bytes()).hexdigest())

    def test_release_metadata_matches_exact_candidate(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        other = CANDIDATE.build(self.root, self.base / "other", self.manifest)
        metadata = self.output / "distribution-manifest.json"
        sums = self.output / "SHA256SUMS.txt"
        info = json.loads(metadata.read_text(encoding="utf-8"))
        self.assertEqual(info["version"], "2.0.2")
        self.assertEqual(info["channel"], "development")
        self.assertEqual(info["package_type"], "FULL")
        self.assertEqual(info["filename"], package.name)
        self.assertEqual(info["size_bytes"], package.stat().st_size)
        self.assertEqual(info["sha256"], hashlib.sha256(package.read_bytes()).hexdigest())
        with zipfile.ZipFile(package) as archive:
            self.assertEqual(info["file_count"], len(archive.namelist()))
            self.assertEqual(info["files"], {name: hashlib.sha256(archive.read(name)).hexdigest() for name in archive.namelist()})
        self.assertEqual(sums.read_text(encoding="ascii").splitlines(), [
            f"{info['sha256']}  {package.name}",
            f"{hashlib.sha256(metadata.read_bytes()).hexdigest()}  {metadata.name}",
        ])
        self.assertEqual(metadata.read_bytes(), (other.parent / metadata.name).read_bytes())
        self.assertEqual(sums.read_bytes(), (other.parent / sums.name).read_bytes())
        subprocess.run(["sha256sum", "--check", sums.name], cwd=self.output, check=True)

    def test_distribution_evidence_binds_all_four_files(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        other = CANDIDATE.build(self.root, self.base / "other", self.manifest)
        verified = evidence(self.output)
        self.assertRegex(verified, r"^[0-9a-f]{64}$")
        self.assertEqual(verified, evidence(other.parent))
        for path in self.output.iterdir():
            original = path.read_bytes()
            try:
                path.write_bytes(original + b"\n")
                with self.assertRaises((ValueError, KeyError)):
                    evidence(self.output)
            finally:
                path.write_bytes(original)
        self.assertEqual(verified, evidence(self.output))
        (self.output / "unexpected.txt").write_text("extra")
        with self.assertRaises(ValueError):
            evidence(self.output)

    def test_distribution_evidence_rejects_consistently_rehashed_false_member_metadata(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        metadata = self.output / "distribution-manifest.json"
        sums = self.output / "SHA256SUMS.txt"
        original = json.loads(metadata.read_text(encoding="utf-8"))
        package_hash = hashlib.sha256(package.read_bytes()).hexdigest()
        def write_metadata(info):
            metadata.write_text(json.dumps(info), encoding="utf-8")
            sums.write_text(
                f"{package_hash}  {package.name}\n"
                f"{hashlib.sha256(metadata.read_bytes()).hexdigest()}  {metadata.name}\n",
                encoding="ascii",
            )
        for field, value in (
            ("schema", 2),
            ("file_count", original["file_count"] + 1),
            ("files", {**original["files"], "index.php": "0" * 64}),
            ("files", {**{k: v for k, v in original["files"].items() if k != "index.php"},
                       "renamed.php": original["files"]["index.php"]}),
        ):
            with self.subTest(field=field, value=value):
                write_metadata({**original, field: value})
                with self.assertRaises(ValueError):
                    evidence(self.output)
        write_metadata(original)
        self.assertRegex(evidence(self.output), r"^[0-9a-f]{64}$")

    def test_distribution_evidence_rejects_duplicate_json_keys(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        metadata = self.output / "distribution-manifest.json"
        original = metadata.read_text(encoding="utf-8")
        metadata.write_text(original.replace('"schema": 1', '"schema": 2, "schema": 1'), encoding="utf-8")
        (self.output / "SHA256SUMS.txt").write_text(
            f"{hashlib.sha256(package.read_bytes()).hexdigest()}  {package.name}\n"
            f"{hashlib.sha256(metadata.read_bytes()).hexdigest()}  {metadata.name}\n", encoding="ascii")
        with self.assertRaisesRegex(ValueError, "Duplicate JSON key"):
            evidence(self.output)

    def test_distribution_evidence_rejects_unsafe_zip_even_with_matching_hashes(self):
        from distribution_evidence import verify_members
        for entries in (
            [("../outside.php", 0o100644)],
            [("folder/../index.php", 0o100644)],
            [("link.php", 0o120777)],
            [("Index.php", 0o100644), ("index.php", 0o100644)],
            [("parent", 0o100644), ("parent/child.php", 0o100644)],
        ):
            with self.subTest(entries=entries):
                package = self.base / "unsafe.zip"
                with zipfile.ZipFile(package, "w") as archive:
                    for name, mode in entries:
                        member = zipfile.ZipInfo(name)
                        member.create_system = 3
                        member.external_attr = mode << 16
                        archive.writestr(member, b"content")
                info = {"schema": 1, "file_count": len(entries),
                        "files": {name: hashlib.sha256(b"content").hexdigest() for name, _ in entries}}
                with self.assertRaises(ValueError):
                    verify_members(package, info)

    def test_distribution_evidence_rejects_symlink(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        sidecar = package.with_suffix(".zip.sha256")
        external = self.base / "external"
        sidecar.rename(external)
        sidecar.symlink_to(external)
        with self.assertRaises(ValueError):
            evidence(self.output)

    def test_prerelease_assets_bind_verified_distribution(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        changelog = self.base / "CHANGELOG.md"
        changelog.write_text("test changelog", encoding="utf-8")
        destination = self.base / "release"
        tag = prepare(self.output, destination, changelog, evidence(self.output), "a" * 40, "147")
        self.assertEqual(tag, "v2.0.2-rc.147")
        self.assertEqual((destination / package.name).read_bytes(), package.read_bytes())
        self.assertEqual((destination / "SHA256SUMS.txt").read_bytes(), (self.output / "SHA256SUMS.txt").read_bytes())
        self.assertIn("nije stabilno", (destination / "RELEASE-NOTES.md").read_text(encoding="utf-8"))
        self.assertIn("Ne raspakiravati FULL ZIP", (destination / "NADOGRADNJA.md").read_text(encoding="utf-8"))
        self.assertEqual(len(list(destination.iterdir())), 9)
        subprocess.run(["sha256sum", "--check", "RELEASE-SHA256SUMS.txt"], cwd=destination, check=True)
        with self.assertRaises(FileExistsError):
            prepare(self.output, destination, changelog, evidence(self.output), "a" * 40, "147")
        rejected = self.base / "rejected-release"
        with self.assertRaises(ValueError):
            prepare(self.output, rejected, changelog, "0" * 64, "a" * 40, "147")
        self.assertFalse(rejected.exists())

    def test_existing_release_metadata_is_never_overwritten(self):
        self.output.mkdir()
        metadata = self.output / "distribution-manifest.json"
        metadata.write_bytes(b"existing")
        with self.assertRaises(FileExistsError):
            CANDIDATE.build(self.root, self.output, self.manifest)
        self.assertEqual(metadata.read_bytes(), b"existing")
        self.assertEqual(list(self.output.iterdir()), [metadata])

    def test_modified_input_rejected(self):
        (self.root / "index.php").write_bytes(b"tampered")
        with self.assertRaises(ValueError):
            CANDIDATE.build(self.root, self.output, self.manifest)
        self.assertFalse(list(self.output.glob("*")))

    def test_existing_package_preserved(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        original = package.read_bytes()
        with self.assertRaises(FileExistsError):
            CANDIDATE.build(self.root, self.output, self.manifest)
        self.assertEqual(package.read_bytes(), original)

    def test_mismatched_version_rejected(self):
        self.manifest["version"] = "2.0.3"
        with self.assertRaises(ValueError):
            CANDIDATE.build(self.root, self.output, self.manifest)

    def test_unmanifested_tracked_file_rejected(self):
        (self.root / "unexpected.php").write_bytes(b"unexpected")
        subprocess.run(["git", "-C", str(self.base), "add", "cms"], check=True)
        with self.assertRaises(ValueError):
            CANDIDATE.build(self.root, self.output, self.manifest)

    def test_extract_exact_candidate(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        destination = self.base / "installed"
        extract_candidate(package, destination, self.manifest)
        expected = set(self.manifest["files"]) - {"BRENDY-VERIFIKACIJA.md"}
        self.assertEqual({p.relative_to(destination).as_posix() for p in destination.rglob("*") if p.is_file()}, expected)
        for name in expected:
            self.assertEqual((destination / name).read_bytes(), (self.root / name).read_bytes())

    def test_extract_rejects_tampered_sidecar(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        package.with_suffix(".zip.sha256").write_text("wrong")
        destination = self.base / "installed"
        with self.assertRaises(ValueError):
            extract_candidate(package, destination, self.manifest)
        self.assertFalse(destination.exists())

    def test_extract_rejects_changed_member_even_with_valid_sidecar(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        with zipfile.ZipFile(package) as archive:
            members = {name: archive.read(name) for name in archive.namelist()}
        members["index.php"] = b"changed"
        with zipfile.ZipFile(package, "w") as archive:
            for name, data in members.items():
                archive.writestr(name, data)
        package.with_suffix(".zip.sha256").write_text(f"{hashlib.sha256(package.read_bytes()).hexdigest()}  {package.name}\n")
        destination = self.base / "installed"
        with self.assertRaises(ValueError):
            extract_candidate(package, destination, self.manifest)
        self.assertFalse(destination.exists())

    def test_extract_preserves_existing_destination(self):
        package = CANDIDATE.build(self.root, self.output, self.manifest)
        destination = self.base / "installed"
        destination.mkdir()
        marker = destination / "user-data"
        marker.write_bytes(b"keep")
        with self.assertRaises(FileExistsError):
            extract_candidate(package, destination, self.manifest)
        self.assertEqual(marker.read_bytes(), b"keep")

    def commerce_archive(self):
        archive = self.base / "commerce.zip"
        with zipfile.ZipFile(archive, "w") as z:
            z.writestr("woocommerce/woocommerce.php", "<?php\n/*\nVersion: 11.3.2\n*/\n")
            z.writestr("woocommerce/LICENSE", b"Original upstream license fixture")
        return archive, hashlib.sha256(archive.read_bytes()).hexdigest()

    def test_exact_bundled_commerce_distribution(self):
        archive, sha = self.commerce_archive()
        bundled = commerce_files(archive, sha, self.base / "bundle")
        package = CANDIDATE.build(self.root, self.output, self.manifest, bundled)
        destination = self.base / "installed"
        independent = commerce_files(archive, sha, self.base / "second-bundle")
        extract_candidate(package, destination, self.manifest, independent)
        with zipfile.ZipFile(archive) as upstream:
            for name in upstream.namelist():
                self.assertEqual((destination / "wp-content/plugins" / name).read_bytes(), upstream.read(name))
        self.assertFalse((destination / "wp-config.php").exists())
        with self.assertRaises(ValueError):
            extract_candidate(package, self.base / "untrusted", self.manifest)

    def test_bundled_commerce_bad_digest_rejected(self):
        archive, _ = self.commerce_archive()
        with self.assertRaises(ValueError):
            commerce_files(archive, "0" * 64, self.base / "bundle")

    def test_bundled_commerce_cannot_overwrite_source(self):
        archive, sha = self.commerce_archive()
        bundled = commerce_files(archive, sha, self.base / "bundle")
        bundled["index.php"] = next(iter(bundled.values()))
        with self.assertRaises(ValueError):
            CANDIDATE.build(self.root, self.output, self.manifest, bundled)

    def migrate_fixture_to_root(self):
        for path in self.root.iterdir():
            path.rename(self.base / path.name)
        self.root.rmdir()
        self.root = self.base
        (self.root / "qa").mkdir()
        (self.root / "qa" / "private.php").write_bytes(b"not distribution")
        (self.root / "README.md").write_bytes(b"repository only")
        subprocess.run(["git", "-C", str(self.root), "add", "-A"], check=True)

    def test_root_checkout_snapshot_excludes_development_files(self):
        self.migrate_fixture_to_root()
        with tempfile.TemporaryDirectory() as output:
            clean = pathlib.Path(output) / "clean"
            verified_snapshot(self.root, clean, self.manifest)
            self.assertEqual({p.relative_to(clean).as_posix() for p in clean.rglob("*") if p.is_file()}, set(self.manifest["files"]))
            package = CANDIDATE.build(self.root, pathlib.Path(output) / "dist", self.manifest)
            with zipfile.ZipFile(package) as archive:
                self.assertNotIn("qa/private.php", archive.namelist())
                self.assertNotIn("README.md", archive.namelist())

    def test_root_checkout_rejects_unknown_tracked_file(self):
        self.migrate_fixture_to_root()
        (self.root / "unknown.php").write_bytes(b"unexpected")
        subprocess.run(["git", "-C", str(self.root), "add", "unknown.php"], check=True)
        with tempfile.TemporaryDirectory() as output:
            with self.assertRaises(ValueError):
                verified_snapshot(self.root, pathlib.Path(output) / "clean", self.manifest)


if __name__ == "__main__":
    unittest.main()
