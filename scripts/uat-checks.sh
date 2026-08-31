#!/usr/bin/env bash

set -u

SCRIPT_DIR=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
REPO_ROOT=$(CDPATH= cd -- "$SCRIPT_DIR/.." && pwd)
ENV_FILE=${UAT_ENV_FILE:-$REPO_ROOT/backend/.env}
RUN_FRESH=0
PASSED=0
FAILED=0
SKIPPED=0

if [[ "${1:-}" == "--fresh" ]]; then
    RUN_FRESH=1
fi

pass() {
    printf 'PASS  %s\n' "$1"
    PASSED=$((PASSED + 1))
}

fail() {
    printf 'FAIL  %s\n' "$1"
    FAILED=$((FAILED + 1))
}

skip() {
    printf 'SKIP  %s\n' "$1"
    SKIPPED=$((SKIPPED + 1))
}

run_check() {
    local label=$1
    shift
    if "$@"; then
        pass "$label"
    else
        fail "$label"
    fi
}

backend_test() {
    (cd "$REPO_ROOT/backend" && php artisan test --compact)
}

backend_format() {
    (cd "$REPO_ROOT/backend" && vendor/bin/pint --test --format agent)
}

backend_audit() {
    (cd "$REPO_ROOT/backend" && composer audit --no-interaction)
}

frontend_lint() {
    (cd "$REPO_ROOT/frontend" && npm run lint)
}

frontend_typecheck() {
    (cd "$REPO_ROOT/frontend" && npm run typecheck)
}

frontend_build() {
    (cd "$REPO_ROOT/frontend" && npm run build)
}

frontend_audit() {
    (cd "$REPO_ROOT/frontend" && npm audit --audit-level=high)
}

git_diff_check() {
    (cd "$REPO_ROOT" && git diff --check)
}

template_keys() {
    local key
    for key in \
        APP_ENV APP_DEBUG APP_URL APP_KEY DB_CONNECTION DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD \
        FILESYSTEM_DISK PRIVATE_MEDIA_DRIVER PRIVATE_MEDIA_BUCKET AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY \
        AWS_DEFAULT_REGION AWS_ENDPOINT PASSKEYS_USER_HANDLE_SECRET WEB_PUSH_ENABLED WEB_PUSH_SUBJECT \
        WEB_PUSH_PUBLIC_KEY WEB_PUSH_PRIVATE_KEY OWNER_BOOTSTRAP_NAME OWNER_BOOTSTRAP_EMAIL; do
        if ! rg -q "^${key}=" "$REPO_ROOT/backend/.env.uat.example"; then
            return 1
        fi
    done
}

runtime_key_present() {
    local key=$1
    rg -q "^${key}=[^[:space:]]" "$ENV_FILE"
}

runtime_env() {
    [[ -f "$ENV_FILE" ]] || return 1
    if ! runtime_key_present APP_KEY \
        || ! runtime_key_present DB_PASSWORD \
        || ! runtime_key_present PASSKEYS_USER_HANDLE_SECRET \
        || ! rg -q '^APP_ENV=staging$' "$ENV_FILE" \
        || ! rg -q '^APP_DEBUG=false$' "$ENV_FILE" \
        || ! rg -q '^APP_URL=https://' "$ENV_FILE" \
        || ! rg -q '^DB_CONNECTION=pgsql$' "$ENV_FILE" \
        || ! rg -q '^FILESYSTEM_DISK=private$' "$ENV_FILE" \
        || ! rg -q '^PRIVATE_MEDIA_DRIVER=s3$' "$ENV_FILE" \
        || ! runtime_key_present PRIVATE_MEDIA_BUCKET \
        || ! runtime_key_present AWS_ACCESS_KEY_ID \
        || ! runtime_key_present AWS_SECRET_ACCESS_KEY \
        || ! runtime_key_present AWS_ENDPOINT; then
        return 1
    fi

    if rg -q '^WEB_PUSH_ENABLED=true$' "$ENV_FILE"; then
        runtime_key_present WEB_PUSH_PUBLIC_KEY && runtime_key_present WEB_PUSH_PRIVATE_KEY || return 1
    fi
}

storage_privacy() {
    rg -q "'visibility' => 'private'" "$REPO_ROOT/backend/config/filesystems.php" \
        && rg -q "PRIVATE_MEDIA_DRIVER" "$REPO_ROOT/backend/config/filesystems.php" \
        && [[ ! -e "$REPO_ROOT/backend/public/storage" ]] \
        && [[ -f "$REPO_ROOT/backend/storage/app/private/.gitignore" ]]
}

docker_compose_config() {
    command -v docker >/dev/null 2>&1 \
        && (cd "$REPO_ROOT" && docker compose config --quiet)
}

fresh_migration() {
    [[ "$RUN_FRESH" == 1 ]] \
        && [[ "${ALLOW_DESTRUCTIVE_UAT:-0}" == 1 ]] \
        && (cd "$REPO_ROOT/backend" && php artisan migrate:fresh --seed --force)
}

printf '%s\n' "UAT checks: $REPO_ROOT"
run_check 'backend tests' backend_test
run_check 'backend formatting' backend_format
run_check 'composer security audit' backend_audit
run_check 'frontend lint without warnings' frontend_lint
run_check 'frontend typecheck' frontend_typecheck
run_check 'frontend production build' frontend_build
run_check 'npm security audit' frontend_audit
run_check 'git diff check' git_diff_check
run_check 'UAT env template completeness' template_keys
if [[ -n "${UAT_ENV_FILE:-}" ]]; then
    run_check 'runtime UAT env completeness' runtime_env
else
    skip 'runtime UAT env completeness (set UAT_ENV_FILE to validate a protected staging env)'
fi
run_check 'private storage configuration' storage_privacy

if command -v docker >/dev/null 2>&1; then
    run_check 'Docker Compose configuration' docker_compose_config
else
    skip 'Docker Compose configuration (Docker CLI is not installed)'
fi

if [[ "$RUN_FRESH" == 1 ]]; then
    if [[ "${ALLOW_DESTRUCTIVE_UAT:-0}" == 1 ]]; then
        run_check 'fresh migration and seed' fresh_migration
    else
        fail 'fresh migration and seed (requires ALLOW_DESTRUCTIVE_UAT=1)'
    fi
else
    skip 'fresh migration and seed (use ALLOW_DESTRUCTIVE_UAT=1 scripts/uat-checks.sh --fresh on a disposable UAT database)'
fi

printf 'Summary: %d passed, %d failed, %d skipped\n' "$PASSED" "$FAILED" "$SKIPPED"
[[ "$FAILED" == 0 ]]
