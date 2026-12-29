#!/usr/bin/env bash
# Cadangan database Demo sebelum pemasangan. Dipanggil dari .github/workflows/deploy-demo.yml.
#
#   cadangan-demo.sh buat <folder> <database>
#       Membuat cadangan dan memeriksa isinya. Yang lolos ditulis lokasinya ke stdout, pesannya ke stderr.
#       Kalau gagal, kosong, atau rusak: keluar dengan kode 1 dan cadangan lama tidak disentuh.
#
#   cadangan-demo.sh sebelum-migrasi <cadangan> <perintah artisan...>
#       Kalau ada migrasi yang belum dijalankan, cadangannya dipindah ke folder sebelum-migrasi,
#       supaya tidak ikut terhapus oleh aturan cadangan biasa.
set -euo pipefail
export LC_ALL=C

SIMPAN_BIASA=${SIMPAN_BIASA:-2}
SIMPAN_MIGRASI=${SIMPAN_MIGRASI:-5}
MIN_BYTE=${MIN_BYTE:-1048576}

catat() { echo "[cadangan] $*" >&2; }
batal() { catat "PEMASANGAN DIHENTIKAN: $* Belum ada migrasi yang dijalankan."; exit 1; }

# Namanya memakai tanggal dan jam, jadi urutan nama sama dengan urutan waktu
sisakan() {
    find "$1" -maxdepth 1 -type f -name '*.sql.gz' | sort -r | tail -n +"$(($2 + 1))" | xargs -r -d '\n' rm -f --
}

buat() {
    local folder=$1 database=$2 ukuran isi tujuan
    mkdir -p "$folder"
    # Sisa proses yang terputus di tengah, misalnya pemasangannya dibatalkan
    find "$folder" -maxdepth 1 -type f -name '.proses-*' -mmin +120 -delete
    sementara=$(mktemp "$folder/.proses-XXXXXX") || batal "folder cadangannya tidak bisa ditulis."
    trap 'rm -f "$sementara"' EXIT

    # pipefail membuat kegagalan mysqldump tidak tertutup oleh gzip yang berhasil
    mysqldump --single-transaction --comments "$database" | gzip > "$sementara" \
        || batal "cadangan database gagal dibuat."

    ukuran=$(stat -c %s "$sementara")
    [ "$ukuran" -ge "$MIN_BYTE" ] || batal "cadangannya cuma $ukuran byte, minimal $MIN_BYTE."

    # Dibaca sampai habis, jadi berkas yang terpotong atau rusak ketahuan di sini
    isi=$(gzip -dc "$sementara" | grep -a -E '^(CREATE TABLE|-- Dump completed)') \
        || batal "isi cadangannya kosong atau rusak."
    [[ ${isi##*$'\n'} == '-- Dump completed'* ]] || batal "cadangannya terpotong, penutupnya tidak ada."
    # shellcheck disable=SC2016
    [[ $isi == *'CREATE TABLE `migrations`'* ]] || batal "cadangannya tidak berisi tabel aplikasi."

    tujuan="$folder/${database}_$(date +%F_%H%M%S).sql.gz"
    mv "$sementara" "$tujuan"
    sisakan "$folder" "$SIMPAN_BIASA"
    catat "Cadangan lolos pemeriksaan: $(grep -c '^CREATE TABLE' <<< "$isi") tabel, $(numfmt --to=iec "$ukuran"). Sisa disk $(df -Ph "$folder" | awk 'NR == 2 { print $4 }')."
    echo "$tujuan"
}

sebelum_migrasi() {
    local berkas=$1 folder status
    shift
    [ -s "$berkas" ] || batal "cadangan untuk pemasangan ini tidak ditemukan."
    # Kalau statusnya tidak terbaca, dianggap ada migrasi, supaya cadangannya tetap disimpan
    status=$("$@" migrate:status --pending --no-ansi 2>&1) || true
    if [[ $status == *'No pending migrations'* ]]; then
        catat "Tidak ada migrasi baru, cadangannya ikut aturan $SIMPAN_BIASA terbaru."
        return
    fi
    folder="$(dirname "$berkas")/sebelum-migrasi"
    mkdir -p "$folder"
    mv "$berkas" "$folder/"
    sisakan "$folder" "$SIMPAN_MIGRASI"
    catat "Ada migrasi baru, cadangannya disimpan di folder sebelum-migrasi ($SIMPAN_MIGRASI terbaru)."
}

case "${1:-}" in
    buat) [ $# -eq 3 ] || batal "perintah cadangannya tidak lengkap."; buat "$2" "$3" ;;
    sebelum-migrasi) [ $# -ge 3 ] || batal "perintah cadangannya tidak lengkap."; shift; sebelum_migrasi "$@" ;;
    *) batal "perintah cadangannya tidak dikenal." ;;
esac
