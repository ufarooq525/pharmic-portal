#!/usr/bin/env bash
# Builds a self-contained pdftotext for Hostinger shared hosting (glibc 2.34, x86_64), where poppler
# can't be installed. Runs inside an almalinux:9 container: installs the distribution's poppler-utils
# and copies the binary with every shared library it needs, except glibc itself (the server has it).
# Output: $1/bin/pdftotext, $1/lib/*.so*, and $1/pdftotext, a wrapper that points the loader at lib/.
set -euo pipefail
OUT="${1:?output folder}"
dnf install -y -q poppler-utils >/dev/null
mkdir -p "$OUT/bin" "$OUT/lib"
cp "$(command -v pdftotext)" "$OUT/bin/"
ldd "$(command -v pdftotext)" | awk '/=> \//{print $3}' | while read -r lib; do
    case "$(basename "$lib")" in
        libc.so*|libm.so*|libdl.so*|libpthread.so*|librt.so*|ld-linux*|libresolv.so*) ;;
        *) cp -L "$lib" "$OUT/lib/" ;;
    esac
done
cat > "$OUT/pdftotext" <<'WRAP'
#!/bin/sh
D="$(dirname "$(readlink -f "$0")")"
LD_LIBRARY_PATH="$D/lib${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}" exec "$D/bin/pdftotext" "$@"
WRAP
chmod +x "$OUT/pdftotext" "$OUT/bin/pdftotext"
"$OUT/pdftotext" -v 2>&1 | head -1
