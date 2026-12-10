<?php

use App\Http\Controllers\Auth\AccountInvitationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Dashboard\AccountTeamController;
use App\Http\Controllers\Dashboard\ArquivoController;
use App\Http\Controllers\Dashboard\AtualizacaoJudicialController;
use App\Http\Controllers\Dashboard\BiController;
use App\Http\Controllers\Dashboard\CalculosController;
use App\Http\Controllers\Dashboard\CatalogoController;
use App\Http\Controllers\Dashboard\ClearanceComprovanteController;
use App\Http\Controllers\Dashboard\ClearanceController;
use App\Http\Controllers\Dashboard\ClienteController;
use App\Http\Controllers\Dashboard\ConsultaComplementoController;
use App\Http\Controllers\Dashboard\ConsultaComprovanteController;
use App\Http\Controllers\Dashboard\ConsultaController;
use App\Http\Controllers\Dashboard\ConsultaFichaJucespController;
use App\Http\Controllers\Dashboard\ConsultaPaginasController;
use App\Http\Controllers\Dashboard\CustoProcessoController;
use App\Http\Controllers\Dashboard\DashboardController;
use App\Http\Controllers\Dashboard\DashboardNotasFiscaisController;
use App\Http\Controllers\Dashboard\EfdImportacaoController;
use App\Http\Controllers\Dashboard\MinhaEmpresaController;
use App\Http\Controllers\Dashboard\MonitoramentoController;
use App\Http\Controllers\Dashboard\NotaFiscalController;
use App\Http\Controllers\Dashboard\ParticipanteController;
use App\Http\Controllers\Dashboard\ParticipanteGrupoController;
use App\Http\Controllers\Dashboard\ResumoFiscalController;
use App\Http\Controllers\Dashboard\SupportController;
use App\Http\Controllers\Dashboard\WhatsappController;
use App\Http\Controllers\Landing\LandingPageController;
use App\Http\Controllers\Landing\SitemapController;
use App\Http\Controllers\SaldoController;
use App\Http\Middleware\RequiresEntitlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Portal autenticado no subdomínio: domínio específico antes das rotas genéricas.
require __DIR__.'/api_portal.php';

// Ficha do Imóvel: host próprio, também antes das rotas genéricas (inerte sem FICHA_URL).
require __DIR__.'/ficha.php';

// Cliente logado não vê o marketing: vai para a plataforma (`LogadoFicaNaPlataforma`, 10/12/2026).
Route::get('/', [LandingPageController::class, 'inicio'])->middleware(\App\Http\Middleware\LogadoFicaNaPlataforma::class)->name('home');

Route::get('/sobre', [LandingPageController::class, 'sobre'])->middleware(\App\Http\Middleware\LogadoFicaNaPlataforma::class)->name('sobre');

// Site enxuto (10/12/2026): home, quatro páginas por público, preços e a vitrine do cartório. O resto
// passa para a página mais próxima, sem perder backlink: /inicio, /solucoes e sete páginas de
// ferramenta, /duvidas (perguntas da home) e o blog inteiro (Conteúdos e os 24 posts).
Route::redirect('/inicio', '/', 301);
Route::redirect('/solucoes', '/', 301);
foreach ([
    'consultas' => '/',
    'investigacao' => '/',
    'relatorios' => '/',
    'calculadoras' => '/advocacia',
    'monitoramento' => '/advocacia',
    'escritorio' => '/advocacia',
    'fiscal' => '/solucoes/contadores',
] as $ferramentaAntiga => $destino) {
    Route::redirect('/solucoes/'.$ferramentaAntiga, $destino, 301);
}
Route::redirect('/duvidas', '/#duvidas', 301);
Route::redirect('/conteudos', '/', 301);
Route::redirect('/conteudos/{qualquer}', '/', 301)->where('qualquer', '.*');
Route::redirect('/blog', '/', 301);
Route::redirect('/blog/{qualquer}', '/', 301)->where('qualquer', '.*');

// A vitrine do cartório é a única página de ferramenta que segue no ar.
Route::get('/solucoes/{ferramenta}', [LandingPageController::class, 'ferramenta'])
    ->whereIn('ferramenta', ['imoveis'])
    ->middleware(\App\Http\Middleware\LogadoFicaNaPlataforma::class)
    ->name('solucoes.ferramenta');

// Páginas por público (09/12/2026): endereço curto na raiz, um molde só, restrito aos quatro slugs de
// `PaginasPublico` para que qualquer outro caminho continue 404. As páginas antigas de advogados e
// imobiliárias passam para as novas; a de contadores segue no ar, fora da vitrine.
Route::redirect('/solucoes/advogados', '/advocacia', 301);
Route::redirect('/solucoes/imobiliarias', '/imobiliarias', 301);
Route::get('/{publico}', [LandingPageController::class, 'publico'])
    ->whereIn('publico', \App\Support\Landing\PaginasPublico::SLUGS)
    ->middleware(\App\Http\Middleware\LogadoFicaNaPlataforma::class)
    ->name('publico');

// Páginas por vertical. O slug é restrito ao catálogo em `VerticaisSolucoes` para que
// `/solucoes/qualquer-coisa` seja 404 de rota, e não uma view faltando descoberta em runtime.
Route::get('/solucoes/{vertical}', [LandingPageController::class, 'solucaoVertical'])
    ->whereIn('vertical', \App\Support\Landing\VerticaisSolucoes::SLUGS)
    ->middleware(\App\Http\Middleware\LogadoFicaNaPlataforma::class)
    ->name('solucoes.vertical');
Route::get('/precos', [LandingPageController::class, 'precos'])->middleware(\App\Http\Middleware\LogadoFicaNaPlataforma::class)->name('precos');

// Consulta pública — ferramenta aberta (sem login, sem saldo) sobre a mesma minhareceita.org que
// serve a fonte `cadastro` do app. O resultado tem URL própria porque precisa ser compartilhável e
// indexável; o `{cnpj}` é restrito a 14 dígitos para que lixo vire 404 de rota e não chamada de
// origem. Throttle por IP: a origem é de terceiro e gratuita — quem a derruba com nosso tráfego
// perde a fonte para o produto pago também.
//
// `/consulta` (raiz, pública) não conflita com `/app/consulta/*` (autenticada, paga): prefixos
// distintos. A pública é a porta de entrada; a de dentro é o produto.
//
// `/consultar` (20/11/2026): CPF digitado na home entra por POST (nunca na URL), fica na sessão e
// a página mostra fontes e preços antes do cadastro; o pós-cadastro/login abre a consulta com o
// documento preenchido. App\Support\Publico\ConsultaPretendida.
Route::post('/consultar', [\App\Http\Controllers\Landing\ConsultaPretendidaController::class, 'registrar'])
    ->middleware('throttle:30,1,consultar-registrar')
    ->name('consultar.registrar');
Route::get('/consultar', [\App\Http\Controllers\Landing\ConsultaPretendidaController::class, 'mostrar'])
    ->name('consultar');
Route::get('/consulta', [\App\Http\Controllers\Landing\ConsultaCnpjPublicaController::class, 'index'])
    ->name('consulta');
Route::get('/consulta/{cnpj}', [\App\Http\Controllers\Landing\ConsultaCnpjPublicaController::class, 'show'])
    ->where('cnpj', '[0-9]{14}')
    // Limiter nomeado (AppServiceProvider): robô de buscador verificado não entra no limite por IP.
    ->middleware('throttle:consulta-publica')
    ->name('consulta.show');
// Pedido LGPD de sócio pessoa física (canal do titular). noindex; o POST só registra — quem esconde
// é o operador em /app/admin/remocoes-lgpd.
Route::get('/consulta/{cnpj}/remocao', [\App\Http\Controllers\Landing\ConsultaCnpjPublicaController::class, 'remocao'])
    ->where('cnpj', '[0-9]{14}')
    ->middleware('throttle:30,1,consulta-remocao')
    ->name('consulta.remocao');
Route::post('/consulta/{cnpj}/remocao', [\App\Http\Controllers\Landing\ConsultaCnpjPublicaController::class, 'solicitarRemocao'])
    ->where('cnpj', '[0-9]{14}')
    ->middleware('throttle:5,60,consulta-remocao-envio')
    ->name('consulta.remocao.enviar');
Route::get('/consulta/{cnpj}/export/{formato}', [\App\Http\Controllers\Landing\ConsultaCnpjPublicaController::class, 'exportar'])
    ->where('cnpj', '[0-9]{14}')
    ->whereIn('formato', ['pdf', 'csv', 'json'])
    ->middleware('throttle:10,1,consulta-export')
    ->name('consulta.export');

// A URL nasceu como /consulta-cnpj e ficou de pé algumas horas antes da troca. O 301 custa uma
// linha e evita link morto em qualquer lugar onde ela já tenha sido colada.
// `Route::redirect` monta o destino com `redirect()->to()` e DESCARTA a query. O formulário da
// página antiga postava para `/consulta-cnpj?cnpj=…` — o mesmo contrato `?cnpj=` que `index()`
// ainda lê —, então um link colado com a query caía no formulário vazio.
Route::get('/consulta-cnpj', function (Request $request) {
    $query = $request->getQueryString();

    return redirect('/consulta'.($query ? '?'.$query : ''), 301);
});
Route::get('/consulta-cnpj/{cnpj}', fn (string $cnpj) => redirect('/consulta/'.$cnpj, 301))
    ->where('cnpj', '[0-9]{14}');

// Catálogo público de integração. 🔴 O caminho é `/apis`, não `/api`: `routes/api.php` já ocupa o
// prefixo `/api/*`, e uma rota web ali competiria com as rotas de API de verdade quando elas
// existirem. Página de referência técnica — não redireciona quem está logado, ver o controller.
Route::get('/apis', [\App\Http\Controllers\Landing\CatalogoApiController::class, 'index'])->name('apis');
Route::get('/apis/{chave}', [\App\Http\Controllers\Landing\CatalogoApiController::class, 'show'])
    ->where('chave', '[a-z0-9_-]+')
    ->name('apis.fonte');

// Conferência pública de um PDF emitido: o destino do QR Code do rodapé. Fica na raiz e com nome
// curto (`/v/`) porque o código é impresso no papel e alguém pode teclá-lo à mão. Sem auth de
// propósito — quem confere o relatório é o cliente final do contador, que não tem conta aqui.
Route::get('/v/{codigo}', \App\Http\Controllers\Landing\ConferenciaDocumentoController::class)
    ->where('codigo', '[A-Za-z0-9\-]{1,120}')
    ->name('conferencia.documento');

Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/sitemap.xsl', [SitemapController::class, 'stylesheet'])->name('sitemap.xsl');
// Páginas públicas de CNPJ: lista curada (`rfb:cnpj-indexavel-sync`), em arquivos de 50 mil.
Route::get('/sitemap-empresas.xml', [\App\Http\Controllers\Landing\SitemapEmpresasController::class, 'indice'])->name('sitemap.empresas');
Route::get('/sitemap-empresas-{pagina}.xml', [\App\Http\Controllers\Landing\SitemapEmpresasController::class, 'pagina'])
    ->whereNumber('pagina')->name('sitemap.empresas.pagina');

