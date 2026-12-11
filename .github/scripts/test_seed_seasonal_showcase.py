"""Offline deployment checks for preserving seasonal settings and uploaded assets."""

from contextlib import redirect_stdout
import ftplib
import importlib.util
import io
import json
from pathlib import Path, PurePosixPath
import posixpath
import tempfile
import unittest


spec = importlib.util.spec_from_file_location(
    "seasonal_seed", Path(__file__).with_name("seed-seasonal-showcase.py")
)
seed = importlib.util.module_from_spec(spec)
spec.loader.exec_module(seed)
CONFIG_PATH = seed.REMOTE_CONFIG_DIRECTORY + "/" + seed.CONFIG_NAME


class FakeFTP:
    def __init__(self, files=None, *, fail_listing=None, corrupt_upload=False,
                 fail_rename=False, on_upload=None):
        self.files = dict(files or {})
        self.directories = {"/", seed.REMOTE_ROOT, seed.REMOTE_CONFIG_DIRECTORY, seed.REMOTE_ROOT + "/img"}
        for path in self.files:
            self.directories.update(str(parent) for parent in PurePosixPath(path).parents)
        self.directory = "/"
        self.fail_listing = fail_listing
        self.corrupt_upload = corrupt_upload
        self.fail_rename = fail_rename
        self.on_upload = on_upload
        self.uploads = []
        self.renames = []

    def absolute(self, value):
        return posixpath.normpath(value if value.startswith("/") else self.directory + "/" + value)

    def cwd(self, path):
        target = self.absolute(path)
        if target not in self.directories:
            raise ftplib.error_perm("550 No such directory")
        self.directory = target

    def mkd(self, path):
        target = self.absolute(path)
        if target in self.directories:
            raise ftplib.error_perm("550 Directory exists")
        self.directories.add(target)

    def nlst(self):
        if self.fail_listing is True or self.fail_listing == self.directory:
            raise ftplib.error_perm("550 Cannot list directory")
        return sorted(path for path in self.files.keys() | self.directories
                      if path != self.directory and posixpath.dirname(path) == self.directory)

    def storbinary(self, command, stream):
        target = self.absolute(command.removeprefix("STOR "))
        self.uploads.append(target)
        self.files[target] = b"incomplete" if self.corrupt_upload else stream.read()
        if self.on_upload:
            self.on_upload(self, target)

    def size(self, name):
        return len(self.files[self.absolute(name)])

    def rename(self, source, target):
        source, target = self.absolute(source), self.absolute(target)
        if self.fail_rename:
            raise ftplib.error_perm("550 Cannot rename file")
        if target in self.files:
            raise AssertionError("Attempted to overwrite existing production data")
        self.renames.append(target)
        self.files[target] = self.files.pop(source)

    def delete(self, name):
        target = self.absolute(name)
        if "-seed-" not in target or not target.endswith(".tmp"):
            raise AssertionError("Only this run's temporary file may be deleted")
        del self.files[target]


