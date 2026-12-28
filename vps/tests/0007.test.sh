#!/usr/bin/env bash
# Tests 0007 with fake `qm`, `pvesm`, `pvesh` and `curl`: dry run, refusals, a new VM, a second run and that nothing else is touched.
# Run (as root): bash vps/tests/0007.test.sh
set -euo pipefail
SCRIPT="$(cd "$(dirname "$0")/../scripts" && pwd)/0007-proxmox-site-vm.sh"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
mkdir -p "$WORK/bin" "$WORK/fw" "$WORK/snippets"
export FAKE="$WORK" PATH="$WORK/bin:$PATH" SITE_FW_DIR="$WORK/fw" SITE_SNIPPET_DIR="$WORK/snippets" SITE_MEMINFO="$WORK/meminfo" SITE_WAIT_STEP=0 SITE_COMMAND="$WORK/aquatechservice-site"
echo 'MemAvailable: 8000000 kB' >"$WORK/meminfo"
printf '  100 apps01 running 6144 60.00 1\n' >"$WORK/vms"

cat >"$WORK/bin/qm" <<'SH'
#!/usr/bin/env bash
echo "$*" >>"$FAKE/qm"
case "$1 $2" in
  'list '*) echo ' VMID NAME STATUS MEM BOOTDISK PID'; cat "$FAKE/vms" ;;
  'config 100') printf 'name: apps01\nnet0: virtio=AA:BB,bridge=vmbr1,firewall=1,tag=20\nscsi0: fast:vm-100-disk-0,size=60G\n' ;;
  'config 105') printf 'name: aquatechservice01\n%s\n' "$(cat "$FAKE/tags" 2>/dev/null)" ;;
  'status 105') [ -e "$FAKE/created" ] || exit 2; if [ -e "$FAKE/started" ]; then echo 'status: running'; else echo 'status: stopped'; fi ;;
  'create 105') touch "$FAKE/created"; echo ' 105 aquatechservice01 stopped 2048 30.00 0' >>"$FAKE/vms"; echo 'tags: aquatechservice' >"$FAKE/tags" ;;
  'disk resize') if [ -e "$FAKE/failresize" ]; then exit 1; fi ;;
  'start 105') touch "$FAKE/started" ;;
  'guest exec')
    input="$(cat)"; out=''; code=0
    case "$* $input" in
      *'cat >"$1.nieuw"'*) printf '%s' "$input" >"$FAKE/token" ;;
      *'test -s'*) [ -s "$FAKE/token" ] || code=1 ;;
      *'--check'*) out='[2026-01-01T00:00:00Z] geen update\n' ;;
      *'echo klaar'*) out='klaar\n[2026-01-01T00:00:00Z] versie abc draait\n' ;;
    esac
    printf '{"exited":1,"exitcode":%s,"out-data":"%s"}\n' "$code" "$out" ;;
esac
SH
cat >"$WORK/bin/pvesh" <<'SH'
#!/usr/bin/env bash
case "$2" in /cluster/nextid) echo '"105"' ;; *) echo '{"content":"iso,backup"}' ;; esac
SH
cat >"$WORK/bin/pvesm" <<'SH'
#!/usr/bin/env bash
if [ "$1" = status ]; then printf 'Name Type Status Total Used Available %%\nfast lvmthin active 9 9 %s 1%%\n' "$(cat "$FAKE/free" 2>/dev/null || echo 90000000)"; else echo "$*" >>"$FAKE/pvesm"; fi
SH
cat >"$WORK/bin/curl" <<'SH'
#!/usr/bin/env bash
while [ $# -gt 0 ]; do case "$1" in -o) out="$2"; shift ;; https://*) url="$1" ;; esac; shift; done
case "$url" in
  *.qcow2) echo image >"$out" ;;
  *SHA512SUMS) if [ -e "$FAKE/badsum" ]; then echo other; else echo image; fi | sha512sum | sed 's/-$/debian-13-genericcloud-amd64.qcow2/' >"$out" ;;
  *) printf 'HTTP/2 200 \r\nx-robots-tag: noindex, nofollow\r\n' ;;
esac
SH
chmod +x "$WORK/bin/"*
fail() { echo "FAIL: $*" >&2; cat "$WORK/out" >&2; exit 1; }
run() { bash "$SCRIPT" "$@" >"$WORK/out" 2>&1; }
says() { grep -qF -- "$1" "$WORK/out" || fail "expected: $1"; }
unchanged() { [ ! -e "$WORK/created" ] && [ ! -e "$WORK/aquatechservice-site" ] && [ ! -e "$WORK/pvesm" ] && [ ! -e "$WORK/snippets/aquatechservice01.yaml" ] && [ ! -e "$WORK/fw/105.fw" ] || fail "something changed"; }
printf 'cloudflared service install %s\n' "$(printf '{"a":"0000000000000000","t":"00000000-0000-4000-8000-000000000000","s":"AAAA"}' | base64 -w0)" >"$WORK/tokenfile"
export TUNNEL_TOKEN_FILE="$WORK/tokenfile"

