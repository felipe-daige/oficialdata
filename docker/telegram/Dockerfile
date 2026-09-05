# Ponte MTProto — conta de USUÁRIO do Telegram como cliente.
#
# Existe por um bloqueio de plataforma, não por conveniência: a Bot API recusa bot→bot com
# `USER_BOT_TO_BOT_DISABLED` (medido em 2026-08-26 contra @Skynet07Robot). Falar com um bot de
# terceiro exige uma conta de usuário — e conta de usuário só se opera por MTProto, que é outra
# pilha inteira: outra biblioteca, outra sessão, outro modelo de credencial.
#
# Por isso container separado, e não uma dependência do Laravel: `vendor/` vem da IMAGEM enquanto
# `app/` vem de bind-mount, então um `composer require` publicaria o código sem o pacote e derrubaria
# a produção inteira em 500. O mesmo motivo que fez o RPA nascer container.
# Dois estágios porque o gramjs puxa `bufferutil`, que é NATIVO: compilar exige python3 +
# build-essential (~300 MB) que não têm nenhuma função depois da build. `--ignore-scripts` não
# serve — `bufferutil` é dependência dura do pacote, não opcional, e sem o binário o cliente nem
# carrega.
FROM node:22-bookworm-slim AS deps

RUN apt-get update \
 && apt-get install -y --no-install-recommends python3 build-essential \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY package.json ./
RUN npm install --omit=dev --no-audit --no-fund

FROM node:22-bookworm-slim

ENV NODE_ENV=production \
    TZ=America/Sao_Paulo

WORKDIR /app

COPY --from=deps /app/node_modules ./node_modules
COPY package.json ./
COPY src ./src
COPY testes ./testes

# A sessão MTProto É a credencial da conta: quem a tem entra como o dono, sem senha e sem código.
# Vive num volume próprio (nunca no bind de código, nunca no git) e com dono exclusivo.
RUN mkdir -p /estado /home/ponte \
 && chown -R node:node /app /estado /home/ponte \
 && chmod 700 /estado
ENV HOME=/home/ponte
USER node

EXPOSE 3100

CMD ["node", "src/servidor.js"]
