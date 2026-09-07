{{--
    Banner de progresso — a espera que saiu do modal.

    Um só elemento serve às duas esperas da feature, porque para o usuário é a mesma pergunta
    ("já chegou?") em dois momentos: a busca por CPF/CNPJ rodando na fila (listagem, `?lote=`) e a
    linha de base do processo recém-assinado (detalhe). O `public/js/processos.js` liga o poll
    conforme os data-attributes presentes e escreve nos ids abaixo.

    Vive na PÁGINA, não em modal: sobrevive a reload, ao voltar do SPA e à aba fechada.

    ── Leitura da espera (2026-09-05) ────────────────────────────────────────────────────────────
    O lote de busca pode marcar uma dúzia de tribunais (o #585 marcou 17), e a primeira versão
    desenhava um badge com o NOME POR EXTENSO de cada um: seis fileiras de "Processos do 1º grau
    (Estado)", ocupando mais altura que o resto do card, com o tribunal da vez perdido entre iguais.
    A hierarquia agora é: **onde estou** (contador na tarja) → **quanto falta** (barra rotulada) →
    **quem está rodando** (a frase) → **o mapa** (chips de sigla).

    Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md
--}}
<div id="banner-progresso"
     class="{{ ($bannerVisivel ?? false) ? '' : 'hidden' }} border border-gray-300 rounded overflow-hidden mb-4"
     {{-- Os data-attributes são o gatilho do poll, então só existem quando há espera de verdade:
          banner escondido perguntando "já chegou?" a cada 2,5s é requisição por nada. --}}
     @if($bannerVisivel ?? false)
         @if(! empty($bannerLote)) data-lote="{{ $bannerLote }}" @endif
         @if(! empty($bannerAlvo)) data-alvo="{{ $bannerAlvo }}" @endif
         @if(! empty($bannerIds)) data-ids="{{ $bannerIds }}" @endif
         @if(! empty($bannerTab)) data-tab="{{ $bannerTab }}" @endif
     @endif>
    {{-- A tarja diz o ESTADO, e o estado muda: "Em andamento" grudado ali fazia a espera concluída
         continuar anunciando trabalho em curso logo acima do texto que dizia que tinha acabado.
         O CONTADOR mora aqui, à direita: é a resposta de "quanto falta" e precisa estar na linha
         mais alta do card, não escondida embaixo dos chips. --}}
    <div class="px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3"
         id="banner-progresso-tarja"
         style="background-color: var(--ui-tint-amber-bg)">
        <span class="text-base font-semibold"
              id="banner-progresso-estado" style="color: var(--ui-tint-amber-text)">
            Em andamento
        </span>
        {{-- `6 de 17 · ~40s`. Vazio (e sem largura) quando não há o que contar — desfecho não tem
             posição. `display` inline em vez da classe `hidden`: no CSS compilado `.hidden` vem
             ANTES dos utilitários de display e perde por ordem, e este é justamente o defeito que
             já deixou o spinner girando depois de pronto. --}}
        <span class="text-sm font-semibold tabular-nums" id="banner-progresso-contador"
              style="display: none; color: var(--ui-tint-amber-text)"></span>
    </div>

    <div class="bg-white px-4 py-3">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                {{-- Spinner some quando a espera acaba: banner que continua girando depois de pronto
                     é o mesmo defeito do modal, só que na página. --}}
                {{-- Cores da borda inline: `border-t-gray-700` não existe no CSS compilado, e sem o
                     segmento escuro o spinner vira um anel cinza parado — falha silenciosa clássica
                     de classe Tailwind inédita. --}}
                {{-- ⚠️ Quem esconde este spinner é `style.display` no JS, NUNCA a classe `hidden`:
                     no CSS compilado `.hidden` aparece ANTES de `.inline-block` e as duas têm a
                     mesma especificidade, então `inline-block` vence e o `hidden` não faz nada. Era
                     isto que deixava o anel girando depois da coleta terminar — o usuário dava F5
                     achando que a tela tinha travado. --}}
                <span id="banner-progresso-spinner"
                      class="mt-0.5 inline-block h-3.5 w-3.5 shrink-0 rounded-full border-2 animate-spin"
                      style="border-color: var(--ui-border); border-top-color: var(--ui-text-soft)"></span>
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-gray-900" id="banner-progresso-titulo">
                        {{ $bannerTitulo ?? 'Consultando o tribunal…' }}
                    </p>
                    <p class="text-sm text-gray-500 mt-0.5" id="banner-progresso-detalhe">
                        {{ $bannerDetalhe ?? 'Pode deixar esta página aberta — ela se atualiza sozinha.' }}
                    </p>
                    {{-- Lista para o que não cabe numa frase: quais processos ficaram de fora e por
                         quê. Num `alert()` isso fechava e não sobrava rastro — e sair da tela achando
                         que assinou todos é pior que a própria falha. --}}
                    <ul class="hidden mt-1.5 space-y-0.5" id="banner-progresso-linhas"></ul>
                </div>
            </div>
            {{-- O percentual fica na MESMA linha do título, alinhado à direita: número solto embaixo
                 da barra obriga a varrer a vista para baixo justamente quando ele muda. --}}
            <span class="text-sm font-semibold text-gray-700 tabular-nums shrink-0 mt-0.5"
                  id="banner-progresso-pct" style="display: none"></span>
        </div>

        {{-- Progresso por TRIBUNAL. Um spinner sozinho não distingue "consultando o 2º de 3" de
             "travado": o usuário fica olhando uma animação por tempo indeterminado sem saber se
             algo está acontecendo. Barra rotulada + um chip por chamada paga resolve isso com o
             dado que o `ProcessarConsultaJob` já emitia e ninguém lia.

             A barra ficou com 6px (era 4px): a 4px ela lia como filete de borda do card, e o que
             mede a espera inteira não pode parecer artefato de layout. --}}
        <div class="mt-3" id="banner-progresso-etapas" style="display: none">
            {{-- Trilho em `--ui-border`, não `--ui-canvas`: a 6px sobre o branco do card o cinza
                 de fundo de página some, e a barra lê como um traço solto no meio do bloco em vez
                 de "isto aqui é uma medida, e falta este tanto". --}}
            <div class="h-1.5 w-full rounded-full overflow-hidden" style="background-color: var(--ui-border)">
                <div class="h-full rounded-full transition-all duration-500" id="banner-progresso-barra"
                     style="width: 0%; background-color: #b45309"></div>
            </div>
            {{-- Chips de SIGLA (`TJSP-2`, `TRF1-PJE`), com o nome por extenso no `title`/`aria-label`.
                 A sigla é a que a fonte declara em `FonteAutoDescrita::siglaCurta()` — a mesma do
                 chip do resultado, então a espera e o desfecho falam do mesmo jeito. --}}
            <div class="flex items-center gap-1 flex-wrap mt-2.5" id="banner-progresso-badges"></div>
        </div>

        {{-- Rodapé: o que já apareceu enquanto se espera, e os links do desfecho. As ações moraram
             no canto superior direito até 2026-09-05, onde disputavam a linha com o título e
             empurravam a frase da vez para uma segunda linha. --}}
        <div class="items-center justify-between gap-3 flex-wrap mt-3 pt-2.5 border-t border-gray-100"
             id="banner-progresso-rodape" style="display: none">
            {{-- "+3 processos encontrados até agora": o único sinal de que a espera está PRODUZINDO
                 algo. Sem ele, 17 tribunais em fila são 17 chips mudando de cor e nada mais. --}}
            <span class="text-sm text-gray-600" id="banner-progresso-achados"></span>
            <div class="flex items-center gap-3" id="banner-progresso-acoes"></div>
        </div>
    </div>
</div>
