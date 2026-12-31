@push('structured-data')
    @include('landing_page.partials.breadcrumb-schema', [
        'trail' => [
            ['name' => 'Início', 'url' => url('/')],
            ['name' => 'Criar Conta Grátis', 'url' => url('/cadastro')],
        ],
    ])
@endpush

{{--
    Cadastro em ETAPAS (2026-08-16). Antes era uma parede de 14 campos numa página com header,
    rodapé e menu; agora é uma tela própria (landing_page/layouts/auth.blade.php): formulário
    numa coluna à esquerda, painel da marca à direita, uma pergunta de cada vez.

    O que mudou no questionário, e por quê:
      · `perfil_conta` ganhou "outra área" + texto livre — a plataforma deixou de atender só
        contador/advogado/imobiliária, e quem não se encaixava marcava "minha própria empresa",
        sumindo da leitura de funil.
      · `faturamento` saiu do cadastro (2026-08-21): não queremos pedir isso ao usuário na
        criação de conta. O tipo `faturamento` do CadastroOpcao e o dado em usuários existentes
        continuam existindo para quem já respondeu; só a pergunta some da tela.
      · `volume_consultas_mes` entrou no lugar: serve às cinco personas e é o que prevê recarga.
      · `desafio_principal` (dores contábeis) saiu; no lugar, "o que quer fazer primeiro", com
        lista por persona. A resposta vira o destino da primeira visita (whitelist no controller).
      · `cargo` deixou de ser obrigatório.

    2026-09-28 — cadastro enxuto: 2 etapas. Sai perfil isolado, sobrenome, cargo, volume e
    objetivo; entram CPF para todos, OAB, origem e UTM. A área de atuação vira chips na etapa 2,
    pré-marcados pela OAB/CNAE.

    A leitura obrigatória dos documentos legais migrou do modal pós-cadastro para a última etapa: a
    evidência de que o texto foi APRESENTADO (rolado até o fim) passou a ser condição para
    criar a conta, e não algo pedido depois que ela já existe. O POST de reconfirmação
    (/app/onboarding/confirmar-termos) continua sendo disparado logo após o signup — é ele que
    carimba a versão vigente nas colunas do titular.

    Mobile: o painel da direita não é conteúdo, é ambientação — some abaixo de lg e a coluna do
    formulário ocupa a tela inteira, com a marca e a barra de etapa no topo.
--}}

@php
    // Vocabulário do formulário vem do serviço: o que o admin editou no painel (cadastro_opcoes)
    // vence, e `config/cadastro.php` é o padrão de fábrica. Mesma fonte que a validação do signup
    // lê — divergir entre tela e servidor era como nascia campo obrigatório invisível.
    $opcoes = app(\App\Services\Cadastro\CadastroOpcoesService::class);
    $personas = $opcoes->personas();

    $personaSelecionada = in_array(request()->query('persona'), $opcoes->slugsDePersona(), true)
        ? request()->query('persona')
        : null;
    $origens = config('cadastro.origens', []);

    // Etapa 2 em dois níveis (2026-11-05): cartão de INTENÇÃO e, dentro dele, o SUBTIPO. Só o
    // subtipo persiste (`users.objetivo_inicial`); a intenção é a pergunta que agrupa, e o
    // destino da primeira visita sai do subtipo pela whitelist do controller.
    $intencoes = $opcoes->intencoes();

    // Antes de a pessoa marcar a área, a lista genérica de 'outro' é a que faz sentido — ela cai
    // na união das outras personas nas intenções em que não tem objetivo próprio.
    $personaDosObjetivos = $personaSelecionada ?: 'outro';
    $objetivosDaTela = $opcoes->objetivosPorIntencao($personaDosObjetivos);
    $escapesDaTela = $opcoes->objetivosSemIntencao($personaDosObjetivos);

    // Mapa completo para o JS repintar os chips quando a área mudar (ou quando o CNAE do CNPJ
    // sugerir uma). Só rótulo e slug: destino é decisão do servidor, nunca do navegador.
    $mapaObjetivos = collect($opcoes->slugsDePersona())
        ->mapWithKeys(fn (string $slug) => [$slug => [
            'intencoes' => collect($opcoes->objetivosPorIntencao($slug))
                ->map(fn (array $objetivos) => collect($objetivos)
                    ->map(fn (array $objetivo, string $chave) => ['slug' => $chave, 'label' => $objetivo['label']])
                    ->values()
                    ->all())
                ->all(),
            'escapes' => collect($opcoes->objetivosSemIntencao($slug))
                ->map(fn (array $objetivo, string $chave) => ['slug' => $chave, 'label' => $objetivo['label']])
                ->values()
                ->all(),
        ]])
        ->all();

    $totalEtapas = 2;
    $marca = \App\Support\Marca::nome();
