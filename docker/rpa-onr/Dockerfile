# Nó PRÓPRIO do ONR (Pesquisa Prévia) — imagem DELTA sobre a do `rpa-1`.
#
# Por que não reconstruir o `rpa`: a imagem dele não é o working tree (`docker compose build rpa`
# reverteria produção) e recriar o `rpa-1` mata o Chrome do login humano gov.br e a sessão eproc.
# Mesma saída do `rpa-cjf`/`rpa-crf`: FROM a imagem do ar + só os arquivos que mudam.
#
# O que este nó traz, e por quê (docs/provedores/onr/pesquisa-previa-escala.md):
# - fila serial SÓ do ONR — no `rpa-1` ela é compartilhada com TJMG/JUCER/PJe, e um download
#   grande (lote 889) segurou todos por horas;
# - login por CERTIFICADO (conta PJ), com a política do Chrome cobrindo ridigital/onr — a da imagem
#   base só cobre gov.br e JUCESP;
# - resultado baixado em paralelo, sessão com margem para o download, leitura abandonada não roda.
#
# Arquivos copiados:
#   src/config.js, src/servidor.js  → da IMAGEM base + patch (não da árvore docker/rpa, que
#                                      diverge dela: falta o bloco `pje`, entre outros)
#   src/onr/login.js                → da árvore (login por certificado, commit d4636266)
#   src/onr/pnb.js                  → da árvore + paralelismo/margem/backoff
#   src/onr/ridigital/*             → da árvore (robôs de matrícula/certidão do RI Digital: leem
#                                      "Meus pedidos"; o pedido próprio só sai atrás dos portões
#                                      RPA_ONR_VM_PERMITIR_PEDIDO e RPA_ONR_CERTIDAO_PERMITIR_PEDIDO).
#                                      Os testes e as fixtures (testes/ridigital-*.test.js,
#                                      testes/fixtures/) rodam no build.
FROM felipedaige/oficialdata:rpa-20260923-a-amostra-amd64

USER root

RUN mkdir -p /etc/opt/chrome/policies/managed \
 && printf '%s\n' \
    '{' \
    '  "AutoSelectCertificateForUrls": [' \
    '    "{\"pattern\":\"https://certificado.sso.acesso.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]sso.acesso.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://ridigital.org.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]ridigital.org.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]onr.org.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}"' \
    '  ]' \
    '}' \
    > /etc/opt/chrome/policies/managed/oficialdata-a1.json

COPY src/config.js src/servidor.js /app/src/
COPY src/onr/login.js src/onr/pnb.js /app/src/onr/
COPY src/onr/ridigital/ /app/src/onr/ridigital/
COPY testes/pnb-resultado.test.js testes/ridigital-*.test.js /app/testes/
COPY testes/fixtures/ /app/testes/fixtures/

RUN node --check /app/src/servidor.js \
 && node --test /app/testes/pnb-resultado.test.js /app/testes/pnb.test.js /app/testes/ridigital-*.test.js

USER www-data
