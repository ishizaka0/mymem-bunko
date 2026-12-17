"""Build the installable WordPress theme from the committed Git tree."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
import zipfile


def git(*args):
    return subprocess.check_output(["git", *args])


def version(value):
    return tuple(map(int, value.split(".")))


def check_version(tag):
    tags = git("tag", "--list", "v*").decode().splitlines()
    releases = [version(t[1:]) for t in tags if re.fullmatch(r"v\d+\.\d+\.\d+", t)]
    if releases and version(tag[1:]) <= max(releases):
        latest = ".".join(map(str, max(releases)))
        raise SystemExit(f"style.css の Version を {latest} より新しい版に更新してください。")


def package():
    output = Path("dist/mymem-bunko.zip")
    output.parent.mkdir(exist_ok=True)
    prefix = "mymem-bunko/"
    # Include only theme runtime files, the license and the original Aozora texts.
    files = git("ls-tree", "-r", "--name-only", "HEAD").decode().splitlines()
    selected = [name for name in files if re.fullmatch(
        r"[a-zA-Z0-9_-]+\.(?:css|js|php)|moon\.svg|screenshot\.png|LICENSE|"
        r"aozora/(?:[a-z0-9-]+\.txt|README\.md|aozora-catalog\.json)", name)]
    output.write_bytes(git("archive", "--format=zip", "--prefix=" + prefix, "HEAD", "--", *selected))
    with zipfile.ZipFile(output) as archive:
        names = set(archive.namelist())
        if archive.testzip() or any(not name.startswith(prefix) for name in names):
            raise SystemExit("ZIP の構造またはデータが不正です。")
        required = ["style.css", "index.php", "functions.php", "screenshot.png", "moon.svg",
                    "story.php", "open.php", "open.js", "text-parser.js", "reader.js",
                    "library.php", "ruby.php", "writing.php", "writing-editor.js", "books.php",
                    "admin-shelf.php", "admin-shelf.css", "admin-cover.css", "admin-cover.js",
                    "LICENSE", "aozora/README.md", "aozora/aozora-catalog.json"]
        for name in required:
            if not archive.getinfo(prefix + name).file_size:
                raise SystemExit(f"空のファイルです: {name}")
        catalog = json.loads(archive.read(prefix + "aozora/aozora-catalog.json"))
        if not catalog:
            raise SystemExit("青空文庫の作品一覧が空です。")
        for book in catalog:
            data = archive.read(prefix + book["textPath"].lstrip("/"))
            if hashlib.sha256(data).hexdigest() != book["sha256"]:
                raise SystemExit(f"収録作品のハッシュが一致しません: {book['id']}")
    print(f"{output} | {len(selected)} files | {len(catalog)} books")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--tag", action="store_true")
    parser.add_argument("--check-version", action="store_true")
    args = parser.parse_args()
    header = git("show", "HEAD:style.css").decode().split("*/", 1)[0]
    match = re.search(r"^Version:[ \t]*([0-9]+\.[0-9]+\.[0-9]+)[ \t]*$", header, re.M)
    if not match:
        raise SystemExit("style.css の Version は X.Y.Z 形式で指定してください。")
    tag = "v" + match[1]
    if args.tag:
        print(tag)
    elif args.check_version:
        check_version(tag)
    else:
        package()
