"""Initialize an absent seasonal showcase without replacing production edits."""

import ftplib
import importlib.util
import json
import os
from pathlib import Path, PurePosixPath
import re


_spec = importlib.util.spec_from_file_location(
    "page_data_seed", Path(__file__).with_name("seed-page-data.py")
)
page_seed = importlib.util.module_from_spec(_spec)
_spec.loader.exec_module(page_seed)

REMOTE_ROOT = "/n1foto.com/public_html"
REMOTE_CONFIG_DIRECTORY = REMOTE_ROOT + "/db"
CONFIG_NAME = "seasonal-showcase.json"
IMAGE_EXTENSIONS = {".svg", ".webp", ".avif", ".jpg", ".jpeg", ".png"}


def local_file(root, value, *, image=False):
    if not isinstance(value, str) or not re.fullmatch(r"[A-Za-z0-9][A-Za-z0-9_./-]*", value):
        raise ValueError("Showcase paths must be local site-relative paths.")
    relative = PurePosixPath(value)
    if any(part in {".", ".."} for part in value.split("/")):
        raise ValueError("Showcase paths must stay inside the site.")
    if image and (not value.startswith("img/") or relative.suffix.lower() not in IMAGE_EXTENSIONS):
        raise ValueError(f"Unsupported showcase image path: {value}")
    if not image and relative.suffix.lower() != ".html":
        raise ValueError(f"Showcase links must point to an existing HTML page: {value}")
    resolved = (root / value).resolve()
    if not resolved.is_relative_to(root) or not resolved.is_file():
        raise ValueError(f"A showcase file is missing or outside the site: {value}")
    return resolved


def read_seed(root=None):
    root = Path(root).resolve() if root is not None else Path(__file__).resolve().parents[2]
    payload = (root / "db" / CONFIG_NAME).read_bytes()
    config = json.loads(payload.decode("utf-8"))
    if not isinstance(config, dict) or not isinstance(config.get("title"), str) or not config["title"].strip():
        raise ValueError("The showcase seed needs a title.")
    cards = config.get("cards")
    if not isinstance(cards, list):
        raise ValueError("The showcase seed needs a cards list.")
    assets = {}
    background = config.get("backgroundImage", "")
    if background:
        assets[background] = local_file(root, background, image=True).read_bytes()
    elif not isinstance(background, str):
        raise ValueError("The showcase background must be a local path or an empty string.")
    for card in cards:
        if not isinstance(card, dict) or not isinstance(card.get("title"), str) or not card["title"].strip():
            raise ValueError("Each showcase card needs a title.")
        local_file(root, card.get("href"))
        image = card.get("image")
        image_path = local_file(root, image, image=True)
        assets[image] = image_path.read_bytes()
    if any(not content for content in assets.values()):
        raise ValueError("Showcase image files must not be empty.")
    return payload, assets


def ensure_asset_directory(ftp, relative_parent):
    """Create only verified missing directories beneath the known public root."""
    ftp.cwd(REMOTE_ROOT)
    for part in PurePosixPath(relative_parent).parts:
        if part not in page_seed.remote_names(ftp):
            try:
                ftp.mkd(part)
            except ftplib.error_perm:
                # Another deploy may have created the directory. All other failures stop seeding.
                if part not in page_seed.remote_names(ftp):
                    raise
        ftp.cwd(part)


def seed_showcase(ftp, payload, assets):
    ftp.cwd(REMOTE_CONFIG_DIRECTORY)
    if CONFIG_NAME in page_seed.remote_names(ftp):
        print("seasonal-showcase.json already exists; preserving production settings and assets.")
        return False

    # Images become available before the first published configuration can reference them.
    for relative, content in assets.items():
        path = PurePosixPath(relative)
        ensure_asset_directory(ftp, str(path.parent))
        if path.name in page_seed.remote_names(ftp):
            print(f"{relative} already exists; preserving the production image.")
            continue
        page_seed.publish_seed(ftp, path.name, content)

    ftp.cwd(REMOTE_CONFIG_DIRECTORY)
    if CONFIG_NAME in page_seed.remote_names(ftp):
        print("seasonal-showcase.json appeared during asset initialization; preserving it.")
        return False
    # Reuse the verified temporary upload, concurrent-creation check and atomic rename.
    return page_seed.publish_seed(ftp, CONFIG_NAME, payload)


def main():
    payload, assets = read_seed()
    with ftplib.FTP(timeout=30) as ftp:
        ftp.connect(os.environ["FTP_SERVER"])
        ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
        seed_showcase(ftp, payload, assets)


if __name__ == "__main__":
    main()
