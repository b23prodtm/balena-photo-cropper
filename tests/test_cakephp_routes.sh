#!/bin/bash
#
# Integration tests for the CakePHP web routes, exercised the way a
# browser does: follow the links the homepage actually emits, parse
# the upload form action CakePHP generates, and POST a real synthetic
# scan through that action. A hardcoded path or an accepted 400/404
# here once let a broken /cropper.php/uploads/add ship (issue #47).
#

set -u

BASE_URL="${1:-http://localhost:8080}"
BASE_URL="${BASE_URL%/}"
TIMEOUT=15
UPLOAD_TIMEOUT=120

GREEN='\033[0;32m'
RED='\033[0;31m'
YELLOW='\033[1;33m'
NC='\033[0m'

PASSED=0
FAILED=0

log_pass() { echo -e "${GREEN}✅ [PASS]${NC} $1"; PASSED=$((PASSED + 1)); }
log_fail() {
    echo -e "${RED}❌ [FAIL]${NC} $1"
    [ -n "${2:-}" ] && echo "    Details: $2"
    FAILED=$((FAILED + 1))
}

WORKDIR="$(mktemp -d)"
trap 'rm -rf "$WORKDIR"' EXIT
COOKIE_JAR="$WORKDIR/cookies.txt"

# http_code <url> [extra curl args...]
http_code() {
    local url="$1"; shift
    curl -s -o /dev/null -w "%{http_code}" -m "$TIMEOUT" "$@" "$url"
}

# ---------------------------------------------------------------- homepage
test_homepage_content_and_links() {
    echo -e "\n🏠 Testing homepage content and following its internal links..."
    local homepage code
    homepage="$(curl -s -m "$TIMEOUT" -c "$COOKIE_JAR" -w $'\n%{http_code}' "$BASE_URL/")"
    code="${homepage##*$'\n'}"
    homepage="${homepage%$'\n'*}"
    if [ "$code" != "200" ]; then
        log_fail "Homepage returns $code (expected 200)"
        return 1
    fi
    log_pass "Homepage returns 200"
    echo "$homepage" > "$WORKDIR/homepage.html"

    local needle
    for needle in "Balena Photo Cropper" "Single" "Multi batch" \
                  "JPG" "PNG" "BMP" "PDF" "TIFF" \
                  "Plan du site" "/uploads/add" "/cropper" "/uploads" \
                  "Interface CropperJS" 'href="/cropper"' \
                  "Changelog" "1.3.1" "CookieConsent" "Historique fonctionnel"; do
        if grep -qF "$needle" <<< "$homepage"; then
            log_pass "Homepage documentation mentions: $needle"
        else
            log_fail "Homepage documentation is missing: $needle"
        fi
    done
    for needle in "CakePHP Application Skeleton" "create-project" "cakephp/app"; do
        if grep -qF "$needle" <<< "$homepage"; then
            log_fail "Homepage still shows CakePHP skeleton documentation: $needle"
        else
            log_pass "Homepage no longer shows skeleton text: $needle"
        fi
    done

    # Every internal href the homepage emits must be canonical (no
    # /index.php prefix, no legacy cropper.php) and must answer 200.
    local hrefs href link_code
    hrefs="$(grep -o 'href="[^"]*"' <<< "$homepage" | sed 's/^href="//; s/"$//' \
             | grep '^/' | grep -v '^//' | sort -u)"
    if [ -z "$hrefs" ]; then
        log_fail "Homepage emits no internal links"
        return 1
    fi
    while IFS= read -r href; do
        case "$href" in
            *"/index.php"*|*"cropper.php"*)
                log_fail "Homepage link is not canonical: $href"
                continue
                ;;
        esac
        link_code="$(http_code "$BASE_URL$href" -L -b "$COOKIE_JAR")"
        if [ "$link_code" = "200" ]; then
            log_pass "Homepage link $href answers 200"
        else
            log_fail "Homepage link $href answers $link_code (expected 200)"
        fi
    done <<< "$hrefs"

    # The homepage documentation must lead to the real CropperJS
    # interface, not merely mention its route: follow the exact
    # /cropper href it emits and verify the interface markup.
    local cropper_href cropper_page cropper_code
    cropper_href="$(grep -o 'href="[^"]*"' <<< "$homepage" \
                    | sed 's/^href="//; s/"$//' | grep -Fx '/cropper' | head -n1)"
    if [ -z "$cropper_href" ]; then
        log_fail "Homepage emits no canonical /cropper interface link"
        return 1
    fi
    cropper_page="$(curl -s -L -m "$TIMEOUT" -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
                    -w $'\n%{http_code}' "$BASE_URL$cropper_href")"
    cropper_code="${cropper_page##*$'\n'}"
    cropper_page="${cropper_page%$'\n'*}"
    if [ "$cropper_code" = "200" ]; then
        log_pass "Homepage /cropper interface link answers 200"
    else
        log_fail "Homepage /cropper interface link answers $cropper_code (expected 200)"
    fi
    for needle in 'id="fileInput"' 'id="cropImage"' 'id="exportBtn"' \
                  'name="csrf-token"'; do
        if grep -qF "$needle" <<< "$cropper_page"; then
            log_pass "/cropper interface markup contains: $needle"
        else
            log_fail "/cropper interface markup is missing: $needle"
        fi
    done
}