class SeasonalSeedTests(unittest.TestCase):
    def setUp(self):
        quiet = redirect_stdout(io.StringIO())
        quiet.__enter__()
        self.addCleanup(quiet.__exit__, None, None, None)
        self.payload = b'{"title":"Initial showcase","cards":[]}'
        self.assets = {
            "img/seasonal/uploads/background.webp": b"background image bytes",
            "img/seasonal/mugs.svg": b"mug illustration bytes",
        }

    def test_existing_config_and_assets_are_preserved_byte_for_byte(self):
        production = {CONFIG_PATH: b"admin edited config", seed.REMOTE_ROOT + "/img/seasonal/mugs.svg": b"admin edited image"}
        ftp = FakeFTP(production)
        self.assertFalse(seed.seed_showcase(ftp, self.payload, self.assets))
        self.assertEqual(ftp.files, production)
        self.assertEqual(ftp.uploads, [])

    def test_first_seed_uploads_images_before_config_and_runs_once(self):
        ftp = FakeFTP()
        self.assertTrue(seed.seed_showcase(ftp, self.payload, self.assets))
        self.assertEqual(ftp.renames[-1], CONFIG_PATH)
        self.assertEqual(ftp.files, {CONFIG_PATH: self.payload, **{seed.REMOTE_ROOT + "/" + name: data for name, data in self.assets.items()}})
        uploaded = list(ftp.uploads)
        self.assertFalse(seed.seed_showcase(ftp, self.payload, self.assets))
        self.assertEqual(ftp.uploads, uploaded)

    def test_existing_image_is_never_replaced(self):
        image = seed.REMOTE_ROOT + "/img/seasonal/mugs.svg"
        ftp = FakeFTP({image: b"production-specific image"})
        self.assertTrue(seed.seed_showcase(ftp, self.payload, self.assets))
        self.assertEqual(ftp.files[image], b"production-specific image")
        self.assertNotIn(image, ftp.renames)

    def test_config_created_during_asset_upload_is_preserved(self):
        def create_config(ftp, target):
            ftp.files[CONFIG_PATH] = b"concurrently published settings"
        ftp = FakeFTP(on_upload=create_config)
        self.assertFalse(seed.seed_showcase(ftp, self.payload, self.assets))
        self.assertEqual(ftp.files[CONFIG_PATH], b"concurrently published settings")
        self.assertNotIn(CONFIG_PATH, ftp.renames)

    def test_config_created_during_config_upload_is_preserved(self):
        def create_config(ftp, target):
            if target.startswith(seed.REMOTE_CONFIG_DIRECTORY + "/."):
                ftp.files[CONFIG_PATH] = b"concurrent config"
        ftp = FakeFTP(on_upload=create_config)
        self.assertFalse(seed.seed_showcase(ftp, self.payload, {}))
        self.assertEqual(ftp.files, {CONFIG_PATH: b"concurrent config"})
        self.assertEqual(ftp.renames, [])

    def test_image_created_during_upload_is_preserved(self):
        image = seed.REMOTE_ROOT + "/img/seasonal/mugs.svg"
        def create_image(ftp, target):
            if "/.mugs.svg-seed-" in target:
                ftp.files[image] = b"concurrent image"
        ftp = FakeFTP(on_upload=create_image)
        self.assertTrue(seed.seed_showcase(ftp, self.payload, self.assets))
        self.assertEqual(ftp.files[image], b"concurrent image")
        self.assertNotIn(image, ftp.renames)

    def test_failed_config_listing_never_triggers_upload(self):
        ftp = FakeFTP(fail_listing=seed.REMOTE_CONFIG_DIRECTORY)
        with self.assertRaises(ftplib.error_perm):
            seed.seed_showcase(ftp, self.payload, self.assets)
        self.assertEqual(ftp.files, {})
        self.assertEqual(ftp.uploads, [])

    def test_failed_asset_listing_never_publishes_config(self):
        ftp = FakeFTP(fail_listing=seed.REMOTE_ROOT + "/img")
        with self.assertRaises(ftplib.error_perm):
            seed.seed_showcase(ftp, self.payload, self.assets)
        self.assertNotIn(CONFIG_PATH, ftp.files)
        self.assertEqual(ftp.uploads, [])

    def test_incomplete_image_upload_cannot_publish_config(self):
        ftp = FakeFTP(corrupt_upload=True)
        with self.assertRaises(RuntimeError):
            seed.seed_showcase(ftp, self.payload, self.assets)
        self.assertEqual(ftp.files, {})

    def test_incomplete_config_upload_cleans_only_temporary_file(self):
        ftp = FakeFTP({seed.REMOTE_ROOT + "/unrelated.txt": b"preserve"}, corrupt_upload=True)
        with self.assertRaises(RuntimeError):
            seed.seed_showcase(ftp, self.payload, {})
        self.assertEqual(ftp.files, {seed.REMOTE_ROOT + "/unrelated.txt": b"preserve"})

    def test_failed_atomic_rename_does_not_publish_partial_config(self):
        ftp = FakeFTP(fail_rename=True)
        with self.assertRaises(ftplib.error_perm):
            seed.seed_showcase(ftp, self.payload, {})
        self.assertEqual(ftp.files, {})

    def test_source_seed_has_existing_dependencies(self):
        payload, assets = seed.read_seed()
        self.assertIsInstance(json.loads(payload), dict)
        self.assertTrue(assets)

    def test_source_paths_are_checked_and_duplicate_images_deduplicated(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            (root / "db").mkdir()
            (root / "img/seasonal").mkdir(parents=True)
            (root / "img/seasonal/shared.svg").write_bytes(b"valid nonempty fixture")
            (root / "service.html").write_text("fixture", encoding="utf-8")
            config = {"title": "Fixture", "backgroundImage": "img/seasonal/shared.svg", "cards": [
                {"title": "One", "href": "service.html", "image": "img/seasonal/shared.svg"},
                {"title": "Two", "href": "service.html", "image": "img/seasonal/shared.svg"},
            ]}
            path = root / "db" / seed.CONFIG_NAME
            path.write_text(json.dumps(config), encoding="utf-8")
            _, assets = seed.read_seed(root)
            self.assertEqual(list(assets), ["img/seasonal/shared.svg"])
            for invalid in ["https://example.com/image.webp", "../outside.webp", "img/seasonal/missing.webp", "img/seasonal/shared.php"]:
                with self.subTest(path=invalid):
                    config["cards"][0]["image"] = invalid
                    path.write_text(json.dumps(config), encoding="utf-8")
                    with self.assertRaises(ValueError):
                        seed.read_seed(root)


if __name__ == "__main__":
    unittest.main()
