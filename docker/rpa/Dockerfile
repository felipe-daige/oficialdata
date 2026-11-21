# Container da camada RPA — node + GOOGLE CHROME.
#
# Existe porque o navegador e o `node` viviam no HOST e o `oficialdata-app-1` não tem nenhum dos
# dois. O arranjo de script-de-host que a captura da landing usa NÃO se repete aqui: script de host
# não tem fila, retry nem observabilidade, e aqui há emolumento em jogo.
#
# 🔴 É o Chrome oficial, não o chromium do Debian, e o motivo é medido: o hCaptcha do portal de
# certidões da Receita recusou o chromium em **120 de 120** tentativas e aceitou o Chrome em
# **8 de 10**. Caíram antes, uma a uma, todas as outras hipóteses — perfil, egresso (residencial E
# datacenter), marca anunciada, GPU e o disfarce inteiro. Sobrou o binário.
# Medições: docs/plataforma/rpa/cnd-federal.md.
#
# Este arquivo absorveu o antigo `Dockerfile.amd64` em 2026-09-04, quando a VPS saiu de `aarch64`
# (Hetzner/Alemanha) para `x86_64` (Hostinger/São Paulo) — o `.deb` do Google só existe para amd64,
# que era exatamente o motivo de haver dois arquivos.
FROM node:22-bookworm-slim

ENV DEBIAN_FRONTEND=noninteractive \
    PUPPETEER_SKIP_DOWNLOAD=true \
    NODE_ENV=production \
    TZ=America/Sao_Paulo

