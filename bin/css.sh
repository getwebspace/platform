#!/bin/sh
# Admin panel CSS: Tailwind standalone CLI (no Node).
#   bin/css.sh install   download the pinned binary into .tools/ (checksum checked)
#   bin/css.sh build     one-off minified build
#   bin/css.sh watch     rebuild on every change
# The same version is pinned in docker/Dockerfile (stage "css").
set -eu

VERSION="v4.3.5"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BIN="$ROOT/.tools/tailwindcss"
IN="$ROOT/assets-src/cup/tailwind.css"
OUT="$ROOT/public/assets/cup/cup.css"

install() {
    case "$(uname -s)-$(uname -m)" in
        Darwin-arm64)  asset="macos-arm64" ;;
        Darwin-x86_64) asset="macos-x64" ;;
        Linux-aarch64|Linux-arm64) asset="linux-arm64" ;;
        Linux-x86_64)  asset="linux-x64" ;;
        *) echo "unsupported platform $(uname -s)-$(uname -m)" >&2; exit 1 ;;
    esac

    mkdir -p "$ROOT/.tools"
    base="https://github.com/tailwindlabs/tailwindcss/releases/download/$VERSION"
    tmp="$ROOT/.tools/tailwindcss.download"

    curl -fsSL -o "$tmp" "$base/tailwindcss-$asset"
    want="$(curl -fsSL "$base/sha256sums.txt" | awk -v f="./tailwindcss-$asset" '$2 == f { print $1 }')"
    have="$( (sha256sum "$tmp" 2>/dev/null || shasum -a 256 "$tmp") | awk '{ print $1 }')"

    if [ -z "$want" ] || [ "$want" != "$have" ]; then
        rm -f "$tmp"
        echo "checksum mismatch for tailwindcss-$asset" >&2
        exit 1
    fi

    chmod +x "$tmp"
    mv "$tmp" "$BIN"
    echo "tailwindcss $VERSION ($asset) installed"
}

[ -x "$BIN" ] || install

case "${1:-build}" in
    install) install ;;
    build)   mkdir -p "$(dirname "$OUT")"; "$BIN" -i "$IN" -o "$OUT" --minify ;;
    watch)   mkdir -p "$(dirname "$OUT")"; "$BIN" -i "$IN" -o "$OUT" --watch ;;
    *) echo "usage: $0 install|build|watch" >&2; exit 1 ;;
esac
