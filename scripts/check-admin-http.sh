#!/usr/bin/env bash
set -euo pipefail

case "${1:-}" in
  mariadb) database_port="${DUSK_MARIADB_PORT:-3307}" ;;
  mysql) database_port="${DUSK_MYSQL_PORT:-3308}" ;;
  *) exit 2 ;;
esac
export DUSK_DB_HOST=127.0.0.1 DUSK_DB_PORT="$database_port"
export DUSK_DB_NAME=dusk_test DUSK_DB_USER=dusk_test DUSK_DB_PASSWORD=dusk-local-test-only
export DUSK_DB_PREFIX="dusk_http_$(php -r 'echo bin2hex(random_bytes(6));')_"
address="127.0.0.1:${PORT:-3014}"
export DUSK_ADMIN_ORIGIN="https://$address"
export APP_ENV=prod
unset DUSK_DB_TLS_CA
cd "$(dirname "${BASH_SOURCE[0]}")/.."

temporary="$(mktemp -d)"
server=''
installed=''
cleanup() {
  local result=$?
  if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
  if [[ "$result" != 0 ]]; then
    status=''
    if [[ -f "$temporary/headers" ]]; then
      status="$(awk '/^HTTP\/[0-9.]+ [1-5][0-9][0-9]/ { print substr($2, 1, 3) }' "$temporary/headers" | tail -1)"
    fi
    printf 'Admin HTTP fixture failed (last HTTP status: %s).\n' "${status:-unavailable}" >&2
  fi
  if [[ -n "$installed" ]]; then
    cd "$temporary/site"
    php -r '
      require "vendor/autoload.php";
      $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
      $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
      foreach (["extension_reviewed_php", "extension_trusted_reference", "extension_catalog", "extension_state", "theme_collection", "theme_identity", "theme_navigation", "content_revision_seo", "content_revision_blocks", "content_revision_terms", "content_terms", "content_trash",
          "content_revisions", "content_translations",
          "content_items", "media_assets",
          "audit_events", "admin_sessions", "user_access", "installation_owner", "users", "schema_migrations"] as $table) {
          $db->executeStatement("DROP TABLE " . $config->table($table));
      }
    ' || result=1
  fi
  rm -rf -- "$temporary"
  exit "$result"
}
trap cleanup EXIT
trap 'printf "Admin HTTP assertion failed at line %s.\n" "$LINENO" >&2' ERR

mkdir "$temporary/site"
cp -a bin composer.json config migrations public src vendor "$temporary/site"
cd "$temporary/site"
printf 'Synthetic release fixture\nSource revision: 1111111111111111111111111111111111111111\n' >PACKAGE.txt
mkdir -p -m 0700 var/setup var/identity/sessions var/identity/rate-limits
mkdir -p public/build/admin
printf '<!doctype html><title>DUSK admin fixture</title><script src="./assets/index-fixture.js"></script>' \
  >public/build/admin/index.html

password='discardable-admin-fixture-password'
token="$(php bin/issue-setup-token)"
printf '%s\n' "$token" | jq -Rn --arg password "$password" '{token:input,email:"owner@example.test",password:$password}' \
  | php bin/complete-setup
installed=yes
php bin/save-database-config
[[ "$(php bin/check-database-access)" == 'Database connection and migration-ledger read access verified.' ]]
if diagnostic="$(DUSK_DB_PASSWORD='invalid-diagnostic-fixture-password' php bin/check-database-access 2>&1)"; then
  exit 1
fi
[[ "$diagnostic" == 'Database access could not be verified.' ]]

# Only this loopback fixture simulates the HTTPS indication a trusted SAPI provides.
cat >fixture.php <<'PHP'
<?php
$_SERVER['HTTPS'] = 'on';
if (in_array($_SERVER['REQUEST_URI'] ?? '', [
    '/styles/site.css', '/styles/horizon.css', '/styles/studio.css', '/styles/journal.css',
    '/styles/product.css', '/styles/product-appearance.js',
], true)) {
    return false;
}
require __DIR__ . '/public/index.php';
PHP
env -u DUSK_DB_HOST -u DUSK_DB_PORT -u DUSK_DB_NAME -u DUSK_DB_USER -u DUSK_DB_PASSWORD -u DUSK_DB_PREFIX \
  DUSK_ALLOW_INDEXING=1 DUSK_PUBLIC_ORIGIN="$DUSK_ADMIN_ORIGIN"   DUSK_PUBLIC_REVALIDATION=1 DUSK_MEASURE_PUBLIC_REQUESTS=1 php -S "$address" -t public fixture.php >"$temporary/server.log" 2>&1 &
server=$!
base="http://$address"
jar="$temporary/cookies"
touch "$jar"
request() {
  curl --noproxy 127.0.0.1 --silent --show-error --max-time 10 --cookie "$jar" --cookie-jar "$jar" \
    --dump-header "$temporary/headers" --output "$temporary/body" --write-out '%{http_code}' "$@"
}
login() {
  request -X POST -H "Origin: ${2:-$DUSK_ADMIN_ORIGIN}" -H "X-Dusk-CSRF: $1" \
    -H 'Content-Type: application/json' --data "$3" "$base/admin/session"
}
data="$(jq -cn --arg password "$password" '{email:"owner@example.test",password:$password}')"

