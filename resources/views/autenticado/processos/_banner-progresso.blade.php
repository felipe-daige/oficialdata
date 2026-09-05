{{--
    Banner de progresso — a espera que saiu do modal.

    Um só elemento serve às duas esperas da feature, porque para o usuário é a mesma pergunta
    ("já chegou?") em dois momentos: a busca por CPF/CNPJ rodando na fila (listagem, `?lote=`) e a
    linha de base do processo recém-assinado (detalhe). O `public/js/processos.js` liga o poll
    conforme os data-attributes presentes e escreve nos ids abaixo.

    Vive na PÁGINA, não em modal: sobrevive a reload, ao voltar do SPA e à aba fechada.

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
         continuar anunciando trabalho em curso logo acima do texto que dizia que tinha acabado. --}}
    <div class="px-4 py-2 border-b border-gray-200" id="banner-progresso-tarja"
         style="background-color: var(--ui-tint-amber-bg)">
        <span class="text-[10px] font-semibold uppercase tracking-widest"
              id="banner-progresso-estado" style="color: var(--ui-tint-amber-text)">
            Em andamento
        </span>
    </div>
    <div class="bg-white px-4 py-3 flex items-start justify-between gap-3 flex-wrap">
        <div class="flex items-start gap-3 min-w-0">
            {{-- Spinner some quando a espera acaba: banner que continua girando depois de pronto
                 é o mesmo defeito do modal, só que na página. --}}
            {{-- Cores da borda inline: `border-t-gray-700` não existe no CSS compilado, e sem o
                 segmento escuro o spinner vira um anel cinza parado — falha silenciosa clássica de
                 classe Tailwind inédita. --}}
            {{-- ⚠️ Quem esconde este spinner é `style.display` no JS, NUNCA a classe `hidden`: no
                 CSS compilado `.hidden` aparece ANTES de `.inline-block` e as duas têm a mesma
                 especificidade, então `inline-block` vence e o `hidden` não faz nada. Era isto que
                 deixava o anel girando depois da coleta terminar — o usuário dava F5 achando que a
                 tela tinha travado. --}}
            <span id="banner-progresso-spinner"
                  class="mt-0.5 inline-block h-3.5 w-3.5 shrink-0 rounded-full border-2 animate-spin"
                  style="border-color: var(--ui-border); border-top-color: var(--ui-text-soft)"></span>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900" id="banner-progresso-titulo">
                    {{ $bannerTitulo ?? 'Consultando o tribunal…' }}
                </p>
                <p class="text-[11px] text-gray-500 mt-0.5" id="banner-progresso-detalhe">
                    {{ $bannerDetalhe ?? 'Pode deixar esta página aberta — ela se atualiza sozinha.' }}
                </p>
                {{-- Lista para o que não cabe numa frase: quais processos ficaram de fora e por
                     quê. Num `alert()` isso fechava e não sobrava rastro — e sair da tela achando
                     que assinou todos é pior que a própria falha. --}}
                <ul class="hidden mt-1.5 space-y-0.5" id="banner-progresso-linhas"></ul>
            </div>
        </div>
        <div class="flex items-center gap-3 shrink-0" id="banner-progresso-acoes"></div>
    </div>

    {{-- Progresso por TRIBUNAL. Um spinner sozinho não distingue "consultando o 2º de 3" de
         "travado": o usuário fica olhando uma animação por tempo indeterminado sem saber se algo
         está acontecendo. Um badge por chamada paga, a que está rodando em destaque, resolve isso
         com o dado que o `ProcessarConsultaJob` já emitia e ninguém lia. --}}
    <div class="hidden bg-white px-4 pb-3 border-t border-gray-100 pt-3" id="banner-progresso-etapas">
        <div class="h-1 w-full rounded overflow-hidden" style="background-color: var(--ui-canvas)">
            <div class="h-full transition-all duration-500" id="banner-progresso-barra"
                 style="width: 0%; background-color: #b45309"></div>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap mt-2.5" id="banner-progresso-badges"></div>
    </div>
</div>