@endphp

<section id="criar-conta" class="min-h-dvh grid grid-cols-1 lg:grid-cols-2 bg-white">

    {{-- ─────────────────────────── Coluna do formulário ─────────────────────────── --}}
    <div class="flex flex-col justify-center px-5 sm:px-8 lg:px-12 xl:px-20 py-8 sm:py-12">
        <div class="w-full max-w-[27rem] mx-auto">

            {{-- No mobile esta é a única marca da tela (o painel da direita não é renderizado). --}}
            <div class="lg:hidden mb-8 flex justify-center">
                <x-brand-lockup href="/inicio" size="md" />
            </div>

            {{-- Barra de etapa: progresso contínuo em vez de trilha clicável. Pular etapa
                 deixaria o formulário meio-preenchido chegar no POST final. --}}
            <div class="flex items-center gap-4">
                <div class="h-1 grow rounded-full bg-gray-200 overflow-hidden">
                    <div id="wizard-barra" class="h-full rounded-full transition-all duration-300" style="width: 50%; background-color: #0b1f3a"></div>
                </div>
                <span class="shrink-0 text-sm text-gray-500 tabular-nums">
                    Etapa <span data-fase-atual>1</span> de {{ $totalEtapas }}
                </span>
            </div>

            <div id="signup-alert" class="mt-5 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>

            {{-- Sem `required` nativo de propósito: campo obrigatório dentro de etapa escondida
                 trava o submit num controle não-focável ("not focusable"). Quem obriga é o JS
                 (etapa a etapa) e o servidor (POST final). `aria-required` mantém o leitor de
                 tela informado. --}}
            @if (\App\Services\Auth\LoginGoogle::ativo())
                <form id="iniciar-google" method="POST" action="{{ route('login.google') }}">@csrf</form>
            @endif
            <form id="signup-form" method="POST" action="{{ route('signup.post') }}" novalidate
                  class="mt-7"
                  data-total-fases="{{ $totalEtapas }}"
                  data-url-validar="{{ route('signup.validar-etapa') }}"
                  data-url-etapa="{{ route('signup.etapa') }}"
                  data-url-documento="{{ route('signup.consultar-documento') }}">
                @csrf
                <input type="hidden" name="form_versao" value="2">
                <input type="hidden" name="origem_utm" id="origem_utm" value="">

                {{-- ───── Etapa 1 — crie sua conta ───── --}}
                <section class="fase" data-fase="1" data-etapa-servidor="conta">
                    <h1 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">
                        Crie sua conta na <span style="color: #0b1f3a">{{ $marca }}</span>
                    </h1>
                    <p class="mt-2 text-[15px] text-gray-500">
                        Comece com {{ \App\Support\TrialOferta::comCondicao() }}.
                    </p>

                    @include('landing_page.auth._google', ['cadastroGoogle' => true])

                    <div class="mt-7 space-y-5">
                        <div>
                            <label for="nome" class="rotulo">Nome completo</label>
                            <input type="text" id="nome" name="nome" value="{{ old('nome') }}" autocomplete="name" aria-required="true" class="campo" placeholder="João da Silva">
                            <p class="field-error empty:hidden erro" data-error="nome">@error('nome'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="signup-email" class="rotulo">E-mail de acesso</label>
                            <input type="email" id="signup-email" name="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" aria-required="true" class="campo" placeholder="seuemail@empresa.com.br">
                            <p class="field-error empty:hidden erro" data-error="email">@error('email'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="telefone" class="rotulo">WhatsApp</label>
                            <input type="tel" id="telefone" name="telefone" value="{{ old('telefone') }}" autocomplete="tel" inputmode="tel" aria-required="true" class="campo" placeholder="(00) 00000-0000">
                            <p class="field-error empty:hidden erro" data-error="telefone">@error('telefone'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="senha" class="rotulo">Senha de acesso</label>
                            <div class="relative">
                                <input type="password" id="senha" name="senha" autocomplete="new-password" aria-required="true" class="campo" style="padding-right: 3rem" placeholder="Senha segura">
                                <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-500 hover:text-gray-600" data-target="senha" aria-label="Mostrar senha" tabindex="-1">
                                    <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                                </button>
                            </div>
                            {{-- Medidor: sinaliza força local (comprimento/variedade). O veredito de
                                 vazamento é do servidor, na checagem desta etapa. --}}
                            <div class="mt-2.5 flex items-center gap-2">
                                <div class="h-1 grow rounded-full bg-gray-200 overflow-hidden">
                                    <div id="senha-forca-barra" class="h-full w-0 rounded-full transition-all duration-200" style="background-color: #94a3b8"></div>
                                </div>
                                <span id="senha-forca-texto" class="w-16 text-right text-sm text-gray-500"></span>
                            </div>
                            <p class="ajuda">Mínimo de 8 caracteres, com uma letra e um número.</p>
                            <p class="field-error empty:hidden erro" data-error="senha">@error('senha'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="senha_confirmation" class="rotulo">Confirmar senha</label>
                            <div class="relative">
                                <input type="password" id="senha_confirmation" name="senha_confirmation" autocomplete="new-password" aria-required="true" class="campo" style="padding-right: 3rem" placeholder="Repita a senha">
                                <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-500 hover:text-gray-600" data-target="senha_confirmation" aria-label="Mostrar senha" tabindex="-1">
                                    <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                                </button>
                            </div>
                            <p class="field-error empty:hidden erro" data-error="senha_confirmation">@error('senha_confirmation'){{ $message }}@enderror</p>
                        </div>
                    </div>

                    <button type="button" data-fase-avancar class="btn-principal mt-7">Continuar</button>
                </section>

                {{-- ───── Etapa 2 — quem é você ───── --}}
                <section class="fase" data-fase="2" data-etapa-servidor="perfil" hidden>
                    <h2 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">Quem é você</h2>
                    <p class="mt-2 text-[15px] text-gray-500">Com o CNPJ a gente encontra o resto na Receita Federal.</p>

                    <div class="mt-7 space-y-5">
                        <div>
                            <label for="cpf" class="rotulo">Seu CPF</label>
                            <input type="text" id="cpf" name="cpf" value="{{ old('cpf') }}" inputmode="numeric" aria-required="true" class="campo" placeholder="000.000.000-00">
                            <p class="ajuda">É quem solicita as certidões em seu nome.</p>
                            <p class="field-error empty:hidden erro" data-error="cpf">@error('cpf'){{ $message }}@enderror</p>
                        </div>

                        <div data-bloco-cnpj>
                            <label for="documento" class="rotulo">CNPJ da empresa ou escritório</label>
                            <input type="text" id="documento" name="documento" value="{{ old('documento') }}" inputmode="numeric" aria-required="true" class="campo" placeholder="00.000.000/0000-00">
                            <p class="ajuda-doc empty:hidden" data-doc-info role="status" aria-live="polite"></p>
                            <p class="field-error empty:hidden erro" data-error="documento">@error('documento'){{ $message }}@enderror</p>
                            {{-- Aparece preenchido pela Receita; a pessoa pode corrigir. Escondido até
                                 haver o que mostrar — digitar razão social era o campo que sobrava. --}}
                            <div class="mt-3 hidden" data-campo="empresa">
                                <label for="empresa" class="rotulo">Razão social</label>
                                <input type="text" id="empresa" name="empresa" value="{{ old('empresa') }}" class="campo">
                            </div>
                        </div>

                        <label for="sem_cnpj" class="flex items-start gap-2.5 text-sm text-gray-600">
                            <input type="checkbox" id="sem_cnpj" name="sem_cnpj" value="1" @checked(old('sem_cnpj')) class="mt-0.5 h-4 w-4 shrink-0 rounded accent-[#0b1f3a]">
                            <span>Não tenho CNPJ (atuo como pessoa física)</span>
                        </label>

                        <div>
                            <span class="rotulo">OAB <span class="font-normal text-gray-500">(se for advogado)</span></span>
                            <div class="oab-linha">
                                <input type="text" id="oab_numero" name="oab_numero" value="{{ old('oab_numero') }}" inputmode="text" autocapitalize="characters" autocomplete="off" maxlength="10" class="campo" placeholder="Número" aria-label="Número da OAB">
                                <select id="oab_uf" name="oab_uf" class="campo" aria-label="UF da OAB">
                                    <option value="">UF</option>
                                    @foreach(\App\Support\Uf::TODAS as $uf)
                                        <option value="{{ $uf }}" @selected(old('oab_uf') === $uf)>{{ $uf }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <p class="field-error empty:hidden erro" data-error="oab_numero">@error('oab_numero'){{ $message }}@enderror</p>
                            <p class="field-error empty:hidden erro" data-error="oab_uf">@error('oab_uf'){{ $message }}@enderror</p>
                        </div>

                        <div>
                            <p class="rotulo">Área de atuação</p>
                            <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Área de atuação">
                                @foreach($personas as $opcaoPersona)
                                    <label class="opt-card opt-card--chip persona-opt" data-selecionado="{{ $personaSelecionada === $opcaoPersona['slug'] ? '1' : '0' }}">
                                        <span class="flex items-center gap-2">
                                            <input type="radio" name="perfil_conta" value="{{ $opcaoPersona['slug'] }}" @checked($personaSelecionada === $opcaoPersona['slug']) class="h-4 w-4 shrink-0 accent-[#0b1f3a]">
                                            <span class="opt-titulo">{{ $opcaoPersona['label'] }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <p class="ajuda empty:hidden" data-persona-motivo></p>
                            <p class="field-error empty:hidden erro" data-error="perfil_conta">@error('perfil_conta'){{ $message }}@enderror</p>
                        </div>

                        <div class="hidden" data-campo="persona_outro">
                            <label for="persona_outro" class="rotulo">Qual é a sua área?</label>
                            <input type="text" id="persona_outro" name="persona_outro" value="{{ old('persona_outro') }}" maxlength="120" class="campo" placeholder="Ex.: banco, seguradora, RH, cartório">
                            <p class="field-error empty:hidden erro" data-error="persona_outro">@error('persona_outro'){{ $message }}@enderror</p>
                        </div>

                        {{-- ───── O que você quer fazer primeiro (2026-11-05) ─────
                             Quatro cartões de intenção; o segundo nível (que tipo de consulta,
                             investigar o quê) abre SÓ embaixo do cartão escolhido. É o que
                             mantém o peso de uma pergunta com a granularidade de duas.

                             Vem depois da área de propósito, embora o mockup aprovado mostrasse
                             os cartões no topo: os chips do segundo nível são filtrados pela
                             persona, e é o CNPJ (CNAE) logo acima que a pré-marca. Perguntar a
                             intenção primeiro faria o segundo nível trocar de rótulo debaixo da
                             mão de quem já tinha lido.

                             Nada aqui é obrigatório: sem JS, ou com a aba aberta durante o
                             deploy, o POST chega sem os dois campos e o destino volta a ser o
                             primeiro objetivo da persona. --}}
                        <div data-bloco-intencao data-objetivos="{{ json_encode($mapaObjetivos) }}">
                            <p class="rotulo">O que você quer fazer primeiro</p>
                            <div class="intencao-grid" role="radiogroup" aria-label="O que você quer fazer primeiro">
                                @foreach($intencoes as $slugIntencao => $intencao)
                                    <label class="opt-card intencao-card" data-intencao="{{ $slugIntencao }}" data-selecionado="0">
                                        <input type="radio" name="intencao" value="{{ $slugIntencao }}" @checked(old('intencao') === $slugIntencao)>
                                        <span class="intencao-icone" aria-hidden="true">
                                            @include('landing_page.partials.icone-intencao', ['icone' => $intencao['icone']])
                                        </span>
                                        <span class="min-w-0">
                                            <span class="opt-titulo">{{ $intencao['label'] }}</span>
                                            <span class="opt-ajuda">{{ $intencao['ajuda'] }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>

                            @foreach($intencoes as $slugIntencao => $intencao)
                                <div class="subtipos" data-subtipos="{{ $slugIntencao }}" hidden>
                                    <p class="subtipos__pergunta">{{ $intencao['pergunta'] }}</p>
                                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ $intencao['pergunta'] }}">
                                        @foreach($objetivosDaTela[$slugIntencao] ?? [] as $slugObjetivo => $objetivo)
                                            <label class="opt-card opt-card--chip subtipo-opt" data-selecionado="0">
                                                <input type="radio" name="objetivo_inicial" value="{{ $slugObjetivo }}" @checked(old('objetivo_inicial') === $slugObjetivo)>
                                                <span class="opt-titulo">{{ $objetivo['label'] }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach

                            @if($escapesDaTela !== [])
                                <div class="escape-linha" data-escapes>
                                    @foreach($escapesDaTela as $slugEscape => $escape)
                                        <label class="escape-opt" data-selecionado="0">
                                            <input type="radio" name="objetivo_inicial" value="{{ $slugEscape }}" @checked(old('objetivo_inicial') === $slugEscape)>
                                            <span>{{ $escape['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif

                            <p class="field-error empty:hidden erro" data-error="objetivo_inicial">@error('objetivo_inicial'){{ $message }}@enderror</p>
                            <p class="field-error empty:hidden erro" data-error="intencao">@error('intencao'){{ $message }}@enderror</p>
                        </div>

                        <div>
                            <label for="origem_cadastro" class="rotulo">Como nos conheceu?</label>
                            <select id="origem_cadastro" name="origem_cadastro" aria-required="true" class="campo">
                                <option value="">Selecione</option>
                                @foreach($origens as $slug => $rotulo)
                                    <option value="{{ $slug }}" @selected(old('origem_cadastro') === $slug)>{{ $rotulo }}</option>
                                @endforeach
                            </select>
                            <p class="field-error empty:hidden erro" data-error="origem_cadastro">@error('origem_cadastro'){{ $message }}@enderror</p>
                        </div>
                    </div>

                    {{-- Leitura OBRIGATÓRIA: a caixa nasce travada e só o leitor em modal (que exige
                         rolar até o fim) libera. É esta a prova de que o texto foi apresentado —
                         antes ela era colhida depois da conta criada, no modal de boas-vindas. --}}
                    <div class="mt-6 rounded-lg border border-gray-200 p-4 space-y-3">
                        <p class="text-sm font-semibold text-slate-900">Documentos legais</p>
                        <div class="space-y-2">
                            @foreach([\App\Support\DocumentoLegal::TERMOS, \App\Support\DocumentoLegal::PRIVACIDADE] as $doc_slug)
                                <button type="button"
                                        data-legal-abrir="{{ $doc_slug }}"
                                        data-legal-modo="marcar"
                                        data-legal-alvo="#signup-doc-{{ $doc_slug }}"
                                        class="w-full flex items-center justify-between gap-3 rounded-lg border border-gray-200 px-3 py-2.5 text-left hover:border-gray-300 hover:bg-gray-50 transition-colors">
                                    <span class="min-w-0 flex items-center gap-2">
                                        <span id="signup-doc-{{ $doc_slug }}-ok" class="hidden text-[14px] font-bold" style="color: #047857">&check;</span>
                                        <span class="min-w-0">
                                            <span class="block text-[14px] font-medium text-slate-900 leading-tight">{{ \App\Support\DocumentoLegal::titulo($doc_slug) }}</span>
                                            <span class="block text-sm text-gray-500">Versão {{ \App\Support\DocumentoLegal::versao($doc_slug) }}</span>
                                        </span>
                                    </span>
                                    <span class="shrink-0 rounded-md px-3 py-1.5 text-sm font-semibold text-white" style="background-color: #0b1f3a">Ler</span>
                                </button>
                                <input type="checkbox" id="signup-doc-{{ $doc_slug }}" class="hidden" data-signup-doc>
                            @endforeach
                        </div>

                        <label for="terms_aceitos" class="flex items-start gap-2.5 text-sm text-gray-600">
                            <input type="checkbox" id="terms_aceitos" name="terms_aceitos" value="1" disabled @checked(old('terms_aceitos')) class="mt-0.5 h-4 w-4 shrink-0 rounded accent-[#0b1f3a] disabled:opacity-40">
                            <span>Li e concordo com os Termos de Uso e a Política de Privacidade nas versões acima. Registramos o aceite com versão, data, IP e navegador.</span>
                        </label>
                        <p class="field-error empty:hidden erro" data-error="terms_aceitos">@error('terms_aceitos'){{ $message }}@enderror</p>
                    </div>

                    <label for="marketing_opt_in" class="mt-4 flex items-start gap-2.5 text-sm text-gray-600">
                        <input type="checkbox" id="marketing_opt_in" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in')) class="mt-0.5 h-4 w-4 shrink-0 rounded accent-[#0b1f3a]">
                        <span>Quero receber novidades e conteúdos sobre {{ $marca }} por e-mail.</span>
                    </label>

                    <button type="submit" id="signup-submit-btn" class="btn-principal mt-7">
                        Criar conta grátis
                    </button>
                    <div class="mt-2 text-center">
                        <button type="button" data-fase-voltar class="btn-voltar">Voltar</button>
                    </div>
                </section>
            </form>

            <div class="mt-8 space-y-1.5 text-center text-[14px]">
                <p class="text-gray-500">
                    Já possui uma conta?
                    <a href="{{ route('login') }}" class="font-semibold" style="color: #0b1f3a">Fazer login</a>
                </p>
                <p class="text-gray-500">
                    Precisa de ajuda?
                    <a href="{{ route('agendar') }}" class="font-semibold" style="color: #0b1f3a">Fale com nosso time</a>
                </p>
            </div>
        </div>
    </div>

    {{-- ───────────────── Painel da marca (ambientação; some no mobile) ─────────────────
         Mesmo parcial da tela de login: as duas portas de entrada compartilham a metade
         direita, o vocabulário de campo e o layout. --}}
    @include('landing_page.partials.auth-aside')


    <x-legal-leitor />
</section>