[[ "$(request --retry 5 --retry-connrefused --retry-delay 1 "$base/admin/session")" == 200 ]]
grep -qi '^Set-Cookie: __Host-DuskAdmin=.*secure; HttpOnly; SameSite=Strict' "$temporary/headers"
jq -e '.identity == null' "$temporary/body" >/dev/null
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(request "$base/admin/login")" == 200 ]]
cp "$jar" "$temporary/pre-login-cookies"
[[ "$(request "$base/admin")" == 303 ]]
[[ "$(request "$base/admin/pages")" == 403 ]]
[[ "$(request "$base/admin/security/status")" == 403 ]]
[[ "$(request "$base/admin/security/integrity")" == 403 ]]
[[ "$(request "$base/admin/performance")" == 403 ]]
[[ "$(request "$base/admin/backups")" == 403 ]]
[[ "$(request "$base/admin/security/activity")" == 403 ]]
[[ "$(request "$base/admin/themes")" == 403 ]]
[[ "$(request "$base/admin/themes/brinkhagen.horizon/preview")" == 403 ]]
[[ "$(request "$base/admin/site-identity")" == 403 ]]
[[ "$(request "$base/admin/extensions/reviewed-php")" == 403 ]]
[[ "$(request "$base/admin/extensions")" == 403 ]]
[[ "$(login "$csrf" 'https://other.example' "$data")" == 403 ]]
[[ "$(login wrong "$DUSK_ADMIN_ORIGIN" "$data")" == 403 ]]
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" '{"email":"owner@example.test","password":"wrong"}')" == 401 ]]
[[ "$(request "$base/admin/session")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" "$data")" == 204 ]]
[[ "$(request "$base/admin")" == 200 ]]
grep -Fq 'src="/build/admin/assets/index-fixture.js"' "$temporary/body"
grep -qi "^Content-Security-Policy: .*script-src 'self'" "$temporary/headers"
[[ "$(grep -ci '^Content-Security-Policy:' "$temporary/headers")" == 1 ]]
grep -qi '^Cache-Control: .*no-store' "$temporary/headers"

page_mutation() {
  request -H "Origin: ${4:-$DUSK_ADMIN_ORIGIN}" -H "X-Dusk-CSRF: $1" \
    -H 'Content-Type: application/json' --data "$2" "$base$3"
}
[[ "$(request "$base/admin/extensions")" == 200 ]]
package_csrf="$(jq -er .csrf "$temporary/body")"
package_request='{"id":"fixture.notice","version":"1.0.0","action":"activate","revision":0,"grants":["theme.public_notice"]}'
[[ "$(page_mutation "$package_csrf" "$package_request" /admin/extensions https://other.example)" == 403 ]]
[[ "$(page_mutation wrong "$package_request" /admin/extensions)" == 403 ]]
[[ "$(page_mutation "$package_csrf" "$package_request" /admin/extensions)" == 409 ]]
[[ "$(page_mutation "$package_csrf" "$package_request" /admin/extensions)" == 403 ]]
reviewed_path=/admin/extensions/reviewed-php
[[ "$(request "$base$reviewed_path")" == 200 ]]
reviewed_csrf="$(jq -er .csrf "$temporary/body")"
jq -e '.packages == [] and .enabled == [] and .revision == 0' "$temporary/body" >/dev/null
unreviewed="$(jq -cn '{id:"fixture.reviewed",revision:0,archive:("a" * 64),fingerprint:("b" * 64),acknowledged:true}')"
[[ "$(page_mutation "$reviewed_csrf" "$unreviewed" "$reviewed_path" https://other.example)" == 403 ]]
[[ "$(page_mutation "$reviewed_csrf" "$unreviewed" "$reviewed_path")" == 409 ]]
[[ "$(page_mutation "$reviewed_csrf" "$unreviewed" "$reviewed_path")" == 403 ]]
page_data='{"slug":"fixture-page","title":"Fixture page","body":"<script>draft marker</script>","seo":{"title":"First search title","description":"Search & sharing","index":true}}'
[[ "$(request "$base/pages/fixture-page")" == 404 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "$page_data" /admin/pages https://other.example)" == 403 ]]
[[ "$(page_mutation wrong "$page_data" /admin/pages)" == 403 ]]
[[ "$(page_mutation "$page_csrf" "$page_data" /admin/pages)" == 201 ]]
page_id="$(jq -er .id "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "$page_data" /admin/pages)" == 403 ]]
[[ "$(request "$base/admin/pages/$page_id/export")" == 200 ]]
grep -qi '^Content-Disposition: attachment' "$temporary/headers"
jq -e '.format == "dusk-content" and .kind == "page" and .seo.title == "First search title"'   "$temporary/body" >/dev/null
transfer="$(jq -c '{slug:"fixture-copy", transfer:.}' "$temporary/body")"
[[ "$(request "$base/admin/pages")" == 200 ]]
transfer_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$transfer_csrf" "$transfer" /admin/pages/import https://other.example)" == 403 ]]
[[ "$(page_mutation "$transfer_csrf" "$transfer" /admin/pages/import)" == 201 ]]
copy_id="$(jq -er .id "$temporary/body")"
[[ "$(request "$base/pages/fixture-copy")" == 404 ]]
[[ "$(request "$base/admin/pages/$copy_id")" == 200 ]]
jq -e '.draft.slug == "fixture-copy" and .draft.seo.title == "First search title"' "$temporary/body" >/dev/null
transfer_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$transfer_csrf" "$transfer" /admin/pages/import)" == 409 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
transfer_csrf="$(jq -er .csrf "$temporary/body")"
invalid_transfer="$(jq -c '.slug = "bad-copy" | .transfer.kind = "post"' <<< "$transfer")"
[[ "$(page_mutation "$transfer_csrf" "$invalid_transfer" /admin/pages/import)" == 400 ]]
[[ "$(request "$base/pages/fixture-page")" == 404 ]]
[[ "$(request "$base/robots.txt")" == 200 ]]
grep -Fxq "Sitemap: $DUSK_ADMIN_ORIGIN/sitemap.xml" "$temporary/body"
[[ "$(request "$base/sitemap.xml")" == 200 ]]
! grep -Fq '/pages/fixture-page' "$temporary/body"
[[ "$(request "$base/admin/pages")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
revision="$(jq -er --arg id "$page_id" '.pages[] | select(.id == $id and .published == false) | .revision' \
  "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "$page_data" /admin/pages)" == 409 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" '{"revision":"0194d3e2-7f03-7fff-8000-0123456789ab"}' \
  "/admin/pages/$page_id/publish")" == 404 ]]
