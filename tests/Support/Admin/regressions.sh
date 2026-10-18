#!/usr/bin/env bash
set -u
cd /var/www/html
exec 9>/tmp/admin-redesign-pest.lock
flock -n 9 || { echo 'Outra regressão usa este banco de teste'; exit 2; }
result=0
for test_file in tests/Feature/Admin/*Test.php tests/Unit/Admin/*Test.php tests/Feature/BonusQualificacao/AdminQualificacoesTest.php tests/Feature/Whatsapp/*Test.php tests/Feature/Marketing/*Test.php tests/Feature/Provedores/PainelProvedoresTest.php tests/Feature/Advocacia/AdminCertidaoQuarentenaTest.php tests/Feature/Advocacia/AtendimentoAssistidoOperadorTest.php tests/Feature/Advocacia/FilaCreditoProvedorTest.php tests/Feature/Layout/TopbarTest.php; do
    echo "ARQUIVO: $test_file"
    ./vendor/bin/pest -c /tmp/admin-pest.xml "$test_file"
    test_status=$?
    if [ "$test_status" -ne 0 ]; then result=1; echo "FALHOU: $test_file"; fi
done
exit "$result"
