{{-- Inbox de WhatsApp — chat ao vivo. Lista + thread, tempo real via SSE (não WebSocket).
     Ver docs/plataforma/whatsapp.md --}}
@php
    $corStatus = [
        'aberta' => '#0b1f3a',
        'aguardando' => '#b45309',
        'resolvida' => '#15803d',
    ];
    $rotuloStatus = [
        'aberta' => 'Aberta',
        'aguardando' => 'Aguardando',
        'resolvida' => 'Resolvida',
    ];

    $iniciais = function (?string $nome, string $telefone) {
        $nome = trim((string) $nome);
        if ($nome === '') {
            return mb_strtoupper(mb_substr($telefone, -2));
        }
        $partes = array_values(array_filter(preg_split('/\s+/', $nome) ?: []));
        $ultima = count($partes) > 1 ? end($partes) : '';
        return mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).mb_substr((string) $ultima, 0, 1));
    };

    // "Aguardando você" em vez de "Sem dono": a aba existe pra alguém ASSUMIR a conversa, e o
    // rótulo antigo descrevia o estado do registro, não o que se espera de quem lê.
    $abas = [
        'todas' => 'Abertas',
        'minhas' => 'Minhas',
        'sem_dono' => 'Aguardando você',
        'resolvidas' => 'Resolvidas',
    ];
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">WhatsApp</h1>
            <p class="text-sm text-gray-500 mt-0.5">Chat ao vivo — suporte e comercial num inbox só.</p>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'whatsapp'])

        {{-- Aviso de vínculo divergente: `WhatsappController::rascunhoDeLead()` acha a conversa por
             telefone mas ela já pertence a OUTRO lead — a thread abre mesmo assim (1 número, 1
             thread), mas quem clicou precisa saber que caiu na ficha de outra pessoa. --}}
        @if(session('aviso'))
            <div class="mb-4 rounded border p-3 text-sm" style="border-color:var(--ui-tint-amber-border); background-color:var(--ui-tint-amber-bg); color:var(--ui-tint-amber-text)" role="alert">
                {{ session('aviso') }}
            </div>
        @endif

        <div id="wa-app"
             data-stream-url="{{ route('app.whatsapp.stream') }}"
             data-lista-url="{{ route('app.whatsapp.lista') }}"
             data-mensagens-url="{{ route('app.whatsapp.mensagens', ['conversa' => '__ID__']) }}"
             data-perfil-url="{{ route('app.whatsapp.perfil', ['conversa' => '__ID__']) }}"
             data-ficha-url="{{ route('app.whatsapp.ficha', ['conversa' => '__ID__']) }}"
             data-enviar-url="{{ route('app.whatsapp.enviar', ['conversa' => '__ID__']) }}"
             data-contatos-url="{{ route('app.whatsapp.contatos') }}"
             data-iniciar-url="{{ route('app.whatsapp.iniciar') }}"
             data-conversa-atual="{{ $conversaSelecionada?->id }}"
             data-ator-id="{{ app(\App\Support\AccountContext::class)->actor()->id }}"
             {{-- `dvh`, não `vh`: no celular a barra de endereço aparece e some, e `100vh` conta
                  sempre a altura MAIOR — a barra de digitação ficava fora da tela justamente
                  enquanto se digitava. `dvh` acompanha o viewport de verdade. --}}
             class="flex flex-col lg:flex-row gap-4" style="height: calc(100dvh - 230px); min-height: 420px">

            {{-- 🔴 Três painéis, UM por vez no mobile (`data-wa-pane` em #wa-app manda).
                 Antes os três empilhavam: a lista travada em 256px cabia 2 conversas e meia, a
                 thread ficava com ~200px e a ficha não existia abaixo de 1280px. Em `lg+` nada
                 disso vale — lista e thread lado a lado, ficha em `xl+`, como sempre foi. --}}
            <aside id="wa-pane-lista"
                   class="w-full lg:w-80 shrink-0 bg-white rounded border border-gray-300 flex flex-col overflow-hidden {{ ($conversaExplicita ?? false) ? 'max-lg:hidden' : '' }}">
                <div class="p-2 border-b border-gray-200">
                    {{-- Primeira coisa da coluna: começar conversa é o que não tinha caminho
                         nenhum antes — só dava para responder quem já tinha escrito, ou abordar
                         um lead pelo botão do painel de marketing. --}}
                    <button type="button" id="wa-nova-btn"
                            class="admin-action w-full mb-2 inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded text-sm font-semibold text-white hover:opacity-90"
                            style="background-color:#15803d">
                        <span aria-hidden="true">+</span> Nova conversa
                    </button>
                    {{-- No mobile os chips viram faixa que rola de lado em vez de quebrar em
                         várias linhas: cada linha a menos é uma conversa a mais visível, e a
                         coluna é a tela inteira ali. Em `lg+` volta a quebrar, que é o certo numa
                         coluna de 320px. --}}
                    <div class="flex gap-1 mb-2 overflow-x-auto lg:flex-wrap lg:overflow-x-visible">
                        @foreach($abas as $chave => $rotulo)
                            @php($ativa = $filtro === $chave)
                            <button type="button" data-wa-filtro="{{ $chave }}"
                                    class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-sm font-semibold border {{ $ativa ? 'text-white border-transparent' : 'bg-white border-gray-300 text-gray-600 hover:border-gray-400' }}"
                                    @if($ativa) style="background-color:#0b1f3a" @endif>
                                {{ $rotulo }}
                                {{-- Contador: zero fica invisível (não some do DOM) pro JS poder
                                     reexibi-lo quando a conversa chegar, sem remontar o chip. --}}
                                <span data-wa-contagem="{{ $chave }}"
                                      class="inline-flex items-center justify-center min-w-[18px] px-1 rounded-full text-sm font-bold {{ $ativa ? 'bg-white' : 'bg-gray-100' }} {{ ($contagens[$chave] ?? 0) > 0 ? '' : 'invisible' }}"
                                      style="{{ $ativa ? 'color:#0b1f3a' : 'color:#6b7280' }}">{{ $contagens[$chave] ?? 0 }}</span>
                            </button>
                        @endforeach
                    </div>
                    <input type="text" id="wa-busca" value="{{ $q }}" placeholder="Nome ou telefone…"
                           class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5">
                </div>
                <ul id="wa-lista" class="overflow-y-auto flex-1 divide-y divide-gray-100">
                    @include('autenticado.whatsapp.partials.lista', ['conversas' => $conversas, 'conversaSelecionada' => $conversaSelecionada])
                </ul>
            </aside>

            {{-- Thread --}}
            <section id="wa-pane-thread"
                     class="flex-1 min-h-0 bg-white rounded border border-gray-300 flex flex-col overflow-hidden min-w-0 {{ ($conversaExplicita ?? false) ? '' : 'max-lg:hidden' }}">
                {{-- flex-col + h-full + min-h-0: sem isto o #wa-thread vira bloco de altura
                     automática e QUEBRA a cadeia de flex da <section> — o `flex-1` do
                     #wa-mensagens deixa de valer e a barra de digitação passa a flutuar logo
                     abaixo da última mensagem, em altura diferente a cada conversa. --}}
                <div id="wa-thread" class="flex-1 min-h-0 flex flex-col">
                    {{-- Rascunho de abordagem (`?lead=`) tem precedência: enquanto ele está
                         aberto, a thread pertence ao lead que ainda não tem conversa, nunca à
                         seleção normal. O estado vazio já existe dentro de `partials.thread`
                         (`@if(! $conversa)`), então não é duplicado aqui. --}}
                    @if(($rascunho ?? null) !== null)
                        @include('autenticado.whatsapp.partials.thread-rascunho', ['rascunho' => $rascunho])
                    @else
                        @include('autenticado.whatsapp.partials.thread', ['conversa' => $conversaSelecionada, 'mensagens' => $mensagens])
                    @endif
                </div>
            </section>

            {{-- Ficha do lead. Some abaixo de 1280px: o inbox já é lista + thread, e uma terceira
                 coluna ali espremeria as duas que fazem o trabalho. Quem precisa da ficha inteira
                 numa tela estreita abre /app/marketing/ficha/{id}.

                 🔴 Sempre no DOM, com id ESTÁVEL — trocar de conversa é AJAX puro
                 (`abrirConversa()` só troca `#wa-mensagens` e o cabeçalho); se este `<aside>`
                 nascesse condicionado a `$painelLead` e só no full load, ele ficaria com o card do
                 lead da conversa ANTERIOR ao trocar de thread, e o formulário (`action` assado no
                 servidor com o id daquele lead) gravaria o contato na pessoa errada. `whatsapp.js`
                 (`atualizarPainelLead`) repõe o conteúdo a cada troca — aqui só o estado inicial.
                 `style` inline no `display`, não classe: o `xl:block` do Tailwind venceria um
                 `hidden` de classe/atributo, e o card vazio apareceria como coluna cinza. --}}
            {{-- `max-lg:hidden lg:hidden xl:block` em vez do `hidden xl:block` de antes: o `hidden`
                 cru fechava a ficha em TODA largura abaixo de 1280px, e no celular não havia
                 caminho nenhum para ela — a atualização de situação, que é o ponto da feature,
                 não existia onde mais se atende WhatsApp. Agora o mobile a abre como 3º painel
                 (o JS tira o `max-lg:hidden`), a faixa entre lg e xl segue fechada como sempre, e
                 o xl+ continua com a coluna fixa. --}}
            <aside id="wa-painel-lead"
                   class="max-lg:hidden lg:hidden xl:block w-80 shrink-0 border-l border-gray-200 overflow-y-auto p-3 bg-gray-50 max-lg:w-full max-lg:border-l-0 max-lg:rounded max-lg:border"
                   style="{{ ($painelLead ?? null) === null ? 'display:none' : '' }}">
                @if(($painelLead ?? null) !== null)
                    @include('autenticado.whatsapp.partials.painel-lead', ['painelLead' => $painelLead, 'conversa' => $conversaSelecionada])
                @endif
            </aside>
        </div>

        {{-- Respostas rápidas — dados pro JS montar o dropdown na composição.
             🔴 `<script type="application/json">` e NÃO `<template>`: o parser move o conteúdo de
             um template para `.content` (um DocumentFragment), então o elemento fica sem filhos e
             `textContent` volta VAZIO — o JSON.parse caía no `[]` do catch e o dropdown nascia sem
             nenhuma opção, com os 5 registros intactos no banco. O `spa.js` deixa script de tipo
             não-JS intacto (data-island), que é o mesmo padrão do cockpit. --}}
        <script type="application/json" id="wa-respostas-rapidas-data">@json($respostasRapidas->map(fn ($r) => ['atalho' => $r->atalho, 'corpo' => $r->corpo]))</script>

        {{-- Modal de perfil — fora do #wa-thread de propósito: a troca de conversa só reescreve
             o texto do cabeçalho via JS (nunca o HTML do #wa-thread), então o modal precisa
             sobreviver a isso pra não ser recriado (e perder listener) a cada clique na lista. --}}
        <x-modal-painel id="wa-modal-perfil" titulo="Perfil do contato" largura="30rem">
            <div class="flex flex-col items-center gap-3 text-center">
                <div class="w-20 h-20 rounded-full overflow-hidden bg-gray-200 flex items-center justify-center shrink-0">
                    <img id="wa-perfil-foto" src="" alt="" class="w-full h-full object-cover hidden">
                </div>
                <div class="min-w-0">
                    <p id="wa-perfil-nome" class="font-bold text-gray-900">Carregando…</p>
                    <p id="wa-perfil-telefone" class="text-sm text-gray-500 mt-0.5"></p>
                </div>
                <span id="wa-perfil-badge-empresa" class="hidden text-sm font-semibold px-2 py-0.5 rounded-full text-white" style="background-color:#0b1f3a">
                    Conta comercial
                </span>
                <p id="wa-perfil-status" class="hidden text-sm text-gray-600 italic border-t border-gray-100 pt-2 w-full"></p>

                {{-- Perfil comercial: o que o app do WhatsApp mostra de um número desconhecido
                     que é conta comercial. Linha some sozinha quando o campo não vem. --}}
                <dl id="wa-perfil-comercial" class="hidden w-full text-left text-sm border-t border-gray-100 pt-2 space-y-1.5">
                    <div id="wa-perfil-categoria-linha" class="hidden">
                        <dt class="text-gray-500">Categoria</dt>
                        <dd id="wa-perfil-categoria" class="text-gray-900"></dd>
                    </div>
                    <div id="wa-perfil-descricao-linha" class="hidden">
                        <dt class="text-gray-500">Descrição</dt>
                        <dd id="wa-perfil-descricao" class="text-gray-900 whitespace-pre-wrap break-words"></dd>
                    </div>
                    <div id="wa-perfil-endereco-linha" class="hidden">
                        <dt class="text-gray-500">Endereço</dt>
                        <dd id="wa-perfil-endereco" class="text-gray-900 break-words"></dd>
                    </div>
                    <div id="wa-perfil-site-linha" class="hidden">
                        <dt class="text-gray-500">Site</dt>
                        <dd><a id="wa-perfil-site" href="#" target="_blank" rel="noopener" class="break-all" style="color:#0b1f3a"></a></dd>
                    </div>
                    <div id="wa-perfil-email-linha" class="hidden">
                        <dt class="text-gray-500">E-mail</dt>
                        <dd><a id="wa-perfil-email" href="#" class="break-all" style="color:#0b1f3a"></a></dd>
                    </div>
                    <div id="wa-perfil-horarios-linha" class="hidden">
                        <dt class="text-gray-500">Horário</dt>
                        <dd id="wa-perfil-horarios" class="text-gray-900"></dd>
                    </div>
                </dl>
                {{-- O erro mora DENTRO do modal: o `erroInline` escreve em #wa-mensagens, que
                     fica ATRÁS do overlay — falha de rede virava "modal vazio" sem pista. --}}
                <p id="wa-perfil-erro" class="hidden text-sm w-full" style="color:#b91c1c"></p>
                <a id="wa-perfil-link-cadastro" href="#" target="_blank" rel="noopener"
                   class="hidden text-sm font-semibold px-3 py-1.5 rounded border border-gray-300 text-gray-700 hover:bg-gray-50 mt-1">
                    Ver cadastro
                </a>

                {{-- Ficha escrita à mão. É a única identificação possível de um contato `@lid`
                     puro (sem nome, sem foto e sem gêmeo na agenda): o número aparece no app do
                     aparelho e só um humano pode trazê-lo pra cá. --}}
                <div class="w-full text-left border-t border-gray-200 pt-3 mt-1 space-y-2.5">
                    <p class="text-sm font-bold text-gray-900">Ficha interna</p>
                    <div>
                        <label for="wa-ficha-apelido" class="block text-sm text-gray-500 mb-1">Apelido</label>
                        <input type="text" id="wa-ficha-apelido" maxlength="120" placeholder="Como você chama este contato"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5">
                    </div>
                    <div>
                        <label for="wa-ficha-telefone" class="block text-sm text-gray-500 mb-1">Telefone</label>
                        <input type="tel" id="wa-ficha-telefone" maxlength="20" placeholder="(11) 91234-5678"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5">
                        <p id="wa-ficha-telefone-dica" class="hidden text-sm text-gray-500 mt-1">
                            O WhatsApp esconde o número deste contato. Abra a conversa no aparelho e anote aqui — o cadastro é vinculado sozinho.
                        </p>
                    </div>
                    <div>
                        <label for="wa-ficha-notas" class="block text-sm text-gray-500 mb-1">Notas</label>
                        <textarea id="wa-ficha-notas" rows="3" maxlength="5000" placeholder="O que precisa lembrar sobre este contato"
                                  class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5 resize-y"></textarea>
                    </div>
                    <p id="wa-ficha-aviso" class="hidden text-sm"></p>
                </div>
            </div>

            <x-slot:rodape>
                <div class="flex items-center gap-2">
                    <x-botao-modal id="wa-ficha-salvar">Salvar ficha</x-botao-modal>
                    <x-botao-modal variante="saida" id="wa-ficha-fechar">Fechar</x-botao-modal>
                </div>
            </x-slot:rodape>
        </x-modal-painel>

        {{-- Nova conversa: achar a pessoa e mandar a primeira mensagem sem sair da aba.

             A busca cobre três fontes (conversa já existente, agenda do aparelho e base de
             leads/clientes/participantes) — ver `BuscaContatosService`. Quem não está em nenhuma
             delas entra pelo campo de número, que é o caso do lead que acabou de passar o
             contato por telefone. --}}
        <x-modal-painel id="wa-modal-nova" titulo="Nova conversa" largura="32rem">
            <div class="space-y-3">
                <div>
                    <label for="wa-nova-busca" class="block text-sm text-gray-500 mb-1">Procurar contato</label>
                    <input type="text" id="wa-nova-busca" autocomplete="off" placeholder="Nome, empresa ou telefone"
                           class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5">
                    {{-- Some quando não há o que mostrar em vez de virar caixa vazia com borda:
                         o modal já nasce com três campos e um bloco morto empurra o botão de
                         enviar para fora da dobra no celular. --}}
                    <ul id="wa-nova-resultados" class="hidden mt-1 max-h-56 overflow-y-auto border border-gray-200 rounded divide-y divide-gray-100"></ul>
                    <p id="wa-nova-vazio" class="hidden text-sm text-gray-500 mt-1">
                        Ninguém com esse nome. Digite o número abaixo para falar com quem ainda não está na sua lista.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="wa-nova-telefone" class="block text-sm text-gray-500 mb-1">Telefone</label>
                        <input type="tel" id="wa-nova-telefone" maxlength="20" placeholder="(11) 91234-5678"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5">
                    </div>
                    <div>
                        <label for="wa-nova-apelido" class="block text-sm text-gray-500 mb-1">Nome (opcional)</label>
                        <input type="text" id="wa-nova-apelido" maxlength="120" placeholder="Como você chama esta pessoa"
                               class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5">
                    </div>
                </div>

                <div>
                    <label for="wa-nova-corpo" class="block text-sm text-gray-500 mb-1">Primeira mensagem</label>
                    <textarea id="wa-nova-corpo" rows="4" maxlength="4096" placeholder="Escreva a mensagem de boas-vindas"
                              class="w-full text-sm border border-gray-300 rounded px-2.5 py-1.5 resize-y"></textarea>
                </div>

                <p class="text-sm text-gray-500">
                    Sai pelo número da OficialData. O nome fica guardado aqui no painel — a agenda do celular não muda.
                </p>
                <p id="wa-nova-erro" class="hidden text-sm" style="color:#b91c1c"></p>
            </div>

            <x-slot:rodape>
                <div class="flex items-center gap-2">
                    <x-botao-modal id="wa-nova-enviar">Enviar e abrir conversa</x-botao-modal>
                    <x-botao-modal variante="saida" id="wa-nova-fechar">Cancelar</x-botao-modal>
                </div>
            </x-slot:rodape>
        </x-modal-painel>
    </div>
</div>

<script src="{{ asset('js/whatsapp.js') }}?v={{ @filemtime(public_path('js/whatsapp.js')) ?: time() }}" defer></script>
