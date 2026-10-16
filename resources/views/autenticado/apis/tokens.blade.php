@php
    /**
     * Credenciais da API pública: tokens da conta, webhook de conclusão e consumo pela API.
     *
     * 🔴 O texto do token NUNCA vem neste HTML, com uma exceção: o flash da emissão, que abre o
     * modal "Token criado". Depois disso ele só chega por `POST app/apis/tokens/{id}/revelar`, com
     * a senha confirmada nos últimos 15 minutos, e some da tela em 30 s. O banco guarda o hash (que
     * autentica) e uma cópia cifrada (que só serve para ver de novo).
     * docs/plataforma/api/tela-tokens.md.
     *
     * Nada de contrato mora nesta view: a lista de escopos vem do `EscoposApi`, que deriva do
     * `CatalogoApisProprias`. Ver docs/plataforma/api/padrao-de-implementacao.md §1.1.
     */
    use App\Support\DataBr;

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
    $minutosSenha = intdiv((int) config('api.tokens.confirmacao_senha_segundos', 900), 60);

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
     */
    $escoposDisponiveis = array_filter($escopos, fn ($m) => (bool) ($m['disponivel'] ?? false));
    $escoposEmBreve = array_filter($escopos, fn ($m) => ! ($m['disponivel'] ?? false));

    // Slug → nome de gente, para os cards. O slug é o que o integrador escreve no código dele, mas
    // quem lê o card quer saber QUAL API o token abre.
    $nomePorSlug = [];
    foreach ($escopos as $meta) {
        $nomePorSlug[$meta['slug']] = $meta['nome'];
    }

    $marcados = (array) old('escopos', []);
    // O controller normaliza a validade para ISO antes de validar, então o `old()` de uma
    // submissão recusada volta como `2027-01-31`; o campo mascarado espera `31/01/2027`.
    $validadeAntiga = DataBr::formatar((string) old('expira_em', '')) ?? '';

    // Erro de emissão reabre o modal já aberto (o formulário mora nele); erro de webhook reabre o
    // formulário do webhook. O que sobra vai para a faixa geral.
    // Pela raiz da chave: `escopos.0` é erro do formulário de emissão tanto quanto `escopos`.
    $camposNovoToken = ['nome', 'escopos', 'expira_em'];
    $raizDoCampo = fn ($chave) => \Illuminate\Support\Str::before((string) $chave, '.');
    $errosNovoToken = collect($errors->getMessages())
        ->filter(fn ($m, $chave) => in_array($raizDoCampo($chave), $camposNovoToken, true))->flatten();
    $errosGerais = collect($errors->getMessages())
        ->reject(fn ($m, $chave) => in_array($raizDoCampo($chave), [...$camposNovoToken, 'webhook_url'], true))->flatten();
    $abrirNovoToken = $errosNovoToken->isNotEmpty();
    $abrirWebhook = $webhookUrl === '' || $errors->has('webhook_url');

    $revelaveis = $tokens->filter(fn ($t) => $t->revelavel())->values();

    // 🔴 A base sai de `Marca::urlApi()`, com `APP_URL` de reserva — o MESMO par do `doc.blade.php`.
    // Duas telas que ensinam a chamar a mesma API não podem publicar endereços diferentes.
    $baseApi = \App\Support\Marca::urlApi() ?: rtrim((string) config('app.url'), '/');
    $maiorGasto = max(array_merge([0.01], array_map(fn ($l) => (float) $l['gasto'], $consumo['por_api'])));
@endphp

