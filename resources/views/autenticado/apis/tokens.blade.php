@php
    /**
     * Credenciais da API pública. O texto do token aparece UMA vez, aqui, logo depois de emitir.
     *
     * Nada de contrato mora nesta view: a lista de escopos vem do `EscoposApi`, que deriva do
     * `CatalogoApisProprias`. Ver docs/plataforma/api/padrao-de-implementacao.md §1.1.
     */
    use App\Support\DataBr;
    use App\Support\HoraBr;

    $tokens = $tokens ?? collect();
    $escopos = $escopos ?? [];
    $tokenNovo = $tokenNovo ?? null;
    $maximo = $maximo ?? 20;
    $validadeMaximaDias = $validadeMaximaDias ?? 365;
    $webhookUrl = $webhookUrl ?? '';
    $webhookTemSegredo = $webhookTemSegredo ?? false;
    $webhookSegredoNovo = $webhookSegredoNovo ?? null;
    $consumo = $consumo ?? ['consultas' => 0, 'gasto_bruto' => 0.0, 'estornado' => 0.0,
        'gasto_liquido' => 0.0, 'por_api' => [], 'recentes' => [], 'dias' => 30, 'tem_uso' => false];
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');

    // Regra dura do design system: cor de fundo de selo é hex inline. Tailwind v4 compila
    // classe de cor para `oklch()` e ela não renderiza em todo browser.
    $seloEstado = [
        'disponivel' => ['Disponível', '#065f46', '#d1fae5'],
        'beta' => ['Beta', '#92400e', '#fef3c7'],
        'em-construcao' => ['Em construção', '#374151', '#f3f4f6'],
    ];

    /*
     * O catálogo se parte em DOIS porque as duas metades pedem coisas diferentes do leitor: as
     * disponíveis ele ESCOLHE, as em construção ele só quer saber que existem. Enquanto as 16
     * dividiam a mesma grade, as 3 que dá para marcar ficavam perdidas entre 13 caixas cinzas
     * desabilitadas — a tela parecia um formulário quebrado.
     *
     * Nenhuma some: as em construção continuam listadas (é o card que anuncia o que vem), só que
     * recolhidas e sem checkbox — controle que não pode ser acionado é ruído, não informação.
     */
    $escoposDisponiveis = array_filter($escopos, fn ($m) => (bool) ($m['disponivel'] ?? false));
    $escoposEmBreve = array_filter($escopos, fn ($m) => ! ($m['disponivel'] ?? false));

    // Slug → nome de gente, para a tabela de tokens ativos. O slug é o que o integrador escreve no
    // código dele, mas quem lê a linha quer saber QUAL API o token abre.
    $nomePorSlug = [];
    foreach ($escopos as $meta) {
        $nomePorSlug[$meta['slug']] = $meta['nome'];
    }

    $marcados = (array) old('escopos', []);

    // O controller normaliza a validade para ISO antes de validar, então o `old()` de uma
    // submissão recusada volta como `2027-01-31`. `DataBr::formatar` devolve `31/01/2027`, que é o
    // que o campo mascarado espera — sem isto o usuário reencontrava a própria data em formato
    // estrangeiro, no campo que existe justamente para não ter formato estrangeiro.
    $validadeAntiga = DataBr::formatar((string) old('expira_em', '')) ?? '';
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura CHEIA, como as telas irmãs da família (equipe, privacidade, saldo). O `max-w-5xl`
         daqui era herança de quando a tela era só um formulário solto em `/app/apis/tokens`; como
         aba de "Minha conta" ela precisa medir o mesmo que as vizinhas, senão a faixa de abas
         muda de largura ao trocar de aba. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-5 sm:py-8">

        {{--
            Faixa de abas da família "Minha conta". A tela mora fora do prefixo `/app/perfil` de
            propósito (o endereço já existia e pode estar em favorito de integrador) — a aba é
            navegação, não rota.
        --}}
        <x-abas-pagina class="mb-5" familia="conta" atual="api"
            descricao="Credenciais, webhook e o que a sua integração consumiu." />

        <p class="text-xs text-gray-500 -mt-3 mb-4">
            O token pertence à <span class="font-semibold">conta</span>, não a você: se você sair da empresa,
            a integração continua de pé. Veja o catálogo e a documentação em
            <a href="{{ route('app.apis.index') }}" data-link class="underline" style="color:var(--ui-action)">APIs</a>.
        </p>

        @if (session('status'))
            <div class="border rounded p-3 mb-4" style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border);">
                <p class="text-sm" style="color: var(--ui-tint-green-text);">{{ session('status') }}</p>
            </div>
        @endif

        @if ($errors->any())
            <div class="border rounded p-3 mb-4" style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border);">
                <ul class="text-sm space-y-1" style="color: var(--ui-tint-red-text);">
                    @foreach ($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{--
            O token em claro, uma vez só. Depois desta tela ele não existe em lugar nenhum do
            nosso lado — o banco guarda o SHA-256, e é isso que torna um dump insuficiente
            para autenticar.

            Nasce OCULTO ({@see components/segredo-revelavel}) porque esta tela é aberta em
            compartilhamento de tela e em gravação de suporte. Copiar não exige revelar.
        --}}
        @if ($tokenNovo)
            <div class="border rounded mb-4 sm:mb-6 overflow-hidden" style="border-color: var(--ui-tint-action-border);">
                <div class="px-3 sm:px-4 py-2.5 flex items-center gap-2" style="background-color: var(--ui-tint-action-bg);">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                         class="w-4 h-4 shrink-0" style="color:var(--ui-tint-action-text)" aria-hidden="true">
                        <path d="m4.5 12.5 5 5 10-11"/>
                    </svg>
                    <span class="text-[11px] font-bold uppercase tracking-widest" style="color: var(--ui-tint-action-text);">Token criado</span>
                    <span class="text-xs font-mono truncate" style="color: var(--ui-tint-action-text);">{{ $tokenNovo['nome'] }}</span>
                </div>

                <div class="p-3 sm:p-4" style="background-color: var(--ui-tint-action-bg);">
                    <p class="text-xs" style="color: var(--ui-tint-action-text);">
                        Esta é a única vez que ele aparece. Guardamos só o hash — se você perder, não temos como
                        recuperar: emita outro e revogue este.
                    </p>

                    <div class="mt-2">
                        <x-segredo-revelavel id="token-novo" :valor="$tokenNovo['texto']" rotulo="Token da API" />
                    </div>

                    {{--
                        Uma linha de segredo só. A segunda — o cabeçalho já montado — foi tentada e
                        removida: duas caixas de bolinhas idênticas, com dois botões "Copiar" iguais,
                        fazem o integrador parar para descobrir qual é qual bem no momento em que o
                        segredo tem prazo de tela. O cabeçalho continua escrito aqui, como texto.
                    --}}
                    <p class="text-xs mt-3" style="color: var(--ui-tint-action-text);">
                        Mande em <code class="font-mono">Authorization: Bearer &lt;token&gt;</code>.
                        Nunca na URL — ela fica no log do proxy e no <code class="font-mono">Referer</code>.
                    </p>
                </div>
            </div>
        @endif

        {{--
            Emitir e a coluna de apoio lado a lado a partir de `xl`: são os dois passos de LIGAR uma
            integração (credencial, e depois o retorno e a primeira chamada).

            `items-start` porque as colunas têm alturas muito diferentes — sem ele o card curto
            estica até a altura do longo e sobra um vazio branco dentro da borda.
        --}}
        <div class="xl:grid xl:grid-cols-3 gap-4 sm:gap-6 xl:items-start">

            <div class="xl:col-span-2">
                {{-- Emitir --}}
                <div class="bg-white border border-gray-300 rounded overflow-hidden mb-4 sm:mb-6">
                    <div class="bg-gray-50 px-3 sm:px-4 py-2.5 border-b border-gray-200 flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Emitir token</h2>
                            <p class="text-xs text-gray-600 mt-0.5">
                                Escolha só as APIs que esta integração vai chamar. Token não tem opção de "acesso a tudo".
                            </p>
                        </div>
                        <span class="text-[10px] font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded whitespace-nowrap shrink-0">
                            {{ $tokens->count() }}/{{ $maximo }}
                        </span>
                    </div>

                    <form method="POST" action="{{ route('app.apis.tokens.store') }}" class="p-3 sm:p-4 space-y-5">
                        @csrf

                        <div class="grid sm:grid-cols-2 gap-4">
                            <div>
                                <label for="nome" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Nome</label>
                                <input type="text" name="nome" id="nome" maxlength="60" required
                                       value="{{ old('nome') }}" placeholder="ERP do escritório"
                                       class="w-full text-sm border border-gray-300 rounded px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <p class="text-[11px] text-gray-500 mt-1">É por ele que você vai saber qual revogar.</p>
                            </div>

                            {{--
                                🔴 O campo NÃO é `<input type="date">`, e não é preferência de gosto:
                                o Chrome monta o `dd/mm/aaaa` do date picker pela língua do NAVEGADOR
                                e ignora o `lang="pt-BR"` do documento — medido em 2026-08-31, tanto
                                no `<html>` quanto no próprio input. Num navegador em inglês o campo
                                pedia `mm/dd/yyyy` a um brasileiro: quem digitasse 03/09 pedindo 3 de
                                setembro emitia um token que morre em 9 de março.

                                Texto com máscara sempre diz `DD/MM/AAAA`, em qualquer navegador, e o
                                servidor lê pelo `DataBr::parse` (que também aceita ISO, então nada
                                que já funcionava parou).
                            --}}
                            <div>
                                <label for="expira_em" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">
                                    Validade <span class="normal-case font-normal text-gray-400">(recomendado)</span>
                                </label>

                                <input type="text" name="expira_em" id="expira_em" inputmode="numeric" maxlength="10"
                                       autocomplete="off" value="{{ $validadeAntiga }}" placeholder="DD/MM/AAAA"
                                       data-validade-campo data-validade-maxima="{{ $validadeMaximaDias }}"
                                       class="w-full text-sm border border-gray-300 rounded px-3 py-2 font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">

                                {{-- Os atalhos ficam ABAIXO do campo: eles PREENCHEM o campo, e
                                     controle que escreve em cima do outro tem de vir depois dele —
                                     acima, liam como se fossem uma segunda pergunta antes da data. --}}
                                <div class="flex flex-wrap gap-1 mt-1.5" data-validade-atalhos>
                                    @foreach ([30 => '30 dias', 90 => '90 dias', 365 => '1 ano', 0 => 'Sem prazo'] as $dias => $rotulo)
                                        <button type="button" data-validade-dias="{{ $dias }}"
                                                class="text-[11px] font-semibold px-2 py-1 rounded border cursor-pointer whitespace-nowrap"
                                                style="border-color:var(--ui-border); color:var(--ui-text-soft); background-color:var(--ui-surface);">{{ $rotulo }}</button>
                                    @endforeach
                                </div>

                                <p class="text-[11px] text-gray-500 mt-1.5" data-validade-eco>
                                    Token sem prazo é o que sobrevive à saída de quem o criou. Máximo:
                                    {{ $validadeMaximaDias }} dias.
                                </p>
                            </div>
                        </div>

                        <div>
                            <span class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1.5">
                                APIs que este token pode chamar
                            </span>

                            @if ($escoposDisponiveis === [])
                                <p class="text-xs text-gray-500">Nenhuma API disponível para emissão no momento.</p>
                            @else
                                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                    @foreach ($escoposDisponiveis as $chave => $meta)
                                        @php [$rotulo, $cor, $fundo] = $seloEstado[$meta['estado']] ?? ['—', '#374151', '#f3f4f6']; @endphp
                                        {{--
                                            O card inteiro é o alvo de clique e o checkbox vive
                                            escondido: o DS pede que apareça o RESULTADO da escolha
                                            (borda navy + fundo claro + selo), não o controle
                                            repetido em toda caixa. O `@supports` devolve o checkbox
                                            onde `:has()` não existir — sem ele, navegador antigo
                                            ficaria sem nenhum sinal de seleção.
                                        --}}
                                        <label class="api-escopo relative flex flex-col gap-1.5 border rounded px-3 py-2.5 cursor-pointer border-gray-200 hover:bg-gray-50">
                                            <input type="checkbox" name="escopos[]" value="{{ $chave }}"
                                                   class="api-escopo__check"
                                                   @checked(in_array($chave, $marcados, true))>

                                            <span class="api-escopo__selo" aria-hidden="true">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"
                                                     stroke="#ffffff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                                                     class="w-2.5 h-2.5"><path d="m4.5 12.5 5 5 10-11"/></svg>
                                            </span>

                                            <span class="flex items-start justify-between gap-2">
                                                <span class="text-sm font-semibold text-gray-900 leading-snug">{{ $meta['nome'] }}</span>
                                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded shrink-0"
                                                      style="color: {{ $cor }}; background-color: {{ $fundo }};">{{ $rotulo }}</span>
                                            </span>

                                            <span class="block text-[11px] font-mono text-gray-500 break-words">{{ $chave }}</span>

                                            @if ($meta['sensivel'] ?? false)
                                                <span class="block text-[10px] font-semibold" style="color:var(--ui-tint-amber-text)">
                                                    Exige <code class="font-mono">finalidade</code> em cada chamada
                                                </span>
                                            @endif
                                        </label>
                                    @endforeach
                                </div>

                                <div class="flex flex-wrap items-center gap-2 mt-2">
                                    <button type="button" data-escopos-acao="todos"
                                            class="text-[11px] font-semibold underline cursor-pointer" style="color:var(--ui-action)">Marcar todas</button>
                                    <span class="text-gray-300">·</span>
                                    <button type="button" data-escopos-acao="nenhum"
                                            class="text-[11px] font-semibold underline cursor-pointer" style="color:var(--ui-action)">Limpar</button>
                                    <span class="text-[11px] text-gray-500" data-escopos-eco></span>
                                </div>
                            @endif

                            @if ($escoposEmBreve !== [])
                                {{--
                                    As em construção ficam VISÍVEIS, e recolhidas. Sumir com elas faria
                                    o integrador achar que a fonte não existe; deixá-las abertas como 13
                                    checkboxes desabilitados afogava as que dá para marcar.
                                --}}
                                <details class="mt-3 border border-gray-200 rounded bg-gray-50">
                                    <summary class="cursor-pointer px-3 py-2 text-xs font-semibold text-gray-700 select-none">
                                        Em construção — {{ count($escoposEmBreve) }} APIs no catálogo, ainda sem endpoint
                                    </summary>
                                    <div class="px-3 pb-3 pt-1 grid gap-x-4 gap-y-1.5 sm:grid-cols-2 lg:grid-cols-3">
                                        @foreach ($escoposEmBreve as $chave => $meta)
                                            <a href="{{ route('app.apis.doc', $meta['slug']) }}" data-link
                                               class="block group">
                                                <span class="block text-xs text-gray-700 leading-snug group-hover:underline">{{ $meta['nome'] }}</span>
                                                <span class="block text-[10px] font-mono text-gray-400 break-words">{{ $chave }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                    <p class="px-3 pb-3 text-[11px] text-gray-500">
                                        Elas aparecem para você conhecer o catálogo. Quando abrirem, é só emitir um token novo —
                                        os que existem hoje não passam a alcançá-las sozinhos.
                                    </p>
                                </details>
                            @endif
                        </div>

                        <div class="flex items-center justify-between gap-3 pt-1 border-t border-gray-100">
                            <p class="text-[11px] text-gray-500 pt-3">
                                O token aparece em claro uma única vez, logo depois de emitir.
                            </p>
                            <button type="submit"
                                    class="mt-3 px-4 py-2 text-xs font-semibold text-white rounded cursor-pointer hover:opacity-90"
                                    style="background-color: var(--ui-action);">Emitir token</button>
                        </div>
                    </form>
                </div>
            </div>

            <div>
                {{--
                    Webhook de conclusão. Mora aqui, e não numa tela própria, porque é a mesma decisão que o
                    token: credencial da CONTA, só o dono mexe. §4.4 do padrão de implementação.
                --}}
                @if ($webhookSegredoNovo)
                    <div class="border rounded p-3 sm:p-4 mb-4" style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border);">
                        <p class="text-sm font-semibold" style="color: var(--ui-tint-action-text);">Segredo do webhook criado. Copie agora.</p>
                        <p class="text-xs mt-1" style="color: var(--ui-tint-action-text);">
                            Única vez que ele aparece. É com ele que você confere a assinatura do que enviamos —
                            sem isso, qualquer um que descubra a sua URL pode fingir ser nós.
                        </p>
                        <div class="mt-2">
                            <x-segredo-revelavel id="webhook-segredo-novo" :valor="$webhookSegredoNovo" rotulo="Segredo do webhook" />
                        </div>
                    </div>
                @endif

                {{--
                    Primeira chamada. `GET /v1/token` é a introspecção: diz quem é o token e o que ele
                    pode, sem cobrar e sem tocar em origem nenhuma — é o que separa "credencial errada"
                    de "consulta que falhou", e sem ele a primeira prova de que a integração está de pé
                    seria uma chamada PAGA.

                    🔴 A base sai de `Marca::urlApi()`, com `APP_URL` de reserva — o MESMO par do
                    `doc.blade.php`. Duas telas que ensinam a chamar a mesma API não podem publicar
                    endereços diferentes: o integrador testa o token aqui e monta a consulta lá.

                    O aviso anterior aqui dizia que `api.oficialdata.com.br` não tinha certificado
                    válido. Era verdade até 2026-08-31, quando o host ganhou router no Traefik e
                    cert do Let's Encrypt; hoje `curl https://api.oficialdata.com.br/v1/token`
                    responde 401 com envelope. Manter o texto antigo passou a ser o erro.
                --}}
                <div class="bg-white border border-gray-300 rounded overflow-hidden mb-4 sm:mb-6">
                    <div class="bg-gray-50 px-3 sm:px-4 py-2.5 border-b border-gray-200">
                        <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Testar o token</h2>
                        <p class="text-xs text-gray-600 mt-0.5">
                            Cole no terminal trocando <code class="font-mono">SEU_TOKEN</code>. Não cobra e não chama origem.
                        </p>
                    </div>
                    <div class="p-3 sm:p-4">
                        @php
                            $baseApi = \App\Support\Marca::urlApi() ?: rtrim((string) config('app.url'), '/');
                            $curlTeste = "curl {$baseApi}/v1/token \\\n  -H \"Authorization: Bearer SEU_TOKEN\"";
                        @endphp
                        <pre class="text-[11px] font-mono bg-gray-50 border border-gray-200 rounded p-2.5 overflow-x-auto text-gray-800">{{ $curlTeste }}</pre>
                        <div class="flex items-center justify-between gap-2 mt-2">
                            <span class="text-[11px] text-gray-500">Responde <code class="font-mono">200</code> com os escopos, ou <code class="font-mono">401</code>.</span>
                            <button type="button" data-copiar-valor="{{ $curlTeste }}"
                                    class="shrink-0 px-2.5 py-1 text-[11px] font-semibold rounded cursor-pointer bg-white border border-gray-300"
                                    style="color:var(--ui-text-soft)">Copiar</button>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-300 rounded overflow-hidden mb-4 sm:mb-6">
                    <div class="bg-gray-50 px-3 sm:px-4 py-2.5 border-b border-gray-200 flex items-start justify-between gap-2">
                        <div>
                            <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Webhook de conclusão</h2>
                            <p class="text-xs text-gray-600 mt-0.5">
                                Opcional. Avisamos o seu sistema quando a consulta termina, em vez de você ficar perguntando.
                                A certidão de inteiro teor leva cerca de 4 horas úteis.
                            </p>
                        </div>
                        @if ($webhookUrl !== '')
                            <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded shrink-0"
                                  style="color:var(--ui-tint-green-text); background-color:var(--ui-tint-green-bg);">Ativo</span>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('app.apis.webhook') }}" class="p-3 sm:p-4 space-y-3">
                        @csrf

                        <div>
                            <label for="webhook_url" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">
                                Endereço (https)
                            </label>
                            <input type="url" name="webhook_url" id="webhook_url" value="{{ old('webhook_url', $webhookUrl) }}"
                                   placeholder="https://seu-sistema.com.br/webhooks/oficialdata"
                                   class="w-full text-sm border border-gray-300 rounded px-3 py-2 font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            @error('webhook_url')
                                <p class="text-xs mt-1" style="color: var(--ui-tint-red-text);">{{ $message }}</p>
                            @enderror
                            <p class="text-[11px] text-gray-500 mt-1">
                                Mandamos um <code class="font-mono">POST</code> dizendo o protocolo e onde buscar — nunca o
                                resultado. Deixe em branco para desligar; o acompanhamento por
                                <code class="font-mono">GET /v1/consultas/{protocolo}</code> continua funcionando do mesmo jeito.
                            </p>
                        </div>

                        @if ($webhookTemSegredo)
                            <label class="flex items-start gap-2 text-[11px] text-gray-700 border rounded px-2.5 py-2"
                                   style="border-color:var(--ui-tint-amber-border); background-color:var(--ui-tint-amber-bg);">
                                <input type="checkbox" name="girar_segredo" value="1" class="mt-0.5">
                                <span>
                                    Gerar um segredo novo.
                                    <strong>Quebra a integração</strong> até você atualizar o segredo do outro lado —
                                    marque só se o atual vazou.
                                </span>
                            </label>
                        @endif

                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <button type="submit" class="px-4 py-2 text-xs font-semibold text-white rounded cursor-pointer hover:opacity-90"
                                    style="background-color: var(--ui-action);">Salvar webhook</button>
                            @if ($webhookUrl !== '')
                                <span class="text-[11px] text-gray-500">Assinatura em
                                    <code class="font-mono">{{ config('api.webhook.header_assinatura') }}</code></span>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Ativos. `mb-4` porque deixou de ser o último card da tela em 2026-08-31: sem margem, o
             bloco seguinte encostava nele e os dois liam como um card só. --}}
        <div class="bg-white border border-gray-300 rounded overflow-hidden mb-4 sm:mb-6">
            <div class="bg-gray-50 px-3 sm:px-4 py-2.5 border-b border-gray-200 flex items-center justify-between gap-2">
                <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Tokens ativos</h2>
                @if ($tokens->isNotEmpty())
                    <span class="text-[10px] font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $tokens->count() }}</span>
                @endif
            </div>

            @if ($tokens->isEmpty())
                <div class="p-6 sm:p-8 text-center">
                    <p class="text-sm font-semibold text-gray-700">Nenhum token emitido ainda.</p>
                    <p class="text-xs text-gray-500 mt-1 max-w-md mx-auto">
                        Emita o primeiro no formulário acima. Ele aparece em claro uma única vez — depois disso,
                        aqui fica só o pedaço que identifica qual é qual.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-[10px] uppercase tracking-widest text-gray-500 border-b border-gray-200 bg-white">
                                <th class="px-3 sm:px-4 py-2 font-semibold">Nome</th>
                                <th class="px-3 py-2 font-semibold">Token</th>
                                <th class="px-3 py-2 font-semibold">Pode chamar</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Último uso</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Expira</th>
                                <th class="px-3 py-2 font-semibold text-right">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($tokens as $token)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-3 sm:px-4 py-2.5 align-top">
                                        <span class="font-semibold text-gray-900">{{ $token->name }}</span>
                                        @if ($token->criadoPor)
                                            <span class="block text-[11px] text-gray-500">por {{ $token->criadoPor->name }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 align-top font-mono text-xs text-gray-600 whitespace-nowrap">{{ $token->mascarado() }}</td>
                                    <td class="px-3 py-2.5 align-top">
                                        {{-- Nome de gente, slug no `title`: quem revoga procura a API, quem
                                             depura procura o escopo. Ver memory [[feedback-nome-fonte-nunca-chave-crua]]. --}}
                                        @foreach ($token->slugsPermitidos() as $slug)
                                            <span class="inline-block text-[10px] px-1.5 py-0.5 rounded mr-1 mb-1 whitespace-nowrap"
                                                  style="color: var(--ui-tint-action-text); background-color: var(--ui-tint-action-bg);"
                                                  title="{{ $slug }}">{{ $nomePorSlug[$slug] ?? $slug }}</span>
                                        @endforeach
                                    </td>
                                    <td class="px-3 py-2.5 align-top text-xs text-gray-600 whitespace-nowrap">
                                        {{-- 🔴 `HoraBr`, não `format()` cru: o Laravel roda em UTC e a linha
                                             imprimia hora de servidor — 3h à frente de quem lê. --}}
                                        {{ HoraBr::de($token->last_used_at) ?? 'Nunca' }}
                                    </td>
                                    <td class="px-3 py-2.5 align-top text-xs whitespace-nowrap">
                                        @if ($token->expires_at === null)
                                            <span class="text-gray-500">Sem prazo</span>
                                        @elseif ($token->expirado())
                                            <span class="font-semibold" style="color: var(--ui-tint-red-text);">Expirado</span>
                                        @else
                                            <span class="text-gray-600">{{ HoraBr::de($token->expires_at, 'd/m/Y') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 align-top text-right">
                                        <form method="POST" action="{{ route('app.apis.tokens.destroy', $token->id) }}"
                                              onsubmit="return confirm('Revogar «{{ $token->name }}»? Quem usa esta credencial perde o acesso imediatamente.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="text-xs font-semibold cursor-pointer hover:underline"
                                                    style="color: var(--ui-tint-red-text);">Revogar</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{--
            CONSUMO da integração. Responde a pergunta que o integrador leva para a contabilidade
            dele: quanto a minha API gastou, em quê, e o que voltou.

            Desceu para o fim da tela em 2026-08-31: sem uso — que é o estado de quem acabou de
            chegar — ele era um card vazio ocupando o topo, acima do formulário que a pessoa veio
            preencher.

            🔴 O total é LÍQUIDO. `creditos_cobrados` é o débito da aceitação, e fonte que falha é
            estornada depois — mostrar só o bruto deixaria este número acima do extrato de saldo, e
            o cliente estaria certo ao reclamar.
        --}}
        <div class="bg-white border border-gray-300 rounded overflow-hidden">
            <div class="bg-gray-50 px-3 sm:px-4 py-2.5 border-b border-gray-200 flex items-baseline justify-between gap-2">
                <h2 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Consumo pela API</h2>
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide">Últimos {{ $consumo['dias'] }} dias</span>
            </div>

            @if (! $consumo['tem_uso'])
                <div class="p-3 sm:p-4">
                    <p class="text-sm text-gray-700">Nenhuma consulta por API neste período.</p>
                    <p class="text-xs text-gray-500 mt-1">
                        Só entra aqui o que passou por <code class="font-mono">/v1/consultas/…</code> — o que
                        foi feito nas telas aparece em
                        <a href="/app/faixa-comercial" data-link class="underline" style="color:var(--ui-action)">Consumo e faixa</a>.
                    </p>
                </div>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-4 divide-x divide-gray-200 border-b border-gray-200">
                    <div class="p-3">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Consultas</p>
                        <p class="text-lg font-bold text-gray-900">{{ $consumo['consultas'] }}</p>
                    </div>
                    <div class="p-3">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Cobrado</p>
                        <p class="text-lg font-bold text-gray-900">{{ $brl($consumo['gasto_bruto']) }}</p>
                    </div>
                    <div class="p-3">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Estornado</p>
                        <p class="text-lg font-bold" style="color:{{ $consumo['estornado'] > 0 ? 'var(--ui-tint-green-text)' : 'var(--ui-text)' }}">
                            {{ $brl($consumo['estornado']) }}
                        </p>
                    </div>
                    <div class="p-3">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Líquido</p>
                        <p class="text-lg font-bold text-gray-900">{{ $brl($consumo['gasto_liquido']) }}</p>
                    </div>
                </div>

                {{-- Lado a lado a partir de `lg`: são duas leituras do MESMO período (o agregado e o
                     detalhe), e empilhá-las numa tela larga deixava metade da linha vazia. --}}
                {{-- 🔴 `grid grid-cols-1 lg:grid-cols-5`, e NÃO `lg:grid`: o Tailwind v4 só compila a
                     classe que encontra no código, e `lg:grid` nunca tinha sido usada — a regra não
                     existia no CSS servido e o bloco continuava empilhado, sem erro nenhum.
                     Conferir com `grep` no CSS servido antes de confiar numa classe inédita. --}}
                <div class="grid grid-cols-1 lg:grid-cols-5">
                    <div class="p-3 sm:p-4 lg:col-span-2">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">Por API</p>
                        <div class="space-y-1.5">
                            @foreach ($consumo['por_api'] as $linha)
                                <div class="flex items-baseline justify-between gap-3 text-sm">
                                    <span class="text-gray-800">
                                        {{ $linha['nome'] }}
                                        <span class="text-[11px] text-gray-500">· {{ $linha['consultas'] }}x</span>
                                    </span>
                                    <span class="font-mono text-gray-900 whitespace-nowrap">{{ $brl($linha['gasto']) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="p-3 sm:p-4 overflow-x-auto lg:col-span-3 border-t border-gray-200 lg:border-t-0 lg:border-l lg:border-gray-200">
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-2">Últimas chamadas</p>
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-[10px] text-gray-500 uppercase tracking-widest">
                                    <th class="text-left font-semibold pb-1">Protocolo</th>
                                    <th class="text-left font-semibold pb-1">API</th>
                                    <th class="text-left font-semibold pb-1">Estado</th>
                                    <th class="text-right font-semibold pb-1">Preço</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($consumo['recentes'] as $c)
                                    <tr class="border-t border-gray-100">
                                        <td class="py-1.5 font-mono text-xs text-gray-700">{{ $c['protocolo'] }}</td>
                                        <td class="py-1.5 text-gray-800">{{ $c['nome'] }}</td>
                                        <td class="py-1.5 text-xs text-gray-600">{{ $c['estado'] }}</td>
                                        <td class="py-1.5 text-right font-mono text-gray-900 whitespace-nowrap">{{ $brl($c['preco']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="text-[11px] text-gray-500 mt-2">
                            Cada protocolo se consulta em
                            <code class="font-mono">GET /v1/consultas/{protocolo}</code>, que não cobra.
                        </p>
                    </div>
                </div>
            @endif
        </div>

    </div>
</div>

{{--
    Classes NOVAS não existem no CSS servido até `npm run build`, e este bloco precisa funcionar
    numa tela que já está no ar — por isso o estilo mora aqui, como no partial de atalhos do
    dashboard (docs/plataforma/design-system/README.md).
--}}
<style>
    /* Checkbox fora da tela, mas ainda focável e anunciado por leitor de tela: `display:none`
       o tiraria da ordem de foco e o card viraria inalcançável por teclado. */
    .api-escopo__check {
        position: absolute;
        width: 1px; height: 1px;
        padding: 0; margin: -1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
        border: 0;
    }

    .api-escopo__selo {
        display: none;
        position: absolute;
        top: -6px; right: -6px;
        width: 18px; height: 18px;
        border-radius: 9999px;
        background-color: var(--ui-action);
        align-items: center;
        justify-content: center;
    }

    .api-escopo:has(.api-escopo__check:checked) {
        border-color: var(--ui-action);
        background-color: var(--ui-tint-action-bg);
    }
    .api-escopo:has(.api-escopo__check:checked) .api-escopo__selo { display: flex; }

    /* O foco de teclado precisa aparecer no CARD — o input que o recebe está fora da tela. */
    .api-escopo:has(.api-escopo__check:focus-visible) {
        outline: 2px solid var(--ui-action);
        outline-offset: 2px;
    }

    /* Sem `:has()` não há como pintar o card pelo estado do filho: devolve-se o checkbox, que
       sozinho já diz o que está marcado. Melhor um controle a mais do que nenhum sinal. */
    @supports not (selector(:has(*))) {
        .api-escopo__check {
            position: static;
            width: auto; height: auto;
            margin: 0; clip: auto;
            overflow: visible;
        }
    }

    /* Atalho de validade escolhido. Inline não serve: o estado muda por clique, no cliente. */
    [data-validade-dias][aria-pressed="true"] {
        background-color: var(--ui-tint-action-bg) !important;
        border-color: var(--ui-tint-action-border) !important;
        color: var(--ui-tint-action-text) !important;
    }
</style>

<script>
    (function () {
        // 🔴 O `document` SOBREVIVE à navegação SPA e o `executarScripts()` do spa.js roda este
        // bloco de novo a cada volta para a tela. Sem esta trava, o segundo ouvinte desfazia o que
        // o primeiro fazia — revelar alternava duas vezes e o botão parecia morto. O bloco antigo
        // não tinha o problema porque religava no BOTÃO, que é elemento novo a cada render.
        if (window.__apisTokensLigado) return;
        window.__apisTokensLigado = true;

        // ── Copiar ───────────────────────────────────────────────────────────────────────────
        // `navigator.clipboard` só existe em contexto seguro (https/localhost). Sem o fallback,
        // copiar falharia em silêncio justamente onde o segredo só aparece uma vez.
        var copiar = function (texto, botao) {
            var antes = botao.textContent;
            var pronto = function () {
                botao.textContent = 'Copiado';
                setTimeout(function () { botao.textContent = antes; }, 2000);
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(texto).then(pronto);
                return;
            }

            var area = document.createElement('textarea');
            area.value = texto;
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            document.body.removeChild(area);
            pronto();
        };

        // ── Validade: máscara + atalhos ──────────────────────────────────────────────────────
        // Formata `DDMMAAAA` enquanto se digita. O campo é texto porque o `<input type="date">`
        // monta o formato pela língua do NAVEGADOR e ignora o `lang` do documento — num Chrome
        // em inglês ele pedia `mm/dd/yyyy` a um brasileiro.
        var mascararData = function (valor) {
            var d = valor.replace(/\D/g, '').slice(0, 8);
            if (d.length >= 5) return d.slice(0, 2) + '/' + d.slice(2, 4) + '/' + d.slice(4);
            if (d.length >= 3) return d.slice(0, 2) + '/' + d.slice(2);
            return d;
        };

        var ecoValidade = function (campo) {
            var eco = document.querySelector('[data-validade-eco]');
            if (!eco) return;

            var texto = (campo.value || '').trim();
            var partes = texto.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);

            if (!partes) {
                eco.textContent = texto === ''
                    ? 'Sem prazo. Token sem validade é o que sobrevive à saída de quem o criou.'
                    : 'Formato DD/MM/AAAA.';
                return;
            }

            // Meia-noite local: comparar contra `new Date()` cru faria o dia de hoje contar como
            // passado a partir da primeira hora da manhã.
            var alvo = new Date(+partes[3], +partes[2] - 1, +partes[1]);
            var hoje = new Date();
            hoje.setHours(0, 0, 0, 0);

            if (isNaN(alvo.getTime()) || alvo.getDate() !== +partes[1] || alvo.getMonth() !== +partes[2] - 1) {
                eco.textContent = 'Data que não existe no calendário.';
                return;
            }

            var dias = Math.round((alvo - hoje) / 86400000);
            var maximo = parseInt(campo.getAttribute('data-validade-maxima') || '365', 10);

            if (dias <= 0) {
                eco.textContent = 'Essa data já passou.';
            } else if (dias > maximo) {
                eco.textContent = 'Acima do teto de ' + maximo + ' dias.';
            } else {
                eco.textContent = 'Expira em ' + dias + (dias === 1 ? ' dia.' : ' dias.');
            }
        };

        var sincronizarAtalhos = function (dias) {
            document.querySelectorAll('[data-validade-dias]').forEach(function (b) {
                b.setAttribute('aria-pressed', String(b.getAttribute('data-validade-dias') === String(dias)));
            });
        };

        // ── Eco da contagem de escopos ───────────────────────────────────────────────────────
        var ecoEscopos = function () {
            var eco = document.querySelector('[data-escopos-eco]');
            if (!eco) return;
            var n = document.querySelectorAll('.api-escopo__check:checked').length;
            eco.textContent = n === 0 ? 'Nenhuma marcada.' : (n === 1 ? '1 API marcada.' : n + ' APIs marcadas.');
        };

        // ── Um ouvinte só, delegado ──────────────────────────────────────────────────────────
        document.addEventListener('click', function (evento) {
            var alvo = evento.target;

            var botaoSegredo = alvo.closest('[data-segredo-acao]');
            if (botaoSegredo) {
                var raiz = botaoSegredo.closest('[data-segredo]');
                var caixa = raiz ? raiz.querySelector('[data-segredo-valor]') : null;
                if (!caixa) return;

                var valor = caixa.getAttribute('data-segredo-valor') || '';

                if (botaoSegredo.getAttribute('data-segredo-acao') === 'revelar') {
                    var oculto = caixa.getAttribute('data-oculto') === '1';

                    caixa.textContent = oculto ? valor : (caixa.getAttribute('data-segredo-mascara') || '');
                    caixa.setAttribute('data-oculto', oculto ? '0' : '1');
                    // Revelado é texto de verdade: some o cinza de placeholder e o espaçamento das bolinhas.
                    caixa.style.color = oculto ? 'var(--ui-text)' : 'var(--ui-text-muted)';
                    caixa.style.letterSpacing = oculto ? 'normal' : '0.14em';

                    botaoSegredo.setAttribute('aria-pressed', oculto ? 'true' : 'false');
                    botaoSegredo.setAttribute('title', oculto ? 'Ocultar' : 'Revelar');
                    var iconeRevelar = botaoSegredo.querySelector('[data-segredo-icone="revelar"]');
                    var iconeOcultar = botaoSegredo.querySelector('[data-segredo-icone="ocultar"]');
                    if (iconeRevelar) iconeRevelar.style.display = oculto ? 'none' : '';
                    if (iconeOcultar) iconeOcultar.style.display = oculto ? '' : 'none';
                    return;
                }

                // Copiar lê o atributo, NUNCA o texto desenhado: assim copiar não obriga a revelar, e o
                // caminho normal é o segredo ir para a área de transferência sem passar pela tela.
                copiar(valor, botaoSegredo);
                return;
            }

            var botaoCopia = alvo.closest('[data-copiar-valor]');
            if (botaoCopia) {
                copiar(botaoCopia.getAttribute('data-copiar-valor') || '', botaoCopia);
                return;
            }

            var atalho = alvo.closest('[data-validade-dias]');
            if (atalho) {
                var campo = document.querySelector('[data-validade-campo]');
                if (!campo) return;
                var dias = parseInt(atalho.getAttribute('data-validade-dias'), 10);

                if (dias === 0) {
                    campo.value = '';
                } else {
                    var d = new Date();
                    d.setDate(d.getDate() + dias);
                    campo.value = String(d.getDate()).padStart(2, '0') + '/'
                        + String(d.getMonth() + 1).padStart(2, '0') + '/'
                        + d.getFullYear();
                }

                sincronizarAtalhos(dias);
                ecoValidade(campo);
                return;
            }

            var acaoEscopos = alvo.closest('[data-escopos-acao]');
            if (acaoEscopos) {
                var marcar = acaoEscopos.getAttribute('data-escopos-acao') === 'todos';
                document.querySelectorAll('.api-escopo__check').forEach(function (c) { c.checked = marcar; });
                ecoEscopos();
            }
        });

        document.addEventListener('input', function (evento) {
            var campo = evento.target.closest('[data-validade-campo]');
            if (!campo) return;
            campo.value = mascararData(campo.value);
            // Digitar à mão desfaz o atalho: o botão aceso passaria a mentir sobre o que está no campo.
            sincronizarAtalhos(null);
            ecoValidade(campo);
        });

        document.addEventListener('change', function (evento) {
            if (evento.target.classList && evento.target.classList.contains('api-escopo__check')) {
                ecoEscopos();
            }
        });

        // Estado inicial (inclusive depois de uma navegação SPA, que repinta o `#app`).
        var inicial = function () {
            var campo = document.querySelector('[data-validade-campo]');
            if (campo) ecoValidade(campo);
            ecoEscopos();
        };
        inicial();
        document.addEventListener('spa:navegou', inicial);
    })();
</script>
