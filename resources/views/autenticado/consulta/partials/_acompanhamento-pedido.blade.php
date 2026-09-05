{{-- Acompanhamento de documento PAGO e ainda em fila na origem (certidão de inteiro teor).
     Espera $a = $bloco['acompanhamento'] montado pelo ResultadoDetalhePresenter.

     🔴 Existe porque espera cega custa dinheiro: sem horário à vista, quem pagou R$ 98,00 conclui
     que travou e pede de novo — e o segundo pedido é outro emolumento de R$ 76,98 que o cartório
     não devolve. Tudo aqui é horário concreto: quando abre, quando vence, quando conferimos de
     novo e a partir de quando o valor volta sozinho.

     Design: mesmo vocabulário dos outros blocos do card (caixa `bg-gray-50`/`border-gray-100`,
     rótulo `text-[9px] uppercase text-gray-400`, valor `text-[11px]`). A cor só aparece no que
     depende dela — o contador e o marco vencido. Um painel âmbar inteiro gritava mais que o
     resultado da consulta que o cliente veio ver.

     O relógio de expediente (feriado, fim de semana, horário local) fica NO SERVIDOR: o JS só conta
     regressivamente até instantes já calculados. Duas implementações do mesmo prazo divergiriam. --}}
@php($eventos = $a['eventos'] ?? [])
{{-- Barra âmbar à esquerda: mesmo idioma do "Parecer da análise" (barra escura à esquerda) usado
     no resto da tela. Chama atenção sem virar bloco colorido — a versão toda âmbar gritava mais que
     o resultado da consulta, e a toda cinza sumia no card. --}}
