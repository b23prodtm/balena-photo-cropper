#!/bin/bash
#
# Test suite for CakePHP web routes
# Tests: /uploads/add, /uploads/crop, /uploads/save-crop, /cropper, /index
#

set -e

BASE_URL="${1:-http://localhost:8080}"
TIMEOUT=10

# Colors
GREEN='\033[0;32m'
RED='\033[0;31m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

PASSED=0
FAILED=0
SKIPPED=0

log_pass() {
    echo -e "${GREEN}✅ [PASS]${NC} $1"
    PASSED=$((PASSED + 1))
}

log_fail() {
    echo -e "${RED}❌ [FAIL]${NC} $1"
    if [ -n "$2" ]; then
        echo "    Details: $2"
    fi
    FAILED=$((FAILED + 1))
}

log_skip() {
    echo -e "${YELLOW}⚠️  [SKIP]${NC} $1"
    SKIPPED=$((SKIPPED + 1))
}

log_info() {
    echo -e "${YELLOW}ℹ️ $1${NC}"
}

# Test health check
test_health() {
    echo -e "\n🔍 Checking web server health..."

    local homepage
    if homepage=$(curl -f -s -m "$TIMEOUT" "$BASE_URL/") &&
       [[ "$homepage" == *"Balena Photo Cropper"* ]]; then
        log_pass "Homepage contains Balena Photo Cropper"
        return 0
    else
        log_fail "Homepage did not contain Balena Photo Cropper"
        log_info "Make sure: docker compose up -d"
        return 1
    fi
}

test_nginx_health() {
    echo -e "\n🔍 Checking Nginx health..."

    local response
    if response=$(curl -f -s -m "$TIMEOUT" "$BASE_URL/nginx-health") &&
       [ "$response" = "ok" ]; then
        log_pass "/nginx-health returns ok"
        return 0
    else
        log_fail "/nginx-health did not return ok"
        return 1
    fi
}

test_cropper_health() {
    echo -e "\n🔍 Checking cropper health through Nginx..."

    local response
    if response=$(curl -f -s -m "$TIMEOUT" "$BASE_URL/health") &&
       grep -Eq '"status"[[:space:]]*:[[:space:]]*"healthy"' <<< "$response"; then
        log_pass "/health returns a healthy status"
        return 0
    else
        log_fail "/health did not return a healthy status"
        return 1
    fi
}

# Test /index route
test_index() {
    echo -e "\n🏠 Testing homepage route..."
    
    http_code=$(curl -s -o /dev/null -w "%{http_code}" -m "$TIMEOUT" "$BASE_URL/")
    
    if [ "$http_code" = "200" ]; then
        log_pass "Homepage returns $http_code"
        return 0
    else
        log_fail "Homepage returns $http_code (expected 200)"
        return 1
    fi
}

# Test /cropper route
test_cropper() {
    echo -e "\n📸 Testing /cropper route..."
    
    http_code=$(curl -s -o /dev/null -w "%{http_code}" -m $TIMEOUT "$BASE_URL/cropper")
    
    if [ "$http_code" = "200" ] || [ "$http_code" = "301" ] || [ "$http_code" = "302" ]; then
        log_pass "/cropper route returns $http_code"
        return 0
    else
        log_fail "/cropper route returns $http_code (expected 200/301/302)"
        return 1
    fi
}

# CsrfProtectionMiddleware is active, so POST tests must do the real
# browser flow: GET the /uploads/add form first (sets the CSRF cookie),
# extract the hidden _csrfToken/_Token fields, then POST them back with
# the cookie. A bare POST is correctly rejected with 403 and must not pass.
# Sets CSRF_COOKIE_JAR and the CSRF_POST_DATA array; returns 1 if the
# form contains no CSRF token.
fetch_csrf() {
    CSRF_COOKIE_JAR=$(mktemp)
    local form_html hidden_fields
    form_html=$(curl -s -m $TIMEOUT -c "$CSRF_COOKIE_JAR" "$BASE_URL/uploads/add")
    hidden_fields=$(echo "$form_html" | grep -o 'name="\(_csrfToken\|_Token\[[a-z]*\]\)"[^>]*value="[^"]*"' || true)

    if ! echo "$hidden_fields" | grep -q '_csrfToken'; then
        rm -f "$CSRF_COOKIE_JAR"
        return 1
    fi

    CSRF_POST_DATA=()
    local field name value
    while IFS= read -r field; do
        name=$(echo "$field" | sed -n 's/.*name="\([^"]*\)".*/\1/p')
        value=$(echo "$field" | sed -n 's/.*value="\([^"]*\)".*/\1/p')
        CSRF_POST_DATA+=(--data-urlencode "$name=$value")
    done <<< "$hidden_fields"
    return 0
}

