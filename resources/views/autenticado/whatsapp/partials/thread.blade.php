@if(! $conversa)
    <div class="h-full flex items-center justify-center text-sm text-gray-500">
        Nenhuma conversa selecionada.
    </div>
@else
    @php
        $nome = $conversa->rotulo();
    @endphp
    <div class="border-b border-gray-200 px-4 py-3 flex items-center justify-between gap-3">
        {{-- Só no mobile: lá os três painéis se revezam, e sem isto não há volta para a lista.
             Em `lg+` a lista está do lado, então o botão seria ruído. --}}
        <button type="button" data-wa-voltar="lista" title="Voltar às conversas"
                class="lg:hidden shrink-0 text-sm font-semibold px-2 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">
            &larr;
        </button>
        <button type="button" id="wa-thread-perfil-btn" title="Ver detalhes do perfil"
                class="min-w-0 flex-1 text-left bg-transparent border-0 p-0 cursor-pointer hover:opacity-75">
            <p id="wa-thread-nome" class="font-bold text-gray-900 truncate">{{ $nome }}</p>
            <p id="wa-thread-telefone" class="text-sm text-gray-500">
                {{ $conversa->telefone_e164 ? \App\Support\TelefoneBr::formatar($conversa->telefone_e164) : 'Sem telefone — contato com privacidade @lid ativada' }}
            </p>
        </button>
        {{-- A ficha é coluna fixa em `xl+`; no mobile ela é o 3º painel e precisa de porta. Só
             aparece quando a conversa tem lead vinculado — senão o botão abriria painel vazio. --}}
        @if($conversa->lead_user_id)
            <button type="button" data-wa-ir="ficha"
                    class="lg:hidden shrink-0 text-sm font-semibold px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">
                Ficha
            </button>
        @endif
        @php($cadastro = $conversa->cadastroVisivelPara(auth()->id()))
        @if($cadastro)
            <a href="{{ $cadastro['url'] }}" target="_blank" rel="noopener"
               class="shrink-0 text-sm font-semibold px-2.5 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50">
                Ver cadastro
            </a>
        @endif
    </div>

    {{-- min-h-0 é o que faz o flex-1 ROLAR em vez de crescer — sem ele o flexbox recusa
         encolher abaixo do conteúdo e o rodapé de resposta é empurrado pra fora do card conforme
         a conversa cresce. --}}
    <div id="wa-mensagens" class="flex-1 min-h-0 overflow-y-auto p-4 space-y-2" data-conversa-id="{{ $conversa->id }}">
        @foreach($mensagens as $m)
            @include('autenticado.whatsapp.partials.bolha', ['m' => $m])
        @endforeach
    </div>

    {{-- shrink-0: nunca comprime, fica colado na base do card (é o último filho do flex-col). --}}
    <form id="wa-form-enviar" class="shrink-0 border-t border-gray-200 bg-gray-50 p-3">
        <div class="flex items-center gap-1.5 mb-1.5">
            <select id="wa-respostas-rapidas" class="text-sm border border-gray-300 rounded px-2 py-1 bg-white">
                <option value="">Resposta rápida…</option>
            </select>
            {{-- O <input type="file"> cru é feio e não estiliza; o <label> é o alvo de clique
                 acessível dele, então o input fica escondido por `sr-only` (não `display:none`,
                 que o tiraria da ordem de foco do teclado). --}}
            <label for="wa-arquivo" title="Anexar imagem, áudio ou documento"
                   class="text-sm font-semibold px-2 py-1 rounded border border-gray-300 bg-white text-gray-700 cursor-pointer hover:bg-gray-50">
                📎 Anexar
            </label>
            <input type="file" id="wa-arquivo" class="sr-only">
        </div>
        {{-- Nome do anexo escolhido; clicar remove. Nasce `hidden` e o JS liga/desliga. --}}
        <button type="button" id="wa-anexo-chip" hidden
                class="block w-full text-left text-sm mb-1.5 px-2 py-1 rounded border border-gray-300 bg-white text-gray-700 cursor-pointer truncate"></button>
        {{-- Sem `items-end`: o padrão do flex (stretch) é o que dá ao botão a MESMA altura do
             textarea. Com o botão fora desta linha ele só encostava a base na caixa, e a altura
             sobrava. O select fica em linha própria, acima, pra não entrar nesse alinhamento. --}}
        <div class="flex gap-2">
            <textarea id="wa-texto" rows="2" placeholder="Escreva uma mensagem…"
                      class="flex-1 min-w-0 text-sm border border-gray-300 rounded px-2.5 py-2 resize-none bg-white"></textarea>
            <button type="submit" class="shrink-0 text-sm font-bold px-4 rounded text-white hover:opacity-90" style="background-color:#15803d">
                Enviar
            </button>
        </div>
    </form>
@endif