<div class="tk min-h-screen bg-gray-100">
    {{-- Largura CHEIA, como as telas irmãs da família "Minha conta": senão a faixa de abas muda de
         largura ao trocar de aba. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-5 sm:py-8">
        {{-- A tela mora fora do prefixo `/app/perfil` de propósito (o endereço já existia e pode
             estar em favorito de integrador) — a aba é navegação, não rota. --}}
        <x-abas-pagina class="mb-5" familia="conta" atual="api"
            descricao="Credenciais, webhook e o que a sua integração consumiu." />

        @if (session('status'))
            <div class="tk-faixa" style="background-color: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text);">
                {{ session('status') }}
            </div>
        @endif

        @if ($errosGerais->isNotEmpty())
            <div class="tk-faixa" style="background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);">
                <ul style="margin: 0; padding: 0; list-style: none;">
                    @foreach ($errosGerais as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="tk-cabecalho">
            <div style="flex: 1 1 420px; min-width: 0;">
                <h2 class="tk-titulo">Tokens da API</h2>
                <p class="tk-texto" style="margin: 6px 0 0; max-width: 680px;">
                    Credenciais para o seu sistema chamar as consultas. O token pertence à
                    <strong>conta</strong>, não a você: se você sair da empresa, a integração continua de pé.
                </p>
            </div>
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                <span class="tk-nota" style="padding: 0 8px;">{{ $tokens->count() }} de {{ $maximo }} tokens</span>
                <a href="{{ route('app.apis.index') }}" data-link data-no-active class="tk-botao tk-botao--secundario">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 3h7v7"/><path d="M10 14 21 3"/><path d="M19 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5"/>
                    </svg>
                    Documentação
                </a>
                <button type="button" class="tk-botao tk-botao--primario" onclick="modalPainel('modal-novo-token', true)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 5v14"/><path d="M5 12h14"/>
                    </svg>
                    Novo token
                </button>
            </div>
        </div>

        {{-- Resumo do consumo NO TOPO (2026-10-16): no fim da tela ele ficava escondido atrás dos
             tokens e do webhook. Desceu em 2026-08-31 porque, sem uso, era um card vazio por cima do
             formulário — por isso aqui o "sem uso" é UMA linha, e o detalhe embaixo só existe com uso.
             🔴 Os números são LÍQUIDOS no fim: fonte que falha é estornada depois da cobrança. --}}
        <section class="tk-resumo" data-tk-resumo aria-label="Consumo pela API nos últimos {{ $consumo['dias'] }} dias">
            <span class="tk-resumo__periodo">Consumo · últimos {{ $consumo['dias'] }} dias</span>
            @if ($consumo['tem_uso'])
                <span class="tk-resumo__item"><strong>{{ $consumo['consultas'] }}</strong> {{ $consumo['consultas'] === 1 ? 'consulta' : 'consultas' }}</span>
                <span class="tk-resumo__item"><strong>{{ $brl($consumo['gasto_bruto']) }}</strong> cobrado</span>
                <span class="tk-resumo__item"><strong style="color: {{ $consumo['estornado'] > 0 ? 'var(--ui-tint-green-text)' : 'var(--ui-text)' }};">{{ $brl($consumo['estornado']) }}</strong> estornado</span>
                <span class="tk-resumo__item"><strong>{{ $brl($consumo['gasto_liquido']) }}</strong> líquido</span>
                <a href="#tk-consumo" class="tk-resumo__link"
                   onclick="event.preventDefault(); document.getElementById('tk-consumo').scrollIntoView({ behavior: 'smooth', block: 'start' });">
                    Ver chamadas
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="m19 12-7 7-7-7"/></svg>
                </a>
            @else
                <span class="tk-resumo__item" style="flex: 1 1 260px;">
                    Nenhuma consulta por API ainda. O que foi feito nas telas aparece em
                    <a href="/app/faixa-comercial" data-link style="color: var(--ui-action); text-decoration: underline;">Consumo e benefícios</a>.
                </span>
            @endif
        </section>

        <div class="tk-grade">
            <section class="tk-cartao tk-grade__principal" aria-labelledby="tk-titulo-lista">
                <div class="tk-cartao__cabeca">
                    <h3 id="tk-titulo-lista" class="tk-cartao__titulo">Tokens ativos</h3>
                    <span class="tk-nota">Mostrar e copiar pedem a sua senha a cada {{ $minutosSenha }} minutos</span>
                </div>

                @forelse ($tokens as $token)
                    @include('autenticado.apis.partials.token-card', [
                        'token' => $token,
                        'nomePorSlug' => $nomePorSlug,
                        'primeiro' => $loop->first,
                    ])
                @empty
                    <div style="padding: 32px 20px; text-align: center;">
                        <p style="margin: 0; font-size: 16px; font-weight: 600; color: var(--ui-text);">Nenhum token emitido ainda.</p>
                        <p class="tk-nota" style="margin: 6px auto 16px; max-width: 28rem;">
                            Emita um para o seu sistema chamar as consultas. Dá para ver o token de novo depois,
                            com a sua senha.
                        </p>
                        <button type="button" class="tk-botao tk-botao--primario" onclick="modalPainel('modal-novo-token', true)">
                            Emitir o primeiro token
                        </button>
                    </div>
                @endforelse
            </section>

            <aside class="tk-grade__lateral">
                @if ($webhookSegredoNovo)
                    <div class="tk-cartao" style="padding: 16px; border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg);">
                        <p style="margin: 0; font-size: 15px; font-weight: 600; color: var(--ui-tint-action-text);">Segredo do webhook criado.</p>
                        <p style="margin: 4px 0 10px; font-size: 14px; color: var(--ui-tint-action-text);">
                            É com ele que você confere a assinatura do que enviamos. Copie e configure do outro lado —
                            depois ele também pode ser visto aqui, com a sua senha.
                        </p>
                        <x-segredo-revelavel id="webhook-segredo-novo" :valor="$webhookSegredoNovo" rotulo="Segredo do webhook" />
                    </div>
                @endif

                {{-- `GET /v1/token` é a introspecção: diz quem é o token e o que ele pode, sem cobrar e
                     sem tocar em origem — sem ele a primeira prova da integração seria uma chamada PAGA. --}}
                <section class="tk-cartao" aria-labelledby="tk-titulo-teste">
                    <div class="tk-cartao__cabeca">
                        <div>
                            <h3 id="tk-titulo-teste" class="tk-cartao__titulo">Testar um token</h3>
                            <p class="tk-nota" style="margin: 2px 0 0;">Não cobra e não chama origem nenhuma.</p>
                        </div>
                    </div>
                    <div class="tk-cartao__corpo" data-curl-raiz data-curl-base="{{ $baseApi }}">
                        @if ($revelaveis->isNotEmpty())
                            <label for="tk-token-teste" class="tk-rotulo tk-rotulo--forte">Token</label>
                            <select id="tk-token-teste" class="tk-select" data-curl-select>
                                @foreach ($revelaveis as $opcao)
                                    <option value="{{ route('app.apis.tokens.revelar', $opcao->id) }}"
                                            data-mascarado="{{ $opcao->mascarado() }}">{{ $opcao->name }}</option>
                                @endforeach
                            </select>
                            <pre class="tk-codigo" data-curl-texto>curl {{ $baseApi }}/v1/token \
  -H "Authorization: Bearer {{ $revelaveis->first()->mascarado() }}"</pre>
                            <div class="tk-linha">
                                <span class="tk-nota">Responde <code class="tk-mono">200</code> com os escopos, ou <code class="tk-mono">401</code>.</span>
                                <button type="button" class="tk-botao tk-botao--campo" data-curl-copiar>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>
                                    </svg>
                                    <span data-rotulo>Copiar comando</span>
                                </button>
                            </div>
                            <p class="tk-legenda" data-revelavel-legenda hidden><span data-revelavel-legenda-texto></span></p>
                        @else
                            @php $curlTeste = "curl {$baseApi}/v1/token \\\n  -H \"Authorization: Bearer SEU_TOKEN\""; @endphp
                            <pre class="tk-codigo" style="margin-top: 0;">{{ $curlTeste }}</pre>
                            <div class="tk-linha">
                                <span class="tk-nota">Troque <code class="tk-mono">SEU_TOKEN</code>. Responde <code class="tk-mono">200</code> ou <code class="tk-mono">401</code>.</span>
                                <button type="button" class="tk-botao tk-botao--campo" data-copiar-valor="{{ $curlTeste }}">Copiar</button>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Webhook de conclusão. Mora aqui porque é a mesma decisão que o token: credencial da
                     CONTA, só o dono mexe. §4.4 do padrão de implementação. --}}
                <section class="tk-cartao" aria-labelledby="tk-titulo-webhook">
                    <div class="tk-cartao__cabeca">
                        <div style="flex: 1 1 200px;">
                            <h3 id="tk-titulo-webhook" class="tk-cartao__titulo">Webhook de conclusão</h3>
                            <p class="tk-nota" style="margin: 2px 0 0;">
                                Opcional. Avisamos o seu sistema quando a consulta termina — a certidão de inteiro teor
                                leva cerca de 4 horas úteis.
                            </p>
                        </div>
                        @if ($webhookUrl !== '')
                            <span class="tk-selo" style="color: var(--ui-tint-green-text); background-color: var(--ui-tint-green-bg);">Ativo</span>
                        @endif
                    </div>
                    <div class="tk-cartao__corpo" style="display: flex; flex-direction: column; gap: 16px;">
                        @if ($webhookUrl !== '')
                            <div data-webhook-leitura @if ($abrirWebhook) hidden @endif>
                                <p class="tk-rotulo tk-rotulo--forte">Endereço</p>
                                <p class="tk-mono" style="margin: 0; font-size: 14px; color: var(--ui-text); overflow-wrap: anywhere;">{{ $webhookUrl }}</p>
                                <button type="button" class="tk-botao tk-botao--campo" style="margin-top: 10px;"
                                        onclick="this.closest('[data-webhook-leitura]').hidden = true; document.getElementById('tk-webhook-form').hidden = false; document.getElementById('webhook_url').focus();">
                                    Editar endereço
                                </button>
                            </div>
                        @endif

                        <form id="tk-webhook-form" method="POST" action="{{ route('app.apis.webhook') }}"
                              @unless ($abrirWebhook) hidden @endunless style="display: flex; flex-direction: column; gap: 8px;">
                            @csrf
                            <label for="webhook_url" class="tk-rotulo tk-rotulo--forte" style="margin: 0;">Endereço (https)</label>
                            <input type="url" name="webhook_url" id="webhook_url" value="{{ old('webhook_url', $webhookUrl) }}"
                                   placeholder="https://seu-sistema.com.br/webhooks/oficialdata" class="tk-input tk-mono" style="font-size: 14px;">
                            @error('webhook_url')
                                <p class="tk-erro">{{ $message }}</p>
                            @enderror
                            <p class="tk-nota" style="margin: 0;">
                                Mandamos um <code class="tk-mono">POST</code> dizendo o protocolo e onde buscar — nunca o resultado.
                                Deixe em branco para desligar; o acompanhamento por
                                <code class="tk-mono">GET /v1/consultas/{protocolo}</code> continua funcionando.
                            </p>
                            <div>
                                <button type="submit" class="tk-botao tk-botao--primario">Salvar webhook</button>
                            </div>
                        </form>

                        @if ($webhookTemSegredo)
                            <div data-revelavel-raiz data-revelar-url="{{ route('app.apis.webhook.segredo.revelar') }}"
                                 data-revelavel-nome="o segredo do webhook">
                                <p class="tk-rotulo tk-rotulo--forte" style="margin-bottom: 0;">Segredo de assinatura</p>
                                @include('autenticado.apis.partials.campo-revelavel', [
                                    'mascara' => 'whsec_'.str_repeat('•', 20),
                                    'rotulo' => 'Segredo do webhook',
                                ])
                                <p class="tk-nota" style="margin: 6px 0 0;">
                                    Confira no cabeçalho <code class="tk-mono">{{ config('api.webhook.header_assinatura') }}</code>.
                                </p>
                            </div>
                            {{-- Girar quebra a integração até o outro lado atualizar: por isso o `confirm`,
                                 e por isso o endereço atual vai junto (endereço vazio DESLIGARIA o webhook). --}}
                            <form method="POST" action="{{ route('app.apis.webhook') }}"
                                  onsubmit="return confirm('Gerar um segredo novo? A integração para de validar até você atualizar o segredo do outro lado.');">
                                @csrf
                                <input type="hidden" name="webhook_url" value="{{ $webhookUrl }}">
                                <input type="hidden" name="girar_segredo" value="1">
                                <button type="submit" class="tk-botao tk-botao--alerta">Gerar novo segredo</button>
                            </form>
                        @endif
                    </div>
                </section>
            </aside>
        </div>

        {{-- DETALHE do consumo: em quê a API gastou. Os totais estão na faixa do topo; aqui só o
             que não cabe nela. Sem uso não há detalhe — a faixa já disse isso em uma linha. --}}
        @if ($consumo['tem_uso'])
            <section id="tk-consumo" class="tk-cartao" style="margin-top: 24px; scroll-margin-top: 80px;" aria-labelledby="tk-titulo-consumo">
                <div class="tk-cartao__cabeca" style="align-items: baseline;">
                    <h3 id="tk-titulo-consumo" class="tk-cartao__titulo">Consumo pela API</h3>
                    <span class="tk-nota">Últimos {{ $consumo['dias'] }} dias</span>
                </div>
                <div style="display: flex; flex-wrap: wrap;">
                    <div class="tk-cartao__corpo" style="flex: 2 1 300px; min-width: 0;">
                        <p class="tk-rotulo tk-rotulo--forte" style="margin-bottom: 12px;">Por API</p>
                        <div style="display: flex; flex-direction: column; gap: 14px;">
                            @foreach ($consumo['por_api'] as $linha)
                                <div>
                                    <div style="display: flex; justify-content: space-between; gap: 12px; font-size: 15px; color: var(--ui-text);">
                                        <span>{{ $linha['nome'] }} <span class="tk-nota">· {{ $linha['consultas'] }}x</span></span>
                                        <span class="tk-mono" style="font-size: 14px; white-space: nowrap;">{{ $brl($linha['gasto']) }}</span>
                                    </div>
                                    <div class="tk-barra" aria-hidden="true">
                                        <span style="width: {{ round(max(0, (float) $linha['gasto']) / $maiorGasto * 100, 1) }}%;"></span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="tk-cartao__corpo tk-consumo__chamadas" style="flex: 3 1 400px; min-width: 0;">
                        <p class="tk-rotulo tk-rotulo--forte" style="margin-bottom: 8px;">Últimas chamadas</p>
                        <div style="overflow-x: auto;">
                            <table class="tk-tabela">
                                <thead>
                                    <tr>
                                        <th style="padding-left: 0;">Protocolo</th>
                                        <th>API</th>
                                        <th>Estado</th>
                                        <th style="text-align: right; padding-right: 0;">Preço</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($consumo['recentes'] as $c)
                                        <tr>
                                            <td class="tk-mono" style="padding-left: 0; font-size: 14px;">{{ $c['protocolo'] }}</td>
                                            <td>{{ $c['nome'] }}</td>
                                            <td style="color: var(--ui-text-soft);">{{ $c['estado'] }}</td>
                                            <td class="tk-mono" style="text-align: right; padding-right: 0; font-size: 14px; white-space: nowrap;">{{ $brl($c['preco']) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="tk-nota" style="margin: 8px 0 0;">
                            Cada protocolo se consulta em <code class="tk-mono">GET /v1/consultas/{protocolo}</code>, que não cobra.
                        </p>
                    </div>
                </div>
            </section>
        @endif
    </div>

    {{-- ── Novo token ────────────────────────────────────────────────────────────────────────── --}}
    <x-modal-painel id="modal-novo-token" titulo="Novo token"
                    :subtitulo="$tokens->count().' de '.$maximo.' tokens usados nesta conta'"
                    largura="44rem" :data-tk-abrir="$abrirNovoToken ? '1' : null">
        <form id="form-novo-token" method="POST" action="{{ route('app.apis.tokens.store') }}"
              style="display: flex; flex-direction: column; gap: 22px;">
            @csrf

            @if ($abrirNovoToken)
                <div class="tk-faixa" style="margin: 0; background-color: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text);">
                    <ul style="margin: 0; padding: 0; list-style: none;">
                        @foreach ($errosNovoToken as $erro)
                            <li>{{ $erro }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <label for="nome" class="tk-rotulo tk-rotulo--forte" style="margin: 0;">Nome</label>
                <p class="tk-nota" style="margin: 2px 0 8px;">É por ele que você vai saber qual revogar.</p>
                <input type="text" name="nome" id="nome" maxlength="60" required value="{{ old('nome') }}"
                       placeholder="ERP do escritório" class="tk-input">
            </div>

            {{--
                🔴 O campo NÃO é `<input type="date">`: o Chrome monta o formato do date picker pela
                língua do NAVEGADOR e ignora o `lang="pt-BR"` do documento (medido em 2026-08-31). Num
                navegador em inglês ele pedia `mm/dd/yyyy` a um brasileiro, e "03/09" pedindo 3 de
                setembro emitia um token que morre em 9 de março. O servidor lê com `DataBr::parse`.
            --}}
            <div>
                <label for="expira_em" class="tk-rotulo tk-rotulo--forte" style="margin: 0;">
                    Validade <span style="font-weight: 400; color: var(--ui-text-muted);">(recomendado)</span>
                </label>
                <p class="tk-nota" style="margin: 2px 0 8px;" data-validade-eco>
                    Token sem prazo é o que sobrevive à saída de quem o criou. Máximo: {{ $validadeMaximaDias }} dias.
                </p>
                <input type="text" name="expira_em" id="expira_em" inputmode="numeric" maxlength="10"
                       autocomplete="off" value="{{ $validadeAntiga }}" placeholder="DD/MM/AAAA"
                       data-validade-campo data-validade-maxima="{{ $validadeMaximaDias }}"
                       class="tk-input tk-mono" style="max-width: 12rem;">
                {{-- Os atalhos ficam ABAIXO do campo: eles PREENCHEM o campo. --}}
                <div class="tk-atalhos" data-validade-atalhos>
                    @foreach ([30 => '30 dias', 90 => '90 dias', 365 => '1 ano', 0 => 'Sem prazo'] as $dias => $rotulo)
                        <button type="button" data-validade-dias="{{ $dias }}" class="tk-botao tk-botao--campo">{{ $rotulo }}</button>
                    @endforeach
                </div>
            </div>

            <div>
                <span class="tk-rotulo tk-rotulo--forte" style="margin: 0;">APIs que este token pode chamar</span>
                <p class="tk-nota" style="margin: 2px 0 8px;">Escolha só as que a integração usa. Não existe opção de acesso a tudo.</p>

                @if ($escoposDisponiveis === [])
                    <p class="tk-nota">Nenhuma API disponível para emissão no momento.</p>
                @else
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($escoposDisponiveis as $chave => $meta)
                            @php [$rotulo, $cor, $fundo] = $seloEstado[$meta['estado']] ?? ['—', '#374151', '#f3f4f6']; @endphp
                            {{-- O card inteiro é o alvo de clique e o checkbox vive escondido: aparece
                                 o RESULTADO da escolha (borda navy + fundo claro + selo). O `@supports`
                                 devolve o checkbox onde `:has()` não existir. --}}
                            <label class="api-escopo relative flex flex-col gap-1.5 border rounded px-3 py-2.5 cursor-pointer border-gray-200 hover:bg-gray-50">
                                <input type="checkbox" name="escopos[]" value="{{ $chave }}" class="api-escopo__check"
                                       @checked(in_array($chave, $marcados, true))>
                                <span class="api-escopo__selo" aria-hidden="true">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#ffffff"
                                         stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-2.5 h-2.5"><path d="m4.5 12.5 5 5 10-11"/></svg>
                                </span>
                                <span class="flex items-start justify-between gap-2">
                                    <span class="text-sm font-semibold text-gray-900 leading-snug">{{ $meta['nome'] }}</span>
                                    <span class="text-sm font-semibold px-1.5 py-0.5 rounded shrink-0"
                                          style="color: {{ $cor }}; background-color: {{ $fundo }};">{{ $rotulo }}</span>
                                </span>
                                <span class="block text-sm font-mono text-gray-500 break-words">{{ $chave }}</span>
                                @if ($meta['sensivel'] ?? false)
                                    <span class="block text-sm font-semibold" style="color: var(--ui-tint-amber-text);">
                                        Exige <code class="font-mono">finalidade</code> em cada chamada
                                    </span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center gap-2 mt-2">
                        <button type="button" data-escopos-acao="todos" class="tk-link" style="color: var(--ui-action);">Marcar todas</button>
                        <span style="color: var(--ui-text-faint);">·</span>
                        <button type="button" data-escopos-acao="nenhum" class="tk-link" style="color: var(--ui-action);">Limpar</button>
                        <span class="tk-nota" data-escopos-eco></span>
                    </div>
                @endif

                @if ($escoposEmBreve !== [])
                    {{-- As em construção ficam VISÍVEIS, e recolhidas, sem checkbox: controle que não pode
                         ser acionado é ruído, e quem recusa de verdade é o servidor. --}}
                    <details class="tk-detalhes">
                        <summary>Em construção: {{ count($escoposEmBreve) }} APIs no catálogo, ainda sem endpoint</summary>
                        <div class="grid gap-x-4 gap-y-1.5 sm:grid-cols-2" style="padding: 4px 12px 12px;">
                            @foreach ($escoposEmBreve as $chave => $meta)
                                <a href="{{ route('app.apis.doc', $meta['slug']) }}" data-link class="block group">
                                    <span class="block text-sm text-gray-700 leading-snug group-hover:underline">{{ $meta['nome'] }}</span>
                                    <span class="block text-sm font-mono text-gray-500 break-words">{{ $chave }}</span>
                                </a>
                            @endforeach
                        </div>
                        <p class="tk-nota" style="margin: 0; padding: 0 12px 12px;">
                            Quando abrirem, é só emitir um token novo — os que existem hoje não passam a alcançá-las sozinhos.
                        </p>
                    </details>
                @endif
            </div>
        </form>
        <x-slot:rodape>
            <div class="tk-linha" style="margin-top: 0;">
                <p class="tk-nota" style="margin: 0; flex: 1 1 220px;">Dá para ver o token de novo depois, com a sua senha.</p>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="tk-botao tk-botao--secundario" onclick="modalPainel('modal-novo-token', false)">Cancelar</button>
                    <button type="submit" form="form-novo-token" class="tk-botao tk-botao--primario">Emitir token</button>
                </div>
            </div>
        </x-slot:rodape>
    </x-modal-painel>

    {{-- ── Confirmar senha ───────────────────────────────────────────────────────────────────── --}}
    {{-- Sem fechar no fundo: sair sem responder é ambíguo entre "cancelei" e "cliquei fora". --}}
    <x-modal-painel id="modal-confirmar-senha" titulo="Confirme sua senha" largura="28rem" :fundo="false">
        <form id="form-confirmar-senha" data-senha-form style="display: flex; flex-direction: column; gap: 8px;">
            <p class="tk-texto" style="margin: 0 0 8px;">
                Para ver <strong data-senha-alvo>o token</strong>, digite a senha da sua conta. A confirmação
                vale por {{ $minutosSenha }} minutos.
            </p>
            <label for="tk-senha" class="tk-rotulo tk-rotulo--forte" style="margin: 0;">Senha</label>
            <input id="tk-senha" type="password" name="senha" autocomplete="current-password" class="tk-input">
            <p class="tk-erro" data-senha-erro role="alert" hidden></p>
            {{-- Rota pública: fora do SPA, em outra aba (o `data-link` jogaria para a landing). --}}
            <a href="{{ route('password.forgot') }}" target="_blank" rel="noopener" class="tk-link"
               style="align-self: flex-start; font-size: 14px; color: var(--ui-action);">Esqueci a senha</a>
            <p class="tk-nota" style="margin: 8px 0 0;">Quem viu e quando fica registrado em Minha conta › Atividade.</p>
        </form>
        <x-slot:rodape>
            <div class="tk-linha" style="margin-top: 0; justify-content: flex-end;">
                <button type="button" class="tk-botao tk-botao--secundario" onclick="modalPainel('modal-confirmar-senha', false)">Cancelar</button>
                <button type="submit" form="form-confirmar-senha" class="tk-botao tk-botao--primario">Confirmar</button>
            </div>
        </x-slot:rodape>
    </x-modal-painel>

    {{-- ── Token criado ──────────────────────────────────────────────────────────────────────── --}}
    {{-- O ÚNICO lugar em que o texto vem no HTML: o flash da emissão, que morre na tela seguinte. --}}
    @if ($tokenNovo)
        <x-modal-painel id="modal-token-criado" titulo="Token criado" :subtitulo="$tokenNovo['nome']"
                        largura="40rem" data-tk-abrir="1">
            <div style="display: flex; flex-direction: column; gap: 16px;">
                <div class="tk-campo tk-campo--revelado" style="margin-top: 0; flex-direction: column; align-items: stretch; padding: 14px 16px; gap: 10px;">
                    <p class="tk-rotulo tk-rotulo--forte" style="margin: 0; color: var(--ui-tint-action-text);">Seu token</p>
                    <code id="token-novo" class="tk-campo__texto" style="flex: none; padding: 0; font-size: 16px;">{{ $tokenNovo['texto'] }}</code>
                    <div>
                        <button type="button" class="tk-botao tk-botao--primario" data-copiar-valor="{{ $tokenNovo['texto'] }}">Copiar token</button>
                    </div>
                </div>
                <div>
                    <p class="tk-rotulo tk-rotulo--forte">Envie em toda chamada</p>
                    <pre class="tk-codigo" style="margin: 0;">Authorization: Bearer &lt;token&gt;</pre>
                    <p class="tk-nota" style="margin: 6px 0 0;">
                        Nunca na URL: ela fica no log do proxy e no <code class="tk-mono">Referer</code>.
                    </p>
                </div>
                <p class="tk-aviso tk-aviso--neutro" style="margin: 0;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex: none; margin-top: 3px;">
                        <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>
                    </svg>
                    <span>Dá para ver este token de novo na lista, confirmando a sua senha. Se ele vazar, revogue e emita outro.</span>
                </p>
            </div>
            <x-slot:rodape>
                <div class="tk-linha" style="margin-top: 0; justify-content: flex-end;">
                    <button type="button" class="tk-botao tk-botao--primario" onclick="modalPainel('modal-token-criado', false)">Concluir</button>
                </div>
            </x-slot:rodape>
        </x-modal-painel>
    @endif
</div>

{{-- Classes NOVAS não existem no CSS servido até `npm run build`, e esta tela precisa funcionar
     já no ar — por isso o estilo mora aqui, só com tokens `--ui-*` (claro e escuro de graça). --}}
<style>
    /* `hidden` tem de vencer o `display` dos componentes abaixo (form, legenda, faixa). */
    .tk [hidden] { display: none !important; }

    .tk-faixa { border: 1px solid; border-radius: 6px; padding: 10px 12px; margin-bottom: 16px; font-size: 14px; }
    .tk-cabecalho { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 4px 0 20px; }
    .tk-titulo { margin: 0; font-size: 24px; font-weight: 700; letter-spacing: -0.01em; color: var(--ui-text); }
    .tk-texto { font-size: 15px; color: var(--ui-text-soft); }
    .tk-nota { font-size: 14px; color: var(--ui-text-muted); }
    .tk-rotulo { margin: 0 0 6px; font-size: 14px; color: var(--ui-text-muted); }
    .tk-rotulo--forte { display: block; font-weight: 600; color: var(--ui-text-soft); }
    .tk-valor { margin: 0; font-size: 15px; color: var(--ui-text-soft); }
    .tk-mono, .tk-codigo, .tk-campo__texto { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }

    .tk-grade { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 24px; }
    .tk-grade__principal { flex: 999 1 600px; min-width: 0; }
    .tk-grade__lateral { flex: 1 1 320px; min-width: 0; display: flex; flex-direction: column; gap: 24px; }

    .tk-cartao { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 8px; overflow: hidden; }
    .tk-cartao__cabeca { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 8px; padding: 14px 20px; background: var(--ui-surface-muted); border-bottom: 1px solid var(--ui-border-soft); }
    .tk-cartao__titulo { margin: 0; font-size: 17px; font-weight: 600; color: var(--ui-text); }
    .tk-cartao__corpo { padding: 16px 20px 20px; }
    .tk-consumo__chamadas { border-left: 1px solid var(--ui-border-soft); }

    .tk-botao { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; padding: 0 16px; border: 1px solid transparent; border-radius: 6px; font-size: 15px; font-weight: 600; line-height: 1.2; white-space: nowrap; text-decoration: none; cursor: pointer; }
    .tk-botao:disabled { opacity: 0.45; cursor: not-allowed; }
    .tk-botao:focus-visible, .tk-link:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    .tk-botao--primario { background: var(--ui-action-solido); color: #ffffff; }
    .tk-botao--primario:hover:not(:disabled) { background: var(--ui-action-hover); }
    .tk-botao--secundario { background: var(--ui-surface); color: var(--ui-text-soft); border-color: var(--ui-border); }
    .tk-botao--campo { min-height: 40px; padding: 0 12px; font-size: 14px; background: var(--ui-surface); color: var(--ui-text-soft); border-color: var(--ui-border); }
    .tk-botao--secundario:hover:not(:disabled), .tk-botao--campo:hover:not(:disabled) { background: var(--ui-surface-muted); }
    .tk-botao--perigo { min-height: 40px; padding: 0 12px; font-size: 14px; background: transparent; color: var(--ui-tint-red-text); border-color: var(--ui-tint-red-border); }
    .tk-botao--perigo:hover { background: var(--ui-tint-red-bg); }
    .tk-botao--alerta { min-height: 40px; font-size: 14px; background: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text); border-color: var(--ui-tint-amber-border); }
    .tk-botao--copiado { background: var(--ui-tint-green-bg) !important; color: var(--ui-tint-green-text) !important; border-color: var(--ui-tint-green-border) !important; }
    .tk-link { padding: 0; border: 0; background: none; font: inherit; font-weight: 600; color: inherit; text-decoration: underline; cursor: pointer; }

    .tk-token { padding: 20px; }
    .tk-token__topo { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; }
    .tk-token__id { display: flex; align-items: flex-start; gap: 12px; min-width: 0; flex: 1 1 260px; }
    .tk-token__nome { margin: 0; font-size: 17px; font-weight: 600; color: var(--ui-text); overflow-wrap: anywhere; }
    .tk-icone { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; flex: none; border-radius: 8px; background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); }
    .tk-selo { font-size: 14px; font-weight: 600; padding: 2px 8px; border-radius: 999px; white-space: nowrap; }
    .tk-chip { font-size: 14px; padding: 2px 8px; border-radius: 4px; color: var(--ui-tint-action-text); background-color: var(--ui-tint-action-bg); }
    .tk-meta { display: flex; flex-wrap: wrap; gap: 16px 28px; margin-top: 16px; }

    .tk-campo { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 16px; padding: 6px 6px 6px 14px; border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface-muted); }
    .tk-campo--revelado { border-color: var(--ui-tint-action-border); background: var(--ui-tint-action-bg); }
    .tk-campo__texto { flex: 1 1 240px; min-width: 0; padding: 6px 0; font-size: 15px; line-height: 1.6; letter-spacing: 0.02em; color: var(--ui-text-soft); overflow-wrap: anywhere; }
    .tk-campo--revelado .tk-campo__texto { color: var(--ui-text); }
    .tk-campo__acoes { display: flex; gap: 6px; flex: none; }
    .tk-legenda { display: flex; align-items: center; gap: 6px; margin: 8px 0 0; font-size: 14px; color: var(--ui-text-muted); }
    .tk-legenda--erro { color: var(--ui-tint-red-text); }
    .tk-aviso { display: flex; align-items: flex-start; gap: 10px; margin-top: 10px; padding: 10px 12px; border: 1px solid var(--ui-tint-amber-border); border-radius: 6px; background: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text); font-size: 14px; }
    .tk-aviso--neutro { border-color: var(--ui-border-soft); background: var(--ui-surface-muted); color: var(--ui-text-soft); }

    .tk-codigo { margin: 12px 0 0; padding: 12px; border: 1px solid var(--ui-border-soft); border-radius: 6px; background: var(--ui-surface-muted); color: var(--ui-text); font-size: 14px; line-height: 1.6; white-space: pre-wrap; overflow-wrap: anywhere; }
    .tk-linha { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-top: 10px; }
    .tk-input, .tk-select { display: block; width: 100%; box-sizing: border-box; min-height: 44px; padding: 0 12px; border: 1px solid var(--ui-border); border-radius: 6px; background: var(--ui-surface); color: var(--ui-text); font-size: 15px; }
    .tk-input:focus, .tk-select:focus { outline: 2px solid var(--ui-focus); outline-offset: 1px; border-color: var(--ui-action); }
    .tk-erro { margin: 0; font-size: 14px; color: var(--ui-tint-red-text); }
    .tk-atalhos { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .tk-detalhes { margin-top: 14px; border: 1px solid var(--ui-border-soft); border-radius: 6px; background: var(--ui-surface-muted); }
    .tk-detalhes > summary { padding: 10px 12px; font-size: 14px; font-weight: 600; color: var(--ui-text-soft); cursor: pointer; }

    .tk-resumo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 20px; margin: -4px 0 20px; padding: 12px 16px; border: 1px solid var(--ui-border); border-radius: 8px; background: var(--ui-surface); font-size: 15px; color: var(--ui-text-soft); }
    .tk-resumo__periodo { font-size: 14px; font-weight: 600; color: var(--ui-text-muted); }
    .tk-resumo__item strong { font-size: 17px; font-weight: 700; color: var(--ui-text); }
    .tk-resumo__link { display: inline-flex; align-items: center; gap: 4px; margin-left: auto; font-size: 14px; font-weight: 600; color: var(--ui-action); text-decoration: none; }
    .tk-resumo__link:hover { text-decoration: underline; }
    .tk-resumo__link:focus-visible { outline: 2px solid var(--ui-focus); outline-offset: 2px; }
    .tk-barra { height: 8px; margin-top: 6px; border-radius: 4px; background: var(--ui-surface-strong); }
    .tk-barra > span { display: block; height: 8px; border-radius: 4px; background: var(--ui-action); }
    .tk-tabela { width: 100%; min-width: 420px; border-collapse: collapse; font-size: 15px; }
    .tk-tabela th { padding: 6px 8px; text-align: left; font-size: 14px; font-weight: 600; color: var(--ui-text-muted); }
    .tk-tabela td { padding: 8px; border-top: 1px solid var(--ui-border-soft); color: var(--ui-text); }

    /* Checkbox fora da tela, mas ainda focável e anunciado por leitor de tela: `display:none`
       o tiraria da ordem de foco e o card viraria inalcançável por teclado. */
    .api-escopo__check { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; border: 0; }
    .api-escopo__selo { display: none; position: absolute; top: -6px; right: -6px; width: 18px; height: 18px; border-radius: 9999px; background-color: var(--ui-action); align-items: center; justify-content: center; }
    .api-escopo:has(.api-escopo__check:checked) { border-color: var(--ui-action); background-color: var(--ui-tint-action-bg); }
    .api-escopo:has(.api-escopo__check:checked) .api-escopo__selo { display: flex; }
    .api-escopo:has(.api-escopo__check:focus-visible) { outline: 2px solid var(--ui-action); outline-offset: 2px; }
    /* Sem `:has()` não há como pintar o card pelo estado do filho: devolve-se o checkbox. */
    @supports not (selector(:has(*))) {
        .api-escopo__check { position: static; width: auto; height: auto; margin: 0; clip: auto; overflow: visible; }
    }
    /* Atalho de validade escolhido. Inline não serve: o estado muda por clique, no cliente. */
    [data-validade-dias][aria-pressed="true"] { background-color: var(--ui-tint-action-bg) !important; border-color: var(--ui-tint-action-border) !important; color: var(--ui-tint-action-text) !important; }
</style>

<script>
    (function () {
        // 🔴 O `document` SOBREVIVE à navegação SPA e o `executarScripts()` do spa.js roda este
        // bloco de novo a cada volta para a tela. Sem esta trava, o segundo ouvinte desfazia o que
        // o primeiro fazia — revelar alternava duas vezes e o botão parecia morto. Os ouvintes são
        // delegados e checam o seletor, então ficar de pé em outra tela não faz nada.
        if (window.__apisTokensLigado) return;
        window.__apisTokensLigado = true;

        // ── Área de transferência ───────────────────────────────────────────────────────────
        // `navigator.clipboard` só existe em contexto seguro; fora dele, o `textarea` + `execCommand`.
        var escreverNaArea = function (texto) {
            if (navigator.clipboard && window.isSecureContext) {
                return navigator.clipboard.writeText(texto);
            }

            return new Promise(function (ok, falha) {
                var area = document.createElement('textarea');
                area.value = texto;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                var deu = false;
                try { deu = document.execCommand('copy'); } catch (e) { deu = false; }
                document.body.removeChild(area);
                if (deu) { ok(); } else { falha(new Error('copia')); }
            });
        };

        var marcarCopiado = function (botao) {
            var rotulo = botao.querySelector('[data-rotulo]') || botao;
            var antes = rotulo.textContent;
            rotulo.textContent = 'Copiado';
            botao.classList.add('tk-botao--copiado');
            setTimeout(function () {
                rotulo.textContent = antes;
                botao.classList.remove('tk-botao--copiado');
            }, 1600);
        };

        // Valor que já está na página (curl de exemplo, token recém-emitido, segredo novo do webhook).
        var copiar = function (texto, botao) {
            escreverNaArea(texto).then(function () { marcarCopiado(botao); }, function () {});
        };

        // ── Ver de novo: token e segredo do webhook ─────────────────────────────────────────
        // O texto NUNCA vem no HTML: chega por POST, com a senha confirmada nos últimos minutos, e
        // volta à máscara sozinho. docs/plataforma/api/tela-tokens.md §3.
        var pendente = null; // o pedido que esperava a senha: { url, modo, nome, raiz, concluir }
        var temporizadores = new WeakMap();

        var csrf = function () {
            var meta = document.querySelector('meta[name="csrf-token"]');
            return meta ? meta.getAttribute('content') : '';
        };

        var pedir = function (url, modo, senha) {
            var corpo = { modo: modo };
            if (senha) corpo.senha = senha;

            return fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf()
                },
                body: JSON.stringify(corpo)
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (dados) {
                    return { status: r.status, dados: dados };
                });
            });
        };

        var trocarIcone = function (botao, revelado) {
            var rotulo = botao.querySelector('[data-rotulo]');
            if (rotulo) rotulo.textContent = revelado ? 'Ocultar' : 'Mostrar';
            botao.querySelectorAll('[data-icone]').forEach(function (svg) {
                svg.style.display = svg.getAttribute('data-icone') === (revelado ? 'ocultar' : 'mostrar') ? '' : 'none';
            });
        };

        var legenda = function (raiz, mensagem, erro) {
            var caixa = raiz ? raiz.querySelector('[data-revelavel-legenda]') : null;
            if (!caixa) { if (erro) window.alert(mensagem); return; }
            caixa.classList.toggle('tk-legenda--erro', !!erro);
            caixa.querySelector('[data-revelavel-legenda-texto]').textContent = mensagem;
            caixa.hidden = false;
        };

        var mascarar = function (raiz) {
            clearTimeout(temporizadores.get(raiz));
            var texto = raiz.querySelector('[data-revelavel-texto]');
            var campo = raiz.querySelector('[data-revelavel-campo]');
            var botao = raiz.querySelector('[data-revelavel-acao="mostrar"]');
            var caixa = raiz.querySelector('[data-revelavel-legenda]');
            if (texto) texto.textContent = texto.getAttribute('data-mascara') || '';
            if (campo) campo.classList.remove('tk-campo--revelado');
            if (caixa) caixa.hidden = true;
            if (botao) { botao.setAttribute('aria-pressed', 'false'); trocarIcone(botao, false); }
        };

        var mostrar = function (raiz, texto, segundos, aviso) {
            var alvo = raiz.querySelector('[data-revelavel-texto]');
            var campo = raiz.querySelector('[data-revelavel-campo]');
            var botao = raiz.querySelector('[data-revelavel-acao="mostrar"]');
            if (alvo) alvo.textContent = texto;
            if (campo) campo.classList.add('tk-campo--revelado');
            if (botao) { botao.setAttribute('aria-pressed', 'true'); trocarIcone(botao, true); }
            legenda(raiz, (aviso ? aviso + ' ' : '') + 'Some sozinho em ' + segundos + ' s. A visualização fica registrada em Atividade.', false);
            clearTimeout(temporizadores.get(raiz));
            temporizadores.set(raiz, setTimeout(function () { mascarar(raiz); }, segundos * 1000));
        };

        var erroSenha = function (mensagem) {
            var erro = document.querySelector('[data-senha-erro]');
            if (!erro) return;
            erro.textContent = mensagem;
            erro.hidden = mensagem === '';
        };

        var abrirSenha = function (pedido) {
            pendente = pedido;
            var alvo = document.querySelector('[data-senha-alvo]');
            if (alvo) alvo.textContent = pedido.nome;
            erroSenha('');
            var campo = document.getElementById('tk-senha');
            if (campo) campo.value = '';
            window.modalPainel('modal-confirmar-senha', true);
            if (campo) setTimeout(function () { campo.focus(); }, 50);
        };

        var fecharSenha = function () {
            pendente = null;
            var caixa = document.getElementById('modal-confirmar-senha');
            if (caixa && !caixa.classList.contains('hidden')) window.modalPainel('modal-confirmar-senha', false);
        };

        var mensagemDeFalha = function (r) {
            if (r.status === 409 || r.status === 404) return (r.dados && r.dados.mensagem) || 'Não há o que mostrar aqui.';
            if (r.status === 429) return 'Muitas tentativas. Espere um minuto e tente de novo.';
            if (r.status === 401 || r.status === 419) return 'Sua sessão expirou. Recarregue a página.';
            return 'Não deu para buscar agora. Tente de novo.';
        };

        // Pede o texto; se a senha venceu, abre o modal e retoma o MESMO pedido depois dela.
        var executar = function (url, modo, nome, raiz, concluir, senha) {
            return pedir(url, modo, senha).then(function (r) {
                if (r.status === 200) {
                    fecharSenha();
                    concluir(r.dados.texto, r.dados.ocultar_em_segundos || 30);
                    return;
                }
                if (r.status === 428) {
                    abrirSenha({ url: url, modo: modo, nome: nome, raiz: raiz, concluir: concluir });
                    return;
                }
                if (r.status === 422 && pendente) {
                    var erros = (r.dados && r.dados.errors && r.dados.errors.senha) || [];
                    erroSenha(erros[0] || 'Senha incorreta.');
                    return;
                }
                fecharSenha();
                legenda(raiz, mensagemDeFalha(r), true);
            }).catch(function () {
                legenda(raiz, 'Sem conexão. Tente de novo.', true);
            });
        };

        var montarCurl = function (caixa, token) {
            return 'curl ' + caixa.getAttribute('data-curl-base') + '/v1/token \\\n  -H "Authorization: Bearer ' + token + '"';
        };

        // ── Validade: máscara + atalhos ──────────────────────────────────────────────────────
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

        var ecoEscopos = function () {
            var eco = document.querySelector('[data-escopos-eco]');
            if (!eco) return;
            var n = document.querySelectorAll('.api-escopo__check:checked').length;
            eco.textContent = n === 0 ? 'Nenhuma marcada.' : (n === 1 ? '1 API marcada.' : n + ' APIs marcadas.');
        };

        // ── Um ouvinte só, delegado ─────────────────────────────────────────────────────────
        document.addEventListener('click', function (evento) {
            var alvo = evento.target;

            var acao = alvo.closest('[data-revelavel-acao]');
            if (acao) {
                var raiz = acao.closest('[data-revelavel-raiz]');
                if (!raiz || acao.disabled) return;
                var url = raiz.getAttribute('data-revelar-url');
                var nome = raiz.getAttribute('data-revelavel-nome') || 'o token';

                if (acao.getAttribute('data-revelavel-acao') === 'mostrar') {
                    if (acao.getAttribute('aria-pressed') === 'true') { mascarar(raiz); return; }
                    executar(url, 'mostrar', nome, raiz, function (texto, segundos) { mostrar(raiz, texto, segundos); });
                    return;
                }

                // Copiar não desenha: o texto vai direto para a área de transferência. Se o navegador
                // recusar (Safari depois de um `fetch`), o texto aparece para ser copiado à mão.
                executar(url, 'copiar', nome, raiz, function (texto, segundos) {
                    escreverNaArea(texto).then(function () { marcarCopiado(acao); }, function () {
                        mostrar(raiz, texto, segundos, 'O navegador não deixou copiar sozinho: copie à mão.');
                    });
                });
                return;
            }

            var curl = alvo.closest('[data-curl-copiar]');
            if (curl) {
                var caixa = curl.closest('[data-curl-raiz]');
                var select = caixa.querySelector('[data-curl-select]');
                var opcao = select.options[select.selectedIndex];
                executar(select.value, 'copiar', opcao.textContent.trim(), caixa, function (texto) {
                    var comando = montarCurl(caixa, texto);
                    escreverNaArea(comando).then(function () { marcarCopiado(curl); }, function () {
                        caixa.querySelector('[data-curl-texto]').textContent = comando;
                        legenda(caixa, 'O navegador não deixou copiar sozinho: o comando completo está acima.', true);
                    });
                });
                return;
            }

            var botaoSegredo = alvo.closest('[data-segredo-acao]');
            if (botaoSegredo) {
                var raizSegredo = botaoSegredo.closest('[data-segredo]');
                var valorCaixa = raizSegredo ? raizSegredo.querySelector('[data-segredo-valor]') : null;
                if (!valorCaixa) return;

                var valor = valorCaixa.getAttribute('data-segredo-valor') || '';

                if (botaoSegredo.getAttribute('data-segredo-acao') === 'revelar') {
                    var oculto = valorCaixa.getAttribute('data-oculto') === '1';

                    valorCaixa.textContent = oculto ? valor : (valorCaixa.getAttribute('data-segredo-mascara') || '');
                    valorCaixa.setAttribute('data-oculto', oculto ? '0' : '1');
                    valorCaixa.style.color = oculto ? 'var(--ui-text)' : 'var(--ui-text-muted)';
                    valorCaixa.style.letterSpacing = oculto ? 'normal' : '0.14em';

                    botaoSegredo.setAttribute('aria-pressed', oculto ? 'true' : 'false');
                    botaoSegredo.setAttribute('title', oculto ? 'Ocultar' : 'Revelar');
                    var iconeRevelar = botaoSegredo.querySelector('[data-segredo-icone="revelar"]');
                    var iconeOcultar = botaoSegredo.querySelector('[data-segredo-icone="ocultar"]');
                    if (iconeRevelar) iconeRevelar.style.display = oculto ? 'none' : '';
                    if (iconeOcultar) iconeOcultar.style.display = oculto ? '' : 'none';
                    return;
                }

                // Copiar lê o atributo, NUNCA o texto desenhado: copiar não obriga a revelar.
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

        document.addEventListener('submit', function (evento) {
            if (!evento.target.matches || !evento.target.matches('[data-senha-form]')) return;
            evento.preventDefault();

            if (!pendente) { window.modalPainel('modal-confirmar-senha', false); return; }

            var campo = document.getElementById('tk-senha');
            var senha = campo ? campo.value : '';
            if (senha === '') { erroSenha('Digite a sua senha.'); return; }

            var p = pendente;
            executar(p.url, p.modo, p.nome, p.raiz, p.concluir, senha);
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
            var alvo = evento.target;
            if (alvo.classList && alvo.classList.contains('api-escopo__check')) {
                ecoEscopos();
                return;
            }
            if (alvo.matches && alvo.matches('[data-curl-select]')) {
                var caixa = alvo.closest('[data-curl-raiz]');
                var opcao = alvo.options[alvo.selectedIndex];
                caixa.querySelector('[data-curl-texto]').textContent = montarCurl(caixa, opcao.getAttribute('data-mascarado'));
            }
        });

        // Estado inicial (inclusive depois de uma navegação SPA, que repinta o `#app`): ecos do
        // formulário e os modais que o servidor mandou abrir (token criado, emissão com erro).
        var inicial = function () {
            var campo = document.querySelector('[data-validade-campo]');
            if (campo) ecoValidade(campo);
            ecoEscopos();
            if (typeof window.modalPainel === 'function') {
                document.querySelectorAll('[data-tk-abrir]').forEach(function (caixa) {
                    window.modalPainel(caixa.id, true);
                });
            }
        };
        inicial();
        document.addEventListener('spa:navegou', inicial);
    })();
</script>
