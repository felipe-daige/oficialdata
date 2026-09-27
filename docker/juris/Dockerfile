# API do nó de jurisprudência — spec: docs/produtos/jurisprudencia/README.md
FROM node:22-bookworm-slim

ENV NODE_ENV=production \
    TZ=America/Sao_Paulo

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev --no-audit --no-fund
COPY sql ./sql
COPY src ./src

# O volume `juris-bruto` herda o dono deste diretório na 1ª montagem; sem o chown ele nasce root
# e o processo (uid 1000) não grava o bruto — achado da revisão final da F0.
RUN mkdir -p /dados/bruto && chown node:node /dados/bruto

USER node
EXPOSE 8080
CMD ["node", "src/servidor.js"]