# ------------------------------------------------------------------- health
test_health() {
    echo -e "\n🔍 Checking health endpoints..."
    local response
    response="$(curl -s -m "$TIMEOUT" "$BASE_URL/nginx-health")"
    [ "$response" = "ok" ] \
        && log_pass "/nginx-health returns ok" \
        || log_fail "/nginx-health returned: $response"
    response="$(curl -s -m "$TIMEOUT" "$BASE_URL/health")"
    if grep -Eq '"status"[[:space:]]*:[[:space:]]*"healthy"' <<< "$response"; then
        log_pass "/health returns a healthy status"
    else
        log_fail "/health did not return a healthy status" "$response"
    fi
}

# ------------------------------------------------------------------- legacy
# expect_redirect <path> <expected target path>
expect_redirect() {
    local path="$1" expected="$2" headers code location target
    headers="$(curl -s -I -m "$TIMEOUT" "$BASE_URL$path")"
    code="$(head -n1 <<< "$headers" | awk '{print $2}')"
    location="$(grep -i '^location:' <<< "$headers" | head -n1 | sed 's/^[Ll]ocation:[[:space:]]*//' | tr -d '\r')"
    target="${location#"$BASE_URL"}"
    target="${target%%\?*}"
    if { [ "$code" = "301" ] || [ "$code" = "308" ]; } && [ "$target" = "$expected" ]; then
        log_pass "Legacy $path redirects ($code) to $expected"
    else
        log_fail "Legacy $path returned $code Location: $location (expected redirect to $expected)"
        return
    fi
    local followed
    followed="$(http_code "$BASE_URL$path" -L)"
    [ "$followed" = "200" ] \
        && log_pass "Following legacy $path answers 200" \
        || log_fail "Following legacy $path answers $followed (expected 200)"
}

test_legacy_redirects() {
    echo -e "\n↪️  Testing legacy cropper.php redirects..."
    expect_redirect "/cropper.php" "/cropper"
    expect_redirect "/cropper.php/uploads/add" "/uploads/add"
    expect_redirect "/index.php/cropper.php" "/cropper"
    expect_redirect "/index.php/uploads/add" "/uploads/add"
}

# ------------------------------------------------------------- real upload
generate_scan() {
    python3 - "$1" <<'PYEOF'
import sys
from PIL import Image, ImageDraw
img = Image.new('RGB', (1200, 900), color='white')
draw = ImageDraw.Draw(img)
for (x, y, color) in [(60, 60, 'lightblue'), (640, 60, 'lightgreen'),
                      (60, 480, 'lightyellow'), (640, 480, 'lightcoral')]:
    draw.rectangle([x, y, x + 500, y + 360], fill=color, outline='black', width=3)
img.save(sys.argv[1], 'JPEG', quality=95)
PYEOF
}