[[ "$(request "$base/pages/fixture-page")" == 404 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$revision\"}" "/admin/pages/$page_id/publish")" == 204 ]]
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq '&lt;script&gt;draft marker&lt;/script&gt;' "$temporary/body"
grep -Fq '<title>First search title</title>' "$temporary/body"
grep -Fq 'content="Search &amp; sharing"' "$temporary/body"
grep -Fq "$(printf 'rel="canonical" href="%s/pages/fixture-page"' "$DUSK_ADMIN_ORIGIN")" "$temporary/body"
grep -qi '^X-Robots-Tag: index, follow' "$temporary/headers"
[[ "$(request "$base/sitemap.xml")" == 200 ]]
grep -Fq "<loc>$DUSK_ADMIN_ORIGIN/pages/fixture-page</loc>" "$temporary/body"
[[ "$(request "$base/admin/pages?locale[]=de")" == 400 ]]
[[ "$(request "$base/admin/pages?locale=fr")" == 400 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
english_csrf="$(jq -er .csrf "$temporary/body")"
german_data="$(jq -cn --arg id "$page_id" \
  '{translationOf:$id,slug:"beispielseite",title:"Ausführliche Beispielseite",body:"Deutscher Inhalt"}')"
[[ "$(page_mutation "$english_csrf" "$german_data" '/admin/pages?locale=de')" == 403 ]]
[[ "$(request "$base/admin/pages?locale=de")" == 200 ]]
german_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$german_csrf" "$german_data" '/admin/pages?locale=de')" == 201 ]]
[[ "$(jq -er .id "$temporary/body")" == "$page_id" ]]
[[ "$(request "$base/de/pages/beispielseite")" == 404 ]]
grep -Fq 'Seite nicht gefunden' "$temporary/body"
grep -qi '^X-Robots-Tag: noindex' "$temporary/headers"
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
! grep -Fq 'hreflang="de"' "$temporary/body"
[[ "$(request "$base/admin/pages/$page_id?locale=de")" == 200 ]]
german_csrf="$(jq -er .csrf "$temporary/body")"
german_revision="$(jq -er .draft.revision "$temporary/body")"
[[ "$(page_mutation "$german_csrf" "$german_data" '/admin/pages?locale=de')" == 409 ]]
[[ "$(request "$base/admin/pages/$page_id?locale=de")" == 200 ]]
german_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$german_csrf" "{\"revision\":\"$revision\"}" "/admin/pages/$page_id/publish?locale=de")" == 404 ]]
[[ "$(request "$base/admin/pages/$page_id?locale=de")" == 200 ]]
german_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$german_csrf" "{\"revision\":\"$german_revision\"}" "/admin/pages/$page_id/publish?locale=de")" == 204 ]]
[[ "$(request "$base/de/pages/beispielseite")" == 200 ]]
grep -Fq '<html lang="de">' "$temporary/body"
grep -Fq "rel=\"canonical\" href=\"$DUSK_ADMIN_ORIGIN/de/pages/beispielseite\"" "$temporary/body"
grep -Fq 'href="/pages/fixture-page" lang="en"' "$temporary/body"
grep -Fq 'Deutscher Inhalt' "$temporary/body"
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq 'href="/de/pages/beispielseite" lang="de"' "$temporary/body"
[[ "$(request "$base/pages/beispielseite")" == 404 ]]
[[ "$(request "$base/sitemap.xml")" == 200 ]]
grep -Fq "<loc>$DUSK_ADMIN_ORIGIN/de/pages/beispielseite</loc>" "$temporary/body"
[[ "$(request "$base/admin/pages/$page_id?locale=de")" == 200 ]]
german_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$german_csrf" "{\"revision\":\"$german_revision\",\"trashed\":true}" \
    "/admin/pages/$page_id/trash?locale=de")" == 204 ]]
[[ "$(request "$base/de/pages/beispielseite")" == 404 ]]
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
! grep -Fq 'hreflang="de"' "$temporary/body"
public_page="$base/pages/fixture-page"
anonymous() {
  curl --noproxy 127.0.0.1 --silent --show-error --max-time 5 --dump-header "$temporary/public-headers"     --output "$temporary/public-body" --write-out '%{http_code}' "$@" "$public_page"
}
performance_path='/admin/performance'
[[ "$(request "$base$performance_path")" == 200 ]]
performance_data="$(jq -c '.options | .renderCache = true' "$temporary/body")"
performance_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$performance_csrf" "$performance_data" "$performance_path" 'https://other.example')" == 403 ]]
[[ "$(page_mutation "$performance_csrf" "$performance_data" "$performance_path")" == 204 ]]
[[ "$(page_mutation "$performance_csrf" "$performance_data" "$performance_path")" == 403 ]]
[[ "$(request "$base$performance_path")" == 200 ]]
performance_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$performance_csrf" "$performance_data" "$performance_path")" == 409 ]]
[[ "$(anonymous)" == 200 ]]
grep -qi '^X-Dusk-Render-Cache: miss' "$temporary/public-headers"
[[ "$(anonymous)" == 200 ]]
grep -qi '^X-Dusk-Render-Cache: hit' "$temporary/public-headers"
[[ "$(anonymous)" == 200 ]]
grep -qi '^Cache-Control: .*must-revalidate.*private' "$temporary/public-headers"
grep -Eiq '^Server-Timing: dusk;dur=[0-9]+\.[0-9]{2}' "$temporary/public-headers"
validator="$(awk 'tolower($1) == "etag:" {sub(/\r$/, "", $2); print $2}' "$temporary/public-headers")"
[[ -n "$validator" && "$(anonymous -H "If-None-Match: $validator")" == 304 ]]
[[ "$(anonymous -H "If-None-Match: $validator" -H 'Cookie: fixture=private')" == 200 ]]
grep -qi '^Cache-Control: .*no-store' "$temporary/public-headers"
! grep -qi '^ETag:' "$temporary/public-headers"
! grep -qi '^X-Dusk-Render-Cache:' "$temporary/public-headers"
[[ "$(anonymous -H "If-None-Match: $validator" -H 'Authorization: Bearer synthetic-fixture')" == 200 ]]
grep -qi '^Cache-Control: .*no-store' "$temporary/public-headers"
! grep -qi '^X-Dusk-Render-Cache:' "$temporary/public-headers"
[[ "$(request "$base/admin/pages/$page_id")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(jq -er .draft.revision "$temporary/body")" == "$revision" ]]
edit_data="$(jq -cn --arg revision "$revision" '{revision:$revision,title:"Updated draft",body:"Updated body",seo:{title:"Hidden draft metadata",description:"Updated description",index:false}}')"
[[ "$(page_mutation "$page_csrf" "$edit_data" "/admin/pages/$page_id")" == 204 ]]
[[ "$(request "$base/admin/pages/$page_id")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
new_revision="$(jq -er .draft.revision "$temporary/body")"
[[ "$new_revision" != "$revision" ]]
[[ "$(page_mutation "$page_csrf" "$edit_data" "/admin/pages/$page_id")" == 409 ]]
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq '&lt;script&gt;draft marker&lt;/script&gt;' "$temporary/body"
grep -Fq '<title>First search title</title>' "$temporary/body"
! grep -Fq 'Hidden draft metadata' "$temporary/body"
[[ "$(request "$base/admin/pages/$page_id")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$new_revision\"}" "/admin/pages/$page_id/publish")" == 204 ]]
[[ "$(anonymous -H "If-None-Match: $validator")" == 200 ]]
grep -qi '^X-Dusk-Render-Cache: miss' "$temporary/public-headers"
grep -Fq 'Updated body' "$temporary/public-body"
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq 'Updated body' "$temporary/body"
grep -Fq '<title>Hidden draft metadata</title>' "$temporary/body"
[[ "$(anonymous -H "If-None-Match: $validator")" == 200 ]]
grep -Fq '<title>Hidden draft metadata</title>' "$temporary/public-body"
grep -qi '^X-Robots-Tag: noindex, follow' "$temporary/headers"
[[ "$(request "$base/sitemap.xml")" == 200 ]]
! grep -Fq '/pages/fixture-page' "$temporary/body"
[[ "$(request "$base/admin/pages/$page_id/revisions")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
jq -e --arg old "$revision" --arg current "$new_revision" '
  (.revisions | length) == 2 and
  any(.revisions[]; .id == $old and (.draft | not)) and
  any(.revisions[]; .id == $current and .draft and .published)' "$temporary/body" >/dev/null
other_data='{"slug":"fixture-other","title":"Other page","body":"Other page body"}'
[[ "$(page_mutation "$page_csrf" "$other_data" /admin/pages)" == 201 ]]
other_id="$(jq -er .id "$temporary/body")"
[[ "$(request "$base/admin/pages/$other_id")" == 200 ]]
other_revision="$(jq -er .draft.revision "$temporary/body")"
page_csrf="$(jq -er .csrf "$temporary/body")"
other_restore="$(jq -cn --arg revision "$new_revision" --arg source "$other_revision" '{revision:$revision,source:$source}')"
[[ "$(page_mutation "$page_csrf" "$other_restore" "/admin/pages/$page_id/revisions")" == 404 ]]
[[ "$(request "$base/admin/pages/$page_id/revisions")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
restore_data="$(jq -cn --arg revision "$new_revision" --arg source "$revision" '{revision:$revision,source:$source}')"
[[ "$(page_mutation "$page_csrf" "$restore_data" "/admin/pages/$page_id/revisions" https://other.example)" == 403 ]]
[[ "$(page_mutation "$page_csrf" "$restore_data" "/admin/pages/$page_id/revisions")" == 204 ]]
[[ "$(request "$base/admin/pages/$page_id/revisions")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
jq -e '(.revisions | length) == 3' "$temporary/body" >/dev/null
[[ "$(page_mutation "$page_csrf" "$restore_data" "/admin/pages/$page_id/revisions")" == 409 ]]
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq 'Updated body' "$temporary/body"
[[ "$(request "$base/admin/pages/$page_id")" == 200 ]]
jq -e '.draft.title == "Fixture page" and .draft.seo.title == "First search title" and .draft.seo.index' "$temporary/body" >/dev/null
trash_revision="$(jq -er .draft.revision "$temporary/body")"
page_csrf="$(jq -er .csrf "$temporary/body")"
trash_data="$(jq -cn --arg revision "$trash_revision" '{revision:$revision,trashed:true}')"
[[ "$(page_mutation "$page_csrf" "$trash_data" "/admin/pages/$page_id/trash")" == 204 ]]
[[ "$(request "$base/pages/fixture-page")" == 404 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
jq -e --arg id "$page_id" 'all(.pages[]; .id != $id)' "$temporary/body" >/dev/null
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$trash_revision\"}" "/admin/pages/$page_id/publish")" == 404 ]]
[[ "$(request "$base/admin/pages?trash=1")" == 200 ]]
jq -e --arg id "$page_id" 'any(.pages[]; .id == $id and .published and .pending)' "$temporary/body" >/dev/null
page_csrf="$(jq -er .csrf "$temporary/body")"
untrash_data="$(jq -cn --arg revision "$trash_revision" '{revision:$revision,trashed:false}')"
[[ "$(page_mutation "$page_csrf" "$untrash_data" "/admin/pages/$page_id/trash")" == 204 ]]
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq 'Updated body' "$temporary/body"
[[ "$(request "$base/admin/posts")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
post_data='{"slug":"fixture-post","title":"Fixture post","body":"Published post body","category":"news","tags":"release-notes, shared"}'
[[ "$(page_mutation "$page_csrf" "$post_data" /admin/posts)" == 201 ]]
post_id="$(jq -er .id "$temporary/body")"
[[ "$(request "$base/posts/fixture-post")" == 404 ]]
[[ "$(request "$base/posts")" == 200 ]]
! grep -Fq 'Fixture post' "$temporary/body"
[[ "$(request "$base/admin/pages/$post_id")" == 404 ]]
[[ "$(request "$base/admin/posts/$post_id")" == 200 ]]
post_revision="$(jq -er .draft.revision "$temporary/body")"
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$post_revision\"}" "/admin/posts/$post_id/publish")" == 204 ]]
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
grep -Fq 'Published post body' "$temporary/body"
grep -Fq 'href="/posts?tag=release-notes"' "$temporary/body"
[[ "$(request "$base/pages/fixture-post")" == 404 ]]
[[ "$(request "$base/posts")" == 200 ]]
grep -Fq '<a href="/posts/fixture-post">Fixture post</a>' "$temporary/body"
[[ "$(request "$base/posts?category=news&tag=shared")" == 200 ]]
grep -Fq '<a href="/posts/fixture-post">Fixture post</a>' "$temporary/body"
[[ "$(request "$base/admin/posts/$post_id")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
post_edit="$(jq -cn --arg revision "$post_revision" \
  '{revision:$revision,title:"Revised post",body:"Draft update",category:"updates",tags:"shared"}')"
[[ "$(page_mutation "$page_csrf" "$post_edit" "/admin/posts/$post_id")" == 204 ]]
[[ "$(request "$base/posts?category=updates")" == 200 ]]
! grep -Fq '/posts/fixture-post' "$temporary/body"
[[ "$(request "$base/posts?category=news")" == 200 ]]
grep -Fq '/posts/fixture-post' "$temporary/body"
[[ "$(request "$base/admin/posts/$post_id")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
post_updated_revision="$(jq -er .draft.revision "$temporary/body")"
jq -e '.draft.category == "updates" and .draft.tags == ["shared"]' "$temporary/body" >/dev/null
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$post_updated_revision\"}" "/admin/posts/$post_id/publish")" == 204 ]]
[[ "$(request "$base/posts?category=news")" == 200 ]]
! grep -Fq '/posts/fixture-post' "$temporary/body"
[[ "$(request "$base/posts?category=updates&tag=shared")" == 200 ]]
grep -Fq '<a href="/posts/fixture-post">Revised post</a>' "$temporary/body"
extension_path=/admin/extensions/reading-time
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
grep -Fq '1 min read' "$temporary/body"
[[ "$(request "$base$extension_path")" == 200 ]]
extension_csrf="$(jq -er .csrf "$temporary/body")"
jq -e '.enabled == true and .revision == 0' "$temporary/body" >/dev/null
[[ "$(page_mutation "$extension_csrf" '{"enabled":false,"revision":0}' "$extension_path" https://other.example)" == 403 ]]
[[ "$(page_mutation wrong '{"enabled":false,"revision":0}' "$extension_path")" == 403 ]]
[[ "$(page_mutation "$extension_csrf" '{"enabled":false,"revision":0}' "$extension_path")" == 204 ]]
[[ "$(page_mutation "$extension_csrf" '{"enabled":true,"revision":1}' "$extension_path")" == 403 ]]
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
! grep -Fq '1 min read' "$temporary/body"
[[ "$(request "$base$extension_path")" == 200 ]]
extension_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$extension_csrf" '{"enabled":true,"revision":0}' "$extension_path")" == 409 ]]
[[ "$(request "$base$extension_path")" == 200 ]]
extension_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$extension_csrf" '{"enabled":true,"revision":1}' "$extension_path")" == 204 ]]
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
grep -Fq '1 min read' "$temporary/body"
php -r '
  require "vendor/autoload.php";
  $configuration = new Dusk\Shared\Infrastructure\Database\DatabaseConfigFile(getcwd());
  $config = $configuration->resolve();
  $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
  $state = new Dusk\Extension\Infrastructure\ReadingTimeState($configuration);
  $audit = $config->table("audit_events");
  $paused = $config->table("audit_events_fixture_pause");
  $db->executeStatement("RENAME TABLE " . $audit . " TO " . $paused);
  $failed = false;
  try {
      $state->save(2, false, Symfony\Component\Uid\Uuid::v7()->toRfc4122());
  } catch (Doctrine\DBAL\Exception\TableNotFoundException) {
      $failed = true;
  } finally {
      $db->executeStatement("RENAME TABLE " . $paused . " TO " . $audit);
  }
  if (!$failed || $state->current() !== ["enabled" => true, "revision" => 2]) {
      exit(1);
  }
  $table = $config->table("extension_state");
  $paused = $config->table("extension_state_fixture_pause");
  $db->executeStatement("RENAME TABLE " . $table . " TO " . $paused);
  try {
      $closed = !$state->permitsRendering();
  } finally {
      $db->executeStatement("RENAME TABLE " . $paused . " TO " . $table);
  }
  if (!$closed || !$state->permitsRendering()) {
      exit(1);
  }
'
trusted_path=/admin/extensions/trusted-reference
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
! grep -Fq 'DUSK trusted PHP reference extension' "$temporary/body"
[[ "$(request "$base$trusted_path")" == 200 ]]
trusted_csrf="$(jq -er .csrf "$temporary/body")"
trusted_hash="$(jq -er .fingerprint "$temporary/body")"
jq -e '.enabled == false and .revision == 0' "$temporary/body" >/dev/null
unauthorized_build="$(jq -cn '{revision:0,approval:("a" * 64),acknowledged:true}')"
approval="$(jq -cn --arg hash "$trusted_hash" '{revision:0,approval:$hash,acknowledged:true}')"
[[ "$(page_mutation "$trusted_csrf" "$approval" "$trusted_path" https://other.example)" == 403 ]]
[[ "$(page_mutation "$trusted_csrf" "$unauthorized_build" "$trusted_path")" == 409 ]]
[[ "$(request "$base$trusted_path")" == 200 ]]
trusted_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$trusted_csrf" "$approval" "$trusted_path")" == 204 ]]
[[ "$(page_mutation "$trusted_csrf" "$approval" "$trusted_path")" == 403 ]]
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
grep -Fq 'DUSK trusted PHP reference extension' "$temporary/body"
php -r '
  require "vendor/autoload.php";
  $configuration = new Dusk\Shared\Infrastructure\Database\DatabaseConfigFile(getcwd());
  $config = $configuration->resolve();
  $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
  $table = $config->table("extension_trusted_reference");
  $db->update($table, ["approved_digest" => str_repeat("0", 64)], ["id" => 1]);
'
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
! grep -Fq 'DUSK trusted PHP reference extension' "$temporary/body"
[[ "$(request "$base$trusted_path")" == 200 ]]
jq -e '.enabled == false and .requiresApproval == true' "$temporary/body" >/dev/null
trusted_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$trusted_csrf" '{"revision":1,"approval":null,"acknowledged":false}' "$trusted_path")" == 204 ]]
[[ "$(request "$base/posts/fixture-post")" == 200 ]]
! grep -Fq 'DUSK trusted PHP reference extension' "$temporary/body"
[[ "$(request "$base/admin/posts/$post_id/revisions")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
post_restore="$(jq -cn --arg revision "$post_updated_revision" --arg source "$post_revision" \
  '{revision:$revision,source:$source}')"
[[ "$(page_mutation "$page_csrf" "$post_restore" "/admin/posts/$post_id/revisions")" == 204 ]]
[[ "$(request "$base/admin/posts/$post_id")" == 200 ]]
jq -e '.draft.category == "news" and .draft.tags == ["release-notes","shared"]' "$temporary/body" >/dev/null
printf '%s' 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGPor/sEAAOfAgBYgAWiAAAAAElFTkSuQmCC' \
  | base64 --decode >"$temporary/pixel.png"
printf '%s\n' 'This is not an image.' >"$temporary/invalid.txt"
[[ "$(request "$base/admin/media")" == 200 ]]
media_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $media_csrf" \
  -F "image=@$temporary/invalid.txt;type=image/png" "$base/admin/media")" == 400 ]]
[[ "$(request "$base/admin/media")" == 200 ]]
media_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $media_csrf" \
  -F "image=@$temporary/pixel.png" -F 'alt=Fixture pixel' "$base/admin/media")" == 201 ]]
media_id="$(jq -er .id "$temporary/body")"
[[ "$(request "$base/admin/media/$media_id")" == 200 ]]
grep -qi '^Content-Type: image/png' "$temporary/headers"
grep -qi '^X-Content-Type-Options: nosniff' "$temporary/headers"
cmp -s "$temporary/pixel.png" "$temporary/body"
[[ "$(request "$base/var/media/$media_id.bin")" == 404 ]]
[[ "$(curl --noproxy 127.0.0.1 --silent --show-error --max-time 5 --output /dev/null --write-out '%{http_code}' \
  "$base/admin/media/$media_id")" == 403 ]]
[[ "$(request "$base/media/$media_id")" == 404 ]]
[[ "$(request "$base/site-logo")" == 404 ]]
[[ "$(request "$base/admin/site-identity")" == 200 ]]
appearance_csrf="$(jq -er .csrf "$temporary/body")"
appearance="$(jq -cn --arg logo "$media_id" '{revision:0,appearance:{
  name:"Fixture & Studio",tagline:"Public tagline",mode:"dark",palette:"copper",layout:"list",logo:$logo
}}')"
[[ "$(page_mutation "$appearance_csrf" "$appearance" /admin/site-identity https://other.example)" == 403 ]]
[[ "$(page_mutation "$appearance_csrf" "$appearance" /admin/site-identity)" == 204 ]]
[[ "$(page_mutation "$appearance_csrf" "$appearance" /admin/site-identity)" == 403 ]]
[[ "$(request "$base/site-logo")" == 200 ]]
grep -qi '^X-Content-Type-Options: nosniff' "$temporary/headers"
cmp -s "$temporary/pixel.png" "$temporary/body"
[[ "$(request "$base/media/$media_id")" == 404 ]]
[[ "$(request "$base/")" == 200 ]]
grep -Fq 'Fixture &amp; Studio' "$temporary/body"
grep -Fq 'data-appearance="dark" data-palette="copper"' "$temporary/body"
[[ "$(request "$base/admin/site-identity")" == 200 ]]
appearance_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$appearance_csrf" "$appearance" /admin/site-identity)" == 409 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
blocks_data="$(jq -cn --arg image "$media_id" '{slug:"fixture-blocks",title:"Composed page",body:"",blocks:[
  {type:"heading",value:"Section title"},{type:"paragraph",value:"<b>Plain text</b>"},{type:"image",value:$image}
]}')"
[[ "$(page_mutation "$page_csrf" "$blocks_data" /admin/pages)" == 201 ]]
blocks_id="$(jq -er .id "$temporary/body")"
[[ "$(request "$base/admin/pages/$blocks_id/export")" == 200 ]]
jq -e --arg id "$media_id" '.schema == 2 and .assets[0].id == $id and .assets[0].alt == "Fixture pixel"' \
  "$temporary/body" >/dev/null