# Test /uploads/add route
test_uploads_add() {
    echo -e "\n➕ Testing /uploads/add route..."

    if ! fetch_csrf; then
        log_fail "/uploads/add form did not contain a CSRF token"
        return 1
    fi
    http_code=$(curl -s -o /dev/null -w "%{http_code}" -m $TIMEOUT -b "$CSRF_COOKIE_JAR" -X POST "${CSRF_POST_DATA[@]}" "$BASE_URL/uploads/add")
    rm -f "$CSRF_COOKIE_JAR"

    if [ "$http_code" = "200" ] || [ "$http_code" = "400" ] || [ "$http_code" = "302" ]; then
        log_pass "/uploads/add route returns $http_code"
        return 0
    else
        log_fail "/uploads/add route returns $http_code"
        return 1
    fi
}

# Test /uploads/crop route
test_uploads_crop() {
    echo -e "\n✂️  Testing /uploads/crop route..."

    if ! fetch_csrf; then
        log_fail "/uploads/add form did not contain a CSRF token"
        return 1
    fi
    http_code=$(curl -s -o /dev/null -w "%{http_code}" -m $TIMEOUT -b "$CSRF_COOKIE_JAR" -X POST \
        "${CSRF_POST_DATA[@]}" \
        --data-urlencode "id=1" --data-urlencode "x=0" --data-urlencode "y=0" \
        --data-urlencode "width=100" --data-urlencode "height=100" \
        "$BASE_URL/uploads/crop")
    rm -f "$CSRF_COOKIE_JAR"

    if [ "$http_code" = "200" ] || [ "$http_code" = "400" ] || [ "$http_code" = "302" ]; then
        log_pass "/uploads/crop route returns $http_code"
        return 0
    else
        log_fail "/uploads/crop route returns $http_code"
        return 1
    fi
}

# Test /uploads/save-crop route
test_uploads_save_crop() {
    echo -e "\n💾 Testing /uploads/save-crop route..."

    if ! fetch_csrf; then
        log_fail "/uploads/add form did not contain a CSRF token"
        return 1
    fi
    http_code=$(curl -s -o /dev/null -w "%{http_code}" -m $TIMEOUT -b "$CSRF_COOKIE_JAR" -X POST \
        "${CSRF_POST_DATA[@]}" \
        --data-urlencode "id=1" \
        "$BASE_URL/uploads/save-crop")
    rm -f "$CSRF_COOKIE_JAR"

    if [ "$http_code" = "200" ] || [ "$http_code" = "400" ] || [ "$http_code" = "302" ]; then
        log_pass "/uploads/save-crop route returns $http_code"
        return 0
    else
        log_fail "/uploads/save-crop route returns $http_code"
        return 1
    fi
}

# Test PHP info
test_php_info() {
    echo -e "\n🐘 Testing PHP availability..."
    
    if curl -s -m $TIMEOUT "$BASE_URL/" | grep -q "php\|html"; then
        log_pass "PHP is serving content"
        return 0
    else
        log_skip "Cannot verify PHP directly"
        return 0
    fi
}

# Main test suite
main() {
    echo "=========================================="
    echo "🧪 CAKEPHP WEB TEST SUITE"
    echo "=========================================="
    echo "Base URL: $BASE_URL"
    echo ""
    
    # Health check first
    if ! test_health; then
        exit 1
    fi
    test_nginx_health
    test_cropper_health
    
    # Run all tests
    test_index
    test_cropper
    test_php_info
    test_uploads_add
    test_uploads_crop
    test_uploads_save_crop
    
    # Summary
    echo ""
    echo "=========================================="
    echo "📊 TEST SUMMARY"
    echo "=========================================="
    
    TOTAL=$((PASSED + FAILED + SKIPPED))
    
    echo -e "Passed:  ${GREEN}$PASSED${NC}"
    echo -e "Failed:  ${RED}$FAILED${NC}"
    echo -e "Skipped: ${YELLOW}$SKIPPED${NC}"
    echo "Total:   $TOTAL"
    
    if [ $FAILED -eq 0 ]; then
        echo -e "\n${GREEN}🎉 All tests passed! Ready for Balena Cloud!${NC}"
        return 0
    else
        echo -e "\n${RED}⚠️  $FAILED test(s) failed${NC}"
        return 1
    fi
}

main
exit $?