test_real_upload_via_generated_form() {
    echo -e "\n📤 Testing a real upload through the generated form action..."
    local add_href form_html action file_field
    add_href="$(grep -o 'href="[^"]*/uploads/add"' "$WORKDIR/homepage.html" \
                | head -n1 | sed 's/^href="//; s/"$//')"
    if [ -z "$add_href" ]; then
        log_fail "Homepage has no link to the upload form"
        return 1
    fi
    form_html="$(curl -s -m "$TIMEOUT" -b "$COOKIE_JAR" -c "$COOKIE_JAR" "$BASE_URL$add_href")"
    action="$(grep -o '<form[^>]*action="[^"]*"' <<< "$form_html" | head -n1 \
              | sed 's/.*action="//; s/"$//')"
    if [ -z "$action" ]; then
        log_fail "Upload form has no action attribute"
        return 1
    fi
    case "$action" in
        *"/index.php"*|*"cropper.php"*)
            log_fail "Form action is not canonical: $action"
            return 1
            ;;
    esac
    [ "${action#"$BASE_URL"}" = "/uploads/add" ] \
        && log_pass "Form action is canonical: $action" \
        || log_fail "Form action is $action (expected /uploads/add)"

    file_field="$(grep -o '<input[^>]*type="file"[^>]*' <<< "$form_html" | head -n1 \
                  | sed -n 's/.*name="\([^"]*\)".*/\1/p')"
    [ -n "$file_field" ] || file_field="scan_file"

    # Hidden CSRF / form-protection fields, exactly as generated.
    local fields=() field name value
    while IFS= read -r field; do
        name="$(sed -n 's/.*name="\([^"]*\)".*/\1/p' <<< "$field")"
        value="$(sed -n 's/.*value="\([^"]*\)".*/\1/p' <<< "$field")"
        fields+=(-F "$name=$value")
    done < <(grep -o 'name="\(_csrfToken\|_Token\[[a-z]*\]\)"[^>]*value="[^"]*"' <<< "$form_html")
    if [ "${#fields[@]}" -eq 0 ]; then
        log_fail "Upload form contains no CSRF token"
        return 1
    fi
    log_pass "Upload form carries a CSRF token"

    local scan="$WORKDIR/scan.jpg"
    if ! generate_scan "$scan"; then
        log_fail "Could not generate the synthetic scan (python3 + Pillow required)"
        return 1
    fi

    local post_url="$action"
    case "$post_url" in
        http://*|https://*) ;;
        *) post_url="$BASE_URL$post_url" ;;
    esac
    local headers code location
    headers="$(curl -s -D - -o "$WORKDIR/upload_body.html" -m "$UPLOAD_TIMEOUT" \
        -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
        "${fields[@]}" -F "mode=multi" \
        -F "$file_field=@$scan;type=image/jpeg" \
        "$post_url")"
    code="$(head -n1 <<< "$headers" | awk '{print $2}')"
    location="$(grep -i '^location:' <<< "$headers" | head -n1 \
                | sed 's/^[Ll]ocation:[[:space:]]*//' | tr -d '\r')"
    if [ "$code" != "302" ]; then
        log_fail "Upload POST to $action returned $code (expected 302 to the uploads list)" \
                 "$(grep -o 'class="message[^>]*>[^<]*' "$WORKDIR/upload_body.html" | head -n2)"
        return 1
    fi
    case "$location" in
        *"/index.php"*|*"cropper.php"*)
            log_fail "Upload redirect is not canonical: $location"
            return 1
            ;;
    esac
    log_pass "Upload POST redirects (302) to $location"

    local result_url="$location"
    case "$result_url" in
        http://*|https://*) ;;
        *) result_url="$BASE_URL$result_url" ;;
    esac
    local result_html
    result_html="$(curl -s -m "$TIMEOUT" -b "$COOKIE_JAR" "$result_url")"
    if grep -q "photo(s) extraite(s)" <<< "$result_html"; then
        log_pass "Upload result reports extracted photos"
    else
        log_fail "Upload result does not report extracted photos" \
                 "$(grep -o 'class="message[^>]*>[^<]*' <<< "$result_html" | head -n2)"
        return 1
    fi
    local crop_name
    crop_name="$(grep -o 'crop_[A-Za-z0-9_.-]*\.jpg' <<< "$result_html" | head -n1)"
    if [ -z "$crop_name" ]; then
        log_fail "Upload result lists no crop file"
        return 1
    fi
    log_pass "Upload result lists crop file: $crop_name"
    if grep -q 'id="pendingHistory"' <<< "$result_html" && grep -q 'id="historyList"' <<< "$result_html"; then
        log_pass "Upload result hands files to the consented browser history"
    else
        log_fail "Upload result lacks pendingHistory/historyList markers"
    fi
    local crop_code
    crop_code="$(http_code "$BASE_URL/uploads/$crop_name" -b "$COOKIE_JAR")"
    [ "$crop_code" = "200" ] \
        && log_pass "Crop file /uploads/$crop_name answers 200" \
        || log_fail "Crop file /uploads/$crop_name answers $crop_code (expected 200)"
}

# ------------------------------------------------------- CropperJS API + CSRF
test_cropper_api_with_csrf() {
    echo -e "\n✂️  Testing CropperJS API endpoints with the page CSRF token..."
    local page page_code token
    page="$(curl -s -m "$TIMEOUT" -b "$COOKIE_JAR" -c "$COOKIE_JAR" \
            -w $'\n%{http_code}' "$BASE_URL/cropper")"
    page_code="${page##*$'\n'}"
    page="${page%$'\n'*}"
    if [ "$page_code" = "200" ]; then
        log_pass "/cropper interface answers 200"
    else
        log_fail "/cropper interface answers $page_code (expected 200)"
        return 1
    fi
    for needle in 'id="fileInput"' 'id="cropImage"' 'id="exportBtn"'; do
        if grep -qF "$needle" <<< "$page"; then
            log_pass "/cropper interface markup contains: $needle"
        else
            log_fail "/cropper interface markup is missing: $needle"
        fi
    done
    token="$(grep -o 'name="csrf-token" content="[^"]*"' <<< "$page" | head -n1 \
             | sed 's/.*content="//; s/"$//')"
    if [ -z "$token" ]; then
        log_fail "/cropper page exposes no csrf-token meta for the JS API calls"
        return 1
    fi
    log_pass "/cropper page exposes a CSRF token for the JS API calls"

    local scan="$WORKDIR/scan.jpg"
    [ -f "$scan" ] || generate_scan "$scan"

    local body code
    body="$(curl -s -m "$UPLOAD_TIMEOUT" -b "$COOKIE_JAR" \
        -H "X-CSRF-Token: $token" \
        -F "file=@$scan;type=image/jpeg" \
        -w $'\n%{http_code}' "$BASE_URL/uploads/upload")"
    code="${body##*$'\n'}"; body="${body%$'\n'*}"
    if [ "$code" = "200" ] && grep -q '"success":true' <<< "$body"; then
        log_pass "POST /uploads/upload with CSRF token succeeds"
    else
        log_fail "POST /uploads/upload returned $code" "$(head -c 300 <<< "$body")"
    fi

    body="$(curl -s -m "$UPLOAD_TIMEOUT" -b "$COOKIE_JAR" \
        -H "X-CSRF-Token: $token" \
        -F "crop=@$scan;type=image/jpeg" \
        -w $'\n%{http_code}' "$BASE_URL/uploads/save-crop")"
    code="${body##*$'\n'}"; body="${body%$'\n'*}"
    if [ "$code" = "200" ] && grep -q '"success":true' <<< "$body"; then
        log_pass "POST /uploads/save-crop with CSRF token succeeds"
    else
        log_fail "POST /uploads/save-crop returned $code" "$(head -c 300 <<< "$body")"
    fi

    # The proxy route must exist and pass CSRF (a structured upstream
    # error is acceptable, a 404/403 is not).
    code="$(curl -s -o /dev/null -w "%{http_code}" -m "$TIMEOUT" -b "$COOKIE_JAR" \
        -H "X-CSRF-Token: $token" -H "Content-Type: application/json" \
        -d '{"id":1,"x":0,"y":0,"width":100,"height":100}' \
        "$BASE_URL/uploads/crop")"
    if [ "$code" != "404" ] && [ "$code" != "403" ]; then
        log_pass "POST /uploads/crop route exists and passes CSRF ($code)"
    else
        log_fail "POST /uploads/crop returned $code (route missing or CSRF rejected)"
    fi
}

test_history_consent() {
    echo -e "\n🍪 Testing browser-history consent rules..."
    if command -v node >/dev/null 2>&1 && node "$(dirname "$0")/test_history_consent.js"; then
        log_pass "History consent tests pass (refusal, acceptance, revocation purge)"
    else
        log_fail "History consent tests failed or node is unavailable"
    fi
    local uploads_page
    uploads_page="$(curl -s -m "$TIMEOUT" -b "$COOKIE_JAR" "$BASE_URL/uploads")"
    if grep -q 'id="historyList"' <<< "$uploads_page" && grep -q '/js/history.js?v=1.3.1' <<< "$uploads_page"; then
        log_pass "/uploads renders the consented browser history, not a server listing"
    else
        log_fail "/uploads lacks historyList/history.js markers"
    fi
}

main() {
    echo "=========================================="
    echo "🧪 CAKEPHP WEB TEST SUITE"
    echo "=========================================="
    echo "Base URL: $BASE_URL"

    test_homepage_content_and_links
    test_health
    test_legacy_redirects
    test_real_upload_via_generated_form
    test_cropper_api_with_csrf
    test_history_consent

    echo ""
    echo "=========================================="
    echo "📊 TEST SUMMARY"
    echo "=========================================="
    echo -e "Passed:  ${GREEN}$PASSED${NC}"
    echo -e "Failed:  ${RED}$FAILED${NC}"
    echo "Total:   $((PASSED + FAILED))"
    if [ "$FAILED" -eq 0 ]; then
        echo -e "\n${GREEN}🎉 All tests passed! Ready for Balena Cloud!${NC}"
        return 0
    fi
    echo -e "\n${RED}⚠️  $FAILED test(s) failed${NC}"
    return 1
}

main
exit $?
