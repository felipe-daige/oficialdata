<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ConsentLog;
use App\Models\LandingLead;
use App\Models\User;
use App\Notifications\BoasVindasNotification;
use App\Services\Accounts\AccountService;
use App\Services\Auth\LoginGoogle;
use App\Services\Lgpd\ConsentLogService;
use App\Services\SaldoService;
use App\Support\Documento;
use App\Support\Marca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        protected SaldoService $saldoService,
        protected AccountService $accountService,
        protected \App\Services\Cadastro\CadastroOpcoesService $opcoes,
    ) {}

    public function showLogin(Request $request)
    {
        if (! view()->exists('landing_page.auth.login')) {
            abort(404);
        }

        if (Auth::check()) {
            // Colaborador sem o módulo `painel` não pode ser jogado no dashboard: o gate
            // devolveria 403 sem saída. AccountContext resolve a primeira tela que ele abre.
            $destino = \App\Support\AccountContext::rotaInicialParaUsuario(Auth::user());

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Você já está logado',
                    'redirect' => $destino,
                ]);
            }

            return redirect($destino);
        }

        // Caso 2 (sessão expirada durante navegação AJAX): o front manda o usuário
        // pra /login?redirect=<página> e nós guardamos esse destino como url.intended
        // pra que `login()` devolva ele após autenticar. Validado contra open-redirect.
        $intended = $this->intendedFromQuery($request->query('redirect'));
        if ($intended !== null) {
            $request->session()->put('url.intended', $intended);
        }

        // A passagem da API continua autenticando na plataforma. O destino já guardado
        // distingue sua apresentação sem criar outro formulário ou fluxo de credenciais.
        $loginApi = parse_url((string) $request->session()->get('url.intended', ''), PHP_URL_PATH) === '/app/api/conectar';
        $loginView = $loginApi ? 'auth.login-api' : 'auth.login';

        if ($request->ajax()) {
            return response()->view('landing_page.'.$loginView)->header('Cache-Control', 'no-store');
        }

        // Tela PRÓPRIA (mesmo layout do /cadastro) desde 2026-08-19: o login vivia no
        // `layouts/public`, com header, menu de soluções e rodapé em volta de um cartão cinza
        // — outro produto visual em relação ao cadastro, que é a outra metade da mesma porta.
        return response()->view('landing_page.layouts.auth', [
            'initialView' => $loginView,
            'seo' => [
                'title' => $loginApi ? 'Login API | OficialData' : 'Login | OficialData',
                'description' => $loginApi
                    ? 'Acesse o espaço API da OficialData para gerenciar tokens, acompanhar chamadas e conferir saldo e consumo.'
                    : 'Acesse sua conta OficialData para consultar fontes oficiais, acompanhar monitoramentos e organizar sua operação.',
                'canonical' => $loginApi ? Marca::urlApi('/entrar') : Marca::url().'/login',
                'robots' => 'noindex,follow',
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function showAgendar(Request $request)
    {
        if (! view()->exists('landing_page.auth.agendar')) {
            abort(404);
        }

        $email = trim((string) $request->query('email', ''));
        $whatsAppMessage = 'Olá! Quero falar com a OficialData sobre a plataforma.';

        if ($email !== '') {
            $whatsAppMessage = "Olá! Quero falar com a OficialData sobre a plataforma. Meu e-mail é {$email}.";
        }

        if ($request->ajax()) {
            return view('landing_page.auth.agendar', [
                'whatsAppUrl' => config('support.comercial_whatsapp_url').'?text='.rawurlencode($whatsAppMessage),
            ]);
        }

        return view('landing_page.layouts.public', [
            'initialView' => 'auth.agendar',
            'seo' => [
                'title' => 'Contato Comercial | OficialData',
                'description' => 'Fale com a OficialData por WhatsApp ou e-mail e entenda como a plataforma se encaixa na sua operação contábil, jurídica ou imobiliária.',
                'canonical' => Marca::url().'/agendar',
                // Está no sitemap: `noindex` aqui fazia o Search Console acusar "URL enviada marcada
                // como noindex". Página de contato também responde à busca pela marca.
                'robots' => 'index,follow',
                'og_type' => 'website',
                'og_title' => 'Contato comercial | OficialData',
            ],
            'whatsAppUrl' => config('support.comercial_whatsapp_url').'?text='.rawurlencode($whatsAppMessage),
        ]);
    }

    public function showSignup(Request $request)
    {
        if (! view()->exists('landing_page.auth.criar-conta')) {
            abort(404);
        }

        if (Auth::check()) {
            // Colaborador sem o módulo `painel` não pode ser jogado no dashboard: o gate
            // devolveria 403 sem saída. AccountContext resolve a primeira tela que ele abre.
            $destino = \App\Support\AccountContext::rotaInicialParaUsuario(Auth::user());

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Você já está logado',
                    'redirect' => $destino,
                ]);
            }

            return redirect($destino);
        }

        if ($request->filled('email') && ! session()->hasOldInput('email')) {
            session()->flashInput(['email' => $request->query('email')]);
        }

        if ($request->ajax()) {
            return view('landing_page.auth.criar-conta');
        }

        // Layout PRÓPRIO (2026-08-16): o cadastro em fases ocupa a tela inteira, sem o header e
        // o rodapé do site. Cada saída visível na tela era uma chance de abandonar no meio do
        // wizard; aqui sobra um link discreto de volta.
        return view('landing_page.layouts.auth', [
            'initialView' => 'auth.criar-conta',
            'seo' => [
                'title' => 'Criar Conta Grátis | OficialData',
                'description' => 'Crie sua conta grátis na OficialData e solicite '.\App\Support\TrialOferta::valorEPrazo().' para testar em casos reais.',
                'canonical' => Marca::url().'/cadastro',
                'robots' => 'index,follow',
                'og_type' => 'website',
                'og_title' => 'Crie sua conta grátis | OficialData',
            ],
        ]);
    }

    public function showTerms(Request $request)
    {
        if (! view()->exists('landing_page.paginas.termos')) {
            abort(404);
        }

        if ($request->ajax()) {
            return view('landing_page.paginas.termos');
        }

        return view('landing_page.layouts.public', [
            'initialView' => 'paginas.termos',
            'seo' => [
                'title' => 'Termos de Uso | OficialData',
                'description' => 'Leia os termos de uso da OficialData para o uso das páginas públicas, canais de contato e plataforma.',
                'canonical' => Marca::url().'/termos',
                'robots' => 'index,follow',
                'og_type' => 'website',
                'og_title' => 'Termos de uso | OficialData',
            ],
        ]);
    }

    public function showPrivacy(Request $request)
    {
        if (! view()->exists('landing_page.paginas.privacidade')) {
            abort(404);
        }

        if ($request->ajax()) {
            return view('landing_page.paginas.privacidade');
        }

        return view('landing_page.layouts.public', [
            'initialView' => 'paginas.privacidade',
            'seo' => [
                'title' => 'Política de Privacidade | OficialData',
                'description' => 'Veja como a OficialData coleta, utiliza e protege dados pessoais em seus canais públicos e fluxos comerciais.',
                'canonical' => Marca::url().'/privacidade',
                'robots' => 'index,follow',
                'og_type' => 'website',
                'og_title' => 'Política de privacidade | OficialData',
            ],
        ]);
    }

    public function iniciarGoogle(Request $request, LoginGoogle $google)
    {
        abort_unless(LoginGoogle::ativo() && Auth::guest(), 404);

        return redirect()->away($google->iniciar($request))->header('Cache-Control', 'no-store');
    }

    public function retornarGoogle(Request $request, LoginGoogle $google)
    {
        abort_unless(LoginGoogle::ativo() && Auth::guest(), 404);

        $perfil = $google->identificar($request);
        $falha = fn () => redirect()->route('login')->withErrors([
            'email' => 'Não foi possível entrar com o Google. Tente novamente ou use sua senha.',
        ]);
        if (! $perfil) {
            return $falha();
        }

        $user = User::where('google_sub', $perfil['sub'])->first();
        if ($user) {
            if (mb_strtolower($user->email) !== $perfil['email'] || $user->bloqueado_em !== null) {
                return $falha();
            }
            Auth::login($user);

            return $this->concluirLogin($request);
        }

        $conta = User::whereRaw('lower(email) = ?', [$perfil['email']])->first();
        if ($conta && ($conta->google_sub !== null || $conta->bloqueado_em !== null || $conta->password_change_required)) {
            return $falha();
        }

        $google->proporVinculo($request, $perfil);

        return redirect()->route($conta ? 'login' : 'signup')->withInput(['email' => $conta?->email ?? $perfil['email']]);
    }

    public function login(Request $request)
    {
        try {
            $request->validate([
                'email' => 'required|email',
                'password' => 'required|min:8',
            ], [
                'email.required' => 'O campo email é obrigatório',
                'email.email' => 'O campo email deve ser um email válido',
                'password.required' => 'O campo senha é obrigatório',
                'password.min' => 'A senha deve ter pelo menos 8 caracteres',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dados inválidos',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors())->withInput();
        }

        $credentials = $request->only('email', 'password');

        $user = Auth::attempt($credentials, $request->boolean('remember'));

        if (! $user) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Email ou senha inválidos',
                ], 401);
            }

            return back()->withErrors(['email' => 'Email ou senha inválidos'])->withInput();
        }

        return $this->concluirLogin($request);
    }

    private function concluirLogin(Request $request)
    {
        // Conta suspensa: não autentica (defesa junto com EnsureNaoBloqueado).
        if (Auth::user()?->bloqueado_em !== null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $mensagemContaSuspensa = 'Sua conta está temporariamente suspensa. Fale com o suporte pelo WhatsApp para regularizar o acesso.';

            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $mensagemContaSuspensa,
                    'support' => true,
                    'support_url' => config('support.comercial_whatsapp_url'),
                    'support_label' => 'Falar no WhatsApp',
                ], 403);
            }

            return back()->withErrors(['email' => $mensagemContaSuspensa])->withInput();
        }

        if ($request->isMethod('post')) {
            app(LoginGoogle::class)->vincular($request, Auth::user());
        }

        // Anti session-fixation: novo ID de sessão após autenticar.
        // regenerate() preserva os dados da sessão (incl. url.intended).
        $request->session()->regenerate();

        Log::info('Login bem-sucedido', ['user_id' => Auth::id()]);

        // Volta para a página que o usuário tentou acessar antes de ser mandado
        // ao login (url.intended, guardada pelo middleware auth no caso 1 ou por
        // showLogin() no caso 2); sem destino, cai na primeira tela que ESTE acesso abre —
        // /app/dashboard é 403 para quem não tem o módulo `painel`.
        $redirect = Auth::user()->password_change_required
            ? redirect()->route('password.initial.show')
            : redirect()->intended(\App\Support\AccountContext::rotaInicialParaUsuario(Auth::user()));

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Login realizado com sucesso',
                'redirect' => $redirect->getTargetUrl(),
            ]);
        }

        return $redirect;
    }

    public function signup(Request $request)
    {
        $persona = $this->personaDoPedido($request);

        // Formulário enxuto (2026-09-28) manda `form_versao=2`. O v1 continua aceito enquanto
        // houver aba aberta com o JS antigo — a working tree É produção e o blade troca no save.
        $v2 = $request->input('form_versao') === '2';
        $semCnpj = $v2 && $request->boolean('sem_cnpj');
        if ($v2) {
            $request->merge([
                'oab_numero' => strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $request->input('oab_numero'))) ?: null,
                'oab_uf' => strtoupper(trim((string) $request->input('oab_uf'))) ?: null,
            ]);
        }

        try {
            $regrasComuns = [
                'email' => 'required|email|max:255',
                'telefone' => ['required', 'string', 'max:20', new \App\Rules\TelefoneBr],
                'senha' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->uncompromised()],
                'perfil_conta' => ['nullable', 'string', Rule::in($this->opcoes->slugsDePersona())],
                // Área digitada por quem escolhe "outra área". É o único jeito de descobrir a
                // próxima vertical com dado do funil em vez de palpite.
                'persona_outro' => ['nullable', 'string', 'max:120', Rule::requiredIf($persona === 'outro')],
                'terms_aceitos' => 'accepted',
                'marketing_opt_in' => 'nullable|boolean',
            ];

            $regras = $v2 ? $regrasComuns + [
                // Nome completo num campo só; `users.sobrenome` é NOT NULL, então exige 2 palavras.
                'nome' => ['required', 'string', 'max:255', 'regex:/^\S+\s+\S+/u'],
                'cpf' => ['required', 'string', 'max:14', new \App\Rules\CpfValido],
                'documento' => $semCnpj
                    ? ['nullable']
                    : ['required', 'string', 'max:18', new \App\Rules\DocumentoValido],
                'empresa' => 'nullable|string|max:255',
                'oab_numero' => ['nullable', 'string', 'regex:/^\d{1,7}[A-Z]?$/', 'required_with:oab_uf'],
                'oab_uf' => ['nullable', 'string', 'size:2', Rule::in(\App\Support\Uf::TODAS), 'required_with:oab_numero'],
                'origem_cadastro' => ['required', 'string', Rule::in(array_keys(config('cadastro.origens', [])))],
                'origem_utm' => 'nullable|string|max:4000',
                // Etapa 2, dois níveis. Os dois são opcionais de propósito: aba aberta durante o
                // deploy e JS desligado continuam criando conta, e aí o destino volta a ser o
                // primeiro objetivo da persona. Vocabulário fechado nos dois, porque daqui sai o
                // redirect — slug forjado é 422, nunca um caminho que o cliente escolheu.
                'intencao' => ['nullable', 'string', Rule::in(array_keys($this->opcoes->intencoes()))],
                'objetivo_inicial' => ['nullable', 'string', Rule::in($this->opcoes->objetivosConhecidos())],
            ] : $regrasComuns + [
                'nome' => 'required|string|max:255',
                'sobrenome' => 'required|string|max:255',
                // CPF do solicitante das certidões judiciais (CEAT exige). Obrigatório pra
                // advogado; opcional pros demais. DV validado quando presente.
                'cpf' => ['nullable', 'string', 'max:14', 'required_if:perfil_conta,advogado', new \App\Rules\CpfValido],
                'empresa' => 'required|string|max:255',
                'cargo' => 'nullable|string|max:255',
                // DV conferido aqui (e não por strlen): entrou o cliente #497 com
                // `27845163000104` porque contar 14 dígitos não é validar.
                'documento' => ['required', 'string', 'max:18', new \App\Rules\DocumentoValido],
                // Volume e objetivo saíram do formulário v2; o v1 ainda os manda.
                'volume_consultas_mes' => ['nullable', 'string', Rule::in(array_keys($this->opcoes->volumes()))],
                'objetivo_inicial' => ['nullable', 'string', Rule::in($this->opcoes->objetivosConhecidos())],
                // LEGADO: saiu do formulário em 2026-08-16, continua aceito.
                'desafio_principal' => 'nullable|string|max:100',
                'desafio_secundario' => 'nullable|string|max:100|different:desafio_principal',
            ];

            $validated = $request->validate($regras, [
                'terms_aceitos.accepted' => 'Você precisa aceitar os Termos de Uso e a Política de Privacidade.',
                'desafio_secundario.different' => 'O desafio secundário precisa ser diferente do principal.',
                'cpf.required_if' => 'Informe o CPF do responsável, ele é o solicitante das certidões judiciais.',
                'persona_outro.required' => 'Diga em qual área você atua.',
                'volume_consultas_mes.required' => 'Selecione quantas consultas você espera por mês.',
                'objetivo_inicial.required' => 'Escolha o que você quer fazer primeiro.',
                'objetivo_inicial.in' => 'Escolha uma das opções da lista.',
                'nome.regex' => 'Informe nome e sobrenome.',
                'cpf.required' => 'Informe seu CPF.',
                'documento.required' => 'Informe o CNPJ ou marque que não tem CNPJ.',
                'oab_numero.regex' => 'Informe só o número da OAB (ex.: 123456).',
                'oab_numero.required_with' => 'Informe o número da OAB.',
                'oab_uf.required_with' => 'Informe a UF da OAB.',
                'oab_uf.in' => 'UF da OAB inválida.',
                'origem_cadastro.required' => 'Conte como nos conheceu.',
                'origem_cadastro.in' => 'Escolha uma das opções da lista.',
                // Mensagens claras em pt-BR para a senha (locale do app é "en";
                // a regra Password emite falhas nas chaves password.letters/numbers/uncompromised).
                'senha.required' => 'Informe uma senha.',
                'senha.confirmed' => 'A confirmação de senha não confere.',
                'senha.min' => 'A senha deve ter pelo menos 8 caracteres.',
                'senha.string' => 'A senha informada é inválida.',
                'senha.password.letters' => 'A senha deve conter pelo menos uma letra.',
                'senha.password.numbers' => 'A senha deve conter pelo menos um número.',
                'senha.password.uncompromised' => 'Esta senha apareceu em vazamentos públicos de dados. Por segurança, escolha outra.',
            ]);

            if ($v2) {
                [$validated['nome'], $validated['sobrenome']] = $this->dividirNome($validated['nome']);
                if ($semCnpj) {
                    $validated['documento'] = $validated['cpf'];
                }
                $validated['origem_utm'] = \App\Support\Cadastro\OrigemUtm::sanitizar($validated['origem_utm'] ?? null);
            }

            $validated['telefone'] = $this->normalizePhone($validated['telefone']);
            $validated['documento'] = $this->normalizeDocument($validated['documento']);

            // Conflito ANTES de resolver a empresa: e-mail repetido é recusado sem tocar em ficha.
            $conflictMessage = $this->detectSignupConflict($validated);
            if ($conflictMessage) {
                throw ValidationException::withMessages([
                    'email' => $conflictMessage,
                ]);
            }

            if ($v2) {
                $validated['empresa'] = $this->empresaDoCadastro($validated, $semCnpj);
            }
        } catch (ValidationException $e) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dados inválidos',
                    'errors' => $e->errors(),
                ], 422);
            }

            return back()->withErrors($e->errors())->withInput();
        }

        return $this->createTrialAccount($request, $validated);
    }

    /** "Joana Prado Lima" → ['Joana', 'Prado Lima']. A regra do v2 já garantiu duas palavras. */
    private function dividirNome(string $completo): array
    {
        $partes = preg_split('/\s+/u', trim($completo), 2);

        return [$partes[0], $partes[1] ?? ''];
    }

    /**
     * Empresa do cadastro v2: o que a pessoa corrigiu na tela vence; senão a razão social da
     * Receita que a tela já consultou ao sair do campo CNPJ; senão o nome completo.
     *
     * 🔴 Só LÊ o cache da ficha — nunca chama a origem aqui. A minhareceita tem timeout de 20s e
     * falha não é cacheada: consultar no POST prendia o submit até 20s justamente quando a
     * Receita estava lenta ou fora, e Receita fora do ar NUNCA trava o cadastro.
     */
    private function empresaDoCadastro(array $validated, bool $semCnpj): string
    {
        $digitada = trim((string) ($validated['empresa'] ?? ''));
        $nomeCompleto = trim($validated['nome'].' '.$validated['sobrenome']);

        if ($digitada !== '') {
            return $digitada;
        }
        if ($semCnpj) {
            return $nomeCompleto;
        }

        try {
            $ficha = app(\App\Services\Publico\ConsultaCnpjPublicaService::class)->doCache($validated['documento']);
        } catch (\Throwable) {
            $ficha = null;
        }

        return trim((string) data_get($ficha, 'dados.razao_social', '')) ?: $nomeCompleto;
    }

    /**
     * Enfileira a boas-vindas do WhatsApp para quem acabou de criar conta pelo cadastro público.
     * Convite para conta existente não passa por aqui: quem entra por convite já é cliente.
     *
     * Janela 08–20h SP, teto diário e descarte de quem já foi abordado ou já escreveu são do
     * {@see \App\Jobs\EnviarBoasVindasLeadJob}; aqui só se escolhe o texto pela vertical.
     */
    private function agendarBoasVindasWhatsapp(User $user): void
    {
        try {
            if (! \App\Support\TelefoneBr::ehCelular(\App\Support\TelefoneBr::canonico($user->telefone))) {
                return;
            }

            $cadastro = app(\App\Services\Marketing\MarketingClientesService::class)->cliente((int) $user->id);
            $modelo = $cadastro !== null ? app(\App\Services\Marketing\MensagensMarketing::class)->padrao($cadastro) : null;
            if ($modelo === null) {
                return;
            }

            \App\Jobs\EnviarBoasVindasLeadJob::dispatch(
                (int) $user->id,
                (int) config('marketing.boas_vindas.ator_id'),
                $modelo['texto'],
            );
        } catch (\Throwable $e) {
            Log::warning('Falha ao enfileirar boas-vindas do WhatsApp', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Persona pedida, já normalizada. Valor fora de `User::PERSONAS` (ou ausente) vira
     * 'empresa' — o mesmo default do formulário, para que a validação condicional e o
     * destino pós-cadastro leiam sempre a mesma coisa que a tela mostrou.
     */
    private function personaDoPedido(Request $request): string
    {
        $persona = $request->input('perfil_conta');

        // Vocabulário do serviço, não da constante: persona criada pelo admin no painel precisa
        // passar aqui. `User::PERSONAS` segue sendo o padrão de fábrica, via config.
        return in_array($persona, $this->opcoes->slugsDePersona(), true) ? $persona : 'empresa';
    }

    /**
     * Validação de UMA fase do cadastro, antes do POST final.
     *
     * Existe para o titular não descobrir no fim (três fases depois) que o e-mail já tem conta
     * ou que a senha vazou. Só devolve `{ok, errors}` — nenhum dado do banco, nenhuma sessão
     * tocada, e o e-mail já cadastrado responde a MESMA frase genérica do POST final
     * (`detectSignupConflict`), que não confirma a existência da conta. O rate limit da rota é
     * o que mantém isso longe de virar oráculo de enumeração.
     */
    /**
     * Marca que alguém ALCANÇOU uma etapa do cadastro.
     *
     * Só incrementa um contador agregado por dia/etapa/persona: nenhum identificador, nenhuma
     * sessão, nenhum IP (ver `SignupFunilDia`). É o único jeito de saber onde as pessoas
     * desistem — `users.created_at` conta quem terminou, e quem desistiu não deixa rastro em
     * lugar nenhum. Responde 204 sempre: telemetria não pode atrapalhar o cadastro, nem contar
     * ao visitante o que existe do outro lado.
     */
    public function registrarEtapaSignup(Request $request): \Illuminate\Http\Response
    {
        $etapa = (int) $request->input('etapa');
        // No formulário v2 as etapas 1 e 2 são alcançadas ANTES de qualquer chip de persona ser
        // marcado. Cair no default 'empresa' aqui inflava essa persona e esvaziava as outras; o
        // balde neutro separa "ainda não disse" de "disse empresa". Cabe no varchar(20).
        $persona = trim((string) $request->input('perfil_conta')) === ''
            ? 'nao_informado'
            : $this->personaDoPedido($request);

        if ($etapa >= 1 && $etapa <= 5) {
            try {
                \App\Models\SignupFunilDia::registrar($etapa, $persona);
            } catch (\Throwable $e) {
                Log::warning('Falha ao registrar etapa do funil de cadastro', ['message' => $e->getMessage()]);
            }
        }

        return response()->noContent();
    }

    public function validarEtapaSignup(Request $request): JsonResponse
    {
        $etapa = (string) $request->input('etapa');
        $persona = $this->personaDoPedido($request);

        $regras = match ($etapa) {
            'dados' => [
                'nome' => 'required|string|max:255',
                'sobrenome' => 'required|string|max:255',
                'email' => 'required|email|max:255',
                'telefone' => ['required', 'string', 'max:20', new \App\Rules\TelefoneBr],
            ],
            'acesso' => [
                'senha' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->uncompromised()],
            ],
            'empresa' => [
                'empresa' => 'required|string|max:255',
                'cargo' => 'nullable|string|max:255',
                'documento' => ['required', 'string', 'max:18', new \App\Rules\DocumentoValido],
                'cpf' => ['nullable', 'string', 'max:14', Rule::requiredIf($persona === 'advogado'), new \App\Rules\CpfValido],
                'volume_consultas_mes' => ['required', 'string', Rule::in(array_keys($this->opcoes->volumes()))],
            ],
            'conta' => [
                'nome' => ['required', 'string', 'max:255', 'regex:/^\S+\s+\S+/u'],
                'email' => 'required|email|max:255',
                'telefone' => ['required', 'string', 'max:20', new \App\Rules\TelefoneBr],
                'senha' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->uncompromised()],
            ],
            'perfil' => [
                'cpf' => ['required', 'string', 'max:14', new \App\Rules\CpfValido],
                'documento' => $request->boolean('sem_cnpj')
                    ? ['nullable']
                    : ['required', 'string', 'max:18', new \App\Rules\DocumentoValido],
                'oab_numero' => ['nullable', 'string', 'regex:/^\d{1,7}[A-Za-z]?$/', 'required_with:oab_uf'],
                'oab_uf' => ['nullable', 'string', 'size:2', Rule::in(\App\Support\Uf::TODAS), 'required_with:oab_numero'],
                'origem_cadastro' => ['required', 'string', Rule::in(array_keys(config('cadastro.origens', [])))],
            ],
            default => null,
        };

        if ($regras === null) {
            return response()->json(['ok' => false, 'errors' => []], 422);
        }

        $mensagens = [
            'cpf.required' => 'Informe o CPF do responsável, ele é o solicitante das certidões judiciais.',
            'volume_consultas_mes.required' => 'Selecione quantas consultas você espera por mês.',
            'nome.regex' => 'Informe nome e sobrenome.',
            'documento.required' => 'Informe o CNPJ ou marque que não tem CNPJ.',
            'oab_numero.regex' => 'Informe só o número da OAB (ex.: 123456).',
            'oab_numero.required_with' => 'Informe o número da OAB.',
            'oab_uf.required_with' => 'Informe a UF da OAB.',
            'oab_uf.in' => 'UF da OAB inválida.',
            'origem_cadastro.required' => 'Conte como nos conheceu.',
            'origem_cadastro.in' => 'Escolha uma das opções da lista.',
            'senha.required' => 'Informe uma senha.',
            'senha.confirmed' => 'A confirmação de senha não confere.',
            'senha.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'senha.string' => 'A senha informada é inválida.',
            'senha.password.letters' => 'A senha deve conter pelo menos uma letra.',
            'senha.password.numbers' => 'A senha deve conter pelo menos um número.',
            'senha.password.uncompromised' => 'Esta senha apareceu em vazamentos públicos de dados. Por segurança, escolha outra.',
        ];

        // A OAB chega com máscara/pontos; normaliza como o POST final.
        if ($etapa === 'perfil') {
            $request->merge([
                'oab_numero' => preg_replace('/[^0-9A-Za-z]/', '', (string) $request->input('oab_numero')) ?: null,
                'oab_uf' => strtoupper(trim((string) $request->input('oab_uf'))) ?: null,
            ]);
        }

        $validator = validator($request->all(), $regras, $mensagens);
        $erros = $validator->errors()->toArray();

        if (in_array($etapa, ['dados', 'conta'], true) && ! isset($erros['email'])) {
            $conflito = $this->detectSignupConflict(['email' => (string) $request->input('email')]);
            if ($conflito) {
                $erros['email'] = [$conflito];
            }
        }

        return response()->json([
            'ok' => $erros === [],
            'errors' => array_map(fn ($mensagens) => $mensagens[0] ?? '', $erros),
        ], $erros === [] ? 200 : 422);
    }

    /**
     * Ficha pública do CNPJ digitado no cadastro: preenche a razão social e avisa sobre a
     * situação cadastral, sem custo e sem barrar nada. Ver `PrefillCadastroService`.
     *
     * Público de propósito (quem cadastra ainda não tem sessão) e com balde de throttle
     * PRÓPRIO: `/cadastro` e `/cadastro/validar-etapa` já dividiram um balde por IP uma vez, e
     * o visitante estourava o cadastro só de navegar (429 na primeira tentativa real, visto em
     * prod em 2026-08-18). Ver o comentário do grupo em `routes/web.php`.
     */
    public function consultarDocumentoSignup(Request $request, \App\Services\Publico\PrefillCadastroService $prefill): JsonResponse
    {
        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'cpf' => 'nullable|string|max:14',
        ]);

        $resposta = $prefill->execute($validated['documento'], $validated['cpf'] ?? null);

        return response()->json($resposta, $resposta['ok'] ? 200 : 422);
    }

    public function agendar(Request $request)
    {
        $message = 'O cadastro direto por /agendar foi desativado. Fale com a OficialData pelo WhatsApp ou e-mail nesta página.';

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' => $message,
                'redirect' => route('agendar'),
                'whatsapp_url' => config('support.comercial_whatsapp_url'),
            ], 410);
        }

        return redirect()
            ->route('agendar')
            ->with('contact_notice', $message);
    }

    private function createTrialAccount(Request $request, array $validated): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $persona = $this->personaDoPedido($request);
        // Etapa 2 pergunta em dois níveis: o cartão de INTENÇÃO e, dentro dele, o SUBTIPO. O
        // subtipo nunca bloqueia o cadastro — quem escolheu o cartão e não tocou nos chips cai
        // no primeiro subtipo daquela intenção, que é o que a tela já mostrava marcado. O
        // subtipo vence a intenção quando os dois vêm e discordam: ele é o mais específico, e é
        // ele que persiste em `users.objetivo_inicial` (intenção não tem coluna — deduz-se dele).
        if (empty($validated['objetivo_inicial']) && ! empty($validated['intencao'])) {
            $validated['objetivo_inicial'] = $this->opcoes
                ->primeiroObjetivoDaIntencao($persona, $validated['intencao']);
        }

        // Destino da primeira visita: o que ele respondeu que queria fazer. Sai de whitelist —
        // ver CadastroOpcoesService::destino().
        $destino = $this->opcoes->destino($persona, $validated['objetivo_inicial'] ?? null);
        // Documento digitado na porta pública (home, /consultar, dossiê CNPJ) vence o destino da
        // persona: a pessoa veio consultar AQUELE documento. Consumido aqui; vale uma vez.
        $destinoConsulta = \App\Support\Publico\ConsultaPretendida::consumirDestino();
        if ($destinoConsulta !== null) {
            $destino = $destinoConsulta;
            if ($request->session()->get('url.intended') === $destinoConsulta) {
                $request->session()->forget('url.intended');
            }
        }

        DB::beginTransaction();

        try {
            $tipoPessoa = strlen($validated['documento']) <= 11 ? 'PF' : 'PJ';

            $user = User::create([
                'name' => $validated['nome'],
                'sobrenome' => $validated['sobrenome'],
                'email' => mb_strtolower(trim($validated['email'])),
                'telefone' => $validated['telefone'],
                'password' => Hash::make($validated['senha']),
                'empresa' => $validated['empresa'],
                'cargo' => $validated['cargo'] ?? null,
                'persona' => $persona,
                // Só existe quando a persona é 'outro'; nas demais o texto seria lixo de um
                // campo que a tela nem mostrou.
                'persona_outro' => $persona === 'outro' ? ($validated['persona_outro'] ?? null) : null,
                'cnpj' => $validated['documento'],
                'cpf' => \App\Support\Cpf::digitos($validated['cpf'] ?? '') ?: null,
                'volume_consultas_mes' => $validated['volume_consultas_mes'] ?? null,
                'objetivo_inicial' => $validated['objetivo_inicial'] ?? null,
                'oab_numero' => $validated['oab_numero'] ?? null,
                'oab_uf' => $validated['oab_uf'] ?? null,
                'origem_cadastro' => $validated['origem_cadastro'] ?? null,
                'origem_utm' => $validated['origem_utm'] ?? null,
                // Visão da sidebar carimbada no cadastro em vez de derivada a cada request:
                // quem escolheu advogado na fase 1 entra com DIREITO aberto na primeira visita.
                // Persona sem visão própria ('empresa', 'outro') fica sem preferência e cai no
                // default de `visaoNavegacao()`.
                'dashboard_prefs' => in_array($persona, User::VISOES, true) ? ['visao' => $persona] : null,
                'desafio_principal' => $validated['desafio_principal'] ?? null,
                'desafio_secundario' => $validated['desafio_secundario'] ?? null,
                'terms_accepted_at' => now(),
                // Versão de CADA documento legal vigente no aceite (App\Support\DocumentoLegal é o
                // mapa slug->coluna). Documento novo no registro entra aqui sozinho.
                ...collect(\App\Support\DocumentoLegal::slugs())
                    ->mapWithKeys(fn (string $slug) => [
                        \App\Support\DocumentoLegal::colunaVersao($slug) => \App\Support\DocumentoLegal::versao($slug),
                    ])->all(),
                'marketing_opt_in' => (bool) ($validated['marketing_opt_in'] ?? false),
                'marketing_opt_in_at' => ! empty($validated['marketing_opt_in']) ? now() : null,
            ]);

            $this->accountService->ensureForOwner($user);

            // LGPD fase 2.1 — prova de consentimento do signup (versão vigente + IP/UA).
            $consent = new ConsentLogService;
            $optMarketing = (bool) ($validated['marketing_opt_in'] ?? false);
            foreach (\App\Support\DocumentoLegal::slugs() as $slugLegal) {
                $consent->registrar($user->id,
                    \App\Support\DocumentoLegal::tipoConsent($slugLegal), ConsentLog::ACAO_ACEITE,
                    versao: \App\Support\DocumentoLegal::versao($slugLegal),
                    ip: $request->ip(), userAgent: $request->userAgent());
            }
            if ($optMarketing) {
                $consent->registrar($user->id, ConsentLog::TIPO_MARKETING, ConsentLog::ACAO_ACEITE,
                    valor: true, ip: $request->ip(), userAgent: $request->userAgent());
            }

            Cliente::create([
                'user_id' => $user->id,
                'tipo_pessoa' => $tipoPessoa,
                'documento' => $validated['documento'],
                ...($tipoPessoa === 'PF'
                    ? \App\Actions\Clientes\GarantirEmpresaPropria::nomes('PF', $validated['empresa'], \App\Actions\Clientes\GarantirEmpresaPropria::nomeDaPessoa($user))
                    : ['nome' => $validated['empresa'], 'razao_social' => $validated['empresa']]),
                'telefone' => $validated['telefone'],
                'email' => mb_strtolower(trim($validated['email'])),
                'is_empresa_propria' => true,
            ]);

            Auth::login($user);

            LandingLead::markConvertedByEmail($validated['email']);

            DB::commit();

            app(LoginGoogle::class)->vincular($request, $user);

            // Quem veio da Ficha pode ter escolhido criar conta nessa mesma tela de login.
            // Uma consulta digitada pelo visitante continua tendo prioridade.
            if (\App\Support\ConviteFicha::veioDaFicha($request->session()->get('url.intended'))) {
                $request->session()->forget('url.intended');
                if ($destinoConsulta === null) {
                    $destino = route('app.saldo.bonus');
                }
            }

            // Jornada anônima -> pessoa (nunca lança; ver ColarVisitante).
            app(\App\Services\Analista\ColarVisitante::class)->colar($user, $request);

            // Desde 2026-09-30 o cadastro não concede trial: o saldo vem do bônus de qualificação
            // (docs/produtos/bonus-qualificacao.md).
            $bonusMaximo = \App\Support\TrialOferta::maximo();
            $message = 'Conta criada com sucesso. Responda algumas perguntas e solicite '
                .\App\Support\TrialOferta::valorEPrazo().'.';

            // Boas-vindas + verificação de e-mail só depois do commit (o envio não pode
            // vazar de uma transação que pode dar rollback). try/catch PRÓPRIO: uma falha
            // no dispatch da fila NÃO pode cair no catch de baixo (que faria rollBack numa
            // transação já commitada e diria "conta não criada" para uma conta que existe).
            try {
                $user->notify(new BoasVindasNotification($bonusMaximo));
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $e) {
                Log::warning('Falha ao enfileirar e-mails de boas-vindas/verificação', [
                    'user_id' => $user->id,
                    'message' => $e->getMessage(),
                ]);
            }

            // Boas-vindas no WhatsApp, na voz da Clara (18/11/2026; substituiu o disparo manual
            // em lote). Mesmo cuidado do bloco acima: falha aqui não desfaz o cadastro.
            $this->agendarBoasVindasWhatsapp($user);

            // Conversão de tráfego pago: início do trial. Indicador antecedente do
            // pagante (que vem até 30 dias depois). Flash sobrevive ao redirect —
            // inclusive no caminho AJAX, cujo JS faz window.location pro /app/dashboard
            // (nova request GET na mesma sessão). Disparo real em partials/tracking-events.
            session()->flash('tracking_events', [
                ['name' => 'trial_start'],
            ]);

            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'saldo_reais' => 0.0,
                    'redirect' => $destino,
                ]);
            }

            return redirect($destino)->with('success', $message);
        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Erro ao criar conta trial', [
                'message' => $e->getMessage(),
            ]);

            if ($request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Erro ao criar a conta. Tente novamente.',
                ], 500);
            }

            return back()->withErrors([
                'email' => 'Erro ao criar a conta. Tente novamente.',
            ])->withInput();
        }
    }

    private function detectSignupConflict(array $validated): ?string
    {
        $email = mb_strtolower(trim($validated['email']));

        // A identidade da conta é o e-mail (único no banco — users_email_unique).
        // Telefone, CPF/CNPJ e nome+empresa podem legitimamente se repetir entre
        // contas (colega da mesma empresa, contador com vários clientes — coerente
        // com o unique por-usuário de clientes.documento). Só o e-mail repetido
        // bloqueia. Mensagem genérica para não confirmar diretamente a existência.
        if (User::where('email', $email)->exists()) {
            return 'Não foi possível concluir o cadastro com estes dados. Se você já tem conta, faça login ou fale com nosso time.';
        }

        return null;
    }

    /**
     * Sanitiza o parâmetro ?redirect= recebido no login (caso 2).
     *
     * Só aceita caminho relativo, same-origin, dentro da área autenticada (/app).
     * Bloqueia open-redirect: URLs absolutas (http://evil), protocol-relative
     * (//evil), barra invertida (/\evil) e qualquer caminho fora de /app.
     */
    private function intendedFromQuery(?string $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $raw = trim($raw);

        if ($raw === '' || ! str_starts_with($raw, '/')) {
            return null;
        }

        // Protocol-relative (//host) ou backslash trick (/\host) escapam a origem.
        if (str_starts_with($raw, '//') || str_starts_with($raw, '/\\')) {
            return null;
        }

        $path = parse_url($raw, PHP_URL_PATH);

        if (! is_string($path) || ! (str_starts_with($path, '/app/') || $path === '/app')) {
            return null;
        }

        return $raw;
    }

    private function normalizePhone(?string $value): string
    {
        return preg_replace('/\D/', '', (string) $value);
    }

    private function normalizeDocument(?string $value): string
    {
        return Documento::normalizar((string) $value);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Logout realizado com sucesso',
                'redirect' => '/',
            ]);
        }

        return redirect('/');
    }
}
