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

    A leitura obrigatória dos documentos legais migrou do modal pós-cadastro para a etapa 5: a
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
    $objetivos = $opcoes->objetivosPorPersona();

    $personaSelecionada = in_array(request()->query('persona'), $opcoes->slugsDePersona(), true)
        ? request()->query('persona')
        : 'empresa';

    $totalEtapas = 5;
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
                    <div id="wizard-barra" class="h-full rounded-full transition-all duration-300" style="width: 20%; background-color: #0b1f3a"></div>
                </div>
                <span class="shrink-0 text-[13px] text-gray-500 tabular-nums">
                    Etapa <span data-fase-atual>1</span> de {{ $totalEtapas }}
                </span>
            </div>

            <div id="signup-alert" class="mt-5 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert"></div>

            {{-- Sem `required` nativo de propósito: campo obrigatório dentro de etapa escondida
                 trava o submit num controle não-focável ("not focusable"). Quem obriga é o JS
                 (etapa a etapa) e o servidor (POST final). `aria-required` mantém o leitor de
                 tela informado. --}}
            <form id="signup-form" method="POST" action="{{ route('signup.post') }}" novalidate
                  class="mt-7"
                  data-total-fases="{{ $totalEtapas }}"
                  data-url-validar="{{ route('signup.validar-etapa') }}"
                  data-url-etapa="{{ route('signup.etapa') }}"
                  data-url-documento="{{ route('signup.consultar-documento') }}">
                @csrf

                {{-- ───── Etapa 1 — perfil ───── --}}
                <section class="fase" data-fase="1">
                    <h1 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">
                        Bem-vindo à <span style="color: #0b1f3a">{{ $marca }}</span>!
                    </h1>
                    <p class="mt-2 text-[15px] text-gray-500">
                        Configure sua conta e comece com {{ \App\Support\TrialOferta::comCondicao() }}.
                    </p>

                    <p class="mt-7 mb-3 text-[15px] font-semibold text-slate-900">Você está cadastrando…</p>

                    <div class="space-y-2.5" role="radiogroup" aria-label="Tipo de conta">
                        @foreach($personas as $opcaoPersona)
                            <label class="opt-card persona-opt" data-selecionado="{{ $personaSelecionada === $opcaoPersona['slug'] ? '1' : '0' }}">
                                <span class="flex items-center gap-2.5">
                                    <input type="radio" name="perfil_conta" value="{{ $opcaoPersona['slug'] }}" @checked($personaSelecionada === $opcaoPersona['slug']) class="h-4 w-4 shrink-0 accent-[#0b1f3a]">
                                    <span class="opt-titulo">{{ $opcaoPersona['label'] }}</span>
                                </span>
                                <span class="opt-ajuda pl-[26px]">{{ $opcaoPersona['ajuda'] }}</span>
                            </label>
                        @endforeach
                    </div>

                    {{-- Só para 'outro'. É por aqui que a próxima vertical aparece com dado real. --}}
                    <div class="mt-4 hidden" data-campo="persona_outro">
                        <label for="persona_outro" class="rotulo">Qual é a sua área?</label>
                        <input type="text" id="persona_outro" name="persona_outro" value="{{ old('persona_outro') }}" maxlength="120" aria-required="true"
                               class="campo" placeholder="Ex.: banco, seguradora, RH, cartório">
                        <p class="field-error empty:hidden erro" data-error="persona_outro">@error('persona_outro'){{ $message }}@enderror</p>
                    </div>

                    <p class="field-error empty:hidden erro" data-error="perfil_conta">@error('perfil_conta'){{ $message }}@enderror</p>

                    <button type="button" data-fase-avancar class="btn-principal mt-7">Continuar</button>
                </section>

                {{-- ───── Etapa 2 — dados de contato ───── --}}
                <section class="fase" data-fase="2" data-etapa-servidor="dados" hidden>
                    <h2 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">Seus dados</h2>
                    <p class="mt-2 text-[15px] text-gray-500">
                        O e-mail é o seu acesso e o canal do aviso quando uma consulta fica pronta.
                    </p>

                    <div class="mt-7 space-y-5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label for="nome" class="rotulo">Nome</label>
                                <input type="text" id="nome" name="nome" value="{{ old('nome') }}" autocomplete="given-name" aria-required="true" class="campo" placeholder="João">
                                <p class="field-error empty:hidden erro" data-error="nome">@error('nome'){{ $message }}@enderror</p>
                            </div>
                            <div>
                                <label for="sobrenome" class="rotulo">Sobrenome</label>
                                <input type="text" id="sobrenome" name="sobrenome" value="{{ old('sobrenome') }}" autocomplete="family-name" aria-required="true" class="campo" placeholder="Silva">
                                <p class="field-error empty:hidden erro" data-error="sobrenome">@error('sobrenome'){{ $message }}@enderror</p>
                            </div>
                        </div>
                        <div>
                            <label for="signup-email" class="rotulo">E-mail de acesso</label>
                            <input type="email" id="signup-email" name="email" value="{{ old('email') }}" autocomplete="email" inputmode="email" aria-required="true" class="campo" placeholder="seuemail@empresa.com.br">
                            <p class="field-error empty:hidden erro" data-error="email">@error('email'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="telefone" class="rotulo">Telefone</label>
                            <input type="tel" id="telefone" name="telefone" value="{{ old('telefone') }}" autocomplete="tel" inputmode="tel" aria-required="true" class="campo" placeholder="(67) 99984-4366">
                            <p class="field-error empty:hidden erro" data-error="telefone">@error('telefone'){{ $message }}@enderror</p>
                        </div>
                    </div>

                    <button type="button" data-fase-avancar class="btn-principal mt-7">Continuar</button>
                    <div class="mt-2 text-center">
                        <button type="button" data-fase-voltar class="btn-voltar">Voltar</button>
                    </div>
                </section>

                {{-- ───── Etapa 3 — senha ───── --}}
                <section class="fase" data-fase="3" data-etapa-servidor="acesso" hidden>
                    <h2 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">Crie sua senha</h2>
                    <p class="mt-2 text-[15px] text-gray-500">
                        Mínimo de 8 caracteres, com uma letra e um número. Senha que já apareceu em vazamento público é recusada.
                    </p>

                    <div class="mt-7 space-y-5">
                        <div>
                            <label for="senha" class="rotulo">Senha de acesso</label>
                            <div class="relative">
                                <input type="password" id="senha" name="senha" autocomplete="new-password" aria-required="true" class="campo" style="padding-right: 3rem" placeholder="Senha segura">
                                <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-400 hover:text-gray-600" data-target="senha" aria-label="Mostrar senha" tabindex="-1">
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
                                <span id="senha-forca-texto" class="w-14 text-right text-[12px] text-gray-500"></span>
                            </div>
                            <p class="field-error empty:hidden erro" data-error="senha">@error('senha'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="senha_confirmation" class="rotulo">Confirmar senha</label>
                            <div class="relative">
                                <input type="password" id="senha_confirmation" name="senha_confirmation" autocomplete="new-password" aria-required="true" class="campo" style="padding-right: 3rem" placeholder="Repita a senha">
                                <button type="button" class="senha-toggle absolute inset-y-0 right-0 flex items-center px-4 text-gray-400 hover:text-gray-600" data-target="senha_confirmation" aria-label="Mostrar senha" tabindex="-1">
                                    <svg class="icon-eye w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12s3.75-7.5 9.75-7.5 9.75 7.5 9.75 7.5-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="icon-eye-off w-5 h-5 hidden" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.22A10.5 10.5 0 002.25 12s3.75 7.5 9.75 7.5c1.6 0 3.06-.38 4.35-1.01M9.88 5.09A10.6 10.6 0 0112 4.5c6 0 9.75 7.5 9.75 7.5a17 17 0 01-2.83 3.74M9.9 9.9a3 3 0 104.2 4.2M3 3l18 18"/></svg>
                                </button>
                            </div>
                            <p class="field-error empty:hidden erro" data-error="senha_confirmation">@error('senha_confirmation'){{ $message }}@enderror</p>
                        </div>
                    </div>

                    <button type="button" data-fase-avancar class="btn-principal mt-7">Continuar</button>
                    <div class="mt-2 text-center">
                        <button type="button" data-fase-voltar class="btn-voltar">Voltar</button>
                    </div>
                </section>

                {{-- ───── Etapa 4 — empresa ───── --}}
                <section class="fase" data-fase="4" data-etapa-servidor="empresa" hidden>
                    <h2 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900" data-titulo-empresa>Dados da empresa</h2>
                    <p class="mt-2 text-[15px] text-gray-500" id="persona-ajuda">
                        Cadastre os dados da sua própria empresa — é ela que você vai monitorar.
                    </p>

                    <div class="mt-7 space-y-5">
                        <div>
                            <label for="empresa" class="rotulo">Empresa</label>
                            <input type="text" id="empresa" name="empresa" value="{{ old('empresa') }}" aria-required="true" class="campo" placeholder="Nome da empresa">
                            <p class="field-error empty:hidden erro" data-error="empresa">@error('empresa'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="documento" class="rotulo">CPF ou CNPJ</label>
                            {{-- Placeholder curto: o exemplo com os dois formatos estourava a
                                 largura do campo em tela de 390px e ficava cortado no meio. --}}
                            <input type="text" id="documento" name="documento" value="{{ old('documento') }}" inputmode="numeric" aria-required="true" class="campo" placeholder="000.000.000-00">
                            <p id="documento-ajuda" class="ajuda">CPF ou CNPJ da sua empresa.</p>
                            {{-- Retorno da ficha pública da Receita (grátis, ver PrefillCadastroService).
                                 NUNCA barra: `--aviso` é amarelo e informativo, `--ok` é confirmação.
                                 Vazio e escondido por padrão — `empty:hidden` some sozinho quando o JS
                                 limpa o texto, sem precisar mexer em classe. --}}
                            <p class="ajuda-doc empty:hidden" data-doc-info role="status" aria-live="polite"></p>
                            <p class="field-error empty:hidden erro" data-error="documento">@error('documento'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="cpf" class="rotulo">CPF do responsável</label>
                            <input type="text" id="cpf" name="cpf" value="{{ old('cpf') }}" inputmode="numeric" class="campo" placeholder="000.000.000-00">
                            <p id="cpf-ajuda" class="ajuda">Opcional. Solicitante das certidões judiciais, quando você pedir alguma.</p>
                            <p class="field-error empty:hidden erro" data-error="cpf">@error('cpf'){{ $message }}@enderror</p>
                        </div>
                        <div>
                            <label for="cargo" class="rotulo">Cargo <span class="font-normal text-gray-400">(opcional)</span></label>
                            <input type="text" id="cargo" name="cargo" value="{{ old('cargo') }}" class="campo" placeholder="Ex.: Contador, Financeiro, Sócio">
                            <p class="field-error empty:hidden erro" data-error="cargo">@error('cargo'){{ $message }}@enderror</p>
                        </div>

                        <div>
                            <label for="volume_consultas_mes" class="rotulo">Consultas por mês</label>
                            <select id="volume_consultas_mes" name="volume_consultas_mes" aria-required="true" class="campo">
                                <option value="">Selecione</option>
                                @foreach($opcoes->volumes() as $valor => $label)
                                    <option value="{{ $valor }}" @selected(old('volume_consultas_mes') === $valor)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="ajuda">Estimativa, só para dimensionar o saldo. Nada trava se você passar disso.</p>
                            <p class="field-error empty:hidden erro" data-error="volume_consultas_mes">@error('volume_consultas_mes'){{ $message }}@enderror</p>
                        </div>
                    </div>

                    <button type="button" data-fase-avancar class="btn-principal mt-7">Continuar</button>
                    <div class="mt-2 text-center">
                        <button type="button" data-fase-voltar class="btn-voltar">Voltar</button>
                    </div>
                </section>

                {{-- ───── Etapa 5 — objetivo + documentos legais ───── --}}
                <section class="fase" data-fase="5" hidden>
                    <h2 class="text-[26px] sm:text-[30px] font-bold leading-tight text-slate-900">O que você quer fazer primeiro?</h2>
                    <p class="mt-2 text-[15px] text-gray-500">
                        Abrimos essa tela assim que a conta existir. Todo o resto continua disponível.
                    </p>

                    {{-- Um bloco por persona; o JS mostra o da persona escolhida e DESABILITA os
                         demais, para que nenhum valor de outra vertical seja enviado. --}}
                    <div class="mt-7">
                        {{-- `$opcoesDoObjetivo`, não `$opcoes`: `$opcoes` é o CadastroOpcoesService
                             declarado no topo, e o @foreach do Blade escreve na MESMA escopo —
                             sombrear aqui deixa fatal qualquer `$opcoes->…` acrescentado depois
                             desta linha. --}}
                        @foreach($objetivos as $personaObjetivo => $opcoesDoObjetivo)
                            <div class="space-y-2.5 hidden" data-objetivos-persona="{{ $personaObjetivo }}">
                                @foreach($opcoesDoObjetivo as $slug => $opcao)
                                    <label class="opt-card objetivo-opt" data-selecionado="{{ old('objetivo_inicial') === $slug ? '1' : '0' }}">
                                        <span class="flex items-center gap-2.5">
                                            <input type="radio" name="objetivo_inicial" value="{{ $slug }}" disabled
                                                   @checked(old('objetivo_inicial') === $slug)
                                                   class="h-4 w-4 shrink-0 accent-[#0b1f3a]">
                                            <span class="opt-titulo">{{ $opcao['label'] }}</span>
                                        </span>
                                        <span class="opt-ajuda pl-[26px]">{{ $opcao['ajuda'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endforeach
                        <p class="field-error empty:hidden erro" data-error="objetivo_inicial">@error('objetivo_inicial'){{ $message }}@enderror</p>
                    </div>

                    {{-- Leitura OBRIGATÓRIA: a caixa nasce travada e só o leitor em modal (que exige
                         rolar até o fim) libera. É esta a prova de que o texto foi apresentado —
                         antes ela era colhida depois da conta criada, no modal de boas-vindas. --}}
                    <div class="mt-6 rounded-lg border border-gray-200 p-4 space-y-3">
                        <p class="text-[13px] font-semibold text-slate-900">Documentos legais</p>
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
                                            <span class="block text-[12px] text-gray-500">Versão {{ \App\Support\DocumentoLegal::versao($doc_slug) }}</span>
                                        </span>
                                    </span>
                                    <span class="shrink-0 rounded-md px-3 py-1.5 text-[12px] font-semibold text-white" style="background-color: #0b1f3a">Ler</span>
                                </button>
                                <input type="checkbox" id="signup-doc-{{ $doc_slug }}" class="hidden" data-signup-doc>
                            @endforeach
                        </div>

                        <label for="terms_aceitos" class="flex items-start gap-2.5 text-[13px] text-gray-600">
                            <input type="checkbox" id="terms_aceitos" name="terms_aceitos" value="1" disabled @checked(old('terms_aceitos')) class="mt-0.5 h-4 w-4 shrink-0 rounded accent-[#0b1f3a] disabled:opacity-40">
                            <span>Li e concordo com os Termos de Uso e a Política de Privacidade nas versões acima. Registramos o aceite com versão, data, IP e navegador.</span>
                        </label>
                        <p class="field-error empty:hidden erro" data-error="terms_aceitos">@error('terms_aceitos'){{ $message }}@enderror</p>
                    </div>

                    <label for="marketing_opt_in" class="mt-4 flex items-start gap-2.5 text-[13px] text-gray-600">
                        <input type="checkbox" id="marketing_opt_in" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in')) class="mt-0.5 h-4 w-4 shrink-0 rounded accent-[#0b1f3a]">
                        <span>Quero receber novidades e conteúdos sobre {{ $marca }} por e-mail.</span>
                    </label>

                    <button type="submit" id="signup-submit-btn" class="btn-principal mt-7">
                        Criar conta com @brl(config('trial.saldo_reais')) grátis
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
