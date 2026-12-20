#!/usr/bin/env bash
# Tes lokal otomatis: SQLite + mock AI (tidak memerlukan MySQL / API key asli).
set -e
cd "$(dirname "$0")/.."
mkdir -p tests/tmp; rm -f tests/tmp/test.db; sqlite3 tests/tmp/test.db < tests/schema_sqlite.sql 2>/dev/null || php -r '$p=new PDO("sqlite:tests/tmp/test.db");$p->exec(file_get_contents("tests/schema_sqlite.sql"));'
export KOPERASI_AI_TIMEOUT=2 KOPERASI_TEST_DSN="sqlite:$PWD/tests/tmp/test.db" KOPERASI_AI_KEY=testkey KOPERASI_AI_MODEL=mock KOPERASI_AI_URL=http://127.0.0.1:8082/ 
echo ok > tests/tmp/mode
php -S 127.0.0.1:8081 -t . >tests/tmp/web.log 2>&1 & W=$!
KOPERASI_AI_TIMEOUT=2 php -S 127.0.0.1:8082 tests/mock_ai.php >tests/tmp/ai.log 2>&1 & A=$!
trap "kill $W $A 2>/dev/null" EXIT
sleep 1
php tests/run_tests.php
