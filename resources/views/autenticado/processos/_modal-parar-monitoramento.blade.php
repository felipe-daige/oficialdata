{{-- Modal: parar de monitorar um processo.

     Substitui o `confirm()` nativo, que tinha três defeitos num produto de PRAZO:

     1. não dizia QUAL processo — numa listagem de 25 linhas, "este processo" é indistinguível
        entre a linha certa e a de cima, e o erro só aparece semanas depois, como silêncio;
     2. não dizia o que se perde — "o histórico continua disponível" responde o medo errado; quem
        para um monitoramento arrisca é a movimentação FUTURA, não a passada;
     3. não dizia o que acontece com o dinheiro — o ciclo já pago, e a faixa de volume que pode
        encarecer os OUTROS processos da carteira ao perder uma unidade.

     Todo o conteúdo é preenchido pelo `processos.js` a partir de
     `GET /app/processos/{id}/desmonitorar/previa` (leitura de banco, sem custo). Por isso o
     partial não exige variável nenhuma — é incluído pelo painel, pelo acervo e pelo detalhe.

     Chrome do componente canônico; o `id` do X é o que o `processos.js` já liga, e o clique no
     fundo fica desligado de propósito — sair sem responder, numa decisão que desliga a detecção de
     prazo, é a saída ambígua entre "cancelei" e "cliquei fora sem querer". --}}
<x-modal-painel id="modal-parar-monitoramento"
                titulo="Parar de monitorar"
                subtitulo="O que para de acontecer, e o que continua na sua conta."
                largura="32rem"
                fechar-id="btn-fechar-parar"
                :esc-externo="true"
                :fundo="false">

        <div class="space-y-3">
            {{-- Identidade primeiro, e em mono: é a única coisa que o usuário confere antes de
                 desligar. O número vem do servidor, não do texto da linha clicada. --}}
            <div class="border border-gray-200 rounded px-3 py-2 bg-gray-50">
                <p class="font-mono text-sm font-bold text-gray-900 break-all" id="parar-numero">…</p>
                <p class="text-[11px] text-gray-600 mt-0.5" id="parar-classe"></p>
            </div>

            {{-- O que PARA. Âmbar porque é o risco real da decisão, e dito com o verbo do produto:
                 prazo que ninguém detecta é revelia. --}}
            <div class="rounded px-3 py-2 text-[11px] leading-relaxed"
                 style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                <p class="font-semibold uppercase tracking-wide text-[10px]">A partir de agora, para de acontecer</p>
                <p class="mt-1">
                    Não consultamos mais este processo no tribunal. Movimentação nova &mdash;
                    inclusive a que <strong>abre prazo</strong> &mdash; deixa de ser detectada e
                    não gera aviso por e-mail nem alerta na tela.
                </p>
            </div>

            {{-- O que FICA. Cinza, e com o número real de movimentações: a frase genérica "o
                 histórico continua disponível" não prova nada; "as 47 movimentações já coletadas"
                 prova. --}}
            <div class="rounded px-3 py-2 text-[11px] leading-relaxed border border-gray-200 text-gray-600">
                <p class="font-semibold uppercase tracking-wide text-[10px] text-gray-400">Continua na sua conta</p>
                <p class="mt-1" id="parar-fica"></p>
            </div>

            {{-- Faixa de volume: só aparece quando o preço dos OUTROS processos sobe. Descobrir
                 isso na fatura seria a pior forma de descobrir. --}}
            <div id="parar-faixa" class="hidden rounded px-3 py-2 text-[11px] leading-relaxed"
                 style="background-color: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text)">
                {{-- Rótulo estático como nos outros dois blocos: sem ele o parágrafo de preço fica
                     solto no meio do modal, sem dizer de que assunto é. --}}
                <p class="font-semibold uppercase tracking-wide text-[10px]">Encarece os outros processos</p>
                <p class="mt-1" id="parar-faixa-texto"></p>
            </div>

            {{-- Vigilância da parte é OUTRA assinatura, com outra cobrança: sem esta linha, quem
                 para o último processo de um cliente sai achando que zerou a conta dele. --}}
            <p id="parar-vigilancia" class="hidden text-[11px] text-gray-500 leading-relaxed"></p>
        </div>

    <x-slot:rodape>
        {{-- Zona de compromisso: o que acontece com o dinheiro fica colado nos botões, como nos
             demais modais desta tela. --}}
        <p class="text-[11px] text-gray-600 leading-relaxed" id="parar-cobranca"></p>

        {{-- O botão seguro é o SÓLIDO, e é ele que ocupa a linha. Num produto de prazo, o clique
             que continua protegendo o usuário é o que deve receber o peso visual; parar é ação de
             saída, com o âmbar de atenção do design system (nunca classe Tailwind de cor no
             fundo). --}}
        <div class="flex items-center gap-2 mt-3">
            <button type="button" id="btn-confirmar-parar"
                    class="shrink-0 inline-flex items-center justify-center rounded bg-white text-sm font-medium px-4 disabled:opacity-40 disabled:cursor-not-allowed"
                    style="border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); min-height: 2.75rem">
                Parar de monitorar
            </button>
            <button type="button" id="btn-cancelar-parar"
                    class="flex-1 inline-flex items-center justify-center rounded text-white text-sm font-semibold px-4 transition-opacity hover:opacity-90"
                    style="background-color: var(--ui-action); min-height: 2.75rem">
                Manter monitorado
            </button>
        </div>
    </x-slot:rodape>
</x-modal-painel>
