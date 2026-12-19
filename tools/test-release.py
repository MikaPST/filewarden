"""Run the repeatable, offline FileWarden source and packaging checks."""
import argparse
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import zipfile
from datetime import datetime, timezone
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def verify_archive(path, wordpress_org=False):
    """Check the installable tree against this checkout, without extraction."""
    required = {"filewarden.php", "uninstall.php", "assets/branding/filewarden-logo-512.png"}
    required.update({"readme.txt", "LICENSE", "docs/LICENSING.md", "docs/COPYRIGHT.md", "docs/TRADEMARKS.md",
                     "assets/branding/filewarden-menu-bouclier-cadenas.svg"})
    folders = ("includes", "assets/pdfjs", "assets/icons", "assets/illustrations")
    for folder in folders if wordpress_org else (*folders, "languages"):
        required.update(p.relative_to(ROOT).as_posix() for p in (ROOT / folder).rglob("*")
                        if p.is_file() and (folder != "languages" or p.suffix in {".mo", ".po"}))
    required.update(p.relative_to(ROOT).as_posix() for p in (ROOT / "assets").iterdir()
                    if p.is_file() and p.suffix in {".js", ".mjs", ".css"})
    allowed = required.copy()
    with zipfile.ZipFile(path) as archive:
        seen = set()
        for entry in archive.infolist():
            parts = entry.filename.split("/")
            if (parts[0] != "filewarden" or len(parts) < 2 or
                    any(not part or part.startswith(".") or ":" in part or "\\" in part for part in parts)):
                raise ValueError(f"Chemin inattendu dans le ZIP : {entry.filename}")
            if parts[1] in {"tests", "tools", "build", "vendor", "site", "node_modules"}:
                raise ValueError(f"Contenu de développement : {entry.filename}")
            name = "/".join(parts[1:])
            if wordpress_org and (name not in allowed or name.endswith((".po", ".mo", ".pot", ".l10n.php"))):
                raise ValueError(f"Unexpected directory package file: {name}")
            if name.casefold() in seen:
                raise ValueError(f"Entrée en double : {name}")
            seen.add(name.casefold())
            if archive.read(entry) != (ROOT / name).read_bytes():
                raise ValueError(f"Le contenu diffère des sources : {name}")
            required.discard(name)
        if required:
            raise ValueError("Fichiers d’exécution absents : " + ", ".join(sorted(required)))
    return hashlib.sha256(path.read_bytes()).hexdigest()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--suite", choices=("local", "php", "javascript", "packaging"), default="local")
    args = parser.parse_args()
    version = re.search(r"^ \* Version: (\S+)$", (ROOT / "filewarden.php").read_text(encoding="utf-8"), re.M)[1]
    runs = ROOT / "build" / "test-runs"
    runs.mkdir(parents=True, exist_ok=True)
    output = Path(tempfile.mkdtemp(prefix=version + "-", dir=runs))
    report = {"version": version, "suite": args.suite, "started_utc": datetime.now(timezone.utc).isoformat(),
              "github_matrix_executed_by_this_script": False, "checks": []}
    env = dict(os.environ, FILEWARDEN_BUILD_DIR=str(output))
    php = [os.environ.get("FILEWARDEN_PHP") or shutil.which("php") or str(ROOT / ".tools/php/php.exe")]
    if Path(php[0]).resolve() == (ROOT / ".tools/php/php.exe").resolve():
        php += ["-c", str(ROOT / ".tools/qa-v14/php.ini")]

    def run(command, quiet=False):
        subprocess.run(command, cwd=ROOT, env=env, check=True,
                       stdout=subprocess.DEVNULL if quiet else None)

    def check(label, action):
        print(f"\n--- {label}", flush=True)
        item = {"name": label}
        start = time.monotonic()
        try:
            action()
            item["status"] = "passed"
        except (OSError, ValueError, zipfile.BadZipFile, subprocess.CalledProcessError) as error:
            item.update(status="failed", error=str(error))
            print(error, file=sys.stderr)
        item["seconds"] = round(time.monotonic() - start, 2)
        report["checks"].append(item)

    def lint_php():
        files = [ROOT / "filewarden.php", ROOT / "uninstall.php"]
        for folder in ("includes", "tools", "tests"):
            files.extend(sorted((ROOT / folder).rglob("*.php")))
        for path in files:
            run(php + ["-l", str(path)], quiet=True)

    def package():
        tag = env["GITHUB_REF_NAME"] if env.get("GITHUB_REF_TYPE") == "tag" else "v" + version
        run(php + ["tools/build.php", tag])
        archive = output / f"filewarden-{version}.zip"
        report["zip_sha256"] = verify_archive(archive)
        run([sys.executable, "tools/check-release-docs.py", "--archive", str(archive)])
        directory = output / "wordpress-org" / archive.name
        subprocess.run(php + ["tools/build.php", tag, "--wordpress-org"], cwd=ROOT, check=True,
                       env=dict(env, FILEWARDEN_BUILD_DIR=str(directory.parent)))
        report["wordpress_org_zip_sha256"] = verify_archive(directory, wordpress_org=True)
        run([sys.executable, "tools/check-release-docs.py", "--wordpress-org", "--archive", str(directory)])
        with zipfile.ZipFile(archive) as standalone, zipfile.ZipFile(directory) as wp:
            # Both archives already match the checkout byte for byte.
            extra = set(standalone.namelist()) - set(wp.namelist())
            if not set(wp.namelist()).issubset(standalone.namelist()) or any(
                not p.endswith((".po", ".mo", ".md", ".png")) for p in extra
            ):
                raise ValueError("Runtime files differ between the two installable packages")

    if args.suite in ("local", "javascript"):
        def javascript():
            for asset in sorted((ROOT / "assets").iterdir()):
                if asset.suffix in {".js", ".mjs"}:
                    run(["node", "--check", str(asset)])
            run(["node", "--test", *map(str, sorted((ROOT / "tests").glob("*.test.cjs")))])
        check("JavaScript et régressions des formulaires", javascript)
    if args.suite in ("local", "php"):
        check("Syntaxe PHP", lint_php)
        check("Standards WordPress", lambda: run(php + ["vendor/bin/phpcs", "--standard=phpcs.xml.dist"]))
        check("Tests unitaires et sécurité", lambda: run(php + ["vendor/bin/phpunit", "--configuration", "phpunit.xml.dist"]))
        check("Traductions FR et EN", lambda: run([sys.executable, "tools/translation-catalogs.py", "--check"]))
        check("Documentation source", lambda: run([sys.executable, "tools/check-release-docs.py"]))
    if args.suite in ("local", "php", "packaging"):
        check("Construction et intégrité des ZIP autonome et WordPress.org", package)
    report["passed"] = all(item["status"] == "passed" for item in report["checks"])
    target = output / "report.json"
    target.write_text(json.dumps(report, indent=2, ensure_ascii=False), encoding="utf-8")
    print(f"\nRapport : {target}", flush=True)
    return 0 if report["passed"] else 1


if __name__ == "__main__":
    sys.exit(main())