run --dry-run || fail "dry run"
says 'schijf op fast'; says 'vmbr1, VLAN 20'; says 'er is niets veranderd'; unchanged
echo "ok dry run shows the plan and changes nothing"

if run </dev/null; then fail "went on without a yes"; fi; unchanged
echo 'MemAvailable: 2500000 kB' >"$WORK/meminfo"; if run --yes; then fail "too little memory"; fi; says 'geheugen beschikbaar'; unchanged
echo 'MemAvailable: 8000000 kB' >"$WORK/meminfo"
echo 20000000 >"$WORK/free"; if run --yes; then fail "too little disk"; fi; says 'GB vrij'; unchanged; rm "$WORK/free"
echo onzin >"$WORK/bad"; if TUNNEL_TOKEN_FILE="$WORK/bad" run --yes; then fail "bad token"; fi; says 'geen geldig tunnel-token'; unchanged
touch "$WORK/badsum"; if run --yes; then fail "wrong checksum"; fi; says 'controlesom'; unchanged; rm "$WORK/badsum"
if run bijwerken; then fail "updated without a VM"; fi; unchanged
echo "ok refuses without a yes, memory, disk, token or a correct image"

touch "$WORK/failresize"; if run --yes; then fail "resize"; fi
grep -q '^destroy 105 --purge$' "$WORK/qm" || fail "half-made VM left behind"
rm -f "$WORK/failresize" "$WORK/created" "$WORK/tags" "$WORK/pvesm"; printf '  100 apps01 running 6144 60.00 1\n' >"$WORK/vms"
echo "ok removes a half-made VM"

run --yes || fail "install"
says 'KLAAR: https://aquatechservice.den-hollander.com'
grep -q '^create 105 .*bridge=vmbr1,firewall=1,tag=20.*fast:0,import-from=' "$WORK/qm" || fail "qm create"
grep -q '^set local --content iso,backup,snippets$' "$WORK/pvesm" || fail "snippets"
grep -q '^OUT DROP -dest 192.168.0.0/16$' "$WORK/fw/105.fw" || fail "firewall"
grep -qE '^eyJ[A-Za-z0-9+/=]+$' "$WORK/token" || fail "token"
if grep -rqF "$(cat "$WORK/token")" "$WORK/qm" "$WORK/out" "$WORK/snippets"; then fail "the token shows up in arguments, output or cloud-init"; fi
echo "ok new VM, token only over stdin"

run || fail "second run"
says 'bestaat al'; [ "$(grep -c '^create' "$WORK/qm")" = 2 ] || fail "created again"
run --status || fail "status"
echo "ok second run only updates"

cmp -s "$SCRIPT" "$WORK/aquatechservice-site" || fail "the command is not on the host"
SCRIPT="$WORK/aquatechservice-site"
starts() { grep -c 'guest exec' "$WORK/qm"; }
before="$(starts)"; run controleren || fail "controleren"; says 'geen update'; [ "$(starts)" = $((before + 1)) ] || fail "checking did more than check"
run bijwerken || fail "bijwerken"; says 'VM: versie abc draait'; [ "$(grep -c '^create' "$WORK/qm")" = 2 ] || fail "created again"
echo "ok short command checks and updates"

echo 'tags: other' >"$WORK/tags"; if run --yes; then fail "took over a foreign VM"; fi; says 'niet door dit script gemaakt'
if grep -E ' 100( |$)' "$WORK/qm" | grep -qv '^config 100$'; then fail "touched apps01"; fi
echo "ok leaves other VMs alone"

printf '  100 apps01 running 6144 60.00 1\n 105 aquatechservice01 running 2048 30.00 2\n' >"$WORK/vms"; echo 'tags: aquatechservice' >"$WORK/tags"
echo 'not ours' >"$WORK/other"; SCRIPT="$(cd "$(dirname "$0")/../scripts" && pwd)/0007-proxmox-site-vm.sh"
SITE_COMMAND="$WORK/other" run || fail "run"; says 'niet vervangen'; [ "$(cat "$WORK/other")" = 'not ours' ] || fail "replaced a foreign file"
echo "ok leaves a foreign command alone"