<div class="rounded border border-gray-200 px-3 py-2.5"
     style="background-color:var(--ui-tint-amber-bg); border-left: 3px solid var(--ui-tint-amber-border)"
     data-pedido-acompanhamento
     data-agora="{{ now()->toIso8601String() }}"
     data-eventos="{{ json_encode($eventos, JSON_UNESCAPED_UNICODE) }}">

    {{-- Mobile empilha: em 296 px de card, o estado do cartório à direita roubava metade da linha e
         quebrava o rótulo do contador em duas. Ele vira uma faixa fina ACIMA, que é secundária.

         🔴 Só para origem com BALCÃO. A entrega por e-mail (CJF, certidão florestal do IEF) não tem
         expediente para abrir ou fechar, e anunciar "fechado" faria o cliente esperar o dia
         amanhecer por uma caixa de e-mail. Sem `expediente_label`, a linha some nos dois tamanhos. --}}
    @if(!empty($a['expediente_label']))
        <p class="text-[10px] leading-snug flex flex-wrap items-baseline gap-x-1.5 sm:hidden mb-1.5">
            <span class="font-medium" style="color: {{ ($a['aberto_agora'] ?? false) ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)' }}">
                {{ ($a['aberto_agora'] ?? false) ? 'Cartório aberto' : 'Cartório fechado' }}
            </span>
            <span class="text-gray-400">{{ $a['expediente_label'] }}</span>
        </p>
    @endif

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-[9px] uppercase tracking-wider flex items-center gap-1.5" style="color:var(--ui-tint-amber-text)">
                {{-- Pulso: sinal de que a espera está VIVA e alguém está olhando por ele. --}}
                <span class="acomp-pulso inline-block w-1.5 h-1.5 rounded-full shrink-0" style="background-color:#b45309"></span>
                {{-- "a origem", não "o cartório": o mesmo painel serve tribunal, cartório e órgão
                     ambiental desde que a trilha de e-mail entrou. --}}
                <span data-acomp-rotulo>{{ $eventos[0]['rotulo'] ?? 'Aguardando a origem' }}</span>
            </p>
            {{-- Único número grande do bloco: é a pergunta que trouxe o cliente até aqui. --}}
            <p class="text-lg font-bold tabular-nums leading-tight mt-0.5" style="color:var(--ui-tint-amber-text)" data-acomp-contador>{{ $a['contador_inicial'] ?? '—' }}</p>
            <p class="text-[10px] text-gray-600 leading-snug mt-0.5" data-acomp-nota>{{ $eventos[0]['nota'] ?? '' }}</p>
        </div>
        @if(!empty($a['expediente_label']))
            <p class="text-[10px] text-right shrink-0 leading-snug hidden sm:block">
                <span class="font-medium" style="color: {{ ($a['aberto_agora'] ?? false) ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)' }}">
                    {{ ($a['aberto_agora'] ?? false) ? 'Cartório aberto' : 'Cartório fechado' }}
                </span><br>
                <span class="text-gray-400">{{ $a['expediente_label'] }}</span>
            </p>
        @endif
    </div>

    {{-- A barra ENCHE rumo ao marco que o contador está mirando, e recomeça no marco seguinte. Foi
         escolhida assim porque a alternativa — barra do prazo consumido — fica imóvel a noite
         inteira (o prazo é em hora útil) e lê exatamente como "travou".
         O quanto do prazo já correu vive na linha "Prazo do cartório", para os dois números nunca
         aparecerem lado a lado dizendo coisas diferentes. --}}
    <div class="h-1.5 w-full rounded-full overflow-hidden bg-gray-200 mt-2.5"
         role="progressbar" aria-valuemin="0" aria-valuemax="100"
         aria-valuenow="{{ (int) ($a['barra_inicial'] ?? 3) }}"
         aria-label="Tempo até a próxima etapa">
        {{-- `transition-[width]`, não `transition-all`: `all` também animaria a cor a cada tique. --}}
        <div class="h-full rounded-full acomp-barra"
             style="width: {{ (int) ($a['barra_inicial'] ?? 3) }}%; background-color:#b45309" data-acomp-barra></div>
    </div>

    @if(!empty($a['linha']))
        @php($proximo = collect($a['linha'])->firstWhere('estado', 'futuro')['iso'] ?? null)
        {{-- TRILHA vertical, não tabela: o fio ligando os marcadores é o que faz cinco horários
             virarem uma sequência com passado, presente e futuro. Cada etapa carrega a REGRA que a
             produziu — sem ela o cliente vê horários e não entende por que o prazo não anda à
             noite, que é exatamente a hora em que ele acha que quebrou. --}}
        {{-- 🔴 Posição e tamanho dos marcadores vão em `style` inline, NÃO em classe arbitrária do
             Tailwind (`left-[7px]`, `w-[13px]`): o CSS deste app é compilado num bundle e utilitário
             arbitrário novo simplesmente não existe nele. Sem isso os marcadores perdem o
             posicionamento e caem em cima do texto da etapa. --}}
        <ol class="mt-3 relative">
            {{-- Fio contínuo atrás dos marcadores, alinhado ao centro deles (5px). --}}
            <span class="absolute" style="left:5px; top:7px; bottom:9px; width:1px; background-color:var(--ui-surface)" aria-hidden="true"></span>

            @foreach($a['linha'] as $etapa)
                @php($eProximo = ($etapa['iso'] ?? null) === $proximo)
                @php($feito = $etapa['estado'] === 'feito')
                <li class="relative {{ $loop->last ? '' : 'pb-2.5' }}" style="padding-left:20px">
                    {{-- Marcador: bolinha cheia no que passou · disco âmbar pulsando no atual · aro
                         vazio no futuro. Todos centrados no fio. --}}
                    @if($feito)
                        <span class="absolute rounded-full" style="left:2px; top:5px; width:7px; height:7px; background-color:var(--ui-tint-amber-bg)" aria-hidden="true"></span>
                    @elseif($eProximo)
                        <span class="absolute rounded-full acomp-pulso" style="left:0; top:3px; width:11px; height:11px; background-color:#b45309; box-shadow:0 0 0 3px var(--ui-tint-red-bg)" aria-hidden="true"></span>
                    @else
                        <span class="absolute rounded-full" style="left:2px; top:5px; width:7px; height:7px; border:2px solid var(--ui-border-soft); background-color:var(--ui-tint-amber-bg)" aria-hidden="true"></span>
                    @endif

                    <div class="flex items-baseline justify-between gap-3">
                        <p class="text-[11px] leading-snug min-w-0 flex items-baseline gap-1.5">
                            <span @class(['truncate', 'text-gray-400' => $feito, 'font-semibold' => $eProximo, 'text-gray-700' => ! $eProximo && ! $feito])
                                  @style(['color:#92400e' => $eProximo])>{{ $etapa['label'] }}</span>
                            @if($eProximo)
                                {{-- "próximo", não "agora": o selo marca o marco que o contador
                                     está mirando, que é sempre FUTURO. Em "agora" ele afirmava que
                                     a etapa estava acontecendo — e numa espera de 30 dias marcava
                                     de "agora" uma data a três semanas dali. --}}
                                <span class="shrink-0 text-[8px] font-bold uppercase tracking-wider px-1 py-px rounded text-white" style="background-color:#b45309">próximo</span>
                            @endif
                            {{-- Prefixo, não o rótulo inteiro: a etapa se chama "Prazo do cartório",
                                 "Prazo do IEF-MG" ou "Prazo da origem" conforme quem emite. Casando
                                 a string exata, o percentual só aparecia no cartório. --}}
                            @if(str_starts_with((string) $etapa['label'], 'Prazo ') && ! $feito)
                                {{-- Quanto do prazo já correu, em hora ÚTIL. Fica aqui e não sob a
                                     barra: dois percentuais vizinhos mediriam coisas diferentes. --}}
                                <span class="shrink-0 text-[10px] text-gray-400">{{ (int) ($a['progresso'] ?? 0) }}% corrido</span>
                            @endif
                        </p>
                        <p @class(['text-[11px] tabular-nums whitespace-nowrap shrink-0', 'text-gray-400' => $feito, 'font-bold' => $eProximo, 'text-gray-800 font-medium' => ! $eProximo && ! $feito])
                           @style(['color:#92400e' => $eProximo])>{{ $etapa['quando'] }}</p>
                    </div>

                    @if(!empty($etapa['nota']) && (! $feito || !empty($etapa['nota_em_feito'])))
                        {{-- O PORQUÊ. Nas etapas que ainda vêm, porque é ali que mora a dúvida; e na
                             de conferências já feitas, porque ali a nota É a informação (o que o
                             cartório respondeu). Nas outras já passadas vira ruído. --}}
                        <p class="text-[10px] leading-snug mt-0.5 {{ $eProximo ? '' : 'text-gray-400' }}"
                           @style(['color:#a16207' => $eProximo])>{{ $etapa['nota'] }}</p>
                    @endif
                </li>
            @endforeach
        </ol>

        @if(!empty($a['expediente_label']) && ! ($a['aberto_agora'] ?? false))
            {{-- A regra que explica TUDO o que parece parado. Só aparece com o cartório fechado, que
                 é quando ela é a resposta para "por que não mexe?".

                 🔴 E só onde existe EXPEDIENTE. Na entrega por e-mail o prazo é em dias corridos e
                 não pausa nunca — anunciar "relógio pausado" ali seria explicar com uma regra falsa
                 justamente a espera mais longa do produto. --}}
            <p class="text-[10px] text-gray-500 mt-2 flex items-start gap-1.5">
                {{-- SVG, não o caractere `⏸`: a fonte do sistema não tem o glifo em parte dos
                     navegadores e ele vira quadradinho. --}}
                <svg class="w-3 h-3 shrink-0 mt-px" viewBox="0 0 24 24" fill="#b45309" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>
                <span>O relógio do prazo está <strong>pausado</strong> — ele só corre com o cartório aberto.</span>
            </p>
        @endif
    @endif

    @if(!empty($a['prazo_vencido']))
        {{-- O momento mais frustrante da espera: o prazo prometido passou. Silêncio aqui é o que faz
             o cliente pedir de novo e pagar outro emolumento. --}}
        <p class="text-[10px] leading-snug mt-2" style="color:var(--ui-tint-amber-text)">
            {{-- "O prazo de X passou", e não "o cartório passou do prazo": o mesmo painel serve
                 cartório, ONR e órgão ambiental desde que a trilha de e-mail entrou, e chamar o IEF
                 de cartório na tela de um documento pago é o tipo de erro que o cliente nota. --}}
            O prazo {{ $a['prazo_de_label'] ?? 'da origem' }} passou. Seguimos acompanhando — e no
            limite acima o valor volta ao seu saldo sem você pedir.
        </p>
    @endif

    <p class="text-[10px] text-gray-400 mt-2">Atualiza sozinha. Você também recebe e-mail.</p>