// robots.txt servido pelo Laravel (era arquivo estático em `public/`, que anunciava o sitemap num
// host legado incorreto — e só saía do ar com rebuild de imagem, já que `public/` não
// é bind-mount). Aqui a diretiva Sitemap acompanha `APP_URL` sozinha.
Route::get('/robots.txt', function () {
    $linhas = [
        'User-agent: *',
        'Disallow: /app/',
        'Disallow: /api/',
        'Allow: /',
        '',
        'Sitemap: '.\App\Support\Marca::url('/sitemap.xml'),
        'Sitemap: '.\App\Support\Marca::url('/sitemap-empresas.xml'),
        '',
    ];

    return response(implode("\n", $linhas), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
})->name('robots');

Route::get('/llms.txt', function () {
    return response(view('landing_page.llms')->render(), 200, [
        'Content-Type' => 'text/plain; charset=utf-8',
    ]);
})->name('llms');

Route::get('/clearance/{any?}', function ($any = '') {
    $path = trim((string) $any, '/');

    if ($path === '') {
        return redirect('/app/clearance/dashboard', 301);
    }

    return redirect('/app/clearance/'.$path, 301);
})->where('any', '.*');

// ⚠️ O 3º argumento do `throttle` (o prefixo) NÃO é enfeite: sem ele, `ThrottleRequests`
// monta a chave como sha1(dominio|IP) — SEM a rota — e TODAS as rotas com `throttle:N,M`
// compartilham UM balde por IP. Na prática o visitante estourava o cadastro só de navegar:
// /cadastro/etapa (40,10) e /cadastro/validar-etapa (20,10) enchiam o mesmo contador que o
// POST /cadastro lê com teto 5, e o 429 vinha na PRIMEIRA tentativa real (visto em prod
// 2026-08-18, IP 189.33.66.207: 429 em /cadastro e /login sem nenhum POST anterior).
// Rota nova com `throttle` leva prefixo próprio, sempre.
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,login')->name('login.post');
// Cadastro. A URL virou /cadastro em 2026-08-16 e /criar-conta segue respondendo no GET (301
// preservando a query) porque a página está indexada e é destino de CTA em material publicado.
//
// O POST antigo foi DERRUBADO: a página pré-troca não tem os campos que passaram a ser
// obrigatórios (volume_consultas_mes, objetivo_inicial) e manda faixas de faturamento que a
// validação nova rejeita — aceitar aquele envio devolvia um 422 apontando campos que não existem
// no DOM dela, insolúvel sem recarregar. Sem a rota, o navegador cai em 405 e a pessoa recarrega
// em /cadastro: perde o envio uma vez, em vez de ficar presa num erro que não dá para corrigir.
Route::get('/cadastro', [AuthController::class, 'showSignup'])->name('signup');
Route::post('/cadastro', [AuthController::class, 'signup'])->middleware('throttle:10,10,signup')->name('signup.post');
Route::get('/criar-conta', function (\Illuminate\Http\Request $request) {
    $query = $request->getQueryString();

    return redirect('/cadastro'.($query ? '?'.$query : ''), 301);
})->name('signup.legado');
// Validação de UMA fase do cadastro, antes do POST final. Devolve só {ok, errors} — nada do
// banco, nada de sessão. O e-mail já cadastrado responde a mesma frase genérica do POST final,
// e o limite (20 por 10 min por IP) é o que impede transformar o wizard num enumerador de
// e-mails: é aberto por natureza (a conta ainda não existe), então o teto é a defesa.
Route::post('/cadastro/validar-etapa', [AuthController::class, 'validarEtapaSignup'])
    ->middleware('throttle:20,10,signup-validar-etapa')
    ->name('signup.validar-etapa');
// Ficha pública do CNPJ digitado no cadastro (razão social + situação). Grátis: mesma origem
// do `/consulta/{cnpj}` aberto. Balde de throttle PRÓPRIO pelo mesmo motivo das rotas acima —
// se dividisse com o POST /cadastro, digitar o documento gastaria as tentativas de cadastrar.
Route::post('/cadastro/consultar-documento', [AuthController::class, 'consultarDocumentoSignup'])
    ->middleware('throttle:20,10,cadastro-documento')
    ->name('signup.consultar-documento');

// Funil do cadastro: contador agregado de quem alcançou cada etapa (sem identificador nenhum —
// ver App\Models\SignupFunilDia). Limite mais folgado que o da validação porque é uma batida por
// etapa por carga de página, e responde 204 mesmo quando ignora.
Route::post('/cadastro/etapa', [AuthController::class, 'registrarEtapaSignup'])
    ->middleware('throttle:40,10,signup-funil-etapa')
    ->name('signup.etapa');
Route::get('/agendar', [AuthController::class, 'showAgendar'])->name('agendar');
Route::post('/agendar', [AuthController::class, 'agendar'])->name('agendar.post');
// Páginas PÚBLICAS dos documentos legais (visitante sem conta, SEO). Quem já está no
// sistema lê pelo leitor em modal — ver /legal/{documento}/conteudo abaixo.
Route::get('/termos', [AuthController::class, 'showTerms'])->name('termos');
Route::get('/privacidade', [AuthController::class, 'showPrivacy'])->name('privacidade');

// Texto do documento legal para o leitor em modal. PÚBLICO de propósito: o formulário de
// criação de conta precisa exibir o texto antes de existir sessão. Devolve só conteúdo
// já publicado nas páginas acima — nada de titular. Throttle porque é endpoint aberto.
Route::get('/legal/{documento}/conteudo', [\App\Http\Controllers\LegalController::class, 'conteudo'])
    ->where('documento', '[a-z]+')
    ->middleware('throttle:60,1,legal-conteudo')
    ->name('legal.conteudo');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
// Feed .ics da agenda de prazos. PÚBLICO de propósito: quem busca é o robô do Google/Outlook, que
// não tem sessão. A autenticação é o token opaco de 48 caracteres na URL; escopo é somente leitura
// e mínimo (ato, processo, data). Throttle porque feed é buscado por robô, e robô com laço
// quebrado bate sem parar. `.ics` no final da URL: alguns clientes de calendário exigem a extensão.
// docs/verticais/advocacia/feats/agenda-de-prazos.md
Route::get('/agenda/{token}.ics', [\App\Http\Controllers\Dashboard\PrazosController::class, 'feed'])
    ->middleware('throttle:60,1,agenda-feed')->name('agenda.feed');
Route::get('/convite/equipe/{token}', [AccountInvitationController::class, 'show'])
    ->middleware('throttle:30,1,convite-show')->name('equipe.convite.aceitar');
Route::post('/convite/equipe/{token}', [AccountInvitationController::class, 'accept'])
    ->middleware('throttle:10,1,convite-aceitar')->name('equipe.convite.confirmar');
Route::get('/esqueci-senha', [PasswordResetController::class, 'mostrarFormularioEsqueciSenha'])->name('password.forgot');
Route::post('/esqueci-senha', [PasswordResetController::class, 'enviarLinkReset'])->middleware('throttle:5,10,senha-esqueci')->name('password.forgot.post');
Route::get('/redefinir-senha/{token}', [PasswordResetController::class, 'mostrarFormularioReset'])->name('password.reset');
Route::post('/redefinir-senha', [PasswordResetController::class, 'resetar'])->middleware('throttle:5,10,senha-redefinir')->name('password.reset.post');

// Porta pessoal de primeiro acesso, anterior a módulos, contexto de conta e aceite de termos.
Route::middleware(['auth', \App\Http\Middleware\EnsureNaoBloqueado::class, \App\Http\Middleware\ImpersonacaoReadOnly::class])->group(function () {
    Route::get('/trocar-senha-inicial', [\App\Http\Controllers\Auth\InitialPasswordController::class, 'show'])->name('password.initial.show');
    Route::post('/trocar-senha-inicial', [\App\Http\Controllers\Auth\InitialPasswordController::class, 'update'])
        ->middleware('throttle:5,10,senha-inicial')->name('password.initial.update');
});

// Verificação e troca de e-mail — os dois links são ASSINADOS e públicos de propósito:
// a posse do link (entregue na caixa alvo) é a prova; exigir sessão só quebraria quem
// abre o e-mail em outro navegador.
Route::get('/email/verificar/{id}/{hash}', [EmailVerificationController::class, 'verificar'])
    ->middleware(['signed', 'throttle:6,1,email-verificar'])->name('verification.verify');
Route::get('/perfil/email/confirmar/{user}/{hash}', [EmailVerificationController::class, 'confirmarTroca'])
    ->middleware(['signed', 'throttle:6,1,email-troca-confirmar'])->name('perfil.email.confirmar');

// Preventivo (F7): o middleware `verified` do Laravel redireciona pra route('verification.notice')
// quando o e-mail não está confirmado. Não usamos `verified` hoje (MustVerifyEmail é SOFT), mas se
// alguém adicionar sem registrar esta rota, dá 500. Aqui ela só manda pro perfil (logado) ou login.
Route::get('/email/verificar', function () {
    return \Illuminate\Support\Facades\Auth::check() ? redirect('/app/perfil') : redirect('/login');
})->name('verification.notice');

Route::post('/lead/banner-contato', [LandingPageController::class, 'capturarLead'])
    ->name('landing.lead.banner');

// Endpoint para obter CSRF token atualizado (usado pelo SPA)
Route::get('/api/csrf-token', function () {
    return response()->json(['csrf_token' => csrf_token()]);
})->name('api.csrf-token');

// Rotas autenticadas
// RequireCurrentTerms por FQCN (bootstrap/app.php não é montado): força re-aceite (LGPD 2.2)
// quando a versão dos documentos sobe. Só intercepta GET full-page; o interstitial app.reaceite.*
// é isento via routeIs (sem loop).
Route::middleware([
    'auth',
    \App\Http\Middleware\EnsureNaoBloqueado::class,
    // Antes do contexto trocar o ator pelo dono da conta.
    \App\Http\Middleware\RequirePasswordChange::class,
    \App\Http\Middleware\ResolveAccountContext::class,
    // ANTES do gate de propósito: a tentativa barrada (403) é o evento que o gestor precisa
    // ver, e middleware registrado depois do abort nunca a veria. Grava em `terminate()`,
    // fora do tempo de resposta. Ver docs/plataforma/multiusuario.md.
    \App\Http\Middleware\RegistrarAtividadeConta::class,
    \App\Http\Middleware\EnforceAccountAccess::class,
    \App\Http\Middleware\RequireCurrentTerms::class,
    // Trava de celular/e-mail confirmado (docs/plataforma/verificacao-celular.md). Depois dos
    // termos: quem está com termo defasado resolve aquilo primeiro, e as rotas do reaceite passam.
    \App\Http\Middleware\ExigeVerificacaoContato::class,
    \App\Http\Middleware\ImpersonacaoReadOnly::class,
    \App\Http\Middleware\OcultarFiscal::class,
])->group(function () {
    Route::post('/app/eventos-uso', \App\Http\Controllers\Dashboard\EventoUsoController::class)
        ->middleware('throttle:120,1,eventos-uso')->name('app.eventos-uso');
    Route::get('/app/reaceite', [\App\Http\Controllers\Dashboard\TermosReaceiteController::class, 'show'])->name('app.reaceite.show');
    Route::post('/app/reaceite', [\App\Http\Controllers\Dashboard\TermosReaceiteController::class, 'aceitar'])->name('app.reaceite.aceitar');
    Route::get('/app/verificar-contato', [\App\Http\Controllers\Dashboard\VerificacaoContatoController::class, 'show'])->name('app.verificar-contato');
    Route::post('/app/verificar-contato/enviar', [\App\Http\Controllers\Dashboard\VerificacaoContatoController::class, 'enviar'])->middleware('throttle:10,1,celular-enviar')->name('app.verificar-contato.enviar');
    Route::post('/app/verificar-contato/conferir', [\App\Http\Controllers\Dashboard\VerificacaoContatoController::class, 'conferir'])->middleware('throttle:20,1,celular-conferir')->name('app.verificar-contato.conferir');
    Route::post('/app/verificar-contato/telefone', [\App\Http\Controllers\Dashboard\VerificacaoContatoController::class, 'telefone'])->middleware('throttle:10,1,celular-telefone')->name('app.verificar-contato.telefone');

    // Aceite de UM documento pelo leitor em modal (centro de privacidade). POST não é
    // interceptado pelo RequireCurrentTerms, então funciona mesmo com a versão defasada.
    Route::post('/app/legal/{documento}/aceitar', [\App\Http\Controllers\LegalController::class, 'aceitar'])
        ->where('documento', '[a-z]+')
        ->name('app.legal.aceitar');

    // Onboarding pós-cadastro: reconfirmação dos termos no modal de boas-vindas.
    Route::post('/app/onboarding/confirmar-termos', [\App\Http\Controllers\Dashboard\OnboardingController::class, 'confirmarTermos'])->name('app.onboarding.confirmar-termos');

    // Membro sem NENHUM módulo liberado. Sem esta rota ele cairia em 403 no login e ficaria
    // sem nada para fazer; aqui a conta explica o estado e mostra quem libera o acesso.
    Route::get(\App\Support\AccountContext::ROTA_SEM_ACESSO, function (\Illuminate\Http\Request $request) {
        $view = 'autenticado.sem-acesso';

        if ($request->ajax() || $request->wantsJson()) {
            return response(view($view)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', ['initialView' => $view]);
    })->name('app.sem-acesso');

    Route::get('/app/dashboard', [DashboardController::class, 'dashboard'])->name('dashboard');
    Route::get('/app/dashboard/dados', [DashboardController::class, 'dados'])->name('app.dashboard.dados');
    // Miolo da atividade recente, buscado pelo `x-bloco-adiado` do painel perto da dobra.
    Route::get('/app/dashboard/atividade', [DashboardController::class, 'atividade'])->name('app.dashboard.atividade');
    // MINHA CONTA — Perfil · Equipe · Privacidade · Notificações moram sob /app/perfil, e a
    // troca entre elas é a faixa de abas (`x-abas-pagina` + `App\Support\AbasConta`), não quatro
    // linhas no rodapé da sidebar. Cada aba segue rota server-side de verdade: deep link, botão
    // voltar e breadcrumb continuam valendo. As URIs antigas viram 301 (só o GET — os verbos de
    // escrita seguem onde sempre estiveram, para não mexer em `action=` de formulário).
    // O prefixo era `/app/conta` até 2026-08-18; a tela é do PERFIL de quem está logado (o ator),
    // não da conta/tenant — o endereço passou a dizer isso, e a família de escrita que já vivia em
    // `/app/perfil/*` (senha, e-mail) deixou de ser um segundo prefixo para o mesmo assunto.
    // ⚠️ `ResolveAccountContext` decide "rota pessoal" por URI: `app/perfil*` E `app/conta*` estão
    // na lista de lá — o segundo continua porque as URIs velhas ainda respondem.
    Route::get('/app/perfil', [DashboardController::class, 'perfil'])->name('app.perfil');
    // GET explícito, nunca `Route::redirect`: aquele helper registra ANY e engoliria o
    // `PATCH /app/perfil` (salvar perfil) que continua logo abaixo.
    Route::get('/app/conta', fn () => redirect('/app/perfil', 301));
    Route::patch('/app/perfil', [DashboardController::class, 'atualizarPerfil'])->name('app.perfil.update');
    Route::put('/app/perfil/senha', [DashboardController::class, 'atualizarSenha'])->name('app.perfil.senha.update');
    Route::patch('/app/perfil/email', [EmailVerificationController::class, 'solicitarTroca'])->middleware('throttle:5,10,email-troca-pedir')->name('app.perfil.email.trocar');
    Route::delete('/app/perfil/email', [EmailVerificationController::class, 'cancelarTroca'])->name('app.perfil.email.cancelar');
    Route::post('/app/perfil/email/reenviar', [EmailVerificationController::class, 'reenviar'])->middleware('throttle:5,10,email-reenviar')->name('verification.send');

    // Colaboração opcional da conta — docs/produtos/colaboracao.md.
    Route::prefix('/app/tarefas')->name('app.tarefas.')->group(function () {
        $controller = \App\Http\Controllers\Dashboard\ColaboracaoController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/nova', [$controller, 'create'])->name('create');
        Route::get('/resumo', [$controller, 'resumo'])->name('resumo');
        Route::post('/', [$controller, 'store'])->name('store');
        Route::get('/{id}', [$controller, 'show'])->whereNumber('id')->name('show');
        Route::patch('/{id}', [$controller, 'update'])->whereNumber('id')->name('update');
        Route::post('/{id}/status', [$controller, 'status'])->whereNumber('id')->name('status');
        Route::post('/{id}/produtividade', [$controller, 'produtividade'])->whereNumber('id')->middleware('throttle:60,1')->name('produtividade');
        Route::post('/{id}/comentarios', [$controller, 'comentar'])->whereNumber('id')->middleware('throttle:60,1')->name('comentar');
        Route::get('/{id}/anexos/{registro}/{indice}', [$controller, 'anexo'])
            ->whereNumber(['id', 'registro', 'indice'])->name('anexo');
    });

    Route::prefix('/app/mensagens')->name('app.mensagens.')->group(function () {
        $controller = \App\Http\Controllers\Dashboard\MensagensEquipeController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/dados', [$controller, 'dados'])->name('dados');
        Route::post('/', [$controller, 'enviar'])->middleware('throttle:60,1')->name('enviar');
    });

    // Central privada de arquivos da conta (uploads + comprovantes arquivados).
    Route::prefix('/app/arquivos')->name('app.arquivos.')->group(function () {
        Route::get('/', [ArquivoController::class, 'index'])->name('index');
        Route::post('/', [ArquivoController::class, 'store'])->name('store');
        Route::post('/espaco', [ArquivoController::class, 'espaco'])->name('espaco');
        Route::get('/{arquivo}/download', [ArquivoController::class, 'download'])
            ->where('arquivo', '[A-Za-z0-9_-]+')->name('download');
        Route::get('/{arquivo}/preview', [ArquivoController::class, 'preview'])
            ->where('arquivo', '[A-Za-z0-9_-]+')->name('preview');
        Route::delete('/{arquivo}', [ArquivoController::class, 'destroy'])
            ->where('arquivo', '[A-Za-z0-9_-]+')->name('destroy');
    });

    // Piloto administrativo: cada operação confere admin na própria conta, sem impersonação.
    Route::prefix('/app/assistente')->name('app.assistente.')->group(function () {
        $controller = \App\Http\Controllers\Dashboard\AssistenteController::class;
        Route::get('/', [$controller, 'index'])->name('index');
        Route::get('/conhecer', [$controller, 'conhecer'])->name('conhecer');
        Route::post('/iniciar', [$controller, 'iniciar'])->middleware('throttle:30,1')->name('iniciar');
        // /mensagem sem throttle de rota nem lock de sessão: o freio é o balde/limite diário do `PoliticaUso`
        // (com motivo explicado) e o turno é assíncrono, a requisição dura milissegundos.
        Route::post('/mensagem', [$controller, 'mensagem'])->name('mensagem');
        // Abrir um grupo do catálogo pelo clique no panorama: leitura de config, R$ 0, sem turno de IA
        // e sem consumir mensagem do teto diário. Throttle só para o clique repetido não varrer o catálogo.
        Route::post('/calculos/preparar', [\App\Http\Controllers\Dashboard\AssistenteCalculosController::class, 'preparar'])->middleware('throttle:60,1')->name('calculos.preparar');
        Route::get('/calculos/{conversa}/{tipo}', [\App\Http\Controllers\Dashboard\AssistenteCalculosController::class, 'editor'])->whereNumber('conversa')->name('calculos.editor');
        Route::post('/calculos/{conversa}/{tipo}', [\App\Http\Controllers\Dashboard\AssistenteCalculosController::class, 'guardar'])->whereNumber('conversa')->middleware('throttle:120,1')->name('calculos.guardar');
        Route::post('/catalogo', [$controller, 'catalogo'])
            ->middleware('throttle:60,1,assistente-catalogo')->name('catalogo');
        // Leitura da gaveta: sem throttle de rota e sem `block` - nao mexe em dinheiro nem em estado.
        Route::get('/conversas', [$controller, 'conversas'])->name('conversas');
        Route::get('/conversas/{conversa}/mensagens', [$controller, 'mensagens'])->whereNumber('conversa')->name('conversas.mensagens');
        // Escrita de rotulo e de visibilidade: `block` como em /reiniciar, para clique duplo nao brigar consigo.
        Route::post('/conversas/{conversa}/titulo', [$controller, 'renomear'])->whereNumber('conversa')->block(90, 5)->name('conversas.titulo');
        Route::post('/conversas/{conversa}/arquivar', [$controller, 'arquivar'])->whereNumber('conversa')->block(90, 5)->name('conversas.arquivar');
        // `block` em /confirmar e /reiniciar de propósito: confirmar mexe com dinheiro (o guarda real é o
        // `Cache::lock` dentro de `confirmar`) e reiniciar troca a conversa da sessão.
        Route::post('/confirmar', [$controller, 'confirmar'])->middleware('throttle:12,60,assistente-confirmar')->block(20, 5)->name('confirmar');
        // Pedido de liberação da API pelo chat: grava a intenção e avisa o admin; liberar segue manual.
        Route::post('/api/confirmar', [$controller, 'apiAcessoConfirmar'])->middleware('throttle:12,60,assistente-api-confirmar')->block(20, 5)->name('api.confirmar');
        Route::post('/reiniciar', [$controller, 'reiniciar'])->block(90, 5)->name('reiniciar');
        // Consulta pelo chat. Preparar e cotar não gastam (a cotação de cartório sai para a rede, daí o
        // mesmo teto da tela); confirmar executa pela porta da tela de Consultas, e o guarda de
        // duplicidade é o `Cache::lock` + `pedido_busca` dentro de `CestaConsulta::confirmar`.
        Route::post('/consulta/preparar', [$controller, 'consultaPreparar'])
            ->middleware('throttle:60,1,assistente-consulta-preparar')->name('consulta.preparar');
        Route::post('/consulta/cotar', [$controller, 'consultaCotar'])
            ->middleware('throttle:60,1,assistente-consulta-cotar')->name('consulta.cotar');
        Route::post('/consulta/confirmar', [$controller, 'consultaConfirmar'])
            ->middleware('throttle:20,60,assistente-consulta-confirmar')->name('consulta.confirmar');
        // Busca do CPF pelo nome confirmada no chat: a descoberta paga de /app/consultas, sob trava por pedido.
        Route::post('/descoberta/confirmar', [$controller, 'descobertaConfirmar'])
            ->middleware('throttle:20,60,assistente-descoberta-confirmar')->name('descoberta.confirmar');
        // Organização de pastas proposta pelo assistente: só grava com o clique; token de uso único.
        Route::post('/pastas/confirmar', [$controller, 'pastasConfirmar'])
            ->middleware('throttle:30,1,assistente-pastas-confirmar')->block(20, 5)->name('pastas.confirmar');
        Route::get('/consulta/pedido/{pedido}', [$controller, 'consultaSituacao'])->whereUuid('pedido')->name('consulta.situacao');
        Route::get('/stream/{conversa}/{turno}', \App\Http\Controllers\Dashboard\AssistenteStreamController::class)
            ->where(['conversa' => '[0-9]+', 'turno' => '[A-Za-z0-9-]+'])->name('stream');
    });

    Route::get('/app/alertas', [DashboardController::class, 'alertas'])->name('app.alertas');
    Route::get('/app/alertas/dados', [DashboardController::class, 'alertasDados'])->name('app.alertas.dados');
    Route::get('/app/alertas/resumo', [DashboardController::class, 'alertasResumo'])->name('app.alertas.resumo');
    Route::get('/app/alertas/evolucao', [DashboardController::class, 'alertasEvolucao'])->name('app.alertas.evolucao');
    Route::post('/app/alertas/{id}/status', [DashboardController::class, 'alertasMarcarStatus'])->name('app.alertas.status');
    Route::post('/app/alertas/status-lote', [DashboardController::class, 'alertasMarcarStatusLote'])->name('app.alertas.status-lote');
    Route::post('/app/alertas/recalcular', [DashboardController::class, 'alertasRecalcular'])->name('app.alertas.recalcular');
    Route::get('/app/alertas/exportar-pdf', [DashboardController::class, 'alertasExportarPdf'])->middleware(RequiresEntitlement::class.':export')->name('app.alertas.exportar');
    Route::get('/app/alertas/exportar-csv', [DashboardController::class, 'alertasExportarCsv'])->middleware(RequiresEntitlement::class.':export,csv')->name('app.alertas.exportar-csv');
    Route::get('/app/alertas/exportar-xlsx', [DashboardController::class, 'alertasExportarXlsx'])->middleware(RequiresEntitlement::class.':export,excel')->name('app.alertas.exportar-xlsx');
    Route::get('/app/alertas/historico', [DashboardController::class, 'alertasHistorico'])->name('app.alertas.historico');
    Route::get('/app/alertas/{id}', [DashboardController::class, 'alertaDetalhes'])->whereNumber('id')->name('app.alertas.show');

    // Status das integrações (read-only, qualquer usuário autenticado)
    Route::get('/app/status', [\App\Http\Controllers\Dashboard\StatusController::class, 'index'])->name('app.status.index');

    // Painel de novidades do foguete da topbar. JSON, não HTML: a topbar sobrevive à navegação
    // SPA, então o conteúdo é buscado ao abrir. Sem gate de módulo — anúncio de produto é para
    // toda a base, e a leitura é do ator (nunca do dono da conta).
    Route::get('/app/novidades', [\App\Http\Controllers\Dashboard\NovidadeController::class, 'index'])->name('app.novidades.index');
    Route::post('/app/novidades/lidas', [\App\Http\Controllers\Dashboard\NovidadeController::class, 'marcarLidas'])->name('app.novidades.lidas');

    // Leitura das cotas da conta também para colaboradores, sem acesso à cobrança.
    Route::get('/app/conta/resumo-plano', \App\Http\Controllers\Dashboard\ResumoPlanoController::class)->name('app.conta.resumo-plano');

    // Usuário (Placeholder)
    Route::get('/app/perfil/configuracoes', [DashboardController::class, 'configuracoes'])->name('app.configuracoes');
    Route::get('/app/conta/configuracoes', fn () => redirect('/app/perfil/configuracoes', 301));
    Route::get('/app/configuracoes', fn () => redirect('/app/perfil/configuracoes', 301));
    Route::patch('/app/configuracoes/notificacoes', [DashboardController::class, 'atualizarNotificacaoConfiguracao'])->name('app.configuracoes.notificacoes.update');
    Route::get('/app/faixa-comercial', [DashboardController::class, 'meuPlano'])->name('app.faixa-comercial');
    Route::get('/app/planos', [DashboardController::class, 'planos'])->name('app.planos');
    Route::get('/app/checkout/{pacote}', [DashboardController::class, 'checkout'])->name('app.checkout');
    Route::get('/app/saldo', [DashboardController::class, 'saldo'])->name('app.saldo');
    // Bônus de qualificação (docs/produtos/bonus-qualificacao.md). Nome `app.saldo.*` de
    // propósito: o EnforceAccountAccess já trata como cobrança, só o dono entra.
    Route::get('/app/ganhe-saldo', [\App\Http\Controllers\Dashboard\GanheSaldoController::class, 'show'])->name('app.saldo.bonus');
    Route::post('/app/ganhe-saldo', [\App\Http\Controllers\Dashboard\GanheSaldoController::class, 'enviar'])->name('app.saldo.bonus.enviar');

    // Listagem ÚNICA dos cálculos salvos, de todas as calculadoras. Cada uma
    // mantém motor, tabela e editor próprios — só a listagem é compartilhada, e
    // as portas de criação (modal "Novo cálculo" e cartões da listagem) são as mesmas URLs /novo.
    Route::post('/app/calculos/rascunho', \App\Http\Controllers\Dashboard\RascunhoCalculoController::class)->name('app.calculos.rascunho');
    Route::get('/app/calculos', [CalculosController::class, 'index'])->name('app.calculos.index');
    Route::get('/app/calculos/regimes-tributarios', [CalculosController::class, 'regimesTributarios'])->name('app.calculos.regimes-tributarios');
    Route::redirect('/app/calculos/calculadora-joao', '/app/calculos/regimes-tributarios');
    Route::redirect('/calculos/calculadora-joao', '/app/calculos/regimes-tributarios');

    // Atualização de débito judicial / honorários — docs/produtos/calculos/atualizacao-judicial.md.
    // Sem gate de entitlement e sem débito de saldo: não há provedor pago
    // envolvido (IPEADATA e BCB são gratuitos e as séries ficam cacheadas).
    Route::prefix('/app/atualizacao-judicial')->name('app.atualizacao-judicial.')->group(function () {
        // A listagem própria morreu em /app/calculos; o prefixo nu redireciona
        // para lá já filtrado, para bookmark e link antigo não darem 404.
        // 🔴 Só GET — nunca `Route::redirect`: ele registra ANY, e com `route:cache` o
        // matcher compilado entrega o POST de salvar (mesma URI) ao redirect. Foi assim
        // de 2026-07-31 a 2026-09-25: o botão Salvar voltava para a listagem e nada
        // gravava. Sem cache a rota POST posterior sobrescreve a do redirect, então a
        // suíte passava. Guarda: tests/Feature/Calculos/RedirectNaoEngoleEscritaTest.php.
        Route::get('/', fn () => redirect('/app/calculos?tipo=atualizacao'));
        // Rotas literais ANTES de /{calculo}: 'novo' e 'previa' seriam capturados
        // como ID e a whereNumber devolveria 404 em vez de abrir a tela.
        Route::get('/novo', [AtualizacaoJudicialController::class, 'create'])->name('create');
        Route::post('/previa', [AtualizacaoJudicialController::class, 'previa'])->name('previa');
        Route::post('/exportar/pdf', [AtualizacaoJudicialController::class, 'exportarPdf'])->name('exportar.pdf');
        Route::post('/exportar/excel', [AtualizacaoJudicialController::class, 'exportarExcel'])->name('exportar.excel');
        Route::post('/', [AtualizacaoJudicialController::class, 'store'])->name('store');
        Route::get('/{calculo}', [AtualizacaoJudicialController::class, 'show'])->whereNumber('calculo')->name('show');
        Route::put('/{calculo}', [AtualizacaoJudicialController::class, 'update'])->whereNumber('calculo')->name('update');
        Route::delete('/{calculo}', [AtualizacaoJudicialController::class, 'destroy'])->whereNumber('calculo')->name('destroy');
    });

    // Redirect do prefixo antigo (/app/calculo-judicial), morto no rename de
    // 2026-07-31. Bookmark, histórico do navegador e link colado em conversa
    // continuam funcionando em vez de devolver 404. Os IDs são os MESMOS: o
    // rename foi de tabela, não de linha, então /5 aponta para o mesmo cálculo.
    // 302 e não 301 de propósito: 301 fica cacheado no navegador para sempre e
    // não há ganho de SEO aqui — a rota vive atrás de autenticação.
    // Aponta direto para /app/calculos, não para /app/atualizacao-judicial: essa
    // rota também virou redirect, e encadear dois saltos é gratuito de evitar.
    Route::redirect('/app/calculo-judicial', '/app/calculos?tipo=atualizacao');
    Route::redirect('/app/calculo-judicial/novo', '/app/atualizacao-judicial/novo');
    Route::redirect('/app/calculo-judicial/{calculo}', '/app/atualizacao-judicial/{calculo}')
        ->whereNumber('calculo');

    // Cálculo de Custo de Processo — docs/produtos/calculos/custo-processo.md.
    // Calculadora IRMÃ e INDEPENDENTE da atualização acima: responde quanto o
    // escritório GASTA para tocar o processo. Nenhum total cruza de uma para a
    // outra. Sem gate de entitlement e sem débito de saldo: a conta é aritmética
    // pura, sem nenhum provedor externo envolvido.
    Route::prefix('/app/custo-processo')->name('app.custo-processo.')->group(function () {
        // Mesma história da atualização: a listagem própria virou /app/calculos.
        // Só GET pelo mesmo motivo (Route::redirect engolia o POST de salvar).
        Route::get('/', fn () => redirect('/app/calculos?tipo=custo'));
        // Rotas literais ANTES de /{calculo}: 'novo' e 'previa' seriam capturados
        // como ID e a whereNumber devolveria 404 em vez de abrir a tela.
        Route::get('/novo', [CustoProcessoController::class, 'create'])->name('create');
        Route::post('/previa', [CustoProcessoController::class, 'previa'])->name('previa');
        Route::post('/exportar/pdf', [CustoProcessoController::class, 'exportarPdf'])->name('exportar.pdf');
        Route::post('/exportar/excel', [CustoProcessoController::class, 'exportarExcel'])->name('exportar.excel');
        Route::post('/', [CustoProcessoController::class, 'store'])->name('store');
        Route::get('/{calculo}', [CustoProcessoController::class, 'show'])->whereNumber('calculo')->name('show');
        Route::put('/{calculo}', [CustoProcessoController::class, 'update'])->whereNumber('calculo')->name('update');
        Route::delete('/{calculo}', [CustoProcessoController::class, 'destroy'])->whereNumber('calculo')->name('destroy');
    });

    // Visão da navegação (contador / advogado / completa). Só empacota o menu —
    // nunca gate de compra. Ver docs/produtos/calculos/atualizacao-judicial.md.
    Route::post('/app/visao', [DashboardController::class, 'salvarVisao'])->name('app.visao.salvar');

    // Tour guiado: marca "já viu" no ATOR (abertura automática só na 1ª visita).
    // docs/plataforma/tour-guiado.md
    Route::post('/app/tour/{chave}/visto', \App\Http\Controllers\Dashboard\TourGuiadoController::class)
        ->where('chave', '[a-z0-9:-]+')->name('app.tour.visto');

    // Aba de /app/perfil (ver bloco MINHA CONTA acima). O `name` continua `app.equipe.index`
    // porque `EnforceAccountAccess` gateia o prefixo `app.equipe.` por NOME — mudar o nome
    // desligaria o 403 de quem não gere a conta.
    Route::get('/app/perfil/equipe', [AccountTeamController::class, 'index'])->name('app.equipe.index');
    // Trilha da conta e ficha da pessoa. Moram sob `/app/perfil/` porque `ResolveAccountContext`
    // trata esse prefixo como rota PESSOAL — sem isso o administrador seria trocado pelo dono e
    // a tela de auditoria leria a conta pelos olhos de outra pessoa.
    Route::get('/app/perfil/equipe/atividade', [AccountTeamController::class, 'atividade'])->name('app.equipe.atividade');
    Route::get('/app/perfil/equipe/membro/{member}', [AccountTeamController::class, 'membro'])
        ->whereNumber('member')->name('app.equipe.membro');
    // Export da trilha, na MESMA convenção de todo export do app: os formatos tabulares são
    // capability de plano (`csv`, `excel`) e o PDF é universal por `:export` sem formato,
    // saindo com marca d'água nos tiers de entrada. Assim nenhum plano fica sem levar a
    // própria trilha embora — o que se compra aqui é o formato de TRABALHO (planilha que
    // filtra, soma e pivota), não o direito de ver o que a equipe fez.
    Route::get('/app/perfil/equipe/atividade/exportar/pdf', [AccountTeamController::class, 'exportar'])
        ->defaults('formato', 'pdf')
        ->middleware(RequiresEntitlement::class.':export')
        ->name('app.equipe.atividade.exportar-pdf');
    Route::get('/app/perfil/equipe/atividade/exportar/csv', [AccountTeamController::class, 'exportar'])
        ->defaults('formato', 'csv')
        ->middleware(RequiresEntitlement::class.':export,csv')
        ->name('app.equipe.atividade.exportar-csv');
    Route::get('/app/perfil/equipe/atividade/exportar/xlsx', [AccountTeamController::class, 'exportar'])
        ->defaults('formato', 'xlsx')
        ->middleware(RequiresEntitlement::class.':export,excel')
        ->name('app.equipe.atividade.exportar-xlsx');
    Route::get('/app/conta/equipe', fn () => redirect('/app/perfil/equipe', 301));
    Route::get('/app/equipe', fn () => redirect('/app/perfil/equipe', 301));
    Route::prefix('/app/equipe')->name('app.equipe.')->group(function () {
        Route::post('/convites', [AccountTeamController::class, 'invite'])->name('convites.criar');
        Route::delete('/convites/{invitation}', [AccountTeamController::class, 'revokeInvitation'])->name('convites.revogar');
        Route::patch('/membros/{member}', [AccountTeamController::class, 'update'])->name('membros.atualizar');
        Route::patch('/membros/{member}/cota', [AccountTeamController::class, 'cota'])->name('membros.cota');
        Route::delete('/membros/{member}', [AccountTeamController::class, 'remove'])->name('membros.remover');
        Route::post('/assentos', [AccountTeamController::class, 'assentos'])->name('assentos');
    });

    // Cartão salvo único — janela "Meios de pagamento" de /app/saldo (só o dono: prefixo `app.pagamento.`).
    Route::post('/app/pagamento/meios/remover', [\App\Http\Controllers\Dashboard\MeiosPagamentoController::class, 'remover'])
        ->middleware('throttle:10,1')->name('app.pagamento.meios.remover');
    Route::post('/app/pagamento/meios/{cartao}/selecionar', [\App\Http\Controllers\Dashboard\MeiosPagamentoController::class, 'selecionar'])
        ->whereNumber('cartao')->middleware('throttle:10,1')->name('app.pagamento.meios.selecionar');

    // Asaas — depósito avulso de saldo (QR Pix na tela + página com boleto e cartão).
    Route::post('/app/pagamento/asaas', [\App\Http\Controllers\Dashboard\PagamentoAsaasController::class, 'criar'])
        ->middleware('throttle:20,1')
        ->name('app.pagamento.asaas.criar');
    Route::get('/app/pagamento/asaas/{pagamento}/status', [\App\Http\Controllers\Dashboard\PagamentoAsaasController::class, 'status'])
        ->whereNumber('pagamento')->middleware('throttle:30,1')
        ->name('app.pagamento.asaas.status');

    // Assinatura recorrente — abre a fatura do Asaas (boleto, Pix ou cartão).
    Route::post('/app/assinatura', [\App\Http\Controllers\Dashboard\AssinaturaController::class, 'criar'])
        ->name('app.assinatura.criar');
    Route::post('/app/assinatura/trocar', [\App\Http\Controllers\Dashboard\AssinaturaController::class, 'trocar'])
        ->name('app.assinatura.trocar');
    Route::post('/app/assinatura/cancelar', [\App\Http\Controllers\Dashboard\AssinaturaController::class, 'cancelar'])
        ->name('app.assinatura.cancelar');
    // Cartão salvo único: passa a assinatura do boleto/Pix para o cartão da carteira.
    Route::post('/app/assinatura/cartao', [\App\Http\Controllers\Dashboard\AssinaturaController::class, 'usarCartao'])
        ->middleware('throttle:10,1')->name('app.assinatura.cartao');

    // Recarga automática por saldo baixo (cartão salvo no Asaas).
    Route::post('/app/recarga-automatica/saldo', [\App\Http\Controllers\Dashboard\RecargaController::class, 'criarPorSaldo'])
        ->name('app.recarga.criar-saldo');
    Route::post('/app/recarga-automatica/cancelar', [\App\Http\Controllers\Dashboard\RecargaController::class, 'cancelar'])
        ->name('app.recarga.cancelar');
    Route::post('/app/recarga-automatica/cartao', [\App\Http\Controllers\Dashboard\RecargaController::class, 'trocarCartao'])
        ->name('app.recarga.cartao.trocar');
    Route::post('/app/recarga-automatica/valores', [\App\Http\Controllers\Dashboard\RecargaController::class, 'editarValores'])
        ->name('app.recarga.valores');

    // Consulta de saldo
    Route::prefix('app/saldo')->name('app.saldo.')->group(function () {
        Route::get('/balance', [SaldoController::class, 'balance'])->name('balance');
    });

    // Rota de Novo Cliente (formulário de cadastro)
    Route::redirect('/app/novo-cliente', '/app/cliente/novo');
    Route::get('/app/cliente/novo', [DashboardController::class, 'novoCliente'])->name('app.cliente.novo');
    Route::post('/app/cliente/novo', [ClienteController::class, 'store'])->name('app.cliente.store');

    // Rota de Clientes
    Route::get('/app/clientes', [DashboardController::class, 'clientes'])->name('app.clientes');
    Route::get('/app/clientes/todos-ids', [ClienteController::class, 'todosIds'])->name('app.clientes.todos-ids');
    Route::delete('/app/clientes/bulk-delete', [ClienteController::class, 'bulkDestroy'])->name('app.clientes.bulk-delete');
    Route::post('/app/clientes/dossie-lote', [ClienteController::class, 'dossieLote'])->name('app.clientes.dossie-lote');
    Route::post('/app/clientes/exportar-pdf', [ClienteController::class, 'exportarPdf'])->middleware(RequiresEntitlement::class.':export')->name('app.clientes.exportar-pdf');
    Route::post('/app/clientes/exportar-xlsx', [ClienteController::class, 'exportarXlsx'])->middleware(RequiresEntitlement::class.':export,excel')->name('app.clientes.exportar-xlsx');
    Route::post('/app/clientes/exportar-csv', [ClienteController::class, 'exportarCsv'])->middleware(RequiresEntitlement::class.':export,csv')->name('app.clientes.exportar-csv');
    Route::get('/app/cliente/{id}/editar', [ClienteController::class, 'edit'])->name('app.cliente.edit');
    Route::put('/app/cliente/{id}', [ClienteController::class, 'update'])->name('app.cliente.update');
    Route::delete('/app/cliente/{id}', [ClienteController::class, 'destroy'])->name('app.cliente.destroy');
    Route::get('/app/cliente/{id}/notas', [DashboardController::class, 'clienteNotas'])->name('app.cliente.notas');
    Route::get('/app/cliente/{id}/participantes', [DashboardController::class, 'clienteParticipantes'])->name('app.cliente.participantes');
    Route::get('/app/cliente/{id}/dossie', [DashboardController::class, 'clienteDossiePdf'])->name('app.cliente.dossie');
    Route::get('/app/cliente/{id}', [DashboardController::class, 'clienteDetalhes'])->name('app.cliente.detalhes');

    // Participantes (rotas independentes)
    Route::prefix('app')->name('app.')->group(function () {
        // Lista e ações em massa
        Route::get('/participantes', [ParticipanteController::class, 'index'])->name('participantes');
        Route::get('/participantes/todos-ids', [ParticipanteController::class, 'todosIds'])->name('participantes.todos-ids');
        Route::delete('/participantes/bulk-delete', [ParticipanteController::class, 'bulkExcluir'])->name('participantes.bulk-delete');
        Route::post('/participantes/dossie-lote', [ParticipanteController::class, 'dossieLote'])->name('participantes.dossie-lote');
        Route::post('/participantes/exportar-pdf', [ParticipanteController::class, 'exportarPdf'])->middleware(RequiresEntitlement::class.':export')->name('participantes.exportar-pdf');
        Route::post('/participantes/exportar-xlsx', [ParticipanteController::class, 'exportarXlsx'])->middleware(RequiresEntitlement::class.':export,excel')->name('participantes.exportar-xlsx');
        Route::post('/participantes/exportar-csv', [ParticipanteController::class, 'exportarCsv'])->middleware(RequiresEntitlement::class.':export,csv')->name('participantes.exportar-csv');
        Route::post('/participantes/associar-grupo', [ParticipanteGrupoController::class, 'associar'])->name('participantes.associar-grupo');
        Route::get('/participantes/por-importacao/{id}', [ParticipanteController::class, 'porImportacao'])->name('participantes.por-importacao');
        Route::post('/participantes/por-ids', [ParticipanteController::class, 'porIds'])->name('participantes.por-ids');

        // Novo participante
        Route::redirect('/novo-participante', '/app/participante/novo');
        Route::get('/participante/novo', [ParticipanteController::class, 'create'])->name('participante.novo');
        Route::post('/participante/novo', [ParticipanteController::class, 'store'])->name('participante.novo.store');

        // Participante individual
        Route::get('/participante/nota-fiscal/{id}', [ParticipanteController::class, 'notaFiscalDetalhes'])->name('participante.nota-fiscal');
        Route::get('/participante/{id}/notas', [ParticipanteController::class, 'notas'])->name('participante.notas');
        Route::get('/participante/{id}/dossie', [ParticipanteController::class, 'dossiePdf'])
            ->middleware(\App\Http\Middleware\RequiresEntitlement::class.':export')
            ->name('participante.dossie');
        Route::get('/participante/{id}', [ParticipanteController::class, 'show'])->name('participante');
        Route::get('/participante/{id}/editar', [ParticipanteController::class, 'edit'])->name('participante.editar');
        Route::put('/participante/{id}', [ParticipanteController::class, 'update'])->name('participante.update');
        Route::delete('/participante/{id}', [ParticipanteController::class, 'destroy'])->name('participante.excluir');
    });

    // Rotas de Monitoramento
    Route::prefix('app/monitoramento')->name('app.monitoramento.')->group(function () {

        // `/app/monitoramento` é o PAINEL desde 2026-08-17 (F1): a tela do produto abre pelo que
        // exige ação — piora, certidão vencendo, pausa —, não por uma vitrine de catálogo. A
        // vitrine que ocupava este endereço por um dia era o MESMO `CatalogoFontesAvulsas` da
        // consulta, reskinado, e o produto não convertia ali (8 assinaturas contra 100 lotes de
        // consulta em prod). Contratar migrou para a etapa 3 de `/app/consultas` na F2.
        // O route name `painel` é a identidade interna e não muda de dono; a URI é que se moveu.
        Route::get('/', [MonitoramentoController::class, 'painel'])->name('painel');
        // Endereço do painel até 2026-08-17. 301 porque link salvo não pode morrer.
        Route::get('/painel', fn () => redirect()->route('app.monitoramento.painel', [], 301))->name('painel.legado');

        // Contratação tem entrada própria; catálogo, preço e execução continuam compartilhados.
        Route::get('/contratar', [ConsultaController::class, 'fontesIndex'])->name('nova');
        Route::get('/nova', fn () => redirect('/app/monitoramento/contratar', 302))->name('nova.legado');

        Route::get('/historico', [MonitoramentoController::class, 'historico'])->name('historico');
        // View de "clientes" removida (2026-07-04): a trava de consumo migrou pro painel
        // e o histórico é alcançado por botão lá. GET antigo redireciona pra não quebrar bookmark.
        Route::get('/clientes', fn () => redirect()->route('app.monitoramento.painel', [], 301))->name('clientes');
        // SSE para acompanhar resultado de consultas em tempo real
        Route::get('/consulta/stream', [MonitoramentoController::class, 'streamConsultas'])->name('consulta.stream');
        Route::get('/consulta/{id}', [MonitoramentoController::class, 'consultaDetalhes'])->name('consulta');

        // Acoes
        Route::post('/adicionar-cnpj', [MonitoramentoController::class, 'adicionarCnpj'])->name('adicionar-cnpj');

        Route::get('/importacao/stream/{id}', [EfdImportacaoController::class, 'streamImportacao'])->name('importacao.stream');

        // Freio de consumo do auto-monitor (§6.2) — o contador define o teto de gasto por ciclo
        Route::post('/limite-consumo', [MonitoramentoController::class, 'definirLimiteConsumo'])->name('limite-consumo');

        // Compatibilidade com clientes antigos: hoje não há teto comercial de monitorados,
        // então o endpoint responde sem alterar assinaturas.
        Route::post('/reconciliar-limite', [MonitoramentoController::class, 'reconciliarLimite'])->name('reconciliar-limite');

        // Assinaturas
        Route::post('/assinatura', [MonitoramentoController::class, 'criarAssinatura'])->name('assinatura.criar');
        Route::post('/assinatura/{id}/pausar', [MonitoramentoController::class, 'pausarAssinatura'])->name('assinatura.pausar');
        Route::post('/assinatura/{id}/reativar', [MonitoramentoController::class, 'reativarAssinatura'])->name('assinatura.reativar');
        // Trocar a cadência de um monitoramento já contratado. Ação própria em vez de
        // "cancele e contrate de novo": recontratar cobraria um ciclo inteiro na hora e
        // apagaria a linha de base do diff — quem quer pagar MENOS pagaria mais para chegar lá,
        // e voltaria a receber alerta de mudança que já conhecia. Mesmo desenho do
        // `PATCH app/vigilancia/{id}/cadencia`.
        Route::patch('/assinatura/{id}/frequencia', [MonitoramentoController::class, 'alterarFrequencia'])->name('assinatura.frequencia');
        Route::delete('/assinatura/{id}', [MonitoramentoController::class, 'cancelarAssinatura'])->name('assinatura.cancelar');

        // Grupos de participantes — a gestão migrou pro painel (2026-07-03). GET antigo
        // redireciona; o CRUD (POST/PUT/DELETE + participantes) fica: o painel o consome.
        Route::get('/grupos', fn () => redirect()->route('app.monitoramento.painel', [], 301))->name('grupos');
        Route::post('/grupos', [ParticipanteGrupoController::class, 'store'])->name('grupos.criar');
        Route::get('/grupos/{id}/participantes', [ParticipanteGrupoController::class, 'participantes'])->name('grupos.participantes');
        Route::put('/grupos/{id}', [ParticipanteGrupoController::class, 'update'])->name('grupos.editar');
        Route::delete('/grupos/{id}', [ParticipanteGrupoController::class, 'destroy'])->name('grupos.excluir');

    });

    // Importação (EFD e XML)
    Route::prefix('app/importacao')->name('app.importacao.')->group(function () {
        // EFD (SPED Fiscal/Contribuições)
        Route::get('/efd', [EfdImportacaoController::class, 'index'])->name('efd');
        Route::post('/efd/importar-txt', [EfdImportacaoController::class, 'upload'])->name('efd.importar-txt');
        Route::get('/efd/progresso/stream', [EfdImportacaoController::class, 'streamProgresso'])->name('efd.progresso.stream');
        Route::get('/efd/notas', [EfdImportacaoController::class, 'notasPorIds'])->name('efd.notas.por-ids');
        Route::get('/efd/notas-participante', [EfdImportacaoController::class, 'notasPorParticipante'])->name('efd.notas.por-participante');
        Route::get('/efd/{id}', [EfdImportacaoController::class, 'show'])->name('efd.detalhes');
        Route::get('/efd/{id}/exportar', [EfdImportacaoController::class, 'exportar'])->middleware(RequiresEntitlement::class.':export,csv')->name('efd.exportar');
        Route::get('/efd/{id}/preview-exclusao', [EfdImportacaoController::class, 'previewExclusao'])->name('efd.preview-exclusao');
        Route::delete('/efd/{id}', [EfdImportacaoController::class, 'destroy'])->name('efd.destroy');

        // Histórico unificado
        Route::get('/historico', [EfdImportacaoController::class, 'historico'])->name('historico');

        // XML (NF-e, NFS-e, CT-e)
        Route::get('/xml', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'index'])->name('xml');
        Route::get('/xml/{id}', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'show'])->name('xml.detalhes');
        Route::get('/xml/{id}/preview-exclusao', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'previewExclusao'])->name('xml.preview-exclusao');
        Route::delete('/xml/{id}', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'destroy'])->name('xml.destroy');
        Route::post('/xml/{id}/definir-cliente', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'definirCliente'])->name('xml.definir-cliente');
        Route::post('/xml/{id}/definir-cliente-documento', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'definirClientePorDocumento'])->name('xml.definir-cliente-documento');
        Route::post('/xml/validar', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'validar'])->name('xml.validar');
        Route::post('/xml/importar', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'importar'])->name('xml.importar');
        Route::get('/xml/progresso/stream', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'streamProgresso'])->name('xml.progresso.stream');
        Route::get('/xml/importacao/{id}/participantes', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'getParticipantes'])->name('xml.importacao.participantes');
        Route::post('/xml/importacao/{id}/salvar-cnpjs', [\App\Http\Controllers\Dashboard\XmlImportacaoController::class, 'salvarCnpjsNovos'])->name('xml.importacao.salvar-cnpjs');
    });

    // Notas Fiscais (listagem unificada EFD + XML)
    Route::get('app/notas', [NotaFiscalController::class, 'index'])->name('app.notas.index');
    Route::get('app/notas/{origem}/{id}', [NotaFiscalController::class, 'detalhes'])
        ->name('app.notas.detalhes')
        ->where('origem', 'efd|xml');

    // Dashboard de Notas Fiscais
    Route::get('app/notas/dashboard', [DashboardNotasFiscaisController::class, 'index'])->name('app.notas.dashboard');
    Route::get('app/notas/dashboard/visao-geral', [DashboardNotasFiscaisController::class, 'visaoGeral'])->name('app.notas.dashboard.visao-geral');
    Route::get('app/notas/dashboard/cfop', [DashboardNotasFiscaisController::class, 'cfop'])->name('app.notas.dashboard.cfop');
    Route::get('app/notas/dashboard/participantes', [DashboardNotasFiscaisController::class, 'participantes'])->name('app.notas.dashboard.participantes');
    Route::get('app/notas/dashboard/tributario', [DashboardNotasFiscaisController::class, 'tributario'])->name('app.notas.dashboard.tributario');
    Route::get('app/notas/dashboard/alertas', [DashboardNotasFiscaisController::class, 'alertas'])->name('app.notas.dashboard.alertas');
    Route::get('app/notas/dashboard/compliance', [DashboardNotasFiscaisController::class, 'compliance'])->name('app.notas.dashboard.compliance');
    Route::get('app/notas/dashboard/exportar-pdf', [DashboardNotasFiscaisController::class, 'exportarPdf'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.notas.dashboard.exportar-pdf');
    Route::get('app/notas/dashboard/exportar-xlsx', [DashboardNotasFiscaisController::class, 'exportarXlsx'])
        ->middleware(RequiresEntitlement::class.':export,excel')->name('app.notas.dashboard.exportar-xlsx');
    Route::get('app/notas/dashboard/exportar-csv-zip', [DashboardNotasFiscaisController::class, 'exportarCsvZip'])
        ->middleware(RequiresEntitlement::class.':export,csv')->name('app.notas.dashboard.exportar-csv-zip');

    // Painel Fiscal por Competência
    Route::get('app/resumo-fiscal', [ResumoFiscalController::class, 'index'])->name('app.resumo-fiscal');
    Route::get('app/resumo-fiscal/competencias', [ResumoFiscalController::class, 'competencias'])->name('app.resumo-fiscal.competencias');
    Route::get('app/resumo-fiscal/resumo-executivo', [ResumoFiscalController::class, 'resumoExecutivo'])->name('app.resumo-fiscal.resumo-executivo');
    Route::get('app/resumo-fiscal/a-recolher', [ResumoFiscalController::class, 'aRecolher'])->name('app.resumo-fiscal.a-recolher');
    Route::get('app/resumo-fiscal/exportar', [ResumoFiscalController::class, 'exportar'])
        ->middleware(RequiresEntitlement::class.':export,csv')->name('app.resumo-fiscal.exportar');
    Route::get('app/resumo-fiscal/exportar-pdf', [ResumoFiscalController::class, 'exportarPdf'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.resumo-fiscal.exportar-pdf');
    Route::get('app/resumo-fiscal/exportar-xlsx', [ResumoFiscalController::class, 'exportarXlsx'])
        ->middleware(RequiresEntitlement::class.':export,excel')->name('app.resumo-fiscal.exportar-xlsx');
    Route::get('app/resumo-fiscal/apuracao-icms', [ResumoFiscalController::class, 'apuracaoIcms'])->middleware(RequiresEntitlement::class.':bi_completo')->name('app.resumo-fiscal.apuracao-icms');
    Route::get('app/resumo-fiscal/apuracao-pis-cofins', [ResumoFiscalController::class, 'apuracaoPisCofins'])->middleware(RequiresEntitlement::class.':bi_completo')->name('app.resumo-fiscal.apuracao-pis-cofins');
    Route::get('app/resumo-fiscal/retencoes', [ResumoFiscalController::class, 'retencoesFonte'])->middleware(RequiresEntitlement::class.':bi_completo')->name('app.resumo-fiscal.retencoes');
    Route::get('app/resumo-fiscal/cruzamentos', [ResumoFiscalController::class, 'cruzamentos'])->middleware(RequiresEntitlement::class.':bi_completo')->name('app.resumo-fiscal.cruzamentos');
    Route::get('app/resumo-fiscal/alertas', [ResumoFiscalController::class, 'alertasFiscais'])->middleware(RequiresEntitlement::class.':bi_completo')->name('app.resumo-fiscal.alertas');

    // BI Fiscal
    Route::get('app/bi/dashboard', [BiController::class, 'index'])->name('app.bi.index');
    Route::prefix('app/bi')->name('app.bi.')->group(function () {
        Route::get('/faturamento', [BiController::class, 'faturamento'])->name('faturamento');
        Route::get('/compras', [BiController::class, 'compras'])->name('compras');
        Route::get('/tributos', [BiController::class, 'tributos'])->middleware(RequiresEntitlement::class.':bi_completo')->name('tributos');
        Route::get('/resumo', [BiController::class, 'resumo'])->name('resumo');
        Route::get('/efd', [BiController::class, 'efd'])->name('efd');
        Route::get('/participantes', [BiController::class, 'participantes'])->name('participantes');
        Route::get('/participantes/{id}/ficha', [BiController::class, 'fichaParticipante'])->name('participantes.ficha');
        Route::get('/riscos', [BiController::class, 'riscos'])->middleware(RequiresEntitlement::class.':bi_completo')->name('riscos');
        Route::get('/tributario-efd', [BiController::class, 'tributarioEfd'])->middleware(RequiresEntitlement::class.':bi_completo')->name('tributario-efd');
        Route::get('/apuracao-notas', [BiController::class, 'apuracaoNotas'])->middleware(RequiresEntitlement::class.':bi_completo')->name('apuracao-notas');
        Route::get('/cfop', [BiController::class, 'cfop'])->middleware(RequiresEntitlement::class.':bi_completo')->name('cfop');
        Route::get('/exportar', [BiController::class, 'exportar'])
            ->middleware(RequiresEntitlement::class.':export,csv')->name('exportar');
        Route::get('/exportar-xlsx', [BiController::class, 'exportarXlsx'])
            ->middleware(RequiresEntitlement::class.':export,excel')->name('exportar-xlsx');
        Route::get('/exportar-pdf', [BiController::class, 'exportarPdf'])
            ->middleware(RequiresEntitlement::class.':export')->name('exportar-pdf');
        Route::get('/exportar-csv-zip', [BiController::class, 'exportarCsvZip'])
            ->middleware(RequiresEntitlement::class.':export,csv')->name('exportar-csv-zip');
        Route::get('/catalogo-itens', [\App\Http\Controllers\Dashboard\BiCatalogoItensController::class, 'index'])->name('catalogo-itens');
        Route::get('/catalogo-itens/exportar', [\App\Http\Controllers\Dashboard\BiCatalogoItensController::class, 'exportarCsv'])
            ->middleware(RequiresEntitlement::class.':export,csv')->name('catalogo-itens.exportar');
        Route::get('/catalogo-itens/exportar-pdf', [\App\Http\Controllers\Dashboard\BiCatalogoItensController::class, 'exportarPdf'])
            ->middleware(RequiresEntitlement::class.':export')->name('catalogo-itens.exportar-pdf');
        Route::get('/catalogo-itens/exportar-xlsx', [\App\Http\Controllers\Dashboard\BiCatalogoItensController::class, 'exportarXlsx'])
            ->middleware(RequiresEntitlement::class.':export,excel')->name('catalogo-itens.exportar-xlsx');
        Route::post('/catalogo-itens/alerta/descartar', [\App\Http\Controllers\Dashboard\BiCatalogoItensController::class, 'descartarAlerta'])->middleware(RequiresEntitlement::class.':bi_completo')->name('catalogo-itens.descartar');
        Route::post('/catalogo-itens/alerta/restaurar', [\App\Http\Controllers\Dashboard\BiCatalogoItensController::class, 'restaurarAlerta'])->middleware(RequiresEntitlement::class.':bi_completo')->name('catalogo-itens.restaurar');
        Route::get('/cruzamentos', [\App\Http\Controllers\Dashboard\BiCruzamentosController::class, 'index'])->name('cruzamentos');
        Route::get('/cruzamentos/exportar-pdf', [\App\Http\Controllers\Dashboard\BiCruzamentosController::class, 'exportarPdf'])
            ->middleware([RequiresEntitlement::class.':bi_completo', RequiresEntitlement::class.':export'])->name('cruzamentos.exportar-pdf');
        Route::get('/cruzamentos/fornecedor/{participante}/notas', [\App\Http\Controllers\Dashboard\BiCruzamentosController::class, 'fornecedorNotas'])->whereNumber('participante')->name('cruzamentos.fornecedor-notas');
    });

    // Score de Risco por eixos (13/11/2026; antes "Score Fiscal") — alimentado pelos scores persistidos a cada lote
    Route::get('app/score-risco', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'index'])->name('app.risk.index');
    Route::get('app/score-risco/exportar-pdf', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'exportarPdf'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.risk.exportar-pdf');
    Route::get('app/score-risco/exportar-xlsx', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'exportarXlsx'])
        ->middleware(RequiresEntitlement::class.':export,excel')->name('app.risk.exportar-xlsx');
    Route::get('app/score-risco/exportar-csv', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'exportarCsv'])
        ->middleware(RequiresEntitlement::class.':export,csv')->name('app.risk.exportar-csv');
    Route::get('app/score-risco/participante/{id}', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'show'])->whereNumber('id')->name('app.risk.show');
    Route::get('app/score-risco/participante/{id}/detalhe', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'detalheParticipante'])->whereNumber('id')->name('app.risk.detalhe');
    Route::get('app/score-risco/cliente/{id}/detalhe', [\App\Http\Controllers\Dashboard\RiskScoreController::class, 'detalheCliente'])->whereNumber('id')->name('app.risk.cliente-detalhe');

    // Redirects legados: /app/score-fiscal/* (até 13/11/2026) e /app/risk/* -> /app/score-risco/*, com a query.
    Route::get('app/score-fiscal/{any?}', fn (\Illuminate\Http\Request $request, $any = '') => redirect(
        rtrim("/app/score-risco/{$any}", '/').($request->getQueryString() ? '?'.$request->getQueryString() : ''),
        301
    ))->where('any', '.*');
    Route::get('app/risk/{any?}', fn ($any = '') => redirect("/app/score-risco/{$any}"))->where('any', '.*');

    // Clearance DF-e
    Route::prefix('app/clearance')->name('app.clearance.')->group(function () {
        Route::redirect('/', '/app/clearance/dashboard', 301);
        Route::get('/dashboard', [ClearanceController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/exportar-pdf', [ClearanceController::class, 'exportarDashboardPdf'])
            ->middleware(RequiresEntitlement::class.':export')->name('dashboard.exportar-pdf');
        Route::get('/dashboard/exportar-xlsx', [ClearanceController::class, 'exportarDashboardXlsx'])
            ->middleware(RequiresEntitlement::class.':export,excel')->name('dashboard.exportar-xlsx');
        Route::get('/dashboard/exportar-csv-zip', [ClearanceController::class, 'exportarDashboardCsvZip'])
            ->middleware(RequiresEntitlement::class.':export,csv')->name('dashboard.exportar-csv-zip');
        Route::get('/notas', [ClearanceController::class, 'notas'])->name('notas');
        Route::get('/notas/historico', [ClearanceController::class, 'historicoNotas'])->name('notas.historico');
        Route::get('/notas/todos-ids', [ClearanceController::class, 'todosIds'])->name('todos-ids');
        Route::post('/notas/validar', [ClearanceController::class, 'validarNotas'])
            ->middleware(RequiresEntitlement::class.':clearance_lote')->name('validar');
        Route::get('/notas/resultado/{consultaLoteId}', [ClearanceController::class, 'resultadoNotas'])->name('notas.resultado');
        Route::get('/notas/resultado/{consultaLoteId}/pdf', [ClearanceController::class, 'resultadoPdf'])
            ->middleware(RequiresEntitlement::class.':export')->name('notas.resultado-pdf');
        Route::get('/notas/resultado/{consultaLoteId}/xlsx', [ClearanceController::class, 'resultadoXlsx'])
            ->middleware(RequiresEntitlement::class.':export,excel')->name('notas.resultado-xlsx');
        Route::get('/buscar', [ClearanceController::class, 'buscarNfe'])->name('buscar');
        Route::get('/buscar/historico', [ClearanceController::class, 'historicoBusca'])->name('buscar.historico');
        Route::post('/buscar/precheck', [ClearanceController::class, 'buscarPrecheck'])->name('buscar.precheck');
        Route::post('/buscar/classificar-partes', [ClearanceController::class, 'classificarPartesBusca'])->name('buscar.classificar-partes');
        Route::post('/buscar/consultar', [ClearanceController::class, 'consultarNfe'])->name('buscar.consultar');
        Route::get('/lote/{consultaLoteId}', [ClearanceController::class, 'resultadoUltimaConsulta'])
            ->whereNumber('consultaLoteId')->name('buscar.resultado');
        Route::get('/lote/{consultaLoteId}/pdf', [ClearanceController::class, 'buscaResultadoPdf'])
            ->whereNumber('consultaLoteId')
            ->middleware(RequiresEntitlement::class.':export')->name('buscar.resultado-pdf');
        Route::get('/lote/{consultaLoteId}/xlsx', [ClearanceController::class, 'buscaResultadoXlsx'])
            ->whereNumber('consultaLoteId')
            ->middleware(RequiresEntitlement::class.':export,excel')->name('buscar.resultado-xlsx');
        Route::get('/lote/{consultaLoteId}/csv', [ClearanceController::class, 'buscaResultadoCsv'])
            ->whereNumber('consultaLoteId')
            ->middleware(RequiresEntitlement::class.':export,csv')->name('buscar.resultado-csv');
        // Compatibilidade para favoritos, abas e links enviados antes da URL canônica `/lote/{id}`.
        Route::get('/buscar/resultado/{consultaLoteId}/{formato?}', [ClearanceController::class, 'redirecionarResultadoBuscaLegado'])
            ->whereNumber('consultaLoteId')->whereIn('formato', ['pdf', 'xlsx', 'csv'])->name('buscar.resultado-legado');
        Route::get('/buscar/resultado-local/{token}', [ClearanceController::class, 'resultadoBuscaLocal'])->name('buscar.resultado-local');
        Route::post('/importacao/{id}/validar', [ClearanceController::class, 'validarImportacao'])
            ->middleware(RequiresEntitlement::class.':clearance_lote')->name('validar-importacao');
        Route::post('/calcular-custo', [ClearanceController::class, 'calcularCusto'])->name('calcular-custo');
        Route::get('/nota/{id}', [ClearanceController::class, 'notaDetalhes'])->name('nota');
        Route::get('/alertas', [ClearanceController::class, 'alertas'])->name('alertas');
        Route::get('/comprovante/{tipo}/{id}/{arquivo}', ClearanceComprovanteController::class)
            ->whereIn('tipo', ['nfe', 'cte'])
            ->whereNumber('id')
            ->whereIn('arquivo', ['html', 'xml', 'site_receipt'])
            ->name('comprovante');
    });

    // Monitoramento de movimentações processuais — docs/produtos/monitoramento-processos/README.md
    Route::get('app/processos', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'index'])
        ->name('app.processos.index');
    Route::get('app/processos/avisos', [\App\Http\Controllers\Dashboard\AvisosProcessuaisController::class, 'index'])
        ->name('app.processos.avisos');
    Route::post('app/processos/avisos/preferencias', [\App\Http\Controllers\Dashboard\AvisosProcessuaisController::class, 'preferencias'])
        ->name('app.processos.avisos.preferencias');
    Route::post('app/processos/avisos/regra', [\App\Http\Controllers\Dashboard\AvisosProcessuaisController::class, 'regra'])
        ->name('app.processos.avisos.regra');
    // O acervo é tela própria: "como está minha carteira" e "onde está o processo do cliente X"
    // são perguntas diferentes, e empilhá-las empurrava resumo e ações para fora da primeira tela.
    Route::get('app/processos/acervo', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'acervo'])
        ->name('app.processos.acervo');
    // Radar de distribuição: processo novo por tema e região (só admin na fase de teste) —
    // docs/produtos/radar-distribuicao/README.md
    Route::prefix('app/processos/radar')->name('app.processos.radar.')
        ->controller(\App\Http\Controllers\Dashboard\RadarDistribuicaoController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/novo', 'create')->name('create');
            Route::post('/contagens', 'contagens')->middleware('throttle:120,1')->name('contagens');
            Route::get('/mapa-cobertura', 'mapa')->name('mapa');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
            Route::put('/{id}', 'update')->whereNumber('id')->name('update');
            Route::patch('/{id}/cobertura', 'cobertura')->whereNumber('id')->name('cobertura');
            Route::get('/{id}/csv', 'csv')->whereNumber('id')->name('csv');
            Route::post('/{id}/alternar', 'alternar')->whereNumber('id')->name('alternar');
            Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
        });
    Route::get('app/processos/proad-tjgo', \App\Http\Controllers\Dashboard\ProadTjgoConsultaController::class)
        ->middleware('throttle:20,1')->name('app.processos.proad-tjgo');
    // Processos de UMA parte, em HTML, para o grupo do acervo expandir sem recarregar. Leitura
    // pura de banco — abrir um cliente nunca dispara consulta paga.
    Route::get('app/processos/grupo', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'grupo'])
        ->name('app.processos.grupo');
    // Cobertura ANTES de cobrar: a cobertura não é nacional, e assinar um tribunal não atendido
    // seria vender silêncio.
    Route::post('app/processos/verificar-cobertura', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'verificarCobertura'])
        ->name('app.processos.verificar-cobertura');
    Route::post('app/processos/{id}/consultar', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'consultarUmaVez'])
        ->whereNumber('id')->name('app.processos.consultar-uma-vez');
    Route::post('app/processos/monitorar', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'monitorar'])
        ->name('app.processos.monitorar');
    // O que o botão "Monitorar" de um processo listado num card de consulta pode oferecer
    // (processo + vigilância da parte). Não cobra; confirmar usa as duas rotas de sempre.
    Route::post('app/processos/opcoes-do-card', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'opcoesDoCard'])
        ->name('app.processos.opcoes-do-card');
    // Busca por documento: a consulta em si roda no motor à la carte (mesma cobrança de sempre);
    // estas rotas são só a espera, a tela de resultado e o desfecho — ligar em massa o que ela
    // trouxe.
    //
    // 🔴 A TELA vem antes do status na ordem de leitura, mas as duas URIs não colidem: `/status` é
    // sufixo. A separação existe desde 2026-09-06 — antes a mesma URI devolvia JSON, e não havia
    // onde a busca aterrissar. Negociar por `Accept` no mesmo endereço seria pior: o SPA busca
    // página com `X-Requested-With: XMLHttpRequest`, igual ao poll.
    Route::get('app/processos/busca/{loteId}', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'busca'])
        ->whereNumber('loteId')->name('app.processos.busca');
    Route::get('app/processos/busca/{loteId}/status', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'statusBusca'])
        ->whereNumber('loteId')->name('app.processos.busca-status');
    Route::post('app/processos/monitorar-lote', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'monitorarLote'])
        ->name('app.processos.monitorar-lote');
    // Lote colado de CNJ: conferir não cobra nem grava; confirmar cobra e enche a pasta. Pasta:
    // renomear/excluir é organização, não toca o processo. Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
    Route::post('app/processos/lote-cnj/conferir', [\App\Http\Controllers\Dashboard\ProcessosLoteCnjController::class, 'conferir'])
        ->name('app.processos.lote-cnj.conferir');
    Route::post('app/processos/lote-cnj', [\App\Http\Controllers\Dashboard\ProcessosLoteCnjController::class, 'confirmar'])
        ->name('app.processos.lote-cnj');
    // Acompanhamento de uma colagem confirmada, em tela própria (estilo Rede Oficial). Leitura pura.
    // Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
    Route::get('app/processos/listas/{id}', [\App\Http\Controllers\Dashboard\ProcessoColagensController::class, 'show'])
        ->whereNumber('id')->name('app.processos.colagens.show');
    Route::get('app/processos/listas/{id}/status', [\App\Http\Controllers\Dashboard\ProcessoColagensController::class, 'status'])
        ->whereNumber('id')->name('app.processos.colagens.status');
    Route::patch('app/processos/pastas/{id}', [\App\Http\Controllers\Dashboard\ProcessoPastasController::class, 'update'])
        ->whereNumber('id')->name('app.processos.pastas.update');
    Route::delete('app/processos/pastas/{id}', [\App\Http\Controllers\Dashboard\ProcessoPastasController::class, 'destroy'])
        ->whereNumber('id')->name('app.processos.pastas.destroy');
    // Pôr processos do acervo numa pasta (Sem pasta, 27/10/2026) e o Desfazer dessa ação.
    Route::post('app/processos/pastas/adicionar', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'adicionarAPasta'])
        ->name('app.processos.pastas.adicionar');
    Route::post('app/processos/pastas/{id}/remover', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'removerDaPasta'])
        ->whereNumber('id')->name('app.processos.pastas.remover');
    // Abas abertas antes da renomeação continuam com o mesmo escopo e autorização.
    Route::patch('app/processos/gavetas/{id}', [\App\Http\Controllers\Dashboard\ProcessoPastasController::class, 'update'])
        ->whereNumber('id')->name('app.processos.gavetas.update');
    Route::delete('app/processos/gavetas/{id}', [\App\Http\Controllers\Dashboard\ProcessoPastasController::class, 'destroy'])
        ->whereNumber('id')->name('app.processos.gavetas.destroy');
    // Linha de base do processo recém-assinado. ANTES de `{id}`, senão `status` casaria como id —
    // e depois de `whereNumber` a rota nem existiria. Leitura pura de banco, sem custo.
    Route::get('app/processos/status', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'statusLinhaDeBase'])
        ->name('app.processos.status-lote');
    Route::get('app/processos/{id}/status', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'statusLinhaDeBase'])
        ->whereNumber('id')->name('app.processos.status');
    Route::get('app/processos/{id}/publicacoes-tjgo', \App\Http\Controllers\Dashboard\TjgoPublicacoesController::class)
        ->whereNumber('id')->middleware('throttle:20,1')->name('app.processos.publicacoes-tjgo');
    Route::get('app/processos/{id}/documento-tjgo', \App\Http\Controllers\Dashboard\TjgoDocumentoController::class)
        ->whereNumber('id')->middleware('throttle:10,1')->name('app.processos.documento-tjgo');
    Route::get('app/processos/{id}/documentos-tjgo', \App\Http\Controllers\Dashboard\TjgoDocumentosController::class)
        ->whereNumber('id')->middleware('throttle:20,1')->name('app.processos.documentos-tjgo');
    // O que se perde ao parar — leitura de banco, sem custo. Antes de `{id}/monitorar` no DELETE
    // não há colisão (métodos diferentes), mas a prévia é GET e precisa existir para o modal.
    Route::get('app/processos/{id}/desmonitorar/previa', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'previaDesmonitorar'])
        ->whereNumber('id')->name('app.processos.desmonitorar-previa');
    Route::delete('app/processos/{id}/monitorar', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'desmonitorar'])
        ->name('app.processos.desmonitorar');
    Route::post('app/processos/{id}/periodo', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'alterarPeriodo'])
        ->whereNumber('id')->name('app.processos.periodo');
    // Excluir do acervo (um ou vários): dormência com `excluido_em`, nunca `delete` — a linha do
    // tempo paga fica e a busca passiva não o devolve. Ver `ExcluirProcessos`.
    Route::post('app/processos/excluir', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'excluir'])
        ->name('app.processos.excluir');

    // Pasta de um processo que ficou SEM parte (legado do tempo em que "Sem vínculo" era opção).
    // Órfão custa uma chamada paga por processo em vez de por parte e some das telas que agrupam
    // por cliente — mas quem escolhe a pasta é o humano, nunca um script. O GET traz a sugestão
    // (pasta do processo principal, quando o órfão é apenso) e as opções; o POST aplica.
    // Leitura pura de banco nos dois: vincular nunca consulta nem cobra.
    Route::get('app/processos/{id}/vincular-parte', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'opcoesVinculo'])
        ->whereNumber('id')->name('app.processos.opcoes-vinculo');
    Route::post('app/processos/{id}/vincular-parte', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'vincularParte'])
        ->whereNumber('id')->name('app.processos.vincular-parte');
    // Mesmo conserto em LOTE: selecionados ou o recorte de um grupo sem cliente (carteira da OAB).
    Route::get('app/processos/vincular-parte', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'opcoesVinculoLote'])
        ->name('app.processos.opcoes-vinculo-lote');
    Route::post('app/processos/vincular-parte', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'vincularParteLote'])
        ->name('app.processos.vincular-parte-lote');

    // Chave de acesso do eproc: o cliente autoriza a leitura do feito INTEIRO. Ver
    // docs/produtos/monitoramento-processos/esaj-direto.md §chave.
    Route::post('app/processos/{id}/chave-eproc', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'salvarChaveEproc'])
        ->whereNumber('id')->name('app.processos.chave-eproc');
    // Conferência do processo achado pelo nome na lista de distribuição do TJSP (2026-10-02).
    Route::post('app/processos/{id}/conferencia', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'conferirCliente'])
        ->whereNumber('id')->name('app.processos.conferencia');
    // Relatório PDF do processo — docs/verticais/advocacia/feats/relatorio-pdf-do-processo.md.
    // Gate `:export` sem formato = PDF universal (Free recebe com marca d'água, aplicada no
    // reports.layout); é a mesma regra dos demais exports do produto, não uma permissão nova.
    // O lote vem ANTES de `{id}` para não ser capturado como id.
    Route::get('app/processos/relatorio-lote.pdf', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'relatorioLotePdf'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.processos.relatorio-lote');
    Route::get('app/processos/{id}/relatorio.pdf', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'relatorioPdf'])
        ->whereNumber('id')->middleware(RequiresEntitlement::class.':export')->name('app.processos.relatorio');
    // Acervo patrimonial — projeção SOMENTE DE LEITURA do que as investigações já localizaram.
    // Criar o caso e ampliar a rede acontece em `/app/investigacao`; cobrar continua sendo tarefa
    // do executor canônico de Consultas. O único POST daqui não cobra: grava o que o usuário
    // descobriu sobre o imóvel (zona/domínio), que nenhuma origem devolve.
    Route::get('app/bens', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'index'])
        ->name('app.bens');
    // 🔴 Declarada ANTES de `app/bens/{tipo}/{id}`: aqui é POST e lá é GET, então não colidem hoje
    // — mas um dia alguém acrescenta um POST no curinga, e `bem` casaria como `tipo`. A ordem é a
    // trava barata que impede isso.
    Route::post('app/bens/bem/{bemId}/classificacao', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'classificarBem'])
        ->whereNumber('bemId')->name('app.bens.classificar');
    // Associação MANUAL de placa a um alvo — inclusive quando o alvo não é o proprietário. Não
    // cobra e não consulta origem: grava uma declaração do usuário, com autor, data e motivo
    // (docs/superpowers/specs/2026-09-04-placa-cruzamento-e-associacao-design.md §2.2).
    // Declarada ANTES de `app/bens/{tipo}/{id}` pelo mesmo motivo das vizinhas: `placa` casaria
    // como `tipo` no curinga no dia em que alguém acrescentar um POST lá.
    Route::post('app/bens/placa/associar', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'associarPlaca'])
        ->name('app.bens.associar-placa');
    Route::delete('app/bens/bem/{bemId}/associacao', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'desassociarPlaca'])
        ->whereNumber('bemId')->name('app.bens.desassociar-placa');
    // Rol de cartórios de uma UF, sob demanda. Fica FORA do HTML da tela porque são ~3,5 mil
    // serventias: embutidas, seriam ~300 KB somados a toda carga de uma página que a maioria abre
    // sem nunca expandir um estado. Vem por UF, e só quando alguém pergunta.
    // 🔴 O ACERVO EM RELATÓRIO — o que esta conta encontrou e consultou, fora de qualquer
    // investigação. É a prestação de contas que só existia como print de tela. Leitura pura, não
    // cobra. Declaradas ANTES de `app/bens/{tipo}/{id}`, que casaria `relatorio` como tipo.
    Route::get('app/bens/relatorio.pdf', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'relatorioAcervo'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.bens.relatorio');
    Route::get('app/bens/relatorio.csv', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'relatorioAcervoCsv'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.bens.relatorio-csv');
    Route::get('app/bens/{tipo}/{id}/relatorio.pdf', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'relatorioAlvo'])
        ->whereNumber('id')->middleware(RequiresEntitlement::class.':export')->name('app.bens.relatorio-alvo');
    // Declarada ANTES de `app/bens/{tipo}/{id}` — a rota curinga casaria `cartorios` como tipo.
    Route::get('app/bens/cartorios/{uf}', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'cartorios'])
        ->where('uf', '[A-Za-z]{2}')->name('app.bens.cartorios');
    Route::get('app/bens/{tipo}/{id}', [\App\Http\Controllers\Dashboard\BuscaBensController::class, 'alvo'])
        ->where('tipo', 'participante|cliente')->whereNumber('id')
        ->name('app.bens.alvo');

    // R1 — relatório de pessoa ou empresa (docs/produtos/relatorios/r1-pessoa-empresa.md).
    // `store` COBRA uma vez e despacha o job de etapas; o resto lê. Gate de produto no controller
    // (`RelatorioPedidoService::liberadoPara`): hoje só admin pede, todo mundo vê "Em breve".
    Route::prefix('app/relatorios')->name('app.relatorios.')->group(function () {
        $ctrl = \App\Http\Controllers\Dashboard\RelatoriosController::class;

        Route::get('/', [$ctrl, 'index'])->name('index');
        Route::get('/historico', [$ctrl, 'historico'])->name('historico');
        Route::get('/judicial', \App\Http\Controllers\Dashboard\RelatorioJudicialController::class)
            ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('judicial');
        Route::post('/judicial/orcamento', [\App\Http\Controllers\Dashboard\RelatorioJudicialController::class, 'orcamento'])
            ->middleware([\App\Http\Middleware\EnsureAdmin::class, 'throttle:30,1'])->name('judicial.orcamento');
        Route::post('/judicial', [\App\Http\Controllers\Dashboard\RelatorioJudicialController::class, 'store'])
            ->middleware([\App\Http\Middleware\EnsureAdmin::class, 'throttle:10,1'])->name('judicial.store');
        Route::get('/judicial/pedidos/{id}', [\App\Http\Controllers\Dashboard\RelatorioJudicialController::class, 'show'])
            ->middleware(\App\Http\Middleware\EnsureAdmin::class)->whereNumber('id')->name('judicial.show');
        Route::get('/cobertura', [$ctrl, 'cobertura'])->middleware('throttle:30,1')->name('cobertura');
        Route::get('/alvos', [$ctrl, 'alvos'])->middleware('throttle:60,1,relatorios-alvos')->name('alvos');
        Route::post('/descobrir-alvo', [$ctrl, 'descobrirAlvo'])->middleware('throttle:5,1,relatorios-descoberta')->name('descobrir-alvo');
        Route::post('/orcamento', [$ctrl, 'orcamento'])->middleware('throttle:30,1')->name('orcamento');
        Route::post('/', [$ctrl, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{id}', [$ctrl, 'show'])->whereNumber('id')->name('show');
        Route::post('/{id}/dados', [$ctrl, 'dados'])->whereNumber('id')->name('dados');
        Route::get('/{id}/baixar', [$ctrl, 'baixar'])->whereNumber('id')->name('baixar');
        Route::get('/{id}/visualizar', [$ctrl, 'visualizar'])->whereNumber('id')->name('visualizar');
        Route::get('/{id}/matricula', [$ctrl, 'matricula'])->whereNumber('id')->name('matricula');
        $socios = \App\Http\Controllers\Dashboard\RelatorioSociosController::class;
        Route::get('/{id}/socios', [$socios, 'index'])->whereNumber('id')->name('socios.index');
        Route::post('/{id}/socios/buscar', [$socios, 'buscar'])->whereNumber('id')->middleware('throttle:5,1,relatorios-descoberta')->name('socios.buscar');
        Route::post('/{id}/socios/orcamento', [$socios, 'orcamento'])->whereNumber('id')->middleware('throttle:30,1')->name('socios.orcamento');
        Route::post('/{id}/socios', [$socios, 'store'])->whereNumber('id')->middleware('throttle:10,1')->name('socios.store');
    });

    // R2 — compra de imóvel (docs/produtos/relatorios/r2-compra-imovel.md). Vitrine, histórico e
    // download são os do R1; aqui só orçamento e pedido (formulário próprio). Gate no controller.
    Route::prefix('app/relatorios/imovel')->name('app.relatorios.imovel.')->group(function () {
        $ctrl = \App\Http\Controllers\Dashboard\RelatorioImovelController::class;

        Route::post('/orcamento', [$ctrl, 'orcamento'])->middleware('throttle:30,1')->name('orcamento');
        Route::post('/', [$ctrl, 'store'])->middleware('throttle:10,1')->name('store');
    });

    // Leitura da matrícula por IA (docs/produtos/leitura-matricula.md). `store` COBRA uma vez por
    // documento na conta e despacha o job; `show` é o card do polling (AJAX) ou a página. Gate de
    // produto no controller (só admin enquanto `cartorio.leitura_matricula.liberado_para = admin`).
    Route::prefix('app/matricula/leituras')->name('app.matricula.leituras.')->group(function () {
        $ctrl = \App\Http\Controllers\Dashboard\MatriculaLeituraController::class;

        Route::post('/', [$ctrl, 'store'])->middleware('throttle:10,1')->name('store');
        Route::get('/{leitura}', [$ctrl, 'show'])->whereNumber('leitura')->name('show');
        Route::get('/{leitura}/pdf', [$ctrl, 'pdf'])->whereNumber('leitura')->name('pdf');
    });

    // Canvas de investigação — a MESMA matéria-prima da Busca de Bens, vista como rede
    // (docs/produtos/investigacao/README.md). `/app/bens` responde "que bens este documento tem";
    // aqui a pergunta é "quem se liga a quem", que é a que o advogado faz antes de penhorar.
    //
    // ⚠️ Nenhuma rota aqui cobra. Expandir um nó com fonte paga delega ao caminho único
    // (`ConsultaController::executarFontes`), que tem cotação, saldo, safeguard e estorno.
    // Toda rota leva `->name()` explícito: rota sem nome dentro de grupo nomeado é a armadilha que
    // já mordeu o grupo `app.consulta.` aqui do lado.
    Route::prefix('app/investigacao')->name('app.investigacao.')->group(function () {
        $ctrl = \App\Http\Controllers\Dashboard\InvestigacaoController::class;

        Route::get('/', [$ctrl, 'index'])->name('index');
        Route::post('/', [$ctrl, 'criar'])->name('criar');
        // Busca-viva do campo de abertura e prévia da rede. Leitura pura do acervo da conta:
        // não consultam origem externa (nem gratuita) e não cobram. Declaradas ANTES de `{id}`
        // por higiene — a trava numérica já as protege, mas a ordem é a defesa que sobrevive a
        // alguém afrouxar o `whereNumber` depois.
        Route::get('/busca', [$ctrl, 'buscar'])->name('busca');
        Route::get('/previa', [$ctrl, 'previa'])->name('previa');
        // 🔴 A ÚNICA rota paga deste grupo, e a única que cobra sem ter alvo: descobre nome e data
        // de nascimento de um CPF na ABERTURA, quando o cadastro ainda não existe porque é
        // justamente o nome dele que falta. Declarada aqui, antes de `{id}`, pelo mesmo motivo das
        // duas de cima. Motivo do desvio do executor canônico: `DescobrirIdentidadePorCpf`.
        Route::post('/identidade', [$ctrl, 'identidadePorCpf'])->name('identidade');
        // `{id}` com trava numérica para não engolir rota de texto que venha depois.
        Route::get('/{id}', [$ctrl, 'show'])->whereNumber('id')->name('show');
        Route::get('/{id}/grafo', [$ctrl, 'grafo'])->whereNumber('id')->name('grafo');
        // Leitura do acervo existente para o painel "Informações" do nó. Não consulta nem cobra.
        Route::get('/{id}/informacoes', [$ctrl, 'informacoes'])->whereNumber('id')->name('informacoes');
        // Edição da ficha do documento pelo drawer. Grava só os campos enviados (ver EditarFichaDoNo);
        // não consulta nem cobra.
        Route::post('/{id}/ficha', [$ctrl, 'editarFicha'])->whereNumber('id')->name('ficha');
        // Satélite + fachada do endereço de um nó de localização, buscados só quando a tela mostra
        // aquele nó. O token vem do próprio grafo e é a chave de um endereço que o SERVIDOR leu da
        // ficha: sem ele o endpoint seria um geocodificador aberto, pago por nós, com o texto
        // ditado pelo navegador. Não consulta origem oficial e não cobra do usuário.
        Route::get('/{id}/localizacao/{token}', [$ctrl, 'previaLocalizacao'])
            ->whereNumber('id')->where('token', '[0-9a-f]{40}')->name('localizacao');
        // Leitura pura: o que dá para fazer a partir de um nó, com preço. Quem cobra é
        // `app.consulta.nova.fontes.executar`, chamado pelo próprio canvas.
        Route::get('/{id}/acoes', [$ctrl, 'acoes'])->whereNumber('id')->name('acoes');
        // Plano da "Investigação completa" (Raio-X): as bases que o blast dispara no alvo + o custo
        // estimado, para o modal de confirmação. LEITURA PURA — não consulta origem e não cobra;
        // quem executa/cobra é `app.consulta.nova.fontes.executar`, chamado pelo canvas depois do
        // "Confirmar". Numérica como as vizinhas, declarada antes do `{id}` curinga.
        Route::get('/{id}/completa', [$ctrl, 'completa'])->whereNumber('id')->name('completa');
        // Busca Processual Nacional sobre o alvo do nó (produto próprio, gated admin/user 1). Reusa o
        // motor único via `DispararBuscaNacionalWeb`; cobra o preço único e prende o lote ao quadro.
        Route::post('/{id}/busca-nacional', [$ctrl, 'buscaNacional'])->whereNumber('id')->name('busca-nacional');
        // Documentos PAGOS e ainda em fila na origem (certidão de inteiro teor, matrícula).
        // Leitura pura do acervo: devolve o mesmo painel de acompanhamento do card de
        // `/app/consultas`, para o drawer não deixar o nó parecendo que nada aconteceu.
        Route::get('/{id}/pedidos', [$ctrl, 'pedidos'])->whereNumber('id')->name('pedidos');
        // 🔴 O DOSSIÊ. `dossie` COBRA (grátis só no plano de topo) e despacha para a fila — 39
        // páginas e o pacote não cabem numa requisição. `dossieStatus` é o polling da tela e
        // `dossieBaixar` entrega o arquivo, que também fica em Meus Arquivos.
        Route::post('/{id}/dossie', [$ctrl, 'dossie'])->whereNumber('id')->name('dossie');
        Route::get('/{id}/dossie/{pedido}', [$ctrl, 'dossieStatus'])
            ->whereNumber('id')->whereNumber('pedido')->name('dossie.status');
        Route::get('/{id}/dossie/{pedido}/baixar', [$ctrl, 'dossieBaixar'])
            ->whereNumber('id')->whereNumber('pedido')->name('dossie.baixar');
        // Catálogo completo dentro do canvas: ler o que existe e ligar no painel do nó o que este
        // caso quiser. Nenhuma das duas consulta origem externa nem cobra — escolher fonte não é
        // executar fonte. GET lê o catálogo já filtrado pelo tipo de pessoa do nó; POST guarda as
        // chaves opcionais no jsonb da investigação.
        // Abre/fecha o grupo de consultas já pagas de um alvo. Só troca o estado do hub: o que
        // aparece dentro é releitura de `consulta_resultados`. Não consulta origem e não cobra.
        Route::post('/{id}/consultas/expandir', [$ctrl, 'expandirConsultas'])
            ->whereNumber('id')->name('consultas.expandir');
        // Abre/fecha uma pasta de folhas (`Telefones · 10`, `Imóveis · 18`). Mesmo interruptor, e
        // pelo mesmo motivo: a pasta é layout, o conteúdo dela é rederivado. Não cobra.
        Route::post('/{id}/informacoes/expandir', [$ctrl, 'expandirInformacoes'])
            ->whereNumber('id')->name('informacoes.expandir');
        Route::get('/{id}/catalogo', [$ctrl, 'catalogo'])->whereNumber('id')->name('catalogo');
        Route::post('/{id}/catalogo', [$ctrl, 'salvarCatalogo'])->whereNumber('id')->name('catalogo.salvar');
        // Finalidade LGPD da diligência, declarada UMA vez e herdada por cada pessoa guardada a
        // partir do quadro. Não escreve cadastro e não sobrescreve declaração anterior.
        Route::post('/{id}/finalidade', [$ctrl, 'finalidade'])->whereNumber('id')->name('finalidade');
        // Aceita máscara + nome como HIPÓTESE do quadro. Não identifica CPF nem cria participante.
        Route::post('/{id}/confirmar-hipotese', [$ctrl, 'confirmarHipotese'])
            ->whereNumber('id')->name('confirmar-hipotese');
        // Só máscara + nome: registra a intenção e rederiva as empresas do snapshot local da RFB.
        // Não cria participante, não inventa CPF, não cobra e não persiste vínculo no jsonb.
        Route::post('/{id}/expandir-mascarado', [$ctrl, 'expandirMascarado'])
            ->whereNumber('id')->name('expandir-mascarado');
        // Confere o CPF digitado contra a máscara da Receita. Não escreve cadastro.
        Route::post('/{id}/identificar', [$ctrl, 'identificar'])->whereNumber('id')->name('identificar');
        // "A pessoa citada sem CPF é aquele CPF que já está no quadro." Declaração do usuário sobre
        // uma sugestão que a própria derivação fez — não consulta origem e não cobra.
        Route::post('/{id}/mesma-pessoa', [$ctrl, 'mesmaPessoa'])->whereNumber('id')->name('mesma-pessoa');
        // Busca paga por nome para resolver um CPF mascarado. Só devolve candidatos; a escolha
        // ainda passa por `/identificar`, que rederiva o nó e confere a máscara.
        Route::post('/{id}/buscar-cpf', [$ctrl, 'buscarCpf'])->whereNumber('id')->name('buscar-cpf');
        // O INVERSO da linha acima, e uma fonte paga diferente: o quadro tem o CPF inteiro e
        // falta o nome (o alvo aberto só com o documento). Devolve nome e nascimento para a tela
        // preencher; guardar como Cliente continua sendo clique explícito do formulário.
        Route::post('/{id}/descobrir-nome', [$ctrl, 'descobrirNome'])->whereNumber('id')->name('descobrir-nome');
        // Diligência que nasceu SÓ com o nome: procurar o documento e, depois, escolher qual é.
        // A busca é paga para pessoa (bot) e grátis para empresa (dump local); `definir` é sempre
        // de graça e é ela que promove a investigação a alvo com documento — num sentido só.
        Route::post('/{id}/alvo/buscar', [$ctrl, 'buscarAlvoPorNome'])->whereNumber('id')->name('alvo.buscar');
        Route::post('/{id}/alvo/definir', [$ctrl, 'definirAlvo'])->whereNumber('id')->name('alvo.definir');
        // Diligência que nasceu de um E-MAIL, TELEFONE ou PLACA: descobre de quem é. PAGA (o preço
        // sai do catálogo, e pode ser R$ 0 quando a fonte estiver inclusa no plano). Placa e
        // telefone promovem o resultado único; e-mail nunca promove — devolve lista, e a escolha
        // volta pelo mesmo `/alvo/definir` de cima.
        Route::post('/{id}/alvo/resolver', [$ctrl, 'resolverAlvo'])->whereNumber('id')->name('alvo.resolver');
        // Evidência visual privada: usa a mesma quota e o mesmo preview autenticado de Meus Arquivos.
        Route::post('/{id}/imagem', [$ctrl, 'imagem'])->whereNumber('id')->name('imagem');
        Route::post('/{id}/salvar', [$ctrl, 'salvar'])->whereNumber('id')->name('salvar');
        Route::post('/{id}/excluir', [$ctrl, 'excluir'])->whereNumber('id')->name('excluir');
    });

    // Vigilância da parte (processo NOVO contra o cliente) — docs/verticais/advocacia/feats/vigilancia-da-parte.md
    Route::get('app/vigilancia', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'index'])
        ->name('app.vigilancia');
    Route::post('app/vigilancia', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'assinar'])
        ->name('app.vigilancia.assinar');
    // Lote: N partes × M tribunais num submit — a contratação uma-a-uma exigia 280 cliques para
    // uma carteira de 20 clientes, e ninguém confere 280 vezes o que compra.
    Route::post('app/vigilancia/lote', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'assinarLote'])
        ->name('app.vigilancia.assinar-lote');
    Route::get('app/vigilancia/opcoes-acervo', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'opcoesAcervo'])->name('app.vigilancia.opcoes-acervo');
    Route::post('app/vigilancia/previa-acervo', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'previaAcervo'])->name('app.vigilancia.previa-acervo');
    Route::get('app/vigilancia/recibo-acervo', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'reciboAcervo'])->name('app.vigilancia.recibo-acervo');
    // Revisão do LOTE da tela de vigilância (etapa 3 da contratação). Confirma em `/lote` com o token.
    Route::post('app/vigilancia/previa', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'previa'])->name('app.vigilancia.previa');
    // Status da varredura de linha de base — a espera que o cartão único deu a esta tela.
    // docs/plataforma/design-system/progresso-card.md
    Route::get('app/vigilancia/status', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'status'])
        ->name('app.vigilancia.status');
    // Trocar de cadência é rota PRÓPRIA, não cancelar+reassinar: reassinar cobraria um ciclo novo
    // na hora e perderia a linha de base do acervo — quem quer pagar menos pagaria mais.
    Route::patch('app/vigilancia/{id}/cadencia', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'cadencia'])
        ->whereNumber('id')->name('app.vigilancia.cadencia');
    Route::delete('app/vigilancia/{id}', [\App\Http\Controllers\Dashboard\VigilanciaController::class, 'cancelar'])
        ->whereNumber('id')->name('app.vigilancia.cancelar');
    // Monitoramento por OAB (DJEN + busca por OAB nos tribunais) — docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3
    Route::get('app/oab', [\App\Http\Controllers\Dashboard\OabController::class, 'index'])->name('app.oab.index');
    Route::post('app/oab', [\App\Http\Controllers\Dashboard\OabController::class, 'store'])->name('app.oab.store');
    Route::post('app/oab/extra', [\App\Http\Controllers\Dashboard\OabController::class, 'comprarExtra'])->name('app.oab.extra');
    Route::patch('app/oab/{id}/estados', [\App\Http\Controllers\Dashboard\OabController::class, 'estados'])->whereNumber('id')->name('app.oab.estados');
    Route::get('app/oab/{id}/progresso', [\App\Http\Controllers\Dashboard\OabController::class, 'progresso'])->whereNumber('id')->name('app.oab.progresso');
    Route::delete('app/oab/{id}', [\App\Http\Controllers\Dashboard\OabController::class, 'destroy'])->whereNumber('id')->name('app.oab.destroy');

    // Agenda de prazos — docs/verticais/advocacia/feats/agenda-de-prazos.md. ANTES de `{id}`.
    Route::get('app/prazos', [\App\Http\Controllers\Dashboard\PrazosController::class, 'index'])
        ->name('app.prazos');
    // Publicar a agenda num calendário externo é entitlement de tier (`agenda_ics`, Profissional
    // pra cima). A TELA de prazos continua livre: quem não assina vê os prazos, só não exporta.
    Route::post('app/prazos/token', [\App\Http\Controllers\Dashboard\PrazosController::class, 'gerarToken'])
        ->middleware(RequiresEntitlement::class.':agenda_ics')->name('app.prazos.token');
    Route::delete('app/prazos/token', [\App\Http\Controllers\Dashboard\PrazosController::class, 'revogarToken'])
        ->name('app.prazos.token.revogar');
    Route::get('app/processos/{id}', [\App\Http\Controllers\Dashboard\ProcessosController::class, 'show'])
        ->whereNumber('id')->name('app.processos.show');

    // Marketplace das APIs PRÓPRIAS + documentação. Área logada, e distinto do catálogo público
    // `/apis`: lá é vitrine das 88 consultas (revendidas inclusive), aqui só o que é nosso ponta a
    // ponta. A tela existe antes do endpoint — o contrato documentado é a spec contra a qual a API
    // vai ser construída.
    Route::get('app/apis', [\App\Http\Controllers\Dashboard\ApiMarketplaceController::class, 'index'])
        ->name('app.apis.index');
    // Botão "Pedir liberação" da tela: mesma porta do chat (`PedidoAcessoApi`); só o dono, e nada é liberado aqui.
    Route::post('app/apis/acesso', [\App\Http\Controllers\Dashboard\ApiMarketplaceController::class, 'pedirAcesso'])
        ->block(20, 5)->name('app.apis.acesso');

    // 🔴 ANTES da rota `{slug}`: `[a-z0-9-]+` casa com "tokens", e registrada depois esta tela
    // viraria um 404 de "API chamada tokens".
    // Emissão/revogação de credencial da API. Só o dono — o token abre o caixa da conta por
    // integração. docs/plataforma/api/padrao-de-implementacao.md §1.1
    Route::get('app/apis/tokens', [\App\Http\Controllers\Dashboard\ApiTokenController::class, 'index'])
        ->name('app.apis.tokens');
    Route::post('app/apis/tokens', [\App\Http\Controllers\Dashboard\ApiTokenController::class, 'store'])
        ->name('app.apis.tokens.store');
    Route::delete('app/apis/tokens/{token}', [\App\Http\Controllers\Dashboard\ApiTokenController::class, 'destroy'])
        ->whereNumber('token')->name('app.apis.tokens.destroy');
    // Ver o token de novo, com senha confirmada (docs/plataforma/api/tela-tokens.md). O prefixo do
    // throttle é obrigatório: sem ele o contador seria o mesmo de outras rotas do usuário.
    Route::post('app/apis/tokens/{token}/revelar', [\App\Http\Controllers\Dashboard\ApiTokenController::class, 'revelar'])
        ->whereNumber('token')->middleware('throttle:6,1,revelar-segredo')->name('app.apis.tokens.revelar');
    Route::post('app/apis/webhook/segredo/revelar', [\App\Http\Controllers\Dashboard\ApiTokenController::class, 'revelarSegredoWebhook'])
        ->middleware('throttle:6,1,revelar-segredo')->name('app.apis.webhook.segredo.revelar');
    // Webhook de conclusão da API. Mora na tela de tokens porque é a mesma decisão: credencial da
    // CONTA, só o dono mexe. §4.4 de docs/plataforma/api/padrao-de-implementacao.md
    Route::post('app/apis/webhook', [\App\Http\Controllers\Dashboard\ApiTokenController::class, 'webhook'])
        ->name('app.apis.webhook');

    Route::get('app/apis/{slug}', [\App\Http\Controllers\Dashboard\ApiMarketplaceController::class, 'show'])
        ->where('slug', '[a-z0-9-]+')->name('app.apis.doc');

    // Catálogo de Produtos/Serviços
    Route::get('app/catalogo', [CatalogoController::class, 'index'])->name('app.catalogo.index');
    Route::get('app/catalogo/exportar-pdf', [CatalogoController::class, 'exportarPdf'])
        ->middleware(RequiresEntitlement::class.':export')->name('app.catalogo.exportar-pdf');
    Route::get('app/catalogo/exportar-xlsx', [CatalogoController::class, 'exportarXlsx'])
        ->middleware(RequiresEntitlement::class.':export,excel')->name('app.catalogo.exportar-xlsx');
    Route::get('app/catalogo/exportar-csv-zip', [CatalogoController::class, 'exportarCsvZip'])
        ->middleware(RequiresEntitlement::class.':export,csv')->name('app.catalogo.exportar-csv-zip');
    Route::get('app/catalogo/historico/{codItem}', [CatalogoController::class, 'historico'])
        ->where('codItem', '.*')->name('app.catalogo.historico');

    // Suporte
    Route::get('/app/suporte', [SupportController::class, 'index'])->name('app.suporte.index');
    Route::post('/app/suporte', [SupportController::class, 'store'])->name('app.suporte.store');

    // Inbox de WhatsApp (Evolution) — chat ao vivo, admin/marketing por padrão (docs/plataforma/whatsapp.md)
    Route::prefix('app/whatsapp')->name('app.whatsapp.')
        ->middleware(\App\Http\Middleware\EnsureWhatsappAcesso::class)->group(function () {
            Route::get('/', [WhatsappController::class, 'index'])->name('index');
            Route::get('/lista', [WhatsappController::class, 'lista'])->name('lista');
            Route::get('/stream', [WhatsappController::class, 'stream'])->name('stream');
            // Busca do modal "Nova conversa": conversas + agenda do aparelho + base (esta última
            // só para quem passa em `podeAcessarMarketing()`, gate dentro do controller).
            Route::get('/contatos', [WhatsappController::class, 'contatos'])->name('contatos');
            // Abordagem a um número que não é lead de ninguém — o caso "nunca conversei com essa
            // pessoa e ela não está cadastrada". Declarada antes das rotas de `{conversa}`, que
            // são `whereNumber` e não casariam com `contatos`/`iniciar` de qualquer jeito.
            Route::post('/iniciar', [WhatsappController::class, 'iniciar'])->name('iniciar');
            // Abordagem iniciada no painel de marketing: o lead ainda não escreveu, então não há
            // `{conversa}` para receber o POST. Declarada ANTES das rotas de conversa por
            // clareza — `lead` não é número e o `whereNumber` já as separaria de qualquer jeito.
            Route::post('/lead/{lead}/iniciar', [WhatsappController::class, 'iniciarComLead'])
                ->name('iniciar-lead')->whereNumber('lead');
            Route::get('/{conversa}/mensagens', [WhatsappController::class, 'mensagens'])->name('mensagens')->whereNumber('conversa');
            Route::get('/{conversa}/perfil', [WhatsappController::class, 'perfil'])->name('perfil')->whereNumber('conversa');
            // Anexo da mensagem — proxy em streaming, sem gravar nada no disco do servidor.
            // Fora do SPA de propósito (sem `data-link`): a resposta é binário, e o interceptor
            // tentaria injetá-la no `#app`. Ver WhatsappController::midia().
            Route::get('/{conversa}/midia/{mensagem}', [WhatsappController::class, 'midia'])
                ->name('midia')->whereNumber('conversa')->whereNumber('mensagem');
            Route::patch('/{conversa}/ficha', [WhatsappController::class, 'salvarFicha'])->name('ficha')->whereNumber('conversa');
            Route::post('/{conversa}/enviar', [WhatsappController::class, 'enviar'])->name('enviar')->whereNumber('conversa');
        });

    // Painel de MARKETING — quem se cadastrou agora e o registro de quem já falou com eles.
    // A ficha é `/ficha/{id}` e não `/clientes/{id}`: o segmento vira crumb na trilha da topbar,
    // e "Clientes" ali colidia com o módulo Clientes do produto — outra tela, outro assunto.
    // Perfil próprio (`users.perfil = 'marketing'`), não é admin: a projeção do
    // MarketingClientesService entrega contato e respostas do cadastro, e nada de saldo,
    // consumo, CPF/CNPJ ou impersonação. Admin herda o acesso.
    Route::prefix('app/marketing')->name('app.marketing.')
        ->middleware(\App\Http\Middleware\EnsureMarketing::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Marketing\MarketingClientesController::class, 'index'])->name('index');
            Route::get('/funil', [\App\Http\Controllers\Marketing\MarketingClientesController::class, 'funil'])->name('funil');
            // Exportação da lista filtrada. Fora do SPA de propósito (sem `data-link` na tela):
            // a resposta é um arquivo, e trocá-la pelo miolo de uma view esvaziaria o `#app`.
            Route::get('/exportar.csv', [\App\Http\Controllers\Marketing\MarketingClientesController::class, 'exportarCsv'])->name('exportar');
            Route::get('/ficha/{id}', [\App\Http\Controllers\Marketing\MarketingClientesController::class, 'show'])->name('clientes.show')->whereNumber('id');
            // PDFs comerciais (2026-10-27): propostas, portfólio e catálogo para abrir, baixar e
            // gerar sem terminal. Abrir/baixar devolvem o arquivo (fora do SPA); excluir é só admin.
            Route::get('/materiais', [\App\Http\Controllers\Marketing\MateriaisComerciaisController::class, 'index'])->name('materiais');
            Route::get('/materiais/abrir', [\App\Http\Controllers\Marketing\MateriaisComerciaisController::class, 'abrir'])->name('materiais.abrir');
            Route::get('/materiais/baixar', [\App\Http\Controllers\Marketing\MateriaisComerciaisController::class, 'baixar'])->name('materiais.baixar');
            Route::post('/materiais/gerar', [\App\Http\Controllers\Marketing\MateriaisComerciaisController::class, 'gerar'])->name('materiais.gerar');
            Route::delete('/materiais', [\App\Http\Controllers\Marketing\MateriaisComerciaisController::class, 'excluir'])->name('materiais.excluir');
            Route::post('/ficha/{id}/contatos', [\App\Http\Controllers\Marketing\MarketingContatoController::class, 'store'])->name('clientes.contatos.store')->whereNumber('id');
            Route::delete('/ficha/{id}/contatos/{contato}', [\App\Http\Controllers\Marketing\MarketingContatoController::class, 'destroy'])->name('clientes.contatos.destroy')->whereNumber('id')->whereNumber('contato');
        });

    // Painel admin — analytics + usuários (read-only, somente operador OficialData)
    Route::prefix('app/admin')->name('app.admin.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminAnalyticsController::class, 'index'])->name('index');
            Route::get('/analytics', [\App\Http\Controllers\Dashboard\AdminAnalyticsController::class, 'executivo'])->name('analytics');
            Route::get('/operacao', [\App\Http\Controllers\Dashboard\AdminConsoleController::class, 'operacao'])->name('operacao');
            Route::get('/sistema', [\App\Http\Controllers\Dashboard\AdminConsoleController::class, 'sistema'])->name('sistema');
            Route::get('/busca', [\App\Http\Controllers\Dashboard\AdminConsoleController::class, 'busca'])->name('busca');
            Route::get('/contexto/{tipo}/{id}', [\App\Http\Controllers\Dashboard\AdminConsoleController::class, 'contexto'])->whereNumber('id')->name('contexto');
            Route::get('/usuarios', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'index'])->name('usuarios.index');
            // Prévia do comparativo de economia por plano (2026-10-08): só admin, antes de ir ao cliente.
            Route::get('/comparativo-planos', \App\Http\Controllers\Dashboard\AdminComparativoPlanosController::class)->name('comparativo-planos');
            Route::get('/usuarios/novo', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'create'])->name('usuarios.create');
            Route::post('/usuarios', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'store'])->name('usuarios.store');
            Route::get('/usuarios/{id}', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'show'])->name('usuarios.show')->where('id', '[0-9]+');
            Route::get('/usuarios/{id}/editar', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'edit'])->name('usuarios.edit')->where('id', '[0-9]+');
            Route::put('/usuarios/{id}', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'update'])->name('usuarios.update')->where('id', '[0-9]+');
            Route::delete('/usuarios/{id}', [\App\Http\Controllers\Dashboard\AdminUsuariosController::class, 'destroy'])->name('usuarios.destroy')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/creditar', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'creditar'])->name('usuarios.creditar')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/bloquear', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'bloquear'])->name('usuarios.bloquear')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/admin', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'admin'])->name('usuarios.admin')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/exigir-celular', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'exigirCelular'])->name('usuarios.exigir-celular')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/suspeita', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'suspeita'])->name('usuarios.suspeita')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/confirmar-celular', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'confirmarCelular'])->name('usuarios.confirmar-celular')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/marketing', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'marketing'])->name('usuarios.marketing')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/assinatura', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'assinatura'])->name('usuarios.assinatura')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/acesso-api', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'acessoApi'])->name('usuarios.acesso-api')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/acesso-assistente', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'acessoAssistente'])->name('usuarios.acesso-assistente')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/fontes-sensiveis', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'fontesSensiveis'])->name('usuarios.fontes-sensiveis')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/trial', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'trial'])->name('usuarios.trial')->where('id', '[0-9]+');
            Route::post('/usuarios/{id}/impersonar', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'impersonar'])->name('usuarios.impersonar')->where('id', '[0-9]+');
            Route::get('/auditoria', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'auditoria'])->name('auditoria');

            // Cadastro: funil por etapa (agregado, sem identificador) + vocabulário do formulário
            // público, que sobrepõe config/cadastro.php sem deploy.
            Route::get('/cadastro', [\App\Http\Controllers\Dashboard\AdminCadastroController::class, 'index'])->name('cadastro.index');
            Route::post('/cadastro/importar-padrao', [\App\Http\Controllers\Dashboard\AdminCadastroController::class, 'importarPadrao'])->name('cadastro.importar');
            Route::post('/cadastro/opcoes', [\App\Http\Controllers\Dashboard\AdminCadastroController::class, 'store'])->name('cadastro.store');
            Route::put('/cadastro/opcoes/{opcao}', [\App\Http\Controllers\Dashboard\AdminCadastroController::class, 'update'])->name('cadastro.update')->where('opcao', '[0-9]+');
            Route::delete('/cadastro/opcoes/{opcao}', [\App\Http\Controllers\Dashboard\AdminCadastroController::class, 'destroy'])->name('cadastro.destroy')->where('opcao', '[0-9]+');

            // Gasto no Google Maps (prévia de endereço do canvas). Tela SEPARADA de
            // /app/admin/provedores porque o modelo é oposto: lá é saldo pré-pago que se consome,
            // aqui é fatura pós-paga com franquia — não há saldo a ler, há conta a evitar.
            Route::get('/mapas', [\App\Http\Controllers\Dashboard\AdminMapasController::class, 'index'])
                ->name('mapas.index');
            Route::post('/mapas/teto', [\App\Http\Controllers\Dashboard\AdminMapasController::class, 'salvarTeto'])
                ->name('mapas.teto');

            // Saúde física da VPS + quota lógica das contas (somente leitura)
            Route::get('/armazenamento', [\App\Http\Controllers\Dashboard\AdminArmazenamentoController::class, 'index'])
                ->name('armazenamento.index');

            // Pendências/notas operacionais do operador OficialData
            Route::get('/pendencias', [\App\Http\Controllers\Dashboard\AdminPendenciaController::class, 'index'])->name('pendencias.index');
            Route::patch('/pendencias/{pendencia}', [\App\Http\Controllers\Dashboard\AdminPendenciaController::class, 'update'])->name('pendencias.update')->where('pendencia', '[0-9]+');
            Route::post('/pendencias', [\App\Http\Controllers\Dashboard\AdminPendenciaController::class, 'store'])->name('pendencias.store');
            Route::post('/pendencias/{pendencia}/resolver', [\App\Http\Controllers\Dashboard\AdminPendenciaController::class, 'resolver'])->name('pendencias.resolver')->where('pendencia', '[0-9]+');
            Route::post('/pendencias/{pendencia}/reabrir', [\App\Http\Controllers\Dashboard\AdminPendenciaController::class, 'reabrir'])->name('pendencias.reabrir')->where('pendencia', '[0-9]+');
            Route::delete('/pendencias/{pendencia}', [\App\Http\Controllers\Dashboard\AdminPendenciaController::class, 'destroy'])->name('pendencias.destroy')->where('pendencia', '[0-9]+');

            // Console da saúde das integrações: status manual + breaker automático (docs/plataforma/camada-consultas/saude-fontes.md)
            Route::get('/integracoes', [\App\Http\Controllers\Dashboard\AdminIntegracaoController::class, 'index'])->name('integracoes.index');
            Route::put('/integracoes/{integracao}', [\App\Http\Controllers\Dashboard\AdminIntegracaoController::class, 'update'])->name('integracoes.update')->where('integracao', '[0-9]+');
            Route::post('/integracoes/{integracao}/automatizar', [\App\Http\Controllers\Dashboard\AdminIntegracaoController::class, 'automatizar'])->name('integracoes.automatizar')->where('integracao', '[0-9]+');
            Route::put('/integracoes/{integracao}/limiares', [\App\Http\Controllers\Dashboard\AdminIntegracaoController::class, 'limiares'])->name('integracoes.limiares')->where('integracao', '[0-9]+');

            // Fila das consultas penduradas por indisponibilidade da origem (docs/plataforma/camada-consultas/saude-fontes.md)
            Route::get('/pendencias-fontes', [\App\Http\Controllers\Dashboard\AdminPendenciaFonteController::class, 'index'])->name('pendencias-fontes.index');
            Route::post('/pendencias-fontes/massa', [\App\Http\Controllers\Dashboard\AdminPendenciaFonteController::class, 'emMassa'])->name('pendencias-fontes.massa');
            Route::post('/pendencias-fontes/{pendencia}/retestar', [\App\Http\Controllers\Dashboard\AdminPendenciaFonteController::class, 'retestar'])->name('pendencias-fontes.retestar')->where('pendencia', '[0-9]+');
            Route::post('/pendencias-fontes/{pendencia}/liberar', [\App\Http\Controllers\Dashboard\AdminPendenciaFonteController::class, 'liberar'])->name('pendencias-fontes.liberar')->where('pendencia', '[0-9]+');
            Route::post('/pendencias-fontes/{pendencia}/estornar', [\App\Http\Controllers\Dashboard\AdminPendenciaFonteController::class, 'estornar'])->name('pendencias-fontes.estornar')->where('pendencia', '[0-9]+');
        });

    // Painel admin — novidades do produto (o que o foguete da topbar anuncia)
    Route::prefix('app/admin/novidades')->name('app.admin.novidades.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminNovidadesController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\Dashboard\AdminNovidadesController::class, 'store'])->name('store');
            Route::put('/{novidade}', [\App\Http\Controllers\Dashboard\AdminNovidadesController::class, 'update'])->name('update')->whereNumber('novidade');
            Route::post('/{novidade}/publicar', [\App\Http\Controllers\Dashboard\AdminNovidadesController::class, 'publicar'])->name('publicar')->whereNumber('novidade');
            Route::delete('/{novidade}', [\App\Http\Controllers\Dashboard\AdminNovidadesController::class, 'destroy'])->name('destroy')->whereNumber('novidade');
        });

    // Painel admin — parâmetros comerciais (§6.1, somente operador OficialData)
    Route::prefix('app/admin/comercial')->name('app.admin.comercial.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminComercialController::class, 'index'])->name('index');
            Route::post('/orfaos/{chave}', [\App\Http\Controllers\Dashboard\AdminComercialController::class, 'limparOrfao'])->name('orfaos.limpar');
            Route::post('/{chave}', [\App\Http\Controllers\Dashboard\AdminComercialController::class, 'update'])->name('update');
            Route::post('/{chave}/reset', [\App\Http\Controllers\Dashboard\AdminComercialController::class, 'reset'])->name('reset');
        });

    // Painel admin — CRUD dos planos de assinatura (subscription_plans, somente operador OficialData)
    Route::prefix('app/admin/planos')->name('app.admin.planos.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminPlanosController::class, 'index'])->name('index');
            Route::get('/{id}/editar', [\App\Http\Controllers\Dashboard\AdminPlanosController::class, 'edit'])->name('edit')->where('id', '[0-9]+');
            Route::post('/{id}', [\App\Http\Controllers\Dashboard\AdminPlanosController::class, 'update'])->name('update')->where('id', '[0-9]+');
        });

    // Painel admin — acordos personalizados por conta (condição negociada, prazo e exceções).
    // A ESCRITA não mora aqui: o formulário posta em `app.admin.usuarios.assinatura`, que é o
    // único caminho que valida e registra na trilha administrativa.
    Route::prefix('app/admin/acordos')->name('app.admin.acordos.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminAcordosController::class, 'index'])->name('index');
            Route::get('/{id}/editar', [\App\Http\Controllers\Dashboard\AdminAcordosController::class, 'edit'])->name('edit')->where('id', '[0-9]+');
        });

    // Painel admin — fila do bônus de qualificação (docs/produtos/bonus-qualificacao.md).
    // Escrita só pelo BonusQualificacaoService.
    Route::prefix('app/admin/qualificacoes')->name('app.admin.qualificacoes.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminQualificacoesController::class, 'index'])->name('index');
            Route::post('/{qualificacao}/triar', [\App\Http\Controllers\Dashboard\AdminQualificacoesController::class, 'triar'])->name('triar')->where('qualificacao', '[0-9]+');
            Route::post('/{qualificacao}/concluir', [\App\Http\Controllers\Dashboard\AdminQualificacoesController::class, 'concluir'])->name('concluir')->where('qualificacao', '[0-9]+');
        });

    // Painel admin — analista de uso: fila de pareceres para o dono do produto decidir.
    // Nunca envia mensagem ao cliente (docs/plataforma/analista-de-uso.md).
    Route::prefix('app/admin/analista')->name('app.admin.analista.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminAnalistaController::class, 'index'])->name('index');
            Route::get('/{user}', [\App\Http\Controllers\Dashboard\AdminAnalistaController::class, 'ficha'])->name('ficha')->where('user', '[0-9]+');
            Route::post('/{parecer}/decidir', [\App\Http\Controllers\Dashboard\AdminAnalistaController::class, 'decidir'])->name('decidir')->where('parecer', '[0-9]+');
        });

    // Painel admin — corpus de pedidos do assistente: o que as pessoas pedem e onde o assistente travou.
    Route::get('app/admin/assistente/pedidos', [\App\Http\Controllers\Dashboard\Admin\AssistentePedidosController::class, 'index'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('app.admin.assistente.pedidos');
    // Painel admin — conversas do assistente: pergunta, resposta, cartões, tokens e custo por turno. Abrir grava trilha.
    Route::get('app/admin/assistente/conversas', [\App\Http\Controllers\Dashboard\Admin\AssistenteConversasController::class, 'index'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('app.admin.assistente.conversas');
    Route::get('app/admin/assistente/conversas/{conversa}', [\App\Http\Controllers\Dashboard\Admin\AssistenteConversasController::class, 'show'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->whereNumber('conversa')->name('app.admin.assistente.conversas.show');

    // Painel admin — CRUD dos kits da consulta avulsa por fontes (consulta_kits, vertical advocacia)
    Route::prefix('app/admin/kits')->name('app.admin.kits.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminKitsController::class, 'index'])->name('index');
            Route::get('/novo', [\App\Http\Controllers\Dashboard\AdminKitsController::class, 'edit'])->name('novo');
            Route::post('/', [\App\Http\Controllers\Dashboard\AdminKitsController::class, 'save'])->name('store');
            Route::get('/{id}/editar', [\App\Http\Controllers\Dashboard\AdminKitsController::class, 'edit'])->name('edit')->where('id', '[0-9]+');
            Route::post('/{id}', [\App\Http\Controllers\Dashboard\AdminKitsController::class, 'save'])->name('update')->where('id', '[0-9]+');
            Route::post('/{id}/excluir', [\App\Http\Controllers\Dashboard\AdminKitsController::class, 'destroy'])->name('destroy')->where('id', '[0-9]+');
        });

    // Painel admin — perguntas de negócio e pautas por intenção (consulta_perguntas / consulta_pautas).
    // Rotas de /pautas ANTES de /{id}: o where numérico já separa, mas a ordem documenta a intenção.
    Route::prefix('app/admin/perguntas')->name('app.admin.perguntas.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            $c = \App\Http\Controllers\Dashboard\AdminPerguntasController::class;
            Route::get('/', [$c, 'index'])->name('index');
            Route::get('/novo', [$c, 'edit'])->name('novo');
            Route::post('/', [$c, 'save'])->name('store');
            Route::get('/pautas/nova', [$c, 'editPauta'])->name('pautas.nova');
            Route::post('/pautas', [$c, 'savePauta'])->name('pautas.store');
            Route::get('/pautas/{id}/editar', [$c, 'editPauta'])->name('pautas.edit')->where('id', '[0-9]+');
            Route::post('/pautas/{id}', [$c, 'savePauta'])->name('pautas.update')->where('id', '[0-9]+');
            Route::post('/pautas/{id}/excluir', [$c, 'destroyPauta'])->name('pautas.destroy')->where('id', '[0-9]+');
            Route::get('/{id}/editar', [$c, 'edit'])->name('edit')->where('id', '[0-9]+');
            Route::post('/{id}', [$c, 'save'])->name('update')->where('id', '[0-9]+');
            Route::post('/{id}/excluir', [$c, 'destroy'])->name('destroy')->where('id', '[0-9]+');
        });

    // Painel admin — pedidos LGPD de sócio na consulta pública de CNPJ (docs/produtos/consulta-publica).
    Route::prefix('app/admin/remocoes-lgpd')->name('app.admin.remocoes-lgpd.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminRemocoesLgpdController::class, 'index'])->name('index');
            Route::post('/{id}/aceitar', [\App\Http\Controllers\Dashboard\AdminRemocoesLgpdController::class, 'aceitar'])->name('aceitar')->where('id', '[0-9]+');
            Route::post('/{id}/recusar', [\App\Http\Controllers\Dashboard\AdminRemocoesLgpdController::class, 'recusar'])->name('recusar')->where('id', '[0-9]+');
        });

    // Painel admin — quarentena das certidões por e-mail (fase 4 advocacia, somente operador)
    Route::prefix('app/admin/certidoes-quarentena')->name('app.admin.certidoes-quarentena.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminCertidaoQuarentenaController::class, 'index'])->name('index');
            Route::get('/{item}/anexo', [\App\Http\Controllers\Dashboard\AdminCertidaoQuarentenaController::class, 'anexo'])->name('anexo')->where('item', '[0-9]+');
            Route::post('/descartar-sem-anexo', [\App\Http\Controllers\Dashboard\AdminCertidaoQuarentenaController::class, 'descartarSemAnexo'])->name('descartar-sem-anexo');
            Route::post('/{item}/casar', [\App\Http\Controllers\Dashboard\AdminCertidaoQuarentenaController::class, 'casar'])->name('casar')->where('item', '[0-9]+');
            Route::post('/{item}/descartar', [\App\Http\Controllers\Dashboard\AdminCertidaoQuarentenaController::class, 'descartar'])->name('descartar')->where('item', '[0-9]+');
        });

    // Painel admin — fila do ATENDIMENTO ASSISTIDO: pedidos cuja etapa 1 é humana porque a origem
    // não tem porta automática (Certidão de Regularidade Florestal do IEF/MG). É a única tela que
    // sabe que a fonte é manual — para o cliente ela é igual às outras.
    Route::prefix('app/admin/atendimento-assistido')->name('app.admin.atendimento-assistido.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController::class, 'index'])->name('index');
            Route::post('/{pedido}/protocolar', [\App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController::class, 'protocolar'])->name('protocolar')->where('pedido', '[0-9]+');
            Route::post('/{pedido}/entregar', [\App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController::class, 'entregar'])->name('entregar')->where('pedido', '[0-9]+');
            // Reenvia o aviso a quem a equipe escolher — o automático já saiu na compra, e este é
            // o "cutuca quem precisa entrar em ação": quem está de plantão, quem conhece o balcão.
            Route::post('/{pedido}/avisar', [\App\Http\Controllers\Dashboard\AdminAtendimentoAssistidoController::class, 'avisar'])->name('avisar')->where('pedido', '[0-9]+');
        });

    // Painel admin — console ÚNICO da fonte: preço/publicação (fonte_precos) + saúde/breaker
    // (integracao_statuses) na mesma linha. Absorveu /app/admin/integracoes em 2026-08-10.
    Route::prefix('app/admin/fontes')->name('app.admin.fontes.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminFontesController::class, 'index'])->name('index');
            // Quanto cada fonte demora (chamada à origem e entrega de duas etapas). Antes do
            // `/{chave}` para o literal não ser lido como chave de fonte.
            Route::get('/tempos', \App\Http\Controllers\Dashboard\AdminTemposFontesController::class)->name('tempos');
            // Painel de edição sob demanda: o índice só traz inline o form da fonte com problema.
            Route::get('/{chave}/edicao', [\App\Http\Controllers\Dashboard\AdminFontesController::class, 'edicao'])
                ->name('edicao')->where('chave', '[a-z0-9_\-]+');
            Route::post('/{chave}', [\App\Http\Controllers\Dashboard\AdminFontesController::class, 'salvar'])
                ->name('salvar')->where('chave', '[a-z0-9_\-]+');
        });

    // Painel admin — trilha global das consultas, uma linha por FONTE. Read-only: o suporte
    // responde "a CND Estadual voltou 620" sem impersonar (a tela do cliente não mostra código).
    Route::get('/app/admin/consultas', [\App\Http\Controllers\Dashboard\AdminTrilhaConsultasController::class, 'index'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('app.admin.consultas');

    // Painel admin — o CAIXA da OficialData nos provedores externos: saldo, consumo e margem real
    // por fonte. Vizinho da fila de crédito e distinto dela: lá é o que ficou represado esperando
    // depósito, aqui é quanto ainda temos e para onde o dinheiro está indo.
    Route::prefix('app/admin/provedores')->name('app.admin.provedores')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminProvedoresController::class, 'index'])->name('');
            Route::post('/saldo', [\App\Http\Controllers\Dashboard\AdminProvedoresController::class, 'registrarSaldo'])
                ->name('.saldo');
            // POST porque LER o saldo do ONR dispara uma corrida de browser no portal. Em GET, um
            // prefetch de navegador bastaria para disparar sozinho.
            Route::post('/ler-saldo', [\App\Http\Controllers\Dashboard\AdminProvedoresController::class, 'lerSaldo'])
                ->name('.ler-saldo');
            // Provedor cobrado por ASSINATURA (bot do Telegram): registrar o pagamento é o que
            // DESTRAVA as fontes dele — ver `MensalidadeProvedorService`.
            Route::post('/mensalidade', [\App\Http\Controllers\Dashboard\AdminProvedoresController::class, 'registrarMensalidade'])
                ->name('.mensalidade');
            // Provedor PÓS-PAGO (Sollos): registra o pagamento de uma competência mensal.
            Route::post('/pos-pago', [\App\Http\Controllers\Dashboard\AdminProvedoresController::class, 'registrarAcertoPosPago'])
                ->name('.pos-pago');
            // Custo manual / avulso (ONR, InfoSimples, proxies, infra): entra no ledger provedor_custos.
            Route::post('/custo', [\App\Http\Controllers\Dashboard\AdminProvedoresController::class, 'registrarCusto'])
                ->name('.custo');
        });

    // Painel admin — bases locais do banco `rfb` (dívida ativa PGFN, sócios e contatos da Receita):
    // estado de cada carga e botão "atualizar agora", que só grava um PEDIDO — quem roda é o
    // scheduler (`bases:atender-pedidos`), porque a carga não cabe no request nem no worker.
    Route::prefix('app/admin/bases-locais')->name('app.admin.bases-locais.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminBasesLocaisController::class, 'index'])->name('index');
            Route::post('/{base}/atualizar', [\App\Http\Controllers\Dashboard\AdminBasesLocaisController::class, 'atualizar'])
                ->where('base', implode('|', array_keys(\App\Services\BasesLocais\PainelBasesLocais::BASES)))->name('atualizar');
        });

    // Painel admin — sessões logadas, keep-alives, atendentes e Chromes do RPA (só leitura).
    // docs/plataforma/rpa/sessoes-logadas.md
    Route::get('app/admin/sessoes', [\App\Http\Controllers\Dashboard\AdminSessoesController::class, 'index'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('app.admin.sessoes.index');
    // Aba "Todas as fontes": prova de vida de cada fonte própria (só leitura).
    // docs/plataforma/camada-consultas/monitor-fontes-proprias.md
    Route::get('app/admin/sessoes/fontes', [\App\Http\Controllers\Dashboard\AdminSessoesController::class, 'fontes'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('app.admin.sessoes.fontes');
    // Botão "Verificar agora": enfileira um teste que já existe, sem navegador, até R$ 0,10.
    Route::post('app/admin/sessoes/fontes/{fonte}/verificar', [\App\Http\Controllers\Dashboard\AdminSessoesController::class, 'verificar'])
        ->where('fonte', '[a-z0-9_]+')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->name('app.admin.sessoes.fontes.verificar');

    // Painel admin — pedidos represados por falta de crédito NOSSO em provedor pré-pago (RI Digital
    // hoje, InfoSimples depois). Botão manual: a etapa que falta é depositar, e isso não é código.
    Route::prefix('app/admin/fila-credito')->name('app.admin.fila-credito.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminFilaCreditoController::class, 'index'])->name('index');
            Route::post('/{provedor}/processar', [\App\Http\Controllers\Dashboard\AdminFilaCreditoController::class, 'processar'])
                ->name('processar')->where('provedor', '[a-z0-9_\-]+');
            // Consulta o saldo na origem AGORA. POST porque custa ~R$ 0,20 por clique — GET viraria
            // chamada paga a cada prefetch de navegador ou recarregar de tela.
            Route::post('/{provedor}/saldo', [\App\Http\Controllers\Dashboard\AdminFilaCreditoController::class, 'consultarSaldo'])
                ->name('saldo')->where('provedor', '[a-z0-9_\-]+');
        });

    // Painel admin — imóveis bloqueados para nova venda no cartório. O gate (`FonteVendaBloqueada`)
    // recusa antes de debitar, mas fazia isso de forma invisível: quando o cliente liga dizendo que
    // não consegue pedir a matrícula X, o suporte não tinha onde olhar. O botão é manual porque a
    // janela de vigência é ESTIMADA — só um humano decide que o cartório já liberou.
    Route::prefix('app/admin/bloqueios-cartorio')->name('app.admin.bloqueios-cartorio.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminBloqueiosCartorioController::class, 'index'])->name('index');
            Route::post('/{id}/liberar', [\App\Http\Controllers\Dashboard\AdminBloqueiosCartorioController::class, 'liberar'])
                ->whereNumber('id')->name('liberar');
        });

    // Painel admin — notas fiscais de serviço (NFS-e) emitidas SOB PEDIDO, uma por pagamento Asaas
    // aprovado. As notas moram no Asaas; nada aqui emite sozinho. docs/produtos/admin/notas-fiscais.md
    Route::prefix('app/admin/notas-fiscais')->name('app.admin.notas-fiscais.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminNotasFiscaisController::class, 'index'])->name('index');
            Route::get('/emitir/{pagamento}', [\App\Http\Controllers\Dashboard\AdminNotasFiscaisController::class, 'emitir'])
                ->whereNumber('pagamento')->name('emitir');
            Route::post('/emitir/{pagamento}', [\App\Http\Controllers\Dashboard\AdminNotasFiscaisController::class, 'confirmar'])
                ->whereNumber('pagamento')->name('confirmar');
            Route::post('/conferir', [\App\Http\Controllers\Dashboard\AdminNotasFiscaisController::class, 'conferir'])->name('conferir');
            Route::post('/{nota}/cancelar', [\App\Http\Controllers\Dashboard\AdminNotasFiscaisController::class, 'cancelar'])
                ->where('nota', 'inv_[A-Za-z0-9]+')->name('cancelar');
        });

    // Triagem dos rótulos de movimentação processual. É o que permite classificar vocabulário de
    // tribunal novo SEM deploy — docs/produtos/monitoramento-processos/filtro-movimentacoes.md
    Route::prefix('app/admin/movimentacao-rotulos')->name('app.admin.movimentacao-rotulos.')
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->group(function () {
            Route::get('/', [\App\Http\Controllers\Dashboard\AdminMovimentacaoRotulosController::class, 'index'])->name('index');
            Route::post('/classificar', [\App\Http\Controllers\Dashboard\AdminMovimentacaoRotulosController::class, 'classificar'])->name('classificar');
            Route::post('/resetar', [\App\Http\Controllers\Dashboard\AdminMovimentacaoRotulosController::class, 'resetar'])->name('resetar');
        });

    // Impersonação — sair (fora do EnsureAdmin: sessão vira do alvo não-admin durante impersonação)
    Route::post('/app/admin/impersonar/sair', [\App\Http\Controllers\Dashboard\AdminUsuarioAcaoController::class, 'impersonarSair'])->name('app.admin.impersonar.sair');

    // Centro de Privacidade (LGPD fase 2 — direitos do titular)
    // Aba de /app/perfil (ver bloco MINHA CONTA acima); os exports e os POST de consentimento
    // seguem sob /app/privacidade — endereço de ação não é endereço de tela.
    Route::get('/app/perfil/privacidade', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'index'])->name('app.privacidade.index');
    Route::get('/app/conta/privacidade', fn () => redirect('/app/perfil/privacidade', 301));
    Route::get('/app/privacidade', fn () => redirect('/app/perfil/privacidade', 301));
    Route::prefix('app/privacidade')->name('app.privacidade.')->group(function () {
        Route::get('/exportar', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'exportarDados'])->name('exportar');
        Route::get('/exportar-csv', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'exportarCsv'])->name('exportar-csv');
        Route::get('/exportar-pdf', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'exportarPdfTrilha'])->name('exportar-pdf');
        Route::post('/marketing/revogar', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'revogarMarketing'])->name('marketing.revogar');
        Route::post('/marketing/conceder', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'concederMarketing'])->name('marketing.conceder');
        Route::post('/exclusao', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'solicitarExclusao'])->name('exclusao.solicitar');
        Route::post('/exclusao/cancelar', [\App\Http\Controllers\Dashboard\PrivacidadeController::class, 'cancelarExclusao'])->name('exclusao.cancelar');
    });

    // Minha Empresa
    Route::prefix('app/minha-empresa')->name('app.minha-empresa.')->group(function () {
        Route::get('/', [MinhaEmpresaController::class, 'index'])->name('index');
        Route::get('/historico', [MinhaEmpresaController::class, 'historico'])->name('historico');
        Route::post('/certificado', [MinhaEmpresaController::class, 'salvarCertificado'])->name('certificado.salvar');
        Route::delete('/certificado', [MinhaEmpresaController::class, 'removerCertificado'])->name('certificado.remover');
    });

    // Painel de consulta — porta principal do produto. É o seletor à la carte por fontes
    // (migração 2026-07-22; a escada fixa morreu). A URI saiu de /app/consulta/painel para
    // /app/consultas em 2026-08-01: o painel é o destino, não um sub-recurso de "consulta".
    // O route name segue `app.consulta.nova` DE PROPÓSITO — name é identidade interna (dezenas
    // de refs app.consulta.nova.*), URI é o endereço público. Os endpoints AJAX continuam sob
    // /app/consulta/nova/*. `index` (nova.blade) fica legado até a limpeza F6.
    Route::get('app/consultas', [ConsultaController::class, 'fontesIndex'])->name('app.consulta.nova');
    Route::prefix('app/consultas/tjgo-atendimento')->name('app.consulta.tjgo-assistidas')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\TjgoCertidaoAssistidaController::class;
            Route::get('/', [$controller, 'index']);
            Route::post('/', [$controller, 'solicitar'])->name('.solicitar')->middleware('throttle:20,1,tjgo-atendimento');
            Route::post('/{pedido}/aprovar', [$controller, 'aprovar'])->name('.aprovar')->whereNumber('pedido');
            Route::post('/{pedido}/cancelar', [$controller, 'cancelar'])->name('.cancelar')->whereNumber('pedido');
        });
    // Cadeia dominial (BETA): docs/provedores/onr/cadeia-dominial.md. O controller responde 404 com o portão fechado.
    Route::prefix('app/consultas/cadeia-dominial')->name('app.consulta.cadeia-dominial')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\CadeiaDominialController::class;
            Route::get('/', [$controller, 'index']);
            Route::post('/', [$controller, 'solicitar'])->name('.solicitar')->middleware('throttle:20,1,cadeia-dominial');
            Route::post('/{pedido}/aprovar', [$controller, 'aprovar'])->name('.aprovar')->whereNumber('pedido');
            Route::post('/{pedido}/cancelar', [$controller, 'cancelar'])->name('.cancelar')->whereNumber('pedido');
        });
    // Certidões por tipo do RI Digital (F2a): docs/provedores/onr/produtos-novos.md. O controller responde 404 com o portão fechado.
    Route::prefix('app/consultas/certidoes-imovel')->name('app.consulta.certidoes-imovel')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\CertidoesImovelController::class;
            Route::get('/', [$controller, 'index']);
            Route::get('/cartorios/{uf}', [$controller, 'cartorios'])->name('.cartorios');
            Route::post('/', [$controller, 'cotar'])->name('.cotar')->middleware('throttle:20,1,certidoes-imovel');
            Route::post('/anexos', [$controller, 'anexo'])->name('.anexo')->middleware('throttle:40,1,certidoes-imovel-anexo');
            Route::get('/{pedido}', [$controller, 'estado'])->name('.estado')->whereNumber('pedido');
            Route::post('/{pedido}/confirmar', [$controller, 'confirmar'])->name('.confirmar')->whereNumber('pedido');
            Route::post('/{pedido}/cancelar', [$controller, 'cancelar'])->name('.cancelar')->whereNumber('pedido');
        });
    // e-Protocolo: título ao cartório para registro ou exame e cálculo. 404 com o portão fechado.
    Route::prefix('app/consultas/protocolo-eletronico')->name('app.consulta.eprotocolo')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\EProtocoloController::class;
            Route::get('/', [$controller, 'index']);
            Route::get('/cartorios/{uf}', [$controller, 'cartorios'])->name('.cartorios');
            Route::post('/titulo', [$controller, 'titulo'])->name('.titulo')->middleware('throttle:20,1,eprotocolo-titulo');
            Route::post('/', [$controller, 'cotar'])->name('.cotar')->middleware('throttle:10,1,eprotocolo');
            Route::get('/{pedido}', [$controller, 'estado'])->name('.estado')->whereNumber('pedido');
            Route::post('/{pedido}/confirmar', [$controller, 'confirmar'])->name('.confirmar')->whereNumber('pedido');
            Route::post('/{pedido}/cancelar', [$controller, 'cancelar'])->name('.cancelar')->whereNumber('pedido');
        });
    // Monitor registral: uma matrícula por 30 dias ou até a primeira mudança. 404 com o portão fechado.
    Route::prefix('app/consultas/monitor-registral')->name('app.consulta.monitor-registral')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\MonitorRegistralController::class;
            Route::get('/', [$controller, 'index']);
            Route::get('/cartorios/{uf}', [$controller, 'cartorios'])->name('.cartorios');
            Route::post('/', [$controller, 'cotar'])->name('.cotar')->middleware('throttle:20,1,monitor-registral');
            Route::get('/{pedido}', [$controller, 'estado'])->name('.estado')->whereNumber('pedido');
            Route::post('/{pedido}/confirmar', [$controller, 'confirmar'])->name('.confirmar')->whereNumber('pedido');
            Route::post('/{pedido}/cancelar', [$controller, 'cancelar'])->name('.cancelar')->whereNumber('pedido');
        });
    // Pesquisa prévia nacional (F4): vários estados num pedido. 404 com o portão fechado.
    Route::prefix('app/consultas/pesquisa-nacional')->name('app.consulta.pesquisa-nacional')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\PesquisaNacionalController::class;
            Route::get('/', [$controller, 'index']);
            Route::post('/', [$controller, 'confirmar'])->name('.confirmar')->middleware('throttle:10,1,pesquisa-nacional');
        });
    // Pesquisa qualificada (F2): docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md. O controller responde 404 com o portão fechado.
    Route::prefix('app/consultas/pesquisa-qualificada')->name('app.consulta.pesquisa-qualificada')
        ->group(function () {
            $controller = \App\Http\Controllers\Dashboard\PesquisaQualificadaController::class;
            Route::get('/', [$controller, 'index']);
            Route::get('/cartorios/{uf}', [$controller, 'cartorios'])->name('.cartorios');
            Route::post('/', [$controller, 'cotar'])->name('.cotar')->middleware('throttle:20,1,pesquisa-qualificada');
            Route::get('/{pedido}', [$controller, 'estado'])->name('.estado')->whereNumber('pedido');
            Route::post('/{pedido}/confirmar', [$controller, 'confirmar'])->name('.confirmar')->whereNumber('pedido');
            Route::post('/{pedido}/cancelar', [$controller, 'cancelar'])->name('.cancelar')->whereNumber('pedido');
        });
    Route::post('app/admin/atendimento-assistido/{pedido}/cotar-tjgo', [\App\Http\Controllers\Dashboard\TjgoCertidaoAssistidaController::class, 'cotar'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->whereNumber('pedido')->name('app.admin.atendimento-assistido.cotar-tjgo');
    Route::get('app/admin/atendimento-assistido/{pedido}/comprovante-tjgo', [\App\Http\Controllers\Dashboard\TjgoCertidaoAssistidaController::class, 'comprovante'])
        ->middleware(\App\Http\Middleware\EnsureAdmin::class)->whereNumber('pedido')->name('app.admin.atendimento-assistido.comprovante-tjgo');
    Route::get('app/consultas/cobertura/{painel}', \App\Http\Controllers\Dashboard\ConsultaCoberturaController::class)
        ->name('app.consulta.cobertura');

    // Etapa 1 da consulta pelo alvo: desde 26/11/2026 é desenhada em /app/consultas (sem `fluxo=alvos`)
    // por ConsultaController::fontesIndex. /consultas e /app/consultas/alvos ficam como endereços
    // antigos, com os parâmetros. docs/produtos/consulta-cnpj/fluxo-por-alvo.md
    Route::get('consultas', fn (Request $request) => redirect(
        '/app/consultas'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301,
    ))->name('app.consulta.alvos');
    Route::get('app/consultas/alvos', fn (Request $request) => redirect(
        '/app/consultas'.($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301,
    ))->name('app.consulta.alvos.legado');
    Route::get('app/consultas/alvos/atalhos', [\App\Http\Controllers\Dashboard\ConsultaAlvosController::class, 'atalhos'])->name('app.consulta.alvos.atalhos');
    Route::get('app/consultas/alvos/ja-consultados', [\App\Http\Controllers\Dashboard\ConsultaAlvosController::class, 'jaConsultados'])
        ->middleware('throttle:60,1,consulta-alvos-ja-consultados')->name('app.consulta.alvos.ja-consultados');
    Route::get('app/consultas/alvos/matriculas', [\App\Http\Controllers\Dashboard\ConsultaEspecificaController::class, 'matriculas'])
        ->middleware('throttle:60,1,consulta-especifica-lista')->name('app.consulta.alvos.matriculas');
    Route::post('app/consultas/alvos/cotar', [\App\Http\Controllers\Dashboard\ConsultaEspecificaController::class, 'cotar'])
        ->middleware('throttle:30,1,consulta-especifica-cotar')->name('app.consulta.alvos.cotar');
    Route::post('app/consultas/alvos/executar', [\App\Http\Controllers\Dashboard\ConsultaEspecificaController::class, 'executar'])
        ->middleware('throttle:30,1,consulta-especifica-executar')->name('app.consulta.alvos.executar');
    Route::post('app/consultas/alvos/previa', [\App\Http\Controllers\Dashboard\ConsultaAlvosController::class, 'previa'])
        ->middleware('throttle:30,1,consulta-alvos-previa')->name('app.consulta.alvos.previa');
    Route::post('app/consultas/alvos/descobrir-nome', [\App\Http\Controllers\Dashboard\ConsultaAlvosController::class, 'descobrirNome'])
        ->middleware('throttle:5,1,consulta-alvos-descobrir-nome')->name('app.consulta.alvos.descobrir-nome');
    Route::post('app/consultas/alvos/guardar-cpf', [\App\Http\Controllers\Dashboard\ConsultaAlvosController::class, 'guardarCpfDescoberto'])
        ->middleware('throttle:30,1,consulta-alvos-guardar-cpf')->name('app.consulta.alvos.guardar-cpf');
    // Lista grande chega em vários lotes de 20, em série: 60/min cobre 1.200 CNPJs por minuto.
    Route::post('app/consultas/alvos/carteira', [\App\Http\Controllers\Dashboard\ConsultaAlvosController::class, 'guardarNaCarteira'])
        ->middleware('throttle:60,1,consulta-alvos-carteira')->name('app.consulta.alvos.carteira');
    // Matriz e filiais pelo radical do CNPJ (25/11/2026). docs/produtos/consulta-cnpj/filiais.md
    Route::get('app/consultas/filiais', [\App\Http\Controllers\Dashboard\ConsultaFiliaisController::class, 'index'])
        ->middleware('throttle:30,1,consulta-filiais')->name('app.consulta.filiais');
    Route::get('app/consultas/filiais/contagem', [\App\Http\Controllers\Dashboard\ConsultaFiliaisController::class, 'contagem'])
        ->middleware('throttle:60,1,consulta-filiais-contagem')->name('app.consulta.filiais.contagem');
    Route::post('app/consultas/filiais', [\App\Http\Controllers\Dashboard\ConsultaFiliaisController::class, 'store'])
        ->middleware('throttle:30,1,consulta-filiais-guardar')->name('app.consulta.filiais.guardar');
    // Renovação automática de certidão + aba Vencimentos (2026-10-14). Nome `app.consulta.*` =
    // módulo `consultas` (ModuloRotas). docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
    Route::get('app/consultas/vencimentos', [\App\Http\Controllers\Dashboard\CertidaoVencimentoController::class, 'index'])->name('app.consulta.vencimentos');
    Route::get('app/consultas/renovacao/previa', [\App\Http\Controllers\Dashboard\CertidaoVencimentoController::class, 'previa'])
        ->middleware('throttle:60,1,renovacao-previa')->name('app.consulta.renovacao.previa');
    Route::post('app/consultas/renovacao', [\App\Http\Controllers\Dashboard\CertidaoVencimentoController::class, 'ligar'])
        ->middleware('throttle:30,1,renovacao-ligar')->name('app.consulta.renovacao.ligar');
    Route::delete('app/consultas/renovacao/{assinatura}', [\App\Http\Controllers\Dashboard\CertidaoVencimentoController::class, 'desligar'])
        ->whereNumber('assinatura')->middleware('throttle:30,1,renovacao-desligar')->name('app.consulta.renovacao.desligar');

    // O catálogo comercial em PDF, servido ao lado dos filtros da vitrine. Sem gate de plano: o
    // arquivo traz preço de TABELA e nome de fonte, a mesma informação que a tela já mostra a todo
    // usuário. A URI termina em `.pdf` porque é o que o navegador e o cliente de e-mail esperam ver
    // ao salvar o link.
    Route::get('app/consultas/catalogo.pdf', \App\Http\Controllers\Dashboard\CatalogoComercialController::class)
        ->name('app.consulta.catalogo-pdf');

    // CONSULTA (estrutura unificada)
    Route::prefix('app/consulta')->name('app.consulta.')->group(function () {
        Route::get('/resultado/{resultado}/comprovante/{fonte}', ConsultaComprovanteController::class)
            ->whereNumber('resultado')
            // Com DÍGITO: `certidao_trf3_criminal`, `certidao_trf6_*`, `ceat_trt…`. Só letras dava 404
            // no comprovante dessas fontes (lote 797, 2026-09-29).
            ->where('fonte', '[a-z0-9_]+')
            ->name('comprovante');

        // Páginas adicionais de fonte paginada (TJSP): orçamento (grátis) e aceite (cobra o
        // valor exato). docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
        Route::get('/resultado/{resultado}/paginas/{fonte}', [ConsultaPaginasController::class, 'orcamento'])
            ->whereNumber('resultado')->where('fonte', '[a-z0-9_]+')->name('paginas.orcamento');
        Route::post('/resultado/{resultado}/paginas/{fonte}', [ConsultaPaginasController::class, 'expandir'])
            ->whereNumber('resultado')->where('fonte', '[a-z0-9_]+')->name('paginas.expandir');

        // Completar a lista: só os períodos de autuação que faltaram, pagos à parte (24/11/2026).
        Route::post('/resultado/{resultado}/completar/{fonte}', [ConsultaComplementoController::class, 'iniciar'])
            ->whereNumber('resultado')->where('fonte', '[a-z0-9_]+')->name('complemento.iniciar');

        // Ficha da JUCESP por NIRE: a consulta por CNPJ só devolve os NIREs encontrados, então a
        // ficha é uma 2ª chamada paga — orçamento grátis + aceite com o NIRE escolhido pelo usuário
        // (quando a busca traz 2 registros da mesma empresa, emitir o errado é pior que 1 clique).
        Route::get('/resultado/{resultado}/ficha-jucesp', [ConsultaFichaJucespController::class, 'orcamento'])
            ->whereNumber('resultado')->name('ficha-jucesp.orcamento');
        Route::post('/resultado/{resultado}/ficha-jucesp', [ConsultaFichaJucespController::class, 'emitir'])
            ->whereNumber('resultado')->name('ficha-jucesp.emitir');

        // Tela do SVR que o TITULAR salvou: o BCB só diz que existem valores, e valor/banco/tipo
        // ficam no SVR logado, que só o titular abre. Não consulta nem cobra — anexa um upload de
        // Meus Arquivos ao card do BCB. App\Services\Consultas\ValoresReceber\TelaSvr.
        Route::post('/resultado/{resultado}/svr-tela', [\App\Http\Controllers\Dashboard\ConsultaTelaSvrController::class, 'enviar'])
            ->whereNumber('resultado')
            ->middleware('throttle:20,1,resultado-svr-tela')
            ->name('svr-tela.enviar');
        Route::get('/resultado/{resultado}/svr-tela/{indice}', [\App\Http\Controllers\Dashboard\ConsultaTelaSvrController::class, 'baixar'])
            ->whereNumber('resultado')->whereNumber('indice')
            ->name('svr-tela.baixar');
        // Valores copiados da tela anexada (banco, valor, tipo). Só com tela anexada — é dela que vêm.
        Route::post('/resultado/{resultado}/svr-valores', [\App\Http\Controllers\Dashboard\ConsultaTelaSvrController::class, 'registrarValor'])
            ->whereNumber('resultado')
            ->middleware('throttle:60,1,resultado-svr-valores')
            ->name('svr-valores.registrar');
        Route::delete('/resultado/{resultado}/svr-valores/{indice}', [\App\Http\Controllers\Dashboard\ConsultaTelaSvrController::class, 'removerValor'])
            ->whereNumber('resultado')->whereNumber('indice')
            ->name('svr-valores.remover');

        // Página HTML do painel mudou para /app/consultas (fora deste grupo, logo acima).
        // /painel e /nova ficam como 301 pra não quebrar link salvo/indexado. Nome explícito
        // porque rota sem `->name()` DENTRO de um grupo nomeado herda o prefixo cru como nome
        // ('app.consulta.') — nome inválido e colidível entre as duas.
        Route::get('/painel', fn (Request $request) => redirect(
            $request->getQueryString() ? '/app/consultas?'.$request->getQueryString() : '/app/consultas',
            301
        ))->name('painel.legado');
        Route::get('/nova', fn (Request $request) => redirect(
            $request->getQueryString() ? '/app/consultas?'.$request->getQueryString() : '/app/consultas',
            301
        ))->name('nova.legado');
        // `/app/consulta` seco (singular) caía em 404: o resto do produto é singular
        // (`/app/consulta/lote/1058`, `/app/consulta/historico`) e só a tela do catálogo é
        // plural, então quem digita o endereço erra por simetria. 301 para o plural em vez de
        // renomear a família: `/app/consultas/*` tem 90 referências no código, em JS e em
        // e-mail já entregue ao cliente.
        Route::get('/', fn (Request $request) => redirect(
            $request->getQueryString() ? '/app/consultas?'.$request->getQueryString() : '/app/consultas',
            301
        ))->name('index.legado');
        Route::get('/nova/participantes', [ConsultaController::class, 'getParticipantes'])->name('nova.participantes');
        Route::get('/nova/participantes/grupo/{id}', [ConsultaController::class, 'getParticipantesGrupo'])->name('nova.participantes.grupo');
        Route::post('/nova/calcular-custo', [ConsultaController::class, 'calcularCusto'])->name('nova.calcular-custo');
        Route::post('/nova/executar', [ConsultaController::class, 'executar'])->name('nova.executar');
        // Lote avulso por fontes (à la carte, vertical advocacia) — docs/verticais/advocacia/certidoes.md
        // Preview de preço dispara a cada checkbox marcado e pode cotar por alvo — mesmo teto dos
        // GETs de cartório, pelo mesmo motivo (cada miss é raspagem no portal do ONR).
        Route::post('/nova/fontes/calcular-custo', [ConsultaController::class, 'calcularCustoFontes'])
            ->middleware('throttle:60,1,fontes-custo')->name('nova.fontes.calcular-custo');
        Route::post('/nova/fontes/executar', [ConsultaController::class, 'executarFontes'])->name('nova.fontes.executar');
        // Busca Processual Nacional avulsa (produto próprio, gated admin/user 1). Desacoplada do
        // `fontes[]` (é orquestração multi-tribunal, preço único); reusa `DispararBuscaNacionalWeb`.
        Route::post('/busca-nacional', [ConsultaController::class, 'buscaNacionalAvulsa'])->name('nova.busca-nacional');
        // Municípios do IBGE por UF, para o "Município da consulta" ser escolhido de lista (lote 748).
        Route::get('/nova/fontes/municipios', \App\Http\Controllers\Dashboard\MunicipiosIbgeController::class)
            ->name('nova.fontes.municipios');
        // Municípios que o ONR reconhece na UF, para o campo do cartório virar autocomplete. Lista
        // pública (mesma página de taxas, sem login) e cacheada — o que ela evita é o município
        // digitado errado só aparecer depois da cobrança. GET porque é leitura pura e cacheável.
        // `throttle` porque cada MISS destes dois vira uma raspagem de 5 postbacks (~9 s) no portal
        // do ONR, que é terceiro e sustenta um fluxo PAGO: `cartorio` aceita 1–999 e `municipio` é
        // texto livre, então sem limite um único autenticado enumera combinações, prende workers do
        // PHP e martela a origem de que dependemos para cobrar.
        Route::get('/nova/fontes/municipios-cartorio', [ConsultaController::class, 'municipiosCartorio'])
            ->middleware('throttle:60,1,cartorio-municipios')
            ->name('nova.fontes.municipios-cartorio');
        // Cartórios de registro de imóveis do município, com o ordinal que o pedido usa. Mesmo
        // custo operacional do vizinho (cada MISS é uma raspagem de 3 postbacks no portal do ONR),
        // então mesmo throttle — e balde PRÓPRIO: dividir o balde com os municípios faria o
        // autocomplete de um campo consumir a cota do outro no meio do preenchimento.
        Route::get('/nova/fontes/cartorios-cartorio', [ConsultaController::class, 'cartoriosCartorio'])
            ->middleware('throttle:60,1,cartorio-cartorios')
            ->name('nova.fontes.cartorios-cartorio');
        // Preço real do documento no cartório escolhido, chamado enquanto o usuário preenche. Além
        // de mostrar o número certo (varia por município), aquece o cache da cotação — sem isso os
        // ~9 s da cascata do ONR caem no clique do Executar.
        Route::get('/nova/fontes/preco-cartorio', [ConsultaController::class, 'precoCartorio'])
            ->middleware('throttle:60,1,cartorio-preco')
            ->name('nova.fontes.preco-cartorio');
        // Presets pessoais ("meus planos"): combinação de consultas salva pelo próprio usuário.
        Route::post('/meus-planos', [ConsultaController::class, 'salvarPlano'])->name('meus-planos.salvar');
        Route::post('/meus-planos/{id}/excluir', [ConsultaController::class, 'excluirPlano'])->name('meus-planos.excluir')->whereNumber('id');
        // Detalhe expansível (certidões da última consulta) de um alvo na tela de seleção.
        Route::get('/alvo/{tipo}/{id}/certidoes', [ConsultaController::class, 'certidoesAlvo'])->name('alvo.certidoes')->where('tipo', 'participante|cliente')->whereNumber('id');
        // IE/IM na ficha do painel: a RFB não publica nenhuma das duas, então elas só entram por
        // EFD/XML/colheita da CND ou À MÃO — e a CND Municipal manda o usuário "cadastrar a IM"
        // exatamente aqui. Único campo editável da ficha; o resto é read-only (a RFB manda).
        // Ficha PJ vazia no painel: busca o cadastro na Receita (fonte `cadastro`, R$ 0,00) e grava
        // na hora, sem lote. O front dispara sozinho ao abrir a ficha.
        Route::post('/alvo/{tipo}/{id}/cadastro', [ConsultaController::class, 'consultarCadastroAlvo'])
            ->middleware('throttle:30,1,alvo-cadastro')
            ->name('alvo.cadastro')->where('tipo', 'participante|cliente')->whereNumber('id');
        // IE pelo CCC (todas as UFs, R$ 0) — janela fechada, só admin (`ConsultaIeCcc`).
        // Espera o atendente do `rpa-1` responder, por isso o throttle curto.
        Route::post('/alvo/{tipo}/{id}/ie', [ConsultaController::class, 'consultarIeAlvo'])
            ->middleware('throttle:20,1,alvo-ie')
            ->name('alvo.ie')->where('tipo', 'participante|cliente')->whereNumber('id');
        Route::post('/alvo/{tipo}/{id}/inscricoes', [ConsultaController::class, 'salvarInscricoesAlvo'])->name('alvo.inscricoes')->where('tipo', 'participante|cliente')->whereNumber('id');
        Route::post('/nova/adicionar-cnpj', [ConsultaController::class, 'adicionarCnpj'])->name('nova.adicionar-cnpj');
        // Resolver alvo digitado na hora (CPF/CNPJ fora do sistema) no painel à la carte:
        // confere se já existe (não duplica) ou cria com associação escolhida. docs/plataforma/camada-consultas/criar-alvo-avulso.md
        Route::post('/nova/alvo/resolver', [ConsultaController::class, 'resolverAlvo'])->name('nova.alvo.resolver');
        // Atalho do mesmo modal: CNPJ consulta gratuitamente a ficha pública; CPF só relê o
        // perfil privado. A ida paga ao `/cpf3` fica numa rota separada para nunca nascer de um
        // carregamento automático.
        Route::post('/nova/alvo/prefill', [ConsultaController::class, 'prefillAlvo'])
            ->middleware('throttle:30,1,alvo-prefill')
            ->name('nova.alvo.prefill');
        Route::post('/nova/alvo/descobrir-cpf', [ConsultaController::class, 'descobrirCpfAlvo'])
            ->middleware('throttle:5,1,alvo-descobrir-cpf')
            ->name('nova.alvo.descobrir-cpf');
        // Entrada em massa: cola uma lista de CPF/CNPJ e casa SÓ contra a base já cadastrada
        // (participantes/clientes do usuário). Não cria entidade — respeita a associação obrigatória
        // do fluxo 1-a-1. Desconhecidos voltam pra cadastro manual. docs/verticais/advocacia/expansao-endpoints-sp-brasil.md (Fase 3b)
        Route::post('/nova/alvo/resolver-lote', [ConsultaController::class, 'resolverAlvosEmLote'])->name('nova.alvo.resolver-lote');
        // Identidade PF já conhecida (durável, por CPF) p/ prefill — não re-pedir nascimento/
        // filiação/título que uma consulta anterior já resolveu. docs/plataforma/camada-consultas/criar-alvo-avulso.md
        Route::get('/nova/perfil-pf', [ConsultaController::class, 'perfilPf'])->name('nova.perfil-pf');
        Route::post('/nova/perfil-pf', [ConsultaController::class, 'perfilPfSalvar'])->name('nova.perfil-pf.salvar');
        // Guardar no cadastro um documento que a consulta DESCOBRIU (CPF de candidato da busca por
        // nome). Não consulta e não cobra — cria a ficha. A finalidade de LGPD vem do lote, nunca
        // do payload; o documento tem de ter sido nomeado por aquele resultado.
        Route::post('/resultado/{resultado}/guardar-documento', [ConsultaController::class, 'guardarDocumentoDoResultado'])
            ->middleware('throttle:30,1,resultado-guardar-documento')
            ->name('resultado.guardar-documento')
            ->whereNumber('resultado');
        // Desfaz o titular que o job salvou sozinho (pacote D). Só o automático DESTE resultado e
        // ainda não usado. docs/produtos/consulta-cnpj/titular-automatico.md
        Route::post('/resultado/{resultado}/desfazer-titular', [ConsultaController::class, 'desfazerTitularAutomatico'])
            ->middleware('throttle:30,1,resultado-desfazer-titular')
            ->name('resultado.desfazer-titular')
            ->whereNumber('resultado');
        // Correção explícita do CPF recém-criado. Só passa antes do primeiro histórico e nunca
        // move resultados/comprovantes entre pessoas.
        Route::post('/nova/alvo/corrigir-cpf', [ConsultaController::class, 'corrigirDocumentoAlvoPf'])
            ->name('nova.alvo.corrigir-cpf');
        Route::get('/nova/progresso/stream', [ConsultaController::class, 'streamProgresso'])->name('nova.progresso.stream');
        Route::get('/progresso/stream', [ConsultaController::class, 'streamProgresso'])->name('progresso.stream');
        Route::get('/nova/clientes', [ConsultaController::class, 'getClientes'])->name('nova.clientes');
        Route::post('/nova/participantes-por-clientes', [ConsultaController::class, 'getParticipanteIdsByClientes'])->name('nova.participantes-por-clientes');
        Route::get('/nova/grupos', [ConsultaController::class, 'getGrupos'])->name('nova.grupos');

        // Consulta Avulsa (redirect para Nova Consulta)
        Route::get('/avulso', fn () => redirect('/app/consultas', 301))->name('avulso');

        // Planos Disponiveis
        Route::get('/planos', [MonitoramentoController::class, 'planos'])->name('planos');

        // Historico
        Route::get('/historico', [ConsultaController::class, 'historico'])->name('historico');

        // Detalhe do lote
        Route::get('/lote/{id}', [ConsultaController::class, 'showLote'])->name('lote.show');

        // Download de lote
        Route::get('/lote/{id}/baixar', [ConsultaController::class, 'baixarLote'])->name('lote.baixar');

        // Status do lote (polling fallback para SSE)
        Route::get('/lote/{id}/status', [ConsultaController::class, 'statusLote'])->name('lote.status');

        // Corpo da tela da busca processual nacional (polling da própria tela, 20/11/2026)
        Route::get('/lote/{id}/busca-nacional', [ConsultaController::class, 'painelBuscaNacional'])->name('lote.busca-nacional');
        // Resultado da busca terminada: lista paginada por tribunal e planilha (24/11/2026)
        Route::get('/lote/{id}/busca-nacional/processos', [\App\Http\Controllers\Dashboard\BuscaNacionalResultadoController::class, 'processos'])->whereNumber('id')->name('lote.busca-nacional.processos');
        Route::get('/lote/{id}/busca-nacional/planilha', [\App\Http\Controllers\Dashboard\BuscaNacionalResultadoController::class, 'planilha'])->whereNumber('id')->name('lote.busca-nacional.planilha');

        // Resultados de um lote (para exibição inline)
        Route::get('/lote/{id}/resultados', [ConsultaController::class, 'resultadosLote'])->name('lote.resultados');

        // Reconsulta de fontes com falha transitória (50% off, 1x por fonte)
        Route::get('/lote/{id}/retry/pendentes', [ConsultaController::class, 'retryPendentes'])->name('lote.retry.pendentes');
        Route::post('/lote/{id}/retry', [ConsultaController::class, 'retryExecutar'])->name('lote.retry');
        // Falha nossa já estornada (`fatal`): modal com o preço e lote NOVO pela porta da tela (20/11/2026).
        Route::get('/lote/{id}/tentar-novamente', [\App\Http\Controllers\Dashboard\ConsultaTentarNovamenteController::class, 'cotar'])
            ->whereNumber('id')->name('lote.tentar-novamente.cotar');
        Route::post('/lote/{id}/tentar-novamente', [\App\Http\Controllers\Dashboard\ConsultaTentarNovamenteController::class, 'executar'])
            ->whereNumber('id')->middleware('throttle:20,1')->name('lote.tentar-novamente');
        // Fonte que pediu um dado do alvo (ex.: inscrição municipal): grava no cadastro e roda só ela.
        Route::post('/lote/{id}/completar-entrada', [ConsultaController::class, 'completarEntrada'])->name('lote.completar-entrada');

    });

    // Compatibilidade legada: /app/consultas/*
    Route::prefix('app/consultas')->group(function () {
        $legacyRedirect = function (Request $request, string $path) {
            $queryString = $request->getQueryString();

            return redirect($queryString ? "{$path}?{$queryString}" : $path, 301);
        };

        // /nova e /avulso apontam DIRETO pro painel: passar por /app/consulta/{nova,avulso}
        // encadearia dois 301 (o painel saiu de /app/consulta/painel em 2026-08-01).
        Route::get('/nova', fn (Request $request) => $legacyRedirect($request, '/app/consultas'));
        Route::get('/historico', fn (Request $request) => $legacyRedirect($request, '/app/consulta/historico'));
        Route::get('/planos', fn (Request $request) => $legacyRedirect($request, '/app/consulta/planos'));
        Route::get('/avulso', fn (Request $request) => $legacyRedirect($request, '/app/consultas'));
        Route::get('/lote/{id}', fn (Request $request, $id) => $legacyRedirect($request, "/app/consulta/lote/{$id}"));
        Route::get('/lote/{id}/baixar', fn (Request $request, $id) => $legacyRedirect($request, "/app/consulta/lote/{$id}/baixar"));
        Route::get('/lote/{id}/status', fn (Request $request, $id) => $legacyRedirect($request, "/app/consulta/lote/{$id}/status"));
        Route::get('/lote/{id}/resultados', fn (Request $request, $id) => $legacyRedirect($request, "/app/consulta/lote/{$id}/resultados"));

        Route::get('/nova/participantes', [ConsultaController::class, 'getParticipantes']);
        Route::get('/nova/participantes/grupo/{id}', [ConsultaController::class, 'getParticipantesGrupo']);
        Route::post('/nova/calcular-custo', [ConsultaController::class, 'calcularCusto']);
        Route::post('/nova/executar', [ConsultaController::class, 'executar']);
        Route::post('/nova/adicionar-cnpj', [ConsultaController::class, 'adicionarCnpj']);
        Route::get('/nova/progresso/stream', [ConsultaController::class, 'streamProgresso']);
        Route::get('/nova/clientes', [ConsultaController::class, 'getClientes']);
        Route::post('/nova/participantes-por-clientes', [ConsultaController::class, 'getParticipanteIdsByClientes']);
        Route::get('/nova/grupos', [ConsultaController::class, 'getGrupos']);
    });
});