media_transfer="$(jq -c '{slug:"fixture-copied-image",transfer:.}' "$temporary/body")"
[[ "$(request "$base/admin/pages")" == 200 ]]
image_transfer_csrf="$(jq -er .csrf "$temporary/body")"
tampered_media="$(jq -c '.transfer.assets[0].sha256 = ("0" * 64)' <<<"$media_transfer")"
[[ "$(page_mutation "$image_transfer_csrf" "$tampered_media" /admin/pages/import)" == 400 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
image_transfer_csrf="$(jq -er .csrf "$temporary/body")"
invalid_digest="$(sha256sum "$temporary/invalid.txt" | cut -d' ' -f1)"
invalid_bytes="$(base64 <"$temporary/invalid.txt" | tr -d '\n')"
invalid_media="$(jq -c --arg digest "$invalid_digest" --arg bytes "$invalid_bytes" \
  '.transfer.assets[0] |= (.sha256 = $digest | .base64 = $bytes)' <<<"$media_transfer")"
[[ "$(page_mutation "$image_transfer_csrf" "$invalid_media" /admin/pages/import)" == 400 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
image_transfer_csrf="$(jq -er .csrf "$temporary/body")"
pending_id="$(php -r 'require "vendor/autoload.php"; echo Symfony\Component\Uid\Uuid::v7()->toRfc4122();')"
pending_file='var/media/pending/0123456789abcdef0123456789abcdef.json'
mkdir -p -m 0700 var/media/pending
cp "$temporary/pixel.png" "var/media/$pending_id.bin"
jq -cn --arg pending "$pending_id" --arg committed "$media_id" '[$pending,$committed]' >"$pending_file"
touch -d '5 minutes ago' "$pending_file"
[[ "$(page_mutation "$image_transfer_csrf" "$media_transfer" /admin/pages/import)" == 201 ]]
[[ ! -e "$pending_file" && ! -e "var/media/$pending_id.bin" && -f "var/media/$media_id.bin" ]]
copied_page="$(jq -er .id "$temporary/body")"
[[ "$(request "$base/admin/pages/$copied_page")" == 200 ]]
copied_image="$(jq -er '.draft.blocks[] | select(.type == "image" and .alt == "Fixture pixel") | .value' "$temporary/body")"
[[ "$copied_image" != "$media_id" ]]
[[ "$(request "$base/admin/media/$copied_image")" == 200 ]]
cmp -s "$temporary/pixel.png" "$temporary/body"
[[ "$(request "$base/media/$copied_image")" == 404 ]]
[[ "$(request "$base/pages/fixture-copied-image")" == 404 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
image_transfer_csrf="$(jq -er .csrf "$temporary/body")"
private_file_count="$(find var/media -maxdepth 1 -type f | wc -l)"
[[ "$(page_mutation "$image_transfer_csrf" "$media_transfer" /admin/pages/import)" == 409 ]]
[[ "$(find var/media -maxdepth 1 -type f | wc -l)" == "$private_file_count" ]]
[[ "$(request "$base/admin/pages/$copied_page")" == 200 ]]
image_transfer_csrf="$(jq -er .csrf "$temporary/body")"
copied_revision="$(jq -er .draft.revision "$temporary/body")"
[[ "$(page_mutation "$image_transfer_csrf" "{\"revision\":\"$copied_revision\"}" "/admin/pages/$copied_page/publish")" == 204 ]]
[[ "$(request "$base/pages/fixture-copied-image")" == 200 ]]
grep -Fq "src=\"/media/$copied_image\" alt=\"Fixture pixel\"" "$temporary/body"
[[ "$(request "$base/media/$copied_image")" == 200 ]]
cmp -s "$temporary/pixel.png" "$temporary/body"
[[ "$(request "$base/media/$media_id")" == 404 ]]
[[ "$(request "$base/admin/pages/$blocks_id")" == 200 ]]
blocks_revision="$(jq -er .draft.revision "$temporary/body")"
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$blocks_revision\"}" "/admin/pages/$blocks_id/publish")" == 204 ]]
[[ "$(request "$base/pages/fixture-blocks")" == 200 ]]
grep -Fq '<h2>Section title</h2>' "$temporary/body"
grep -Fq '&lt;b&gt;Plain text&lt;/b&gt;' "$temporary/body"
grep -Fq "src=\"/media/$media_id\"" "$temporary/body"
[[ "$(request "$base/media/$media_id")" == 200 ]]
cmp -s "$temporary/pixel.png" "$temporary/body"
[[ "$(request "$base/admin/pages/$blocks_id")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "{\"revision\":\"$blocks_revision\",\"trashed\":true}" \
  "/admin/pages/$blocks_id/trash")" == 204 ]]
[[ "$(request "$base/media/$media_id")" == 404 ]]
[[ "$(request "$base/admin/navigation")" == 200 ]]
nav_revision="$(jq -er .revision "$temporary/body")"
page_csrf="$(jq -er .csrf "$temporary/body")"
jq -e --arg id "$page_id" 'any(.choices[]; .id == $id and .url == "/pages/fixture-page")' "$temporary/body" >/dev/null
nav_data="$(jq -cn --argjson revision "$nav_revision" --arg page "$page_id" --arg post "$post_id" \
  '{revision:$revision,items:[$page,$post]}')"
[[ "$(page_mutation "$page_csrf" "$nav_data" /admin/navigation)" == 204 ]]
[[ "$(request "$base/admin/navigation")" == 200 ]]
page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$page_csrf" "$nav_data" /admin/navigation)" == 409 ]]
[[ "$(request "$base/")" == 200 ]]
grep -Fq 'href="/pages/fixture-page"' "$temporary/body"
grep -Fq 'href="/posts/fixture-post"' "$temporary/body"
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq 'href="/pages/fixture-page" aria-current="page"' "$temporary/body"
[[ "$(request "$base/admin/themes")" == 200 ]]
gallery_csrf="$(jq -er .csrf "$temporary/body")"
jq -e '.active == "brinkhagen.default"' "$temporary/body" >/dev/null
jq -e '.available == ["brinkhagen.default"]' "$temporary/body" >/dev/null
[[ "$(request "$base/admin/themes/brinkhagen.horizon/preview")" == 404 ]]
mv -- var/setup/theme-policy "$temporary/new-install-theme-policy"
[[ "$(request "$base/admin/themes/brinkhagen.horizon/preview")" == 200 ]]
grep -qi '^X-Robots-Tag: noindex, nofollow' "$temporary/headers"
grep -Fq 'data-standard-theme="brinkhagen.horizon"' "$temporary/body"
[[ "$(request "$base/")" == 200 ]]
grep -Fq 'data-standard-theme="brinkhagen.default"' "$temporary/body"
theme_settings='{"revision":0,"theme":"brinkhagen.studio","action":"configure","options":{"mode":"dark","palette":"paper","layout":"list"}}'
[[ "$(page_mutation "$gallery_csrf" "$theme_settings" /admin/themes https://other.example)" == 403 ]]
[[ "$(page_mutation "$gallery_csrf" "$theme_settings" /admin/themes)" == 204 ]]
[[ "$(page_mutation "$gallery_csrf" "$theme_settings" /admin/themes)" == 403 ]]
[[ "$(request "$base/admin/themes")" == 200 ]]
gallery_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$gallery_csrf" "$theme_settings" /admin/themes)" == 409 ]]
[[ "$(request "$base/admin/themes")" == 200 ]]
gallery_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$gallery_csrf" '{"revision":1,"theme":"brinkhagen.studio","action":"activate","options":null}' /admin/themes)" == 204 ]]
[[ "$(request "$base/")" == 200 ]]
grep -Fq 'data-standard-theme="brinkhagen.studio" data-appearance="dark" data-palette="paper"' "$temporary/body"
[[ "$(anonymous)" == 200 ]]
grep -Fq 'data-standard-theme="brinkhagen.studio"' "$temporary/public-body"
mv -- public/styles/studio.css "$temporary/studio-withheld.css"
[[ "$(anonymous)" == 200 ]]
grep -Fq 'data-standard-theme="brinkhagen.default"' "$temporary/public-body"
grep -Fq 'Updated body' "$temporary/public-body"
mv -- "$temporary/studio-withheld.css" public/styles/studio.css
[[ "$(anonymous)" == 200 ]]
grep -Fq 'data-standard-theme="brinkhagen.studio"' "$temporary/public-body"
[[ "$(request "$base/pages/fixture-page")" == 200 ]]
grep -Fq 'Updated body' "$temporary/body"
[[ "$(request "$base/styles/site.css")" == 200 ]]
grep -qi '^Content-Type: text/css' "$temporary/headers"
cp "$jar" "$temporary/authenticated-cookies"
[[ "$(curl --noproxy 127.0.0.1 --silent --show-error --max-time 5 --cookie "$temporary/pre-login-cookies" \
  --output /dev/null --write-out '%{http_code}' "$base/admin")" == 303 ]]
php -r '
  require "vendor/autoload.php";
  $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
  $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
  $hash = password_hash("replacement-fixture-owner-password", PASSWORD_ARGON2ID);
  $db->update($config->table("users"), ["password_hash" => $hash], ["email" => "owner@example.test"]);
'
[[ "$(request "$base/admin")" == 303 ]]
[[ "$(request "$base/admin/session")" == 200 ]]
jq -e '.identity == null' "$temporary/body" >/dev/null
csrf="$(jq -er .csrf "$temporary/body")"
updated='{"email":"owner@example.test","password":"replacement-fixture-owner-password"}'
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" "$updated")" == 204 ]]
cp "$jar" "$temporary/authenticated-cookies"
[[ "$(request "$base/admin/session")" == 200 ]]
jq -e '.identity.role == "owner"' "$temporary/body" >/dev/null
owner_id="$(jq -er .identity.id "$temporary/body")"
manage() {
  request -H "Origin: ${3:-$DUSK_ADMIN_ORIGIN}" -H "X-Dusk-CSRF: $1" \
    -H 'Content-Type: application/json' --data "$2" "$base/admin/accounts"
}
account_data='{"email":"delegated@example.test","password":"fixture-delegated-password"}'
[[ "$(request "$base/admin/accounts")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(manage "$csrf" "$account_data" 'https://other.example')" == 403 ]]
[[ "$(manage wrong "$account_data")" == 403 ]]
[[ "$(manage "$csrf" '{"email":"delegated@example.test","password":"fixture-delegated-password","role":"owner"}')" == 400 ]]
[[ "$(request "$base/admin/accounts")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
rename_audit() {
  php -r '
    require "vendor/autoload.php";
    $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
    $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
    $db->executeStatement("RENAME TABLE " . $config->table($argv[1]) . " TO " . $config->table($argv[2]));
  ' -- "$1" "$2"
}
rename_audit audit_events audit_events_hold
status="$(manage "$csrf" "$account_data")" || status=''
rename_audit audit_events_hold audit_events
[[ "$status" == 503 ]]
[[ "$(request "$base/admin/accounts")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
# Reuse the same email to prove the failed mutation did not even leave an unassigned account.
[[ "$(manage "$csrf" "$account_data")" == 201 ]]
delegate_id="$(jq -er .id "$temporary/body")"
[[ "$(manage "$csrf" "$account_data")" == 403 ]]
[[ "$(request "$base/admin/accounts")" == 200 ]]
jq -e --arg id "$delegate_id" '.accounts | length == 1 and .[0].id == $id and (.[0] | has("password_hash") | not)' \
  "$temporary/body" >/dev/null
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(manage "$csrf" "{\"id\":\"$owner_id\"}")" == 404 ]]

owner_jar="$jar"
managed_sessions="$base/admin/account/sessions"
revoke_session() {
  request -H "Origin: ${3:-$DUSK_ADMIN_ORIGIN}" -H "X-Dusk-CSRF: $1" \
    -H 'Content-Type: application/json' --data "{\"id\":\"$2\"}" "$managed_sessions"
}
[[ "$(request "$managed_sessions")" == 200 ]]
owner_session="$(jq -er .current "$temporary/body")"
[[ "$(revoke_session "$(jq -er .csrf "$temporary/body")" "$owner_session")" == 400 ]]
jar="$temporary/delegate-cookies"
touch "$jar"
[[ "$(request "$base/admin/accounts")" == 403 ]]
[[ "$(request "$managed_sessions")" == 403 ]]
[[ "$(request "$base/admin/session")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" "$account_data")" == 204 ]]
[[ "$(request "$base/admin")" == 200 ]]
[[ "$(request "$base/admin/session")" == 200 ]]
jq -e '.identity.role == "administrator"' "$temporary/body" >/dev/null
[[ "$(request "$base$trusted_path")" == 403 ]]
[[ "$(request "$base/admin/security/status")" == 403 ]]
[[ "$(request "$base/admin/security/integrity")" == 403 ]]
[[ "$(request "$base/admin/performance")" == 403 ]]
[[ "$(request "$base/admin/security/activity")" == 403 ]]
[[ "$(request "$base/admin/themes")" == 403 ]]
[[ "$(request "$base/admin/themes/brinkhagen.horizon/preview")" == 403 ]]
[[ "$(request "$base/admin/site-identity")" == 403 ]]
[[ "$(request "$base$reviewed_path")" == 403 ]]
[[ "$(page_mutation wrong "$unreviewed" "$reviewed_path")" == 403 ]]
[[ "$(page_mutation wrong "$approval" "$trusted_path")" == 403 ]]
[[ "$(request "$base/admin/extensions")" == 403 ]]
[[ "$(page_mutation wrong "$package_request" /admin/extensions)" == 403 ]]
[[ "$(request "$base$extension_path")" == 403 ]]
[[ "$(page_mutation wrong '{"enabled":false,"revision":2}' "$extension_path")" == 403 ]]
[[ "$(request "$base/admin/accounts")" == 403 ]]
[[ "$(manage "$csrf" "{\"id\":\"$owner_id\"}")" == 403 ]]
[[ "$(request "$managed_sessions")" == 200 ]]
first_delegate_session="$(jq -er .current "$temporary/body")"
jq -e --arg owner "$owner_session" '(.sessions | length == 1) and .current != $owner' \
  "$temporary/body" >/dev/null
[[ "$(revoke_session "$(jq -er .csrf "$temporary/body")" "$owner_session")" == 404 ]]
jar="$temporary/delegate-other-cookies"
touch "$jar"
[[ "$(request "$base/admin/session")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" "$account_data")" == 204 ]]
[[ "$(request "$managed_sessions")" == 200 ]]
second_delegate_session="$(jq -er .current "$temporary/body")"
[[ "$first_delegate_session" != "$second_delegate_session" ]]
jar="$temporary/delegate-cookies"
[[ "$(request "$managed_sessions")" == 200 ]]
jq -e --arg first "$first_delegate_session" --arg second "$second_delegate_session" \
  '.current == $first and ([.sessions[].id] | sort) == ([$first, $second] | sort)' \
  "$temporary/body" >/dev/null
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(revoke_session "$csrf" "$second_delegate_session" 'https://other.example')" == 403 ]]
rename_audit audit_events audit_events_hold
status="$(revoke_session "$csrf" "$second_delegate_session")" || status=''
rename_audit audit_events_hold audit_events
[[ "$status" == 503 ]]
jar="$temporary/delegate-other-cookies"
[[ "$(request "$base/admin")" == 200 ]]
jar="$temporary/delegate-cookies"
[[ "$(request "$managed_sessions")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(revoke_session "$csrf" "$second_delegate_session")" == 204 ]]
[[ "$(revoke_session "$csrf" "$second_delegate_session")" == 403 ]]
jar="$temporary/delegate-other-cookies"
[[ "$(request "$base/admin")" == 303 ]]
jar="$temporary/delegate-cookies"
[[ "$(request "$base/admin")" == 200 ]]
change_password() {
  request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $1" \
    -H 'Content-Type: application/json' --data "$2" "$base/admin/password"
}
[[ "$(request "$base/admin/password")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(change_password "$csrf" '{"current_password":"wrong","password":"new-fixture-delegated-password"}')" == 403 ]]
[[ "$(request "$base/admin/password")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
injected="$(jq -cn --arg id "$owner_id" \
  '{id:$id,current_password:"fixture-delegated-password",password:"new-fixture-delegated-password"}')"
[[ "$(change_password "$csrf" "$injected")" == 400 ]]
[[ "$(request "$base/admin/password")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(change_password "$csrf" \
  '{"current_password":"fixture-delegated-password","password":"new-fixture-delegated-password"}')" == 204 ]]
[[ "$(request "$base/admin")" == 303 ]]
[[ "$(request "$base/admin/session")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
account_data='{"email":"delegated@example.test","password":"new-fixture-delegated-password"}'
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" "$account_data")" == 204 ]]

jar="$owner_jar"
[[ "$(request "$base/admin/accounts")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(manage "$csrf" "{\"id\":\"$delegate_id\"}")" == 204 ]]
jar="$temporary/delegate-cookies"
[[ "$(request "$base/admin")" == 303 ]]
[[ "$(request "$base/admin/session")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(login "$csrf" "$DUSK_ADMIN_ORIGIN" "$account_data")" == 401 ]]
jar="$owner_jar"
[[ "$(request "$base/admin/security/activity")" == 200 ]]
grep -qi '^Cache-Control: .*no-store' "$temporary/headers"
jq -e '
  (.events | map(.type))[:4] == [
    "administrator.disabled", "account.password_changed", "account.session_revoked", "administrator.created"
  ]
  and all(.events[]; (keys == ["occurredAt", "type"]) and (.occurredAt | endswith("Z")))
' "$temporary/body" >/dev/null
[[ "$(request "$base/admin/security/status")" == 200 ]]
jq -e '.checks | .runtime and .https and .sessionPolicy and .rateLimitStorage and .auditReadable'   "$temporary/body" >/dev/null
[[ "$(request "$base/admin/security/integrity")" == 200 ]]
jq -e '.state == "unavailable" and .checked == 0' "$temporary/body" >/dev/null
rename_audit audit_events audit_events_hold
activity_status="$(request "$base/admin/security/activity")" || activity_status=''
status_without_audit="$(request "$base/admin/security/status")" || status_without_audit=''
rename_audit audit_events_hold audit_events
[[ "$activity_status" == 503 ]]
[[ "$status_without_audit" == 200 ]]
jq -e '.checks.auditReadable == false' "$temporary/body" >/dev/null
backups="$base/admin/backups"
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_csrf" '{"action":"create"}' /admin/backups https://other.example)" == 403 ]]
[[ "$(page_mutation "$backup_csrf" '{"action":"create"}' /admin/backups)" == 201 ]]
[[ "$(page_mutation "$backup_csrf" '{"action":"create"}' /admin/backups)" == 403 ]]
[[ "$(request "$backups")" == 200 ]]
backup_id="$(jq -er '.backups[0].id' "$temporary/body")"
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_csrf" "{\"action\":\"verify\",\"id\":\"$backup_id\"}" /admin/backups)" == 200 ]]
jq -e '.records > 0 and .files == 2' "$temporary/body" >/dev/null
[[ "$(request "$backups/$backup_id")" == 200 ]]
grep -qi '^Content-Disposition: attachment' "$temporary/headers"
cp "$temporary/body" "$temporary/test-backup.dusk"
[[ "$(request "$base/var/backups/$backup_id.dusk")" == 404 ]]
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
printf 'changed' >>"$temporary/test-backup.dusk"
[[ "$(request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $backup_csrf" \
  -H 'Content-Type: application/octet-stream' --data-binary "@$temporary/test-backup.dusk" "$backups/upload")" == 400 ]]
[[ "$(request "$base/admin/pages/$copied_page")" == 200 ]]
backup_page_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_page_csrf" "{\"revision\":\"$copied_revision\",\"trashed\":true}" \
  "/admin/pages/$copied_page/trash")" == 204 ]]
[[ "$(request "$base/media/$copied_image")" == 404 ]]
mv -- "var/media/$copied_image.bin" "$temporary/removed-backup-media"
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
restore="$(jq -cn --arg id "$backup_id" \
  '{action:"restore",id:$id,email:"owner@example.test",password:"replacement-fixture-owner-password"}')"
rename_audit audit_events audit_events_hold
restore_status="$(page_mutation "$backup_csrf" "$restore" /admin/backups)" || restore_status=''
rename_audit audit_events_hold audit_events
[[ "$restore_status" == 503 ]]
[[ "$(request "$base/pages/fixture-copied-image")" == 404 ]]
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_csrf" "$restore" /admin/backups)" == 200 ]]
jq -e '.recovery | startswith("r-")' "$temporary/body" >/dev/null
[[ "$(request "$base/pages/fixture-copied-image")" == 200 ]]
[[ "$(request "$base/media/$copied_image")" == 200 ]]
cmp -s "$temporary/pixel.png" "$temporary/body"
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_csrf" '{"action":"retention","count":1}' /admin/backups)" == 204 ]]
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_csrf" '{"action":"schedule","interval":24}' /admin/backups)" == 200 ]]
schedule_token="$(jq -er .token "$temporary/body")"
[[ "$(request -X POST "$base/jobs/site-backup")" == 403 ]]
[[ "$(request -X POST -H "Authorization: Bearer $schedule_token" "$base/jobs/site-backup")" == 204 ]]
[[ "$(request -X POST -H "Authorization: Bearer $schedule_token" "$base/jobs/site-backup")" == 204 ]]
[[ "$(request "$backups")" == 200 ]]
jq -e '(.backups | map(select(.recovery | not)) | length == 1)
  and (.backups | map(select(.recovery)) | length == 2)
  and .schedule.last > 0 and (.schedule.failed | not)' "$temporary/body" >/dev/null
backup_csrf="$(jq -er .csrf "$temporary/body")"
php -r '
    require "vendor/autoload.php";
    $site = getcwd();
    $snapshot = new Dusk\Maintenance\Backup\SiteSnapshot(
        new Dusk\Shared\Infrastructure\Database\DatabaseConfigFile($site),
        new Dusk\Installer\Infrastructure\SetupAuthorization($site . "/var/setup"),
        $site,
    );
    $data = json_decode($snapshot->capture(), true, flags: JSON_THROW_ON_ERROR);
    $data["installation"] = str_repeat("e", 64);
    $foreign = new Dusk\Maintenance\Backup\BackupVault($argv[1] . "/foreign");
    $id = $foreign->write(json_encode($data, JSON_THROW_ON_ERROR), false);
    file_put_contents($argv[1] . "/offline.dusk", $foreign->bytes($id));
    file_put_contents($argv[1] . "/offline.key", $foreign->key());
    $data["tables"]["content_translations"][0]["published_revision_id"] = "999999999";
    $broken = $foreign->write(json_encode($data, JSON_THROW_ON_ERROR), false);
    file_put_contents($argv[1] . "/bad-references.dusk", $foreign->bytes($broken));
    file_put_contents($argv[1] . "/wrong.key", random_bytes(32));
' -- "$temporary"
portable_recovery() {
  request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $1" \
    -F "archive=@$temporary/${3:-offline.dusk}" -F "key=@$temporary/$2" "$backups/recover"
}
[[ "$(portable_recovery "$backup_csrf" wrong.key)" == 400 ]]
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(portable_recovery "$backup_csrf" offline.key bad-references.dusk)" == 400 ]]
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(portable_recovery "$backup_csrf" offline.key)" == 201 ]]
prepared_id="$(jq -er .id "$temporary/body")"
[[ "$(request "$backups/$prepared_id")" == 200 ]]
! cmp -s "$temporary/offline.dusk" "$temporary/body"
[[ "$(request "$backups")" == 200 ]]
backup_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(page_mutation "$backup_csrf" "{\"action\":\"verify\",\"id\":\"$prepared_id\"}" /admin/backups)" == 200 ]]
jq -e '.records > 0 and .files == 2' "$temporary/body" >/dev/null
# Exercise the largest valid multibyte block collection with escaped surrogate pairs.
php -r '
    $draft = ["slug" => "unicode-limit", "title" => "Unicode limit", "body" => "",
        "blocks" => array_fill(0, 80, ["type" => "paragraph", "value" => str_repeat("😀", 2000)])];
    $json = json_encode($draft, JSON_THROW_ON_ERROR);
    file_put_contents($argv[1], $json);
    $draft["slug"] = "unicode-oversized";
    file_put_contents($argv[2], json_encode($draft, JSON_THROW_ON_ERROR) . str_repeat(" ", 210000));
' "$temporary/unicode.json" "$temporary/oversized.json"
[[ "$(request "$base/admin/pages")" == 200 ]]
unicode_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $unicode_csrf" \
  -H 'Content-Type: application/json' --data-binary "@$temporary/unicode.json" "$base/admin/pages")" == 201 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
unicode_csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(request -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $unicode_csrf" \
  -H 'Content-Type: application/json' --data-binary "@$temporary/oversized.json" "$base/admin/pages")" == 400 ]]
[[ "$(request "$base/admin/pages")" == 200 ]]
jq -e '[.pages[].slug] | index("unicode-limit") != null and index("unicode-oversized") == null' "$temporary/body" >/dev/null
[[ "$(request "$base/admin/session")" == 200 ]]
csrf="$(jq -er .csrf "$temporary/body")"
[[ "$(request -X POST -H "Origin: $DUSK_ADMIN_ORIGIN" -H "X-Dusk-CSRF: $csrf" "$base/admin/logout")" == 204 ]]
[[ "$(request "$base/admin")" == 303 ]]
[[ "$(curl --noproxy 127.0.0.1 --silent --show-error --max-time 5 --cookie "$temporary/authenticated-cookies" \
  --output /dev/null --write-out '%{http_code}' "$base/admin")" == 303 ]]
audit="$(php -r '
  require "vendor/autoload.php";
  $config = Dusk\Shared\Infrastructure\Database\DatabaseConfig::fromEnvironment();
  $db = Dusk\Shared\Infrastructure\Database\DatabaseConnection::open($config);
  echo json_encode($db->fetchAllAssociative(
      "SELECT event, actor, target, occurred_at FROM " . $config->table("audit_events") . " ORDER BY id"
  ), JSON_THROW_ON_ERROR);
')"
jq -e --arg owner "$owner_id" --arg delegated "$delegate_id" '
  map(del(.occurred_at)) == [
    {event:"extension.disabled",actor:$owner,target:"brinkhagen.reading-time"},
    {event:"extension.enabled",actor:$owner,target:"brinkhagen.reading-time"},
    {event:"extension.trusted_approved",actor:$owner,target:"brinkhagen.trusted-credit"},
    {event:"extension.trusted_disabled",actor:$owner,target:"brinkhagen.trusted-credit"},
    {event:"administrator.created",actor:$owner,target:$delegated},
    {event:"account.session_revoked",actor:$delegated,target:$delegated},
    {event:"account.password_changed",actor:$delegated,target:$delegated},
    {event:"administrator.disabled",actor:$owner,target:$delegated},
    {event:"backup.site_restored",actor:$owner,target:"native-site"}
  ] and all(.[]; .occurred_at | type == "string")
' <<<"$audit" >/dev/null
[[ "$(request "$base/setup")" == 404 ]]
[[ "$(login wrong "$DUSK_ADMIN_ORIGIN" "$data")" == 429 ]]
printf 'Admin HTTP login, CSRF/origin denial, request throttling, session revocation and logout passed.\n'