</div>

@once
    <style>
        .acomp-pulso { animation: acomp-pulso 2s ease-in-out infinite; }
        @keyframes acomp-pulso { 0%, 100% { opacity: 1 } 50% { opacity: .25 } }
        /* Transição só na largura: `transition-all` do Tailwind animaria também a cor de fundo a
           cada tique. Definida aqui e não por utilitário porque `transition-[width]` é valor
           arbitrário — não existe no bundle compilado deste app. */
        .acomp-barra { transition: width 1s linear; }
        @media (prefers-reduced-motion: reduce) {
            .acomp-pulso { animation: none }
            .acomp-barra { transition: none }
        }
    </style>
    <script>
    (function () {
        if (window.__acompPedidoInit) return; // a tela é re-renderizada via AJAX (data-link)
        window.__acompPedidoInit = true;

        function formatar(ms) {
            var s = Math.max(0, Math.floor(ms / 1000));
            var d = Math.floor(s / 86400); s -= d * 86400;
            var h = Math.floor(s / 3600);  s -= h * 3600;
            var m = Math.floor(s / 60);    s -= m * 60;
            var p = function (n) { return String(n).padStart(2, '0'); };

            // Dias só aparecem quando existem: "0d 00h" para uma espera de minutos é ruído.
            if (d > 0) return d + 'd ' + p(h) + 'h ' + p(m) + 'm';
            if (h > 0) return h + 'h ' + p(m) + 'm ' + p(s) + 's';
            return m + 'm ' + p(s) + 's';
        }

        // 🔴 Relógio do SERVIDOR, não o do visitante. Sem isto, uma máquina com a data adiantada vê
        // todos os marcos no passado, cai no ramo "acabou", recarrega — e depois do reload o
        // marcador `data-recarregado` some junto com o DOM antigo, então recarrega de novo: laço
        // infinito de reload numa página que só deveria estar contando o tempo. O deslocamento é
        // medido uma vez, na carga, e some quando os dois relógios concordam.
        var deslocamento = 0;
        var refServidor = document.querySelector('[data-pedido-acompanhamento][data-agora]');
        if (refServidor) {
            var servidorMs = Date.parse(refServidor.dataset.agora);
            if (!isNaN(servidorMs)) deslocamento = servidorMs - Date.now();
        }

        // Segundo cinto contra laço: no máximo um reload por minuto por aba, mesmo que algo mais
        // force o ramo "acabou".
        function podeRecarregar() {
            try {
                var ultimo = Number(sessionStorage.getItem('acompPedidoReload') || 0);
                if (Date.now() - ultimo < 60000) return false;
                sessionStorage.setItem('acompPedidoReload', String(Date.now()));
            } catch (e) { /* modo privado sem storage: segue com a trava por elemento */ }

            return true;
        }

        function tick() {
            var agora = Date.now() + deslocamento;

            document.querySelectorAll('[data-pedido-acompanhamento]').forEach(function (painel) {
                var eventos;
                try { eventos = JSON.parse(painel.dataset.eventos || '[]'); } catch (e) { return; }

                var alvo = null;
                for (var i = 0; i < eventos.length; i++) {
                    if (new Date(eventos[i].em).getTime() > agora) { alvo = eventos[i]; break; }
                }

                var contador = painel.querySelector('[data-acomp-contador]');
                var rotulo = painel.querySelector('[data-acomp-rotulo]');
                var nota = painel.querySelector('[data-acomp-nota]');
                var barra = painel.querySelector('[data-acomp-barra]');

                if (!alvo) {
                    if (contador) contador.textContent = 'Conferindo…';
                    if (rotulo) rotulo.textContent = 'Atualizando';
                    if (nota) nota.textContent = '';
                    if (barra) barra.style.width = '100%';

                    // 🔴 Só recarrega se um marco VENCEU com a página aberta. A trava por elemento
                    // morre junto com o DOM no reload, então, se o servidor já tivesse mandado a
                    // lista sem nenhum marco futuro, a aba recarregava para sempre (uma vez por
                    // minuto, pelo limite do sessionStorage) — perdendo scroll e estado a cada
                    // volta, e sem chance de melhorar, porque recarregar não cria marco nenhum.
                    // Nesse caso a tela apenas informa e para.
                    if (painel.dataset.tinhaFuturo === '1' && !painel.dataset.recarregado && podeRecarregar()) {
                        painel.dataset.recarregado = '1';
                        setTimeout(function () { window.location.reload(); }, 4000);
                    }

                    return;
                }

                // Marcou que existia futuro: é o que autoriza UM reload quando ele vencer.
                painel.dataset.tinhaFuturo = '1';

                if (rotulo) rotulo.textContent = alvo.rotulo;
                if (nota) nota.textContent = alvo.nota || '';
                if (contador) contador.textContent = formatar(new Date(alvo.em).getTime() - agora);

                // Enche do marco anterior até o próximo. Piso de 3%: barra em 0% parece quebrada,
                // e este painel existe justamente para não parecer que travou.
                if (barra) {
                    var fim = Date.parse(alvo.em);
                    var ini = Date.parse(alvo.desde);

                    // Guardas para a barra nunca ficar sem sentido:
                    //  · data ilegível (payload antigo em cache, `desde` ausente) → não mexe na
                    //    largura, que já veio calculada pelo servidor;
                    //  · `desde` no futuro ou igual ao fim (relógio torto, marco degenerado) →
                    //    trata como início agora, em vez de gerar percentual negativo ou dividir
                    //    por zero e saltar para 100%.
                    if (isNaN(fim)) return;
                    if (isNaN(ini) || ini >= fim) ini = Math.min(agora, fim - 1000);

                    var pct = ((agora - ini) / (fim - ini)) * 100;
                    if (!isFinite(pct)) pct = 100;

                    // Piso 3% / teto 100%, e 2 casas: numa espera de horas, 1 casa só mudaria a
                    // cada ~1 min e a barra pareceria congelada mesmo estando correta.
                    var largura = Math.min(100, Math.max(3, pct)).toFixed(2) + '%';

                    // A troca de marco reinicia a barra (100% → 3%). Sem cortar a transição, ela
                    // ANIMA para trás por 1s, e voltar enchendo lê como defeito.
                    if (parseFloat(largura) < parseFloat(barra.style.width || '0') - 5) {
                        barra.style.transitionDuration = '0s';
                        barra.style.width = largura;
                        void barra.offsetWidth; // força o reflow antes de devolver a transição
                        barra.style.transitionDuration = '';
                    } else {
                        barra.style.width = largura;
                    }

                    var trilho = barra.parentElement;
                    if (trilho && trilho.hasAttribute('role')) {
                        trilho.setAttribute('aria-valuenow', String(Math.round(parseFloat(largura))));
                    }
                }
            });
        }

        tick();
        setInterval(tick, 1000);
    })();
    </script>
@endonce
