#!/usr/bin/env bash
# Uploads to the server what changed since the last deployed commit, over encrypted FTP.
# The commit is remembered in a file on the server. Files that are not in git are never touched
# there, so the photos and backups created by the site are kept.
#
# lftp is used because the FTP server of InfinityFree often drops connections: lftp reconnects
# and tries the file again, where most GitHub actions give up.
set -euo pipefail

remote="${FTP_SERVER_DIR%/}"
marker='.deployed-commit'
stage="$(mktemp -d)"
script="$(mktemp)"

# Never uploaded from git. database_logs.txt is added later, with the credentials of production:
# without this line, deleting it from git would also delete it from the server.
excluded=(
  ':(exclude)database_logs.txt'
  ':(exclude,glob)**/.git*' ':(exclude).github' ':(exclude).claude' ':(exclude)apache' ':(exclude)ssl'
  ':(exclude)CLAUDE.md' ':(exclude)README.md' ':(exclude)LICENSE' ':(exclude)php.ini'
  ':(exclude)Dockerfile' ':(exclude)docker-compose.yml' ':(exclude,glob)**/*.sql'
)

# $1 = maximum duration: lftp sometimes never returns. The commands are read from the standard input.
# The password goes through the environment, so that it never appears in a command line
run_lftp() {
  {
    cat <<EOF
set cmd:fail-exit yes
set cmd:move-background no
set ftp:ssl-force yes
set ftp:ssl-protect-data yes
set ssl:verify-certificate yes
set net:timeout 30
set net:max-retries 10
set net:reconnect-interval-base 5
set net:reconnect-interval-multiplier 1
open --env-password -u "$FTP_USERNAME" "ftp://$FTP_SERVER"
EOF
    cat
    echo 'exit kill'
  } > "$script"
  LFTP_PASSWORD="$FTP_PASSWORD" timeout "$1" lftp -f "$script" < /dev/null
}

# In a file rather than $(...), which would also wait for anything lftp leaves running
echo 'Looking for the last deployed commit'
run_lftp 2m <<< "get \"$remote/$marker\" -o \"$stage.commit\" || echo 'None'" || true
deployed="$(cat "$stage.commit" 2> /dev/null || true)"
if [[ "$deployed" =~ ^[0-9a-f]{40}$ ]] && git cat-file -e "$deployed^{commit}" 2> /dev/null; then
  echo "Last deployed commit: $deployed"
  list_changed() { git diff --no-renames --name-only -z --diff-filter=d "$deployed" HEAD -- . "${excluded[@]}"; }
  list_deleted() { git diff --no-renames --name-only -z --diff-filter=D "$deployed" HEAD -- . "${excluded[@]}"; }
else
  echo 'No deployed commit on the server: uploading the whole site'
  list_changed() { git ls-files -z -- . "${excluded[@]}"; }
  list_deleted() { :; }
fi

list_changed | xargs -0 -r cp --parents -t "$stage"
cp database_logs.txt "$stage"   # Written by the workflow, so git does not know its content

# The structure of the tables, without the data, which must never be public (.htaccess also hides the file).
# lib/schema.php brings the database in line with it after each deployment. Sent every time: it is small.
awk '/^CREATE TABLE/ { keep = 1 } keep { print } keep && /^\).*;$/ { keep = 0; print "" }' kfet.sql > "$stage/kfet.sql"
if ! grep -q '^CREATE TABLE' "$stage/kfet.sql" || grep -q '^INSERT' "$stage/kfet.sql"; then
  echo '::error::Unable to extract the structure of kfet.sql'
  exit 1
fi
echo "$(find "$stage" -type f | wc -l) files to upload"

# The server seems to rewrite the images that it receives, so their size changes. Meanwhile they are
# locked: when the connection drops, sending one again fails with the error 553. So wait, then send
# only the files that were refused. Comparing the sizes would send every image again.
log="$(mktemp)"
for pass in 1 2 3 4 5; do
  echo "Pass $pass: $(find "$stage" -type f | wc -l) files"
  if run_lftp 20m <<< "mirror --reverse --transfer-all --no-perms --verbose \"$stage\" \"$remote\"" 2>&1 | tee "$log"; then
    break
  elif [ "$pass" = 5 ]; then
    echo '::error::Some files could not be uploaded'
    exit 1
  fi

  # mirror: Access failed: 553 ... Permission denied (name of the file)
  refused="$(sed -nE 's/^mirror: [^(]*\((.*)\)$/\1/p' "$log")"
  if [ -n "$refused" ]; then
    while IFS= read -r -d '' file; do
      grep -qxF -- "$(basename "$file")" <<< "$refused" || rm -- "$file"
    done < <(find "$stage" -type f -print0)
    find "$stage" -mindepth 1 -type d -empty -delete
  fi
  sleep 60
done

while IFS= read -r -d '' file; do
  echo "rm -f \"$remote/$file\""
done < <(list_deleted) | run_lftp 5m

# Last, so that an interrupted deployment is entirely done again
git rev-parse HEAD > "$stage/$marker"
run_lftp 2m <<< "put -O \"$remote\" \"$stage/$marker\""
echo 'Deployed'
