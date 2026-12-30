#!/usr/bin/env bash
# Cadangan database Demo sebelum pemasangan. Dipanggil dari .github/workflows/deploy-demo.yml.
#
#   cadangan-demo.sh buat <folder> <database>
#       Membuat cadangan dan memeriksa isinya. Yang lolos ditulis lokasinya ke stdout, pesannya ke stderr.
#       Kalau sisa disk kurang dari MIN_SISA_MB, tidak dimulai. Kalau gagal, kosong, atau rusak: keluar dengan kode 1 dan cadangan lama tidak disentuh.
#
#   cadangan-demo.sh sebelum-migrasi <cadangan> <perintah artisan...>
#       Kalau ada migrasi yang belum dijalankan, cadangannya dipindah ke folder sebelum-migrasi,
#       supaya tidak ikut terhapus oleh aturan cadangan biasa.
set -euo pipefail
export LC_ALL=C

SIMPAN_BIASA=${SIMPAN_BIASA:-2}
SIMPAN_MIGRASI=${SIMPAN_MIGRASI:-5}
MIN_BYTE=${MIN_BYTE:-1048576}
MIN_SISA_MB=${MIN_SISA_MB:-3072} # Disknya dipakai bersama database Demo dan Live
POLA_WAKTU='_[0-9]{4}-[0-9]{2}-[0-9]{2}_[0-9]{6}\.sql\.gz'

catat() { echo "[cadangan] $*" >&2; }
batal() { catat "PEMASANGAN DIHENTIKAN: $* Belum ada migrasi yang dijalankan."; exit 1; }

# sisakan <folder> <database> <jumlah> <cadangan yang baru dibuat>
# Cuma menghitung nama buatan skrip ini. Berkas bernama lain, misalnya cadangan manual, tidak dihitung dan tidak dihapus.
# Yang baru dibuat selalu disimpan. Namanya memakai tanggal dan jam, jadi urutan nama sama dengan urutan waktu.
sisakan() {
    find "$1" -maxdepth 1 -type f -regextype posix-extended -regex ".*/$2$POLA_WAKTU" ! -name "$(basename "$4")" \
        | sort -r | tail -n +"$3" | xargs -r -d '\n' rm -f --
    [ -s "$4" ] || batal "cadangan yang baru dibuat hilang waktu dirapikan."
}

buat() {
    local folder=$1 database=$2 ukuran isi tujuan sisa
    [[ $database =~ ^[A-Za-z0-9_]+$ ]] || batal "nama databasenya tidak dikenal."
    # Folder untuk langkah sebelum migrasi disiapkan di sini, selagi kode situs belum diganti
    { mkdir -p "$folder/sebelum-migrasi" && [ -w "$folder/sebelum-migrasi" ]; } || batal "folder cadangannya tidak bisa disiapkan."
    sisa=$(df -Pm "$folder" | awk 'NR == 2 { print $4 }') || true
    [[ $sisa =~ ^[0-9]+$ ]] || batal "sisa disknya tidak terbaca."
    [ "$sisa" -ge "$MIN_SISA_MB" ] || batal "sisa disknya $sisa MB, minimal $MIN_SISA_MB MB."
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
    sisakan "$folder" "$database" "$SIMPAN_BIASA" "$tujuan"
    catat "Cadangan lolos pemeriksaan: $(grep -c '^CREATE TABLE' <<< "$isi") tabel, $(numfmt --to=iec "$ukuran"). Sisa disk $(df -Ph "$folder" | awk 'NR == 2 { print $4 }')."
    echo "$tujuan"
}

sebelum_migrasi() {
    local berkas=$1 nama tujuan status
    shift
    # Kalau statusnya tidak terbaca, dianggap ada migrasi, supaya cadangannya tetap disimpan
    status=$("$@" migrate:status --pending --no-ansi 2>&1) || true
    if [[ $status == *'No pending migrations'* ]]; then
        catat "Tidak ada migrasi baru, cadangannya ikut aturan $SIMPAN_BIASA terbaru."
        return
    fi
    nama=$(basename "$berkas")
    [[ -s $berkas && $nama =~ ^([A-Za-z0-9_]+)$POLA_WAKTU$ ]] || batal "cadangan untuk pemasangan ini tidak ditemukan."
    tujuan="$(dirname "$berkas")/sebelum-migrasi/$nama"
    if ! mv "$berkas" "$tujuan"; then
        # Kode baru sudah terpasang di langkah ini. Selama cadangannya masih utuh di tempat lama, migrasi lebih aman diteruskan.
        [ -s "$berkas" ] || batal "cadangannya hilang waktu dipindah."
        rm -f "$tujuan"
        catat "PERHATIAN: cadangannya tidak bisa dipindah ke folder sebelum-migrasi, jadi ikut aturan $SIMPAN_BIASA terbaru. Salin kalau ingin disimpan lama."
        return
    fi
    sisakan "$(dirname "$tujuan")" "${BASH_REMATCH[1]}" "$SIMPAN_MIGRASI" "$tujuan"
    catat "Ada migrasi baru, cadangannya disimpan di folder sebelum-migrasi ($SIMPAN_MIGRASI terbaru)."
}

case "${1:-}" in
    buat) [ $# -eq 3 ] || batal "perintah cadangannya tidak lengkap."; buat "$2" "$3" ;;
    sebelum-migrasi) [ $# -ge 3 ] || batal "perintah cadangannya tidak lengkap."; shift; sebelum_migrasi "$@" ;;
    *) batal "perintah cadangannya tidak dikenal." ;;
esac