# 🔴 As fontes e o Xvfb NÃO são enfeite: são metade do disfarce contra pontuação de risco.
#
# Medido em 2026-09-01 contra o hCaptcha da Receita (19 arranjos, doc em
# docs/plataforma/rpa/cnd-federal.md). Origem que pontua risco não recusa "o robô" — recusa um
# navegador que não existe, e a denúncia vinha de valores banais do ambiente:
#
#   · **22 fontes** num slim contra centenas numa máquina real. A lista de pacotes abaixo leva para
#     374, e é a impressão digital mais barata que existe do lado do cliente.
#   · **`screen` 800×600**, o padrão do headless. `page.setViewport()` muda a JANELA, não o `screen`
#     — só headful sob Xvfb corrige. Daí `xvfb` E `xauth`: sem o segundo, `xvfb-run` morre com
#     "xauth command not found" e parece falta do primeiro.
#   · **WebGL inexistente** — sob Xvfb sem GPU, `getContext('webgl')` devolve NULL, e máquina real
#     SEMPRE tem WebGL. Contexto ausente denuncia mais que renderizador por software. A correção é
#     de flag, não de pacote: `--use-gl=angle --use-angle=swiftshader --enable-unsafe-swiftshader`
#     (ver src/navegador.js).
#
# Sem isto o alvo da CND Federal responde `023 CaptchaFalhaValidacao` em 100% das tentativas.
# ⚠️ NADA de comentário DENTRO da lista abaixo: `#` em linha de continuação derrubou `xvfb` e
# tudo o que vinha depois dele, e a build passou verde. Os porquês ficam aqui em cima:
#
#   · Tradução: o `.deb` do Google já traz TODOS os locales no binário — não existe pacote
#     `-l10n` separado como no chromium do Debian, onde a falta dele deixava só `en-US`.
#   · `locales` + `locale-gen` — quem decide o `Intl` padrão é o locale do GLIBC lido pelo ICU, não
#     o `--lang` nem o pacote de tradução. Sem `pt_BR.UTF-8` gerado, o `.pak` sozinho não basta.
#
# ❌ `speech-dispatcher` + `espeak-ng` foram TESTADOS e NÃO entram: `speechSynthesis.getVoices()`
# devolve 0 com eles instalados e com o daemon de pé. O chromium do Debian não é compilado com a
# ponte de TTS, então o pacote é peso morto. Lista vazia de vozes é plausível num Linux enxuto —
# fica assim.
RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      wget \
      gnupg \
      ca-certificates \
      tzdata \
      locales \
      libnss3-tools \
      xvfb \
      xauth \
      fonts-liberation \
      fonts-dejavu \
      fonts-noto-core \
      fonts-noto-cjk \
      fonts-noto-color-emoji \
      fonts-freefont-ttf \
      fonts-croscore \
      fonts-crosextra-carlito \
      fonts-crosextra-caladea \
      fonts-cantarell \
      # 🔴 poppler-utils = `pdftotext`. Entrou em 2026-09-09 para ler o VEREDITO das certidões que
      # chegam em PDF (a do MPSP é a primeira). Extração manual de literais do PDF não serve nessa
      # família: a fonte é CID e o `ToUnicode` é identidade, então o texto sai como substituição
      # sequencial. O poppler resolve porque implementa o mapeamento de verdade — e por isso NÃO
      # foi preciso OCR (tesseract chegou a ser cogitado; o binário aqui tem 52 KB contra ~30 MB
      # do tesseract com o pacote de português).
      poppler-utils \
 && wget -q -O /tmp/chrome.deb https://dl.google.com/linux/direct/google-chrome-stable_current_amd64.deb \
 && apt-get install -y --no-install-recommends /tmp/chrome.deb \
 && rm /tmp/chrome.deb \
 && sed -i 's/^# *pt_BR.UTF-8/pt_BR.UTF-8/' /etc/locale.gen \
 && locale-gen pt_BR.UTF-8 \
 && fc-cache -f \
 && rm -rf /var/lib/apt/lists/*

ENV LANG=pt_BR.UTF-8 \
    LANGUAGE=pt_BR:pt \
    LC_ALL=pt_BR.UTF-8

# Certificado de cliente (mTLS) no chromium do Linux exige DUAS peças, e a segunda é esta.
#
# O banco NSS com a chave privada é montado em tempo de BOOT (src/certificado.js), porque o `.pfx`
# vem do volume compartilhado com o Laravel. Já a política precisa ser escrita como ROOT, em
# /etc/opt/chrome/policies/managed — e depois do `USER www-data` isso não é mais possível. Sem ela o
# chromium abre o SELETOR de certificado: modal nativo, invisível ao puppeteer, que trava a corrida
# até o timeout sem erro legível.
#
# 🔴 O `CN` é o do EMISSOR e bate letra por letra. O apelido que o `certutil -L` lista termina em
# " - ICP-Brasil"; o CN, não. Com o sufixo errado a política carrega, `chrome://policy` mostra
# "Mandatory OK", e o modal abre assim mesmo.
#
# ✅ `jucesponline.sp.gov.br` entrou em 2026-09-09, e ele SUBSTITUI o gov.br em vez de depender
# dele: o botão "Acesso por certificado" da JUCESP loga o e-CNPJ direto, sem passar pelo SSO — que
# nesse fluxo serve um **hCaptcha invisível** (`size=invisible`) já na tela do CPF e não deixa a
# senha nem ser digitada. Medido nos dois caminhos no mesmo dia. Sem esta linha o clique no botão
# do certificado trava a corrida com `Runtime.callFunctionOn timed out` — que é o modal nativo,
# exatamente o sintoma que o parágrafo acima descreve.
ENV RPA_CHROMIUM=/usr/bin/google-chrome
RUN mkdir -p /etc/opt/chrome/policies/managed \
 && printf '%s\n' \
    '{' \
    '  "AutoSelectCertificateForUrls": [' \
    '    "{\"pattern\":\"https://certificado.sso.acesso.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]sso.acesso.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://jucesponline.sp.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]jucesponline.sp.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://ridigital.org.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]ridigital.org.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]onr.org.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://senhawebsts.prefeitura.sp.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]prefeitura.sp.gov.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://pje.tjes.jus.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]tjes.jus.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://sso.cloud.pje.jus.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}",' \
    '    "{\"pattern\":\"https://[*.]pje.jus.br\",\"filter\":{\"ISSUER\":{\"CN\":\"Autoridade Certificadora SERPRORFBv5\"}}}"' \
    '  ]' \
    '}' \
    > /etc/opt/chrome/policies/managed/oficialdata-a1.json

WORKDIR /app

COPY package.json ./
RUN npm install --omit=dev --no-audit --no-fund

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
COPY seletores.json ./
# Intermediárias que a origem não manda no handshake — ver src/certificado.js.
COPY intermediarias ./intermediarias
COPY src ./src
# Os testes entram na imagem de propósito: eles provam a fundação (fila serial, mutex por conta,
# renovação proativa, redação de log) no MESMO runtime que roda em produção. São ~4 KB.
#   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
COPY testes ./testes

# `www-data` (uid 33) é o mesmo uid do PHP: o comprovante que este container grava no volume
# compartilhado precisa ser legível pelo Laravel sem chown depois do fato.
#
# O HOME do www-data na imagem base é `/var/www`, que não existe aqui — e o chromium morre com
# "Failed to create headless user data directory container" antes de abrir a primeira aba. HOME
# próprio e gravável resolve, e é mais barato que rodar como root.
RUN mkdir -p /estado /dados /home/rpa \
 && chown -R www-data:www-data /app /estado /dados /home/rpa
ENV HOME=/home/rpa
USER www-data

EXPOSE 3000

# 🔴 O serviço roda HEADFUL dentro da tela virtual que o entrypoint abre em `:99`, não headless.
# Headless entrega `screen` 800×600 e contexto WebGL nulo — as duas marcas de maior peso da escada
# anti-detecção, medidas em 2026-09-01 contra o hCaptcha da Receita.
#
# `DISPLAY` no ENV (e não no `xvfb-run`) é o que faz `docker exec` enxergar a mesma tela: sonda e
# depuração nascem com display, em vez de morrerem com "Missing X server".
ENV DISPLAY=:99
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["node", "src/servidor.js"]
