# Runner próprio do GitHub Actions para os testes do OficialData — roda na Hetzner (arm64).
#
# Por que existe: a conta é GitHub Free (2.000 min/mês nas máquinas do GitHub) e a suíte leva
# ~34 min em série; no ritmo de commits atual o grátis não fecha. Minuto em runner próprio não é
# cobrado. Plano completo: docs/operacao/pipeline-deploy.md (local ao servidor, D2).
#
# Paridade com produção: mesma base PHP do Dockerfile principal (php:8.3 oficial, Debian trixie),
# mesmas extensões, e Postgres 16 do PGDG — prod roda 16.15 PGDG em Debian 13, com pg_trgm e
# unaccent (contrib, já vem no pacote) e timezone America/Sao_Paulo.
#
# 🔴 Isolamento: nesta máquina mora o backup offsite da produção (dump do banco, certificados,
# storage). O compose NÃO monta nada do host nem o socket do Docker, e o container roda como
# usuário sem privilégio com cap_drop ALL. Job de CI é código de qualquer branch — não pode
# enxergar o disco da máquina.
FROM php:8.3-cli-trixie

ARG RUNNER_VERSION=2.338.0
ARG RUNNER_SHA256=628b4a7258487b80c1d3c221095a7ded349f5ae0175fd3dfab708d07428f041b
ARG NODE_VERSION=22.23.2

ENV DEBIAN_FRONTEND=noninteractive \
    TZ=America/Sao_Paulo

# Sistema + libs das extensões PHP (as mesmas do Dockerfile de produção) + poppler e qpdf (PDF).
RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates curl gnupg git unzip xz-utils jq tzdata \
        libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libpq-dev \
        poppler-utils qpdf locales \
    && sed -i 's/^# *en_US.UTF-8 UTF-8/en_US.UTF-8 UTF-8/' /etc/locale.gen && locale-gen \
    && rm -rf /var/lib/apt/lists/*
# Collation do banco de prod é en_US.utf8: com C.UTF-8 o ORDER BY de texto sairia diferente.
ENV LANG=en_US.UTF-8

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql zip intl opcache bcmath gd \
    && pecl install redis && docker-php-ext-enable redis \
    && { echo "memory_limit=1G"; echo "date.timezone=America/Sao_Paulo"; } > /usr/local/etc/php/conf.d/99-ci.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Postgres 16 do PGDG (o Debian trixie traz o 17; prod é 16).
RUN install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc \
       -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt trixie-pgdg main" \
       > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update && apt-get install -y --no-install-recommends postgresql-16 \
    && rm -rf /var/lib/apt/lists/*
ENV PATH="/usr/lib/postgresql/16/bin:${PATH}"

# Node (testes dos robôs: node --test). Tarball oficial, conferido pelo SHASUMS256 publicado.
RUN cd /tmp \
    && curl -fsSLO "https://nodejs.org/dist/v${NODE_VERSION}/node-v${NODE_VERSION}-linux-arm64.tar.xz" \
    && curl -fsSLO "https://nodejs.org/dist/v${NODE_VERSION}/SHASUMS256.txt" \
    && grep " node-v${NODE_VERSION}-linux-arm64.tar.xz\$" SHASUMS256.txt | sha256sum -c - \
    && tar -xJf "node-v${NODE_VERSION}-linux-arm64.tar.xz" -C /usr/local --strip-components=1 \
    && rm -f node-v* SHASUMS256.txt \
    && node --version && npm --version

# Chromium para os testes de robô que abrem navegador (preenchimento, TJMG, sessão eproc): eles
# leem RPA_CHROMIUM e lançam com --no-sandbox. Google Chrome não existe para Linux arm64 — os
# robôs de produção (amd64) usam o Chrome; aqui o teste confere DOM/CDP, não o hCaptcha.
RUN apt-get update && apt-get install -y --no-install-recommends chromium fonts-liberation \
    && rm -rf /var/lib/apt/lists/* && chromium --version

# Usuário sem privilégio: dono do runner, do Postgres do job e do cache.
RUN useradd --create-home --uid 1001 --shell /bin/bash runner \
    && install -d -o runner -g runner /estado /cache

WORKDIR /home/runner/actions-runner
RUN curl -fsSL -o runner.tar.gz \
        "https://github.com/actions/runner/releases/download/v${RUNNER_VERSION}/actions-runner-linux-arm64-${RUNNER_VERSION}.tar.gz" \
    && echo "${RUNNER_SHA256}  runner.tar.gz" | sha256sum -c - \
    && tar -xzf runner.tar.gz && rm runner.tar.gz \
    && ./bin/installdependencies.sh \
    && chown -R runner:runner /home/runner

COPY --chown=runner:runner entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod 0755 /usr/local/bin/entrypoint.sh

USER runner
ENV COMPOSER_CACHE_DIR=/cache/composer \
    npm_config_cache=/cache/npm \
    PGHOST=127.0.0.1 \
    PGPORT=5432 \
    PGUSER=postgres

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
