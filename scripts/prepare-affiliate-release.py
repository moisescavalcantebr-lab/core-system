"""Build a code-only affiliate pilot release. Runtime and credentials are excluded."""
from pathlib import Path
import argparse, hashlib, json, zipfile

ROOT = Path(__file__).resolve().parents[1]
MODULES = ("blog", "afiliados", "funil_afiliados", "relacionamento")
FILES = [
    "app/services/projects/ProjectBlogInstaller.php",
    "app/services/projects/ProjectAffiliateInstaller.php",
    "app/services/projects/ProjectFunnelInstaller.php",
    "app/services/projects/ProjectRelationshipInstaller.php",
    "app/services/projects/ProjectAffiliatePilotInstaller.php",
    "app/services/projects/templates/affiliate_project_auth.php",
    "app/console/publish_affiliate_pilot.php",
    "modules/landing_page/web/landing_page.php",
    "modules/landing_page/web/landing_page-lead.php",
]

def allowed(name):
    parts = Path(name).parts
    return (name in FILES or any(name.startswith("modules/"+m+"/") for m in MODULES)) and not any(p in ("..", "_notes", "storage", "uploads", "env", "config") for p in parts)

def build(destination):
    destination = destination.resolve()
    if not destination.is_relative_to(ROOT / "_deploy") or destination.exists():
        raise ValueError("Use a new directory within _deploy")
    names = set(FILES)
    for module in MODULES:
        for path in (ROOT / "modules" / module).rglob("*"):
            if path.is_file() and "_notes" not in path.parts:
                if path.is_symlink(): raise ValueError("Unexpected symlink")
                names.add(path.relative_to(ROOT).as_posix())
    destination.mkdir(parents=True)
    manifest = {"format": 1, "mode": "preview", "files": {}}
    with zipfile.ZipFile(destination / "payload.zip", "w", zipfile.ZIP_DEFLATED) as archive:
        for name in sorted(names):
            if not allowed(name): raise ValueError("Disallowed path: "+name)
            data = (ROOT / name).read_bytes()
            if not data or b"\0" in data: raise ValueError("Invalid source: "+name)
            manifest["files"][name] = {"sha256": hashlib.sha256(data).hexdigest(), "size": len(data)}
            archive.writestr(name, data)
        archive.writestr("affiliate-release.json", json.dumps(manifest, indent=2))
    digest = hashlib.sha256((destination / "payload.zip").read_bytes()).hexdigest()
    (destination / "manifest.json").write_text(json.dumps(manifest, indent=2), encoding="utf-8")
    (destination / "sha256.txt").write_text(digest+"\n", encoding="ascii")
    print(json.dumps({"files": len(names), "sha256": digest, "zip": str(destination / "payload.zip")}))

if __name__ == "__main__":
    parser = argparse.ArgumentParser(); parser.add_argument("destination", type=Path)
    build(parser.parse_args().destination)
