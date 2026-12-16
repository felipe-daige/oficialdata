<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\FecharLoteService;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function contaApiEstadual(bool $admin = true): array
{
    $owner = User::factory()->create(['is_admin' => $admin, 'empresa' => 'Integração estadual']);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    Cliente::create(['user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '63112970000107',
        'razao_social' => 'OficialData', 'nome' => 'OficialData', 'is_empresa_propria' => true, 'ativo' => true]);
    $token = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'Integração', ['consultas:todas'])['texto'];
    app(SaldoService::class)->add($owner, 30, type: 'purchase', description: 'Teste');

    return [$owner, $token];
}

function executarJobEstadualApi(int $loteId, bool $fechar = true): void
{
    $job = null;
    Bus::assertBatched(function ($batch) use ($loteId, &$job) {
        $candidato = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob && $j->loteId === $loteId);
        if ($candidato !== null) {
            $job = $candidato;
        }

        return $candidato !== null;
    });
    app(Illuminate\Pipeline\Pipeline::class)->send($job)->through($job->middleware())
        ->then(fn ($j) => app()->call([$j, 'handle']));
    if ($fechar) {
        app(FecharLoteService::class)->fechar($loteId);
    }
}

/** Só o container de teste admite a spec: não altera gate/configuração de produção. */
function admitirIntegradorEstadualNoTeste(string $uf): void
{
    app()->bind(App\Services\Api\EspecificacaoCndEstadual::class, fn () => new class(app(App\Services\Advocacia\CatalogoFontesAvulsas::class)) extends App\Services\Api\EspecificacaoCndEstadual
    {
        public function integravel(): bool
        {
            return true;
        }
    });
    app()->instance(CatalogoApisProprias::class, new CatalogoApisProprias);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_'.strtolower($uf)]);
    config()->set('rpa.sefaz_ap.base_url', 'http://rpa-ap.test');
    $sessao = Mockery::mock(App\Services\Consultas\SefazMg\SefazMgSessao::class);
    $sessao->shouldReceive('temCertificado')->andReturn(true);
    $sessao->shouldReceive('token')->withNoArgs()->andReturn('token-local');
    app()->instance(App\Services\Consultas\SefazMg\SefazMgSessao::class, $sessao);
}

/** Transporte local: MG usa um PDF de fixture; não é prova de emissão MG. */
function origemEstadualLocal(string $uf, string $resultado = 'sucesso'): string
{
    $pdf = file_get_contents(base_path(match ($uf) {
        'AP' => 'tests/Fixtures/SefazAp/negativa-original.pdf',
        'PB' => 'tests/Fixtures/SefazPb/regular-original.pdf',
        default => 'tests/Fixtures/SefazRs/negativa.pdf',
    }));
    if ($uf === 'MG') {
        Http::fake(['cdt.fazenda.mg.gov.br/api/consultar/cnpj/*' => match ($resultado) {
            'restrita' => Http::response(['message' => 'Erro de permissão'], 403),
            'falha' => Http::response('manutenção', 503),
            default => Http::response(['situacao' => 'Negativa', 'identificacao' => '63112970000107',
                'codigoAutenticidade' => 'controle-local-mg', 'dataEmissao' => '02/11/2026',
                'dataValidade' => '31/01/2027', 'certidao' => ['conteudo' => base64_encode($pdf)]]),
        }]);
    } elseif ($uf === 'RS') {
        Http::fake([
            'api2.sefaz.rs.gov.br/captcha/api/altcha/challenge' => Http::response([
                'algorithm' => 'SHA-256', 'salt' => 'local', 'challenge' => hash('sha256', 'local0'),
                'signature' => 'local', 'maxnumber' => 1,
            ]),
            'www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx' => match ($resultado) {
                'restrita' => Http::response(file_get_contents(base_path('tests/Fixtures/SefazRs/restrita-ao-sujeito.html'))),
                'falha' => Http::response('manutenção', 503),
                default => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
            },
        ]);
    } else {
        Http::fake(['rpa-'.strtolower($uf).'.test/sefaz-'.strtolower($uf).'/certidao' => Http::response(
            $resultado === 'falha' ? ['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO']
                : ['estado' => 'SUCESSO', 'origem_http' => 200, 'posts_atf' => 1,
                    'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)])]);
    }

    return $pdf;
}

/** PDF sintético de transporte com texto do original: não substitui emissão real. */
function pdfEstadualCincoUfs(string $uf, bool $trocarAlvo = false): string
{
    $texto = file_get_contents(base_path('tests/Fixtures/Sefaz'.ucfirst(strtolower($uf)).'/negativa-real.txt'));
    if ($trocarAlvo) {
        $texto = str_replace(['63.112.970/0001-07', '63112970000107'], ['44.230.464/0001-60', '44230464000160'], $texto);
    }
    $texto = str_replace(['\\', '(', ')', "\n"], ['\\\\', '\\(', '\\)', ' '], Str::ascii($texto));
    $stream = "BT /F1 10 Tf 20 750 Td ({$texto}) Tj ET";
    $objetos = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 800] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream"];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objetos as $i => $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1)." 0 obj\n{$obj}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
}

function origemCincoUfsLocal(string $uf, bool $trocarAlvo = false, bool $falhar = false, bool $ocrNativo = false, ?Closure $downloadMs = null): string
{
    $pdf = pdfEstadualCincoUfs($uf, $trocarAlvo);
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_'.strtolower($uf)]);
    config()->set('rpa.sefaz_df.base_url', 'http://rpa-df.test');
    $ocr = new class extends App\Services\Captcha\TwoCaptcha
    {
        public function __construct() {}

        public function configurado(): bool
        {
            return true;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            return 'A4B7';
        }
    };
    app()->bind(App\Services\Consultas\Providers\SefazMsPndfisProvider::class, fn () => new App\Services\Consultas\Providers\SefazMsPndfisProvider($ocr));
    app()->bind(App\Services\Consultas\Providers\SefazMaCndProvider::class, fn () => new App\Services\Consultas\Providers\SefazMaCndProvider($ocr));
    if ($ocrNativo) {
        config()->set('consultas.providers.sefaz_'.strtolower($uf).'.ocr_api', 'capsolver');
        config()->set('services.capsolver.key', 'chave-capsolver-local');
        config()->set('services.capsolver.base_url', 'https://capsolver.test');
    }
    config()->set('consultas.providers.sefaz_ma.guardar_tela_desconhecida', false);
    Http::fake(['*' => function ($r) use ($uf, $pdf, $falhar, $downloadMs) {
        if ($falhar) {
            return Http::response('manutenção local', 503);
        }
        $url = $r->url();
        if (str_contains($url, 'capsolver.test/createTask')) {
            return Http::response(['errorId' => 0, 'status' => 'ready', 'solution' => ['text' => 'A4B7']]);
        }
        if ($uf === 'DF') {
            return Http::response(['estado' => 'SUCESSO', 'posts' => 1, 'relatorios' => 1,
                'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)]);
        }
        if ($uf === 'GO') {
            return $r->method() === 'GET' ? Http::response('<html>formulário</html>')
                : Http::response($pdf, 200, ['Content-Type' => 'application/pdf']);
        }
        if ($uf === 'BA') {
            return str_contains($url, 'Relatorio.aspx') ? Http::response($pdf, 200, ['Content-Type' => 'application/pdf'])
                : Http::response(file_get_contents(base_path('tests/Fixtures/SefazBa/'.($r->method() === 'GET' ? 'formulario.html' : 'postback-abre-relatorio.html'))));
        }
        if ($uf === 'MS') {
            if ($downloadMs !== null && preg_match('~/Home/(?:Imprimir|Impressao)~', $url)) {
                return $downloadMs($r, $pdf);
            }
            if ($r->method() === 'POST' && str_contains($url, '/Home/Emissao')) {
                $arquivos = glob(Storage::disk('local')->path('checkpoints-ms').'/*.enc');
                expect($arquivos)->toHaveCount(1);
                $estado = json_decode(Illuminate\Support\Facades\Crypt::decryptString(file_get_contents($arquivos[0])), true)['estado'];
                expect($estado['etapa'])->toBe('EMISSAO_INICIADA')
                    ->and($estado['documento'])->toBe('63112970000107');
            }

            return match (true) {
                str_contains($url, 'Captcha/Show') => Http::response('imagem-local', 200, ['Content-Type' => 'image/png']),
                str_contains($url, 'Home/Validar') => Http::response(['status' => 'ok', 'possuiCertidao' => true, 'chavep' => 'LOCAL-VIGENTE', 'chave' => 'LOCAL-NOVA']),
                str_contains($url, 'Home/Imprimir') => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
                $r->method() === 'POST' => Http::response(['status' => 'ok', 'solicitacao' => '987']),
                default => Http::response('<html>formulário</html>'),
            };
        }
        if ($uf === 'MT') {
            return $r->method() === 'GET' ? Http::response(file_get_contents(base_path('tests/Fixtures/SefazMt/formulario.html')))
                : Http::response($pdf, 200, ['Content-Type' => 'application/pdf']);
        }
        if (str_contains($url, '/a4j/s/')) {
            return Http::response('imagem-local', 200, ['Content-Type' => 'image/png']);
        }
        if ($r->method() === 'GET') {
            return Http::response(file_get_contents(base_path('tests/Fixtures/SefazMa/formulario.html')));
        }
        if (isset($r['AJAXREQUEST'])) {
            return Http::response(file_get_contents(base_path('tests/Fixtures/SefazMa/'.(isset($r['form1:j_id28']) || isset($r['form1:emitir']) ? 'parcial-emissao-liberada.html' : 'parcial-cpf-cnpj.html'))));
        }

        return Http::response($pdf, 200, ['Content-Type' => 'application/pdf']);
    }]);

    return $pdf;
}

beforeEach(function () {
    Bus::fake();
    Storage::fake('local');
    app()->instance(App\Services\Api\IntencaoCndEstadual::class,
        new App\Services\Api\IntencaoCndEstadual(Storage::disk('local')->path('intencoes-cnd-api')));
    app()->instance(App\Services\Consultas\SefazMs\CheckpointApi::class,
        new App\Services\Consultas\SefazMs\CheckpointApi(Storage::disk('local')->path('checkpoints-ms')));
    Http::preventStrayRequests();
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_pb']);
    config()->set('rpa.sefaz_pb.base_url', 'http://rpa-pb.test');
    config()->set('rpa.token', 'token-local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-pago-nunca-usado');
});

/**
 * 🔴 **Inverso do que este teste afirmava até 2026-11-09**, quando a API foi ABERTA a cliente
 * (decisão do Felipe, depois do smoke pago: protocolo 1098, certidão da SEFAZ-MG emitida).
 *
 * Ele guardava "fechada para cliente e preço público indefinido" — `404` para quem não é admin e
 * `precos()` todo nulo. Isso deixou de ser verdade de propósito. O que precisa de guarda agora é o
 * que a abertura NÃO mudou:
 *
 * - cliente comum (não-admin) ALCANÇA a API, e não toma mais `404`;
 * - a UF sem caminho nosso continua recusada **sem cobrar** e **sem chamar a origem** — é a recusa
 *   defensiva, que é o que torna honesta a cobertura anunciada;
 * - `precos()` publica só as UFs que de fato atendem, derivadas do resolver.
 */
it('abre para cliente comum e publica preço só das UFs que atendem', function () {
    // 🔴 **O exemplo de UF recusada era `AC`, e ele deixou de servir em 10/11/2026**: o Felipe
    // autorizou a revenda em UFs sem caminho nosso, e o AC foi uma das sete PROVADAS, então hoje ele
    // atende. O exemplo passou a ser `ES`, que é a recusa pelo motivo mais forte que existe nesta
    // frente: ele foi AUTORIZADO e reprovado pela sondagem paga (`615`, provedor pausado), então
    // ficou fora de `api.cnd_estadual_revenda_ufs` — nem caminho nosso, nem revenda liberada.
    [, $token] = contaApiEstadual(false);

    // Porta aberta: resposta CLASSIFICADA para UF sem caminho nosso, não mais `404` de rota fechada.
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'ES'])
        ->assertOk()->assertJsonPath('data.0.disponivel', false);
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'ES'])
        ->assertOk()->assertJsonPath('code', 602)->assertJsonPath('header.billable', false);

    $spec = app(CatalogoApisProprias::class)->porSlug('cnd-estadual');
    $publicadas = $spec->precos();

    // 🔴 A asserção é sobre a INVARIANTE, não sobre a lista: quais UFs atendem depende de
    // credencial, e o ambiente de teste não tem a de MG (aqui sai só RS; em produção, MG e RS).
    // Fixar nomes faria o teste falhar por configuração de ambiente em vez de por regressão.
    expect($spec->integravel())->toBeTrue()
        ->and($publicadas)->not->toBe([])
        // Preço publicado é preço real: `null` aqui é "a definir", e API aberta não tem isso.
        ->and(array_filter($publicadas, fn ($p) => $p === null))->toBe([])
        // Derivada, não escrita: nenhuma lista de UF é anunciada por inteiro. As candidatas passaram
        // de 17 para as 27 em 10/11/2026 (antes o endpoint ATENDIA 13 e ANUNCIAVA 3, porque UF de
        // revenda nunca era perguntada), então o teto da invariante subiu com elas.
        ->and(count($publicadas))->toBeLessThan(27)
        ->and(array_keys($publicadas))->not->toContain('ES')
        ->and(ConsultaLote::count())->toBe(0);
    Http::assertNothingSent();
});

/*
 * 🔴 `AC` saiu deste conjunto em 10/11/2026 e entrou `ES`. O AC passou a ATENDER — foi uma das sete
 * UFs provadas na sondagem paga e está em `api.cnd_estadual_revenda_ufs`. O ES recusa pelo motivo
 * mais informativo da frente: autorizado pelo Felipe e reprovado pela medição (`615`, API do
 * provedor pausada), ficou fora da lista. `PE` continua aqui pelo mesmo tipo de razão, não pela
 * mesma razão: o caminho próprio dele emite dívida ativa, que não serve para licitação.
 */
it('orçamento recusa UF fechada desconhecida ausente alvo não homologado e PE sem revenda', function (string $uf, string $doc) {
    [$owner, $token] = contaApiEstadual();
    if ($uf === 'PB' && $doc === '63112970000107') {
        config()->set('advocacia.fontes_publicas_liberadas', []);
    }
    $saldo = app(SaldoService::class)->getBalance($owner);
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', ['cpf_cnpj' => $doc, 'uf' => $uf])
        ->assertOk()->assertJsonPath('data.0.disponivel', false);
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => $doc, 'uf' => $uf])
        ->assertOk()->assertJsonPath('code', 602)->assertJsonPath('header.billable', false);
    expect(ConsultaLote::count())->toBe(0)->and(app(SaldoService::class)->getBalance($owner))->toBe($saldo);
    Http::assertNothingSent();
})->with([['PB', '63112970000107'], ['ES', '63112970000107'], ['', '63112970000107'],
    ['SP', '63112970000107'], ['PE', '63112970000107'], ['PB', '12345678909'],
    ['AP', '63112970000107'], ['GO', '63112970000107'], ['BA', '63112970000107'],
    ['MS', '63112970000107'], ['MT', '63112970000107'], ['MA', '63112970000107'],
    ['MG', '63112970000107'], ['RS', '63112970000107']]);

it('orça RS liberado sem depender de token ou disponibilidade da revenda', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_rs']);
    config()->set('consultas.infosimples_ativo', false);
    config()->set('consultas.providers.infosimples.token', '');
    [, $token] = contaApiEstadual();
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'RS'])
        ->assertOk()->assertJsonPath('data.0.disponivel', true);
    Http::assertNothingSent();
});

it('atravessa orçamento aceite fila parser arquivo acompanhamento e download para os dois alvos', function () {
    [$owner, $token] = contaApiEstadual();
    $pdfs = ['63112970000107' => file_get_contents(base_path('tests/Fixtures/SefazPb/regular-original.pdf')),
        '44230464000160' => file_get_contents(base_path('tests/Fixtures/SefazPb/regular-brasil-salomao.pdf'))];
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => function ($r) use ($pdfs) {
        expect(Str::isUuid($r['pedido_id']))->toBeTrue();
        $pdf = $pdfs[$r['documento']];

        return Http::response(['estado' => 'SUCESSO', 'posts_atf' => 1, 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)]);
    }]);
    $protocolos = [];
    foreach ($pdfs as $doc => $pdf) {
        Auth::forgetGuards();
        $payload = ['cpf_cnpj' => (string) $doc, 'uf' => 'PB', 'documento_oficial' => true];
        $orcamento = $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $payload)->assertOk()
            ->assertJsonPath('data.0.disponivel', true);
        Http::assertSentCount(count($protocolos));
        $key = (string) Str::uuid();
        $aceite = $this->withToken($token)->withHeader('Idempotency-Key', $key)
            ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202);
        $id = (int) $aceite->json('data.0.protocolo');
        $protocolos[] = $id;
        expect((float) $aceite->json('header.price'))->toBe((float) $orcamento->json('data.0.preco.total'));
        $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertStatus(202);
        executarJobEstadualApi($id);
        Auth::forgetGuards();
        $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
            ->assertJsonPath('data.0.versao', 'v1')->assertJsonPath('data.0.uf', 'PB')
            ->assertJsonPath('data.0.situacao_origem', 'REGULAR')->assertJsonPath('data.0.validade_calculada', true);
        expect($status->json('data.0.mensagem'))->toContain('licitação')->toContain('cartão CPF/CNPJ');
        foreach (app(CatalogoApisProprias::class)->porSlug('cnd-estadual')->camposResposta() as $campo) {
            expect(array_key_exists($campo['caminho'], $status->json('data.0')))->toBeTrue($campo['caminho']);
        }
        $bloco = ConsultaResultado::where('consulta_lote_id', $id)->sole()->resultado_dados['cnd_estadual'];
        expect($bloco)->not->toHaveKey('comprovante_bytes_base64')
            ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($pdf);
        $download = $this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->assertDownload();
        expect($download->streamedContent())->toBe($pdf);
        $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $payload)
            ->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
        Http::assertSentCount(count($protocolos));
    }
    expect(count(array_unique($protocolos)))->toBe(2)->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(2);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
    [, $outroToken] = contaApiEstadual();
    Auth::forgetGuards();
    $this->withToken($outroToken)->getJson('/v1/consultas/'.$protocolos[0])->assertNotFound();
    $this->withToken($outroToken)->getJson('/v1/consultas/'.$protocolos[0].'/documento')->assertNotFound();
});

it('gate fechado depois do aceite não chama revenda e devolve o valor', function () {
    [$owner, $token] = contaApiEstadual();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'])->assertStatus(202);
    config()->set('advocacia.fontes_publicas_liberadas', []);
    executarJobEstadualApi((int) $r->json('data.0.protocolo'));
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
    Http::assertNothingSent();
});

it('publica datas ISO estritas das UFs legadas sem alterar arquivos ou inventar datas', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('cnd-estadual');
    foreach ([['30/10/2026', '2026-10-30'], ['2026-11-02', '2026-11-02'],
        ['31/02/2026', null], ['12/31/2026', null], ['', null], [null, null]] as [$data, $esperada]) {
        $r = $spec->projetarResposta(['emissao_data' => $data, 'data_validade' => $data]);
        expect($r['emissao_data'])->toBe($esperada)->and($r['data_validade'])->toBe($esperada);
    }
});

it('RS em processamento pela API executa uma vez devolve saldo e não cria retentativa', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_rs']);
    config()->set('consultas.providers.sefaz_rs.tentativas_processamento', 4);
    $salt = 'fixture-local';
    Http::fake([
        'api2.sefaz.rs.gov.br/captcha/api/altcha/challenge' => Http::response([
            'algorithm' => 'SHA-256', 'salt' => $salt, 'challenge' => hash('sha256', $salt.'0'),
            'signature' => 'assinatura-local', 'maxnumber' => 1,
        ]),
        'www.sefaz.rs.gov.br/sat/CertidaoSitFiscalSolic_result.aspx' => Http::response(
            file_get_contents(base_path('tests/Fixtures/SefazRs/em-processamento.html'))),
    ]);
    [$owner, $token] = contaApiEstadual();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'RS'])->assertStatus(202);
    executarJobEstadualApi((int) $r->json('data.0.protocolo'));
    Http::assertSentCount(2);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
});

it('reserva privada impede entregar o mesmo job API novamente mesmo sem cache de resposta', function () {
    Http::fake(['rpa-pb.test/sefaz-pb/certidao' => Http::response(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO'])]);
    [, $token] = contaApiEstadual();
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    // Nova entrega do mesmo job, inclusive attempts=1, não pode depender do cache de sucesso.
    executarJobEstadualApi($id);
    Http::assertSentCount(1);
    expect(Storage::disk('local')->allFiles('intencoes-cnd-api'))->toHaveCount(1);
});

it('MG pela API não renova e repete a consulta emissora após 401', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_mg']);
    $sessao = Mockery::mock(App\Services\Consultas\SefazMg\SefazMgSessao::class);
    $sessao->shouldReceive('temCertificado')->andReturn(true);
    $sessao->shouldReceive('token')->withNoArgs()->once()->andReturn('token-local');
    app()->instance(App\Services\Consultas\SefazMg\SefazMgSessao::class, $sessao);
    Http::fake(['cdt.fazenda.mg.gov.br/api/consultar/cnpj/63112970000107' => Http::response(['message' => 'Não autorizado'], 401)]);
    [$owner, $token] = contaApiEstadual();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'MG'])->assertStatus(202);
    executarJobEstadualApi((int) $r->json('data.0.protocolo'));
    Http::assertSentCount(1);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
});

it('integrador comum atravessa orçamento débito fila arquivo download e isolamento em admissão local', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    $pdf = origemEstadualLocal($uf);
    [$owner, $token] = contaApiEstadual(false);
    expect((bool) $owner->is_admin)->toBeFalse();
    $saldo = app(SaldoService::class)->getBalance($owner);
    $payload = ['cpf_cnpj' => '63112970000107', 'uf' => $uf, 'documento_oficial' => true];
    $orc = $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $payload)->assertOk()
        ->assertJsonPath('data.0.disponivel', true);
    $preco = (float) $orc->json('data.0.preco.total');
    expect($preco)->toBeGreaterThan(0)->and(app(SaldoService::class)->getBalance($owner))->toBe($saldo);
    Http::assertNothingSent();
    $key = (string) Str::uuid();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', $key)
        ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    expect((float) $r->json('header.price'))->toBe($preco)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner), 2))->toBe($preco);
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertStatus(202);
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()
        ->assertJsonPath('code', 200)->assertJsonPath('data.0.uf', $uf);
    if ($uf === 'AP') {
        $status->assertJsonPath('data.0.validade_calculada', true)
            ->assertJsonPath('data.0.situacao_origem', 'NEGATIVA')
            ->assertJsonPath('data.0.escopo', 'tributos_estaduais_e_divida_ativa_sefaz_pge_sate');
    }
    $download = $this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->assertDownload();
    expect(hash('sha256', $download->streamedContent()))->toBe(hash('sha256', $pdf));
    $enviadas = count(Http::recorded());
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', $payload)
        ->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '44230464000160', 'uf' => $uf, 'documento_oficial' => true])->assertStatus(422);
    expect(count(Http::recorded()))->toBe($enviadas)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe($preco);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id)->assertNotFound();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id.'/documento')->assertNotFound();
    // Tokens novos recebem consultas:todas; simular token legado com escopo restrito.
    $legado = app(TokenApiService::class)->emitir($owner->ownedAccount()->first(), $owner, 'Escopo legado');
    $legado['token']->forceFill(['abilities' => ['consultas:processos-tjgo-primeiro-grau']])->save();
    Auth::forgetGuards();
    $this->withToken($legado['texto'])->getJson('/v1/consultas/'.$id.'/documento')->assertForbidden();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
})->with(['MG', 'RS', 'AP', 'PB']);

it('integrador comum recebe falha sem PDF com estorno e sem repetição automática', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    origemEstadualLocal($uf, 'falha');
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => $uf, 'documento_oficial' => true])->assertStatus(202);
    expect(app(SaldoService::class)->getBalance($owner))->toBeLessThan($saldo);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    $quantidade = count(Http::recorded());
    executarJobEstadualApi($id);
    expect(count(Http::recorded()))->toBe($quantidade);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('header.billable', false);
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertOk()->assertJsonPath('code', 602);
})->with(['MG', 'RS', 'AP', 'PB']);

it('restrição MG RS permanece resposta cobrada sem PDF e não vira negativa', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    origemEstadualLocal($uf, 'restrita');
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => $uf, 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    $preco = (float) $r->json('header.price');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.status', App\Support\CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->assertJsonPath('data.0.documento_url', null)->assertJsonPath('header.billable', true);
    expect(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe($preco);
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertOk()->assertJsonPath('code', 602);
    Http::assertSentCount($uf === 'MG' ? 1 : 2);
})->with(['MG', 'RS']);

it('lote local de vinte e quatro intenções estaduais roda cinco de cada vez e a sexta espera a vez sem erro', function (string $uf) {
    admitirIntegradorEstadualNoTeste($uf);
    if (in_array($uf, ['GO', 'BA', 'MT'], true)) {
        origemCincoUfsLocal($uf);
    } else {
        origemEstadualLocal($uf);
    }
    config()->set('api.em_voo.por_conta', 5);
    config()->set('api.em_voo.global', 15);
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $payload = ['cpf_cnpj' => '63112970000107', 'uf' => $uf, 'documento_oficial' => true];
    $orc = $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $payload)->assertOk();
    $preco = (float) $orc->json('data.0.preco.total');
    $protocolos = [];
    for ($onda = 0; $onda < 4; $onda++) {
        $ondaIds = [];
        for ($i = 0; $i < 5; $i++) {
            Auth::forgetGuards();
            $r = $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
                ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202);
            $ondaIds[] = (int) $r->json('data.0.protocolo');
        }
        // 🔴 A sexta não é recusada desde 07/12/2026: é aceita, cobrada e espera a vez da conta.
        Auth::forgetGuards();
        $antesSexta = app(SaldoService::class)->getBalance($owner->fresh());
        $sexta = (int) $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/v1/consultas/cnd-estadual', $payload)->assertStatus(202)
            ->assertJsonPath('header.billable', true)->json('data.0.protocolo');
        expect(round($antesSexta - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe($preco);
        $enviadasAntes = count(Http::recorded());
        // Só o job, sem fechar o lote (em produção quem fecha é o batch, quando o job TERMINA).
        executarJobEstadualApi($sexta, fechar: false);
        // Sem vez ainda: o job volta à fila sem chamar a origem.
        expect(count(Http::recorded()))->toBe($enviadasAntes);
        foreach ($ondaIds as $id) {
            executarJobEstadualApi($id);
            Auth::forgetGuards();
            $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200);
            $this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->assertDownload();
        }
        // Abriu a vaga: a sexta roda e entrega no mesmo protocolo.
        executarJobEstadualApi($sexta);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/v1/consultas/'.$sexta)->assertOk()->assertJsonPath('code', 200);
        $protocolos = [...$protocolos, ...$ondaIds, $sexta];
        // Avança relógio virtual: polling/download também gastam o balde de requisições.
        $this->travel(61)->seconds();
    }
    expect(array_unique($protocolos))->toHaveCount(24)
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(24)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe(round(24 * $preco, 2));
    Http::assertSentCount(24 * match ($uf) {
        'GO', 'MT' => 2,
        'BA' => 3,
        default => 1,
    });
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples'));
    $this->travelBack();
})->with(['AP', 'PB', 'GO', 'BA', 'MT']);

it('integrador recebe pressão de sessenta requisições por token sem emitir ou cobrar', function () {
    admitirIntegradorEstadualNoTeste('PB');
    config()->set('api.rate_limit.por_minuto', 60);
    [, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'PB'];
    for ($i = 0; $i < 60; $i++) {
        $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk();
    }
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)
        ->assertStatus(429)->assertHeader('Retry-After')->assertJsonPath('header.billable', false);
    $this->travel(61)->seconds();
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk();
    $this->travelBack();
    expect(ConsultaLote::count())->toBe(0);
    Http::assertNothingSent();
});

it('MS recupera download no mesmo protocolo arquiva original e preserva ledger sem reemitir', function () {
    admitirIntegradorEstadualNoTeste('MS');
    $downloads = 0;
    $pdf = origemCincoUfsLocal('MS', downloadMs: function ($req, $pdf) use (&$downloads) {
        $downloads++;

        return match ($downloads) {
            1 => Http::response('indeterminado', 503),
            2 => Http::response('', 302, ['Location' => '/pndfis/Home/Impressao']),
            default => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
        };
    });
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'MS', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 615);
    $ledgerAntes = App\Models\SaldoTransacao::count();
    $recuperacao = app(App\Services\Consultas\SefazMs\RecuperarDocumentoApi::class);
    expect(fn () => $recuperacao->execute($id, $owner->id + 999))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $recuperado = $recuperacao->execute($id, $owner->id);
    expect($recuperado['status'])->toBe('SUCESSO')->and(Storage::disk('local')->get($recuperado['arquivo']))->toBe($pdf);
    Auth::forgetGuards();
    $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.uf', 'MS')->assertJsonPath('header.price', 0.0)->assertJsonPath('header.billable', false);
    expect($this->withToken($token)->get($status->json('data.0.documento_url'))->assertOk()->streamedContent())->toBe($pdf);
    $sent = count(Http::recorded());
    expect($recuperacao->execute($id, $owner->id)['replay_local'])->toBeTrue()
        ->and(count(Http::recorded()))->toBe($sent)->and(App\Models\SaldoTransacao::count())->toBe($ledgerAntes);
    expect(Http::recorded(fn ($req) => $req->method() === 'POST' && str_contains($req->url(), '/Home/Emissao')))->toHaveCount(1)
        ->and(Http::recorded(fn ($req) => str_contains($req->url(), '/Home/Validar')))->toHaveCount(1);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->get('/v1/consultas/'.$id.'/documento')->assertNotFound();
});

it('MS recuperação sem PDF ou com identidade divergente não entrega nem reabre emissão', function (bool $trocarAlvo) {
    admitirIntegradorEstadualNoTeste('MS');
    origemCincoUfsLocal('MS', trocarAlvo: $trocarAlvo,
        downloadMs: $trocarAlvo ? null : fn () => Http::response('origem sem documento', 503));
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'MS', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $ledger = App\Models\SaldoTransacao::count();
    $saldo = app(SaldoService::class)->getBalance($owner->fresh());
    $posts = Http::recorded(fn ($req) => $req->method() === 'POST')->count();
    expect(app(App\Services\Consultas\SefazMs\RecuperarDocumentoApi::class)->execute($id, $owner->id)['status'])->toBe('SEM_DOCUMENTO')
        ->and(App\Models\SaldoTransacao::count())->toBe($ledger)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(Http::recorded(fn ($req) => $req->method() === 'POST')->count())->toBe($posts);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 615);
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertOk()
        ->assertJsonPath('code', 602)->assertJsonPath('data_count', 0)->assertJsonPath('header.billable', false);
    expect(App\Models\ConsultaResultado::where('consulta_lote_id', $id)->first()->resultado_dados['cnd_estadual']['comprovante_arquivo'] ?? null)->toBeNull();
})->with([false, true]);

it('GO BA MS MT MA atravessam API fila parser arquivo download isolamento e replay sem revenda', function (string $uf, bool $ocrNativo = false) {
    admitirIntegradorEstadualNoTeste($uf);
    $pdf = origemCincoUfsLocal($uf, ocrNativo: $ocrNativo);
    [, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => $uf, 'documento_oficial' => true];
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk()->assertJsonPath('data.0.disponivel', true);
    Http::assertNothingSent();
    $key = (string) Str::uuid();
    $aceite = $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202);
    $id = (int) $aceite->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $r = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.uf', $uf)->assertJsonPath('data.0.status', 'Negativa');
    expect($r->json('data.0.escopo'))->toBeString()->not->toBeEmpty()
        ->and($r->json('data.0.validade_calculada'))->toBeBool();
    $dl = $this->withToken($token)->get($r->json('data.0.documento_url'))->assertOk()->assertDownload();
    expect($dl->streamedContent())->toBe($pdf);
    $sent = count(Http::recorded());
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '44230464000160', 'uf' => $uf, 'documento_oficial' => true])->assertStatus(422);
    executarJobEstadualApi($id);
    expect(count(Http::recorded()))->toBe($sent);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id)->assertNotFound();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id.'/documento')->assertNotFound();
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'infosimples') || str_contains($r->url(), '2captcha'));
    if ($ocrNativo) {
        expect(Http::recorded(fn ($r) => str_contains($r->url(), 'capsolver.test/createTask')))->toHaveCount(1);
    }
})->with([['GO'], ['BA'], ['MS'], ['MT'], ['MA'], ['DF'], 'MA CapSolver nativo' => ['MA', true]]);

it('GO BA MS MT MA recusam PDF de outro alvo ou falha e não repetem job', function (string $uf, bool $falhar) {
    admitirIntegradorEstadualNoTeste($uf);
    origemCincoUfsLocal($uf, trocarAlvo: true, falhar: $falhar);
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => $uf, 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $n = count(Http::recorded());
    executarJobEstadualApi($id);
    expect(count(Http::recorded()))->toBe($n)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo)
        ->and(App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertOk()->assertJsonPath('code', 602);
})->with(['GO', 'BA', 'MS', 'MT', 'MA'])->with([false, true]);

it('conferência das cinco UFs exige órgão e documento vinculados ao original', function (string $uf) {
    $texto = file_get_contents(base_path('tests/Fixtures/Sefaz'.ucfirst(strtolower($uf)).'/negativa-real.txt'));
    $classe = App\Services\Consultas\Pdf\DocumentoEstadualApi::class;
    expect($classe::conferirTexto($uf, $texto, '63112970000107')['identidade_pdf_conferida'])->toBeTrue()
        ->and($classe::conferirTexto($uf, $texto, '44230464000160'))->toBeNull()
        ->and($classe::conferirTexto($uf === 'BA' ? 'MT' : 'BA', $texto, '63112970000107'))->toBeNull();
    $r = $classe::conferir($uf, '<html>63112970000107</html>', '63112970000107', ['situacao' => 'NEGATIVA'], 200);
    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
})->with(['GO', 'BA', 'MS', 'MT', 'MA']);

it('MT API não repete POST interceptado pelo gate', function () {
    Http::fake(['www.sefaz.mt.gov.br/cnd/certidao/servlet/ServletRotdAberto*' => fn ($r) => Http::response(
        file_get_contents(base_path('tests/Fixtures/SefazMt/'.($r->method() === 'GET' ? 'formulario.html' : 'gate-interstitial.html'))))]);
    $r = app(App\Services\Consultas\Providers\SefazMtCndProvider::class)->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe('retry');
    expect(collect(Http::recorded())->filter(fn ($p) => $p[0]->method() === 'POST'))->toHaveCount(1);
    Http::assertSentCount(2);
});

it('MS MA API limita a uma leitura manual ou OCR por intenção mesmo quando não resolvido', function (string $uf) {
    origemCincoUfsLocal($uf);
    $ocr = Mockery::mock(App\Services\Captcha\TwoCaptcha::class);
    $ocr->shouldReceive('configurado')->andReturn(true);
    $ocr->shouldReceive('resolverImagem')->once()->andReturnNull();
    $provider = $uf === 'MS' ? new App\Services\Consultas\Providers\SefazMsPndfisProvider($ocr) : new App\Services\Consultas\Providers\SefazMaCndProvider($ocr);
    $r = $provider->consultar('', ['documento' => '63112970000107', 'somente_um_ato' => true]);
    expect($r->status)->toBe('retry');
})->with(['MS', 'MA']);

function origemAmLocal(string $cenario = 'sucesso'): array
{
    $pdf = pdfEstadualCincoUfs('AM');
    $texto = file_get_contents(base_path('tests/Fixtures/SefazAm/negativa-real.txt'));
    $html = mb_convert_encoding('<html><body><pre>'.$texto.'</pre></body></html>', 'ISO-8859-1', 'UTF-8');
    $envelope = ['estado' => 'SUCESSO', 'posts' => 1, 'formato_original' => 'HTML',
        'html_content_type' => 'text/html;charset=ISO-8859-1', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    if ($cenario === 'identidade') {
        $envelope['html_base64'] = base64_encode(str_replace('63.112.970/0001-07', '44.230.464/0001-60', $html));
    }
    if ($cenario === 'hash') {
        $envelope['sha256'] = str_repeat('0', 64);
    }
    if ($cenario === 'falha') {
        $envelope = ['estado' => 'FALHA', 'codigo' => 'ATO_AM_A_CONFERIR_SEM_REPETICAO'];
    }
    config()->set('rpa.sefaz_am.base_url', 'http://rpa-am.test');
    Http::preventStrayRequests();
    Http::fake(['rpa-am.test/sefaz-am/certidao' => Http::response($envelope)]);

    return [$html, $pdf, $envelope];
}

it('AM atravessa API comum fila arquivo privado download HTML original e impressão PDF sem duplicar', function () {
    admitirIntegradorEstadualNoTeste('AM');
    [$html, $pdf] = origemAmLocal();
    [$owner, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'AM', 'documento_oficial' => true];
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk()->assertJsonPath('data.0.disponivel', true);
    Http::assertNothingSent();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.uf', 'AM')->assertJsonPath('data.0.status', 'Negativa')
        ->assertJsonPath('data.0.documento_formato_original', 'html')->assertJsonPath('data.0.documento_pdf_tipo', 'impressao_derivada');
    expect($status->json('data.0.documento_original_url'))->toEndWith('?formato=original')
        ->and($status->getContent())->not->toContain('comprovantes/');
    $dl = $this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->assertDownload()
        ->assertHeader('X-Documento-Versao', 'impressao-derivada');
    expect($dl->streamedContent())->toBe($pdf);
    $original = $this->withToken($token)->get('/v1/consultas/'.$id.'/documento?formato=original')->assertOk()->assertDownload()
        ->assertHeader('X-Documento-Versao', 'original-html');
    expect($original->streamedContent())->toBe($html);
    $sent = count(Http::recorded());
    $ledger = App\Models\SaldoTransacao::count();
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
    executarJobEstadualApi($id);
    expect(count(Http::recorded()))->toBe($sent)->and(App\Models\SaldoTransacao::count())->toBe($ledger);
    Http::assertSent(fn ($r) => $r['responsavel_id'] === (string) $owner->id && Str::isUuid($r['pedido_id']));
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    foreach (['', '/documento', '/documento?formato=original'] as $rota) {
        $this->withToken($outro)->getJson('/v1/consultas/'.$id.$rota)->assertNotFound();
    }
    Http::assertSentCount(1);
});

it('AM falha identidade e hash não entregam arquivos nem repetem o pedido', function (string $cenario) {
    admitirIntegradorEstadualNoTeste('AM');
    origemAmLocal($cenario);
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'AM', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertJsonPath('code', 602);
    expect(Storage::disk('local')->allFiles('comprovantes/'.$owner->id))->toBe([]);
    executarJobEstadualApi($id);
    Http::assertSentCount(1);
})->with(['falha', 'identidade', 'hash']);

it('AM reconcilia somente arquivos do mesmo pedido sem POST emissor ou novo lançamento', function () {
    admitirIntegradorEstadualNoTeste('AM');
    origemAmLocal('falha');
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'AM', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $ledger = App\Models\SaldoTransacao::count();
    $saldo = app(SaldoService::class)->getBalance($owner->fresh());
    [$html, $pdf, $envelope] = origemAmLocal();
    Http::fake(['rpa-am.test/sefaz-am/recuperar' => Http::response($envelope)]);
    $acao = app(App\Services\Consultas\SefazAm\RecuperarDocumentoApi::class);
    expect($acao->execute($id, $owner->id)['status'])->toBe('SUCESSO');
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 200);
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->streamedContent())->toBe($pdf);
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento?formato=original')->streamedContent())->toBe($html);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recuperar') && $r['responsavel_id'] === (string) $owner->id);
    expect($acao->execute($id, $owner->id)['replay_local'])->toBeTrue()
        ->and($acao->execute($id, $owner->id + 1)['status'])->toBe('SEM_DOCUMENTO')
        ->and(App\Models\SaldoTransacao::count())->toBe($ledger)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
    Http::assertSentCount(1);
});

function origemCeLocal(string $cenario = 'sucesso'): array
{
    $html = file_get_contents(base_path('tests/Fixtures/SefazCe/negativa-original.html'));
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazCe/impressao-derivada.pdf'));
    if ($cenario === 'identidade') {
        $html = str_replace('63112970000107', '44230464000160', $html);
    }
    $envelope = ['estado' => 'SUCESSO', 'posts' => 1, 'formato_original' => 'HTML',
        'html_content_type' => 'text/html;charset=UTF-8', 'pdf_tipo' => 'IMPRESSAO_DERIVADA',
        'html_base64' => base64_encode($html), 'html_sha256' => hash('sha256', $html),
        'pdf_base64' => base64_encode($pdf), 'sha256' => $cenario === 'hash' ? str_repeat('0', 64) : hash('sha256', $pdf)];
    if ($cenario === 'falha') {
        $envelope = ['estado' => 'FALHA', 'codigo' => 'ATO_CE_A_CONFERIR_SEM_REPETICAO'];
    }
    config()->set('rpa.sefaz_ce.base_url', 'http://rpa-ce.test');
    Http::preventStrayRequests();
    Http::fake(['rpa-ce.test/sefaz-ce/certidao' => Http::response($envelope)]);

    return [$html, $pdf, $envelope];
}

it('CE atravessa API comum fila arquivo privado download HTML original e impressão PDF sem duplicar', function () {
    admitirIntegradorEstadualNoTeste('CE');
    [$html, $pdf] = origemCeLocal();
    [$owner, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'CE', 'documento_oficial' => true];
    $this->withToken($token)->postJson('/v1/orcamento/cnd-estadual', $body)->assertOk()->assertJsonPath('data.0.disponivel', true);
    Http::assertNothingSent();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $status = $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.uf', 'CE')->assertJsonPath('data.0.status', 'Negativa')
        ->assertJsonPath('data.0.documento_formato_original', 'html')->assertJsonPath('data.0.documento_pdf_tipo', 'impressao_derivada');
    expect($status->json('data.0.documento_original_url'))->toEndWith('?formato=original')
        ->and($status->getContent())->not->toContain('comprovantes/');
    $dl = $this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->assertDownload()
        ->assertHeader('X-Documento-Versao', 'impressao-derivada');
    expect($dl->streamedContent())->toBe($pdf);
    $original = $this->withToken($token)->get('/v1/consultas/'.$id.'/documento?formato=original')->assertOk()->assertDownload()
        ->assertHeader('X-Documento-Versao', 'original-html');
    expect($original->streamedContent())->toBe($html);
    $sent = count(Http::recorded());
    $ledger = App\Models\SaldoTransacao::count();
    $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202)->assertJsonPath('data.0.protocolo', (string) $id);
    executarJobEstadualApi($id);
    expect(count(Http::recorded()))->toBe($sent)->and(App\Models\SaldoTransacao::count())->toBe($ledger);
    Http::assertSent(fn ($r) => $r['responsavel_id'] === (string) $owner->id && Str::isUuid($r['pedido_id']));
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    foreach (['', '/documento', '/documento?formato=original'] as $rota) {
        $this->withToken($outro)->getJson('/v1/consultas/'.$id.$rota)->assertNotFound();
    }
    Http::assertSentCount(1);
});

it('CE falha identidade e hash não entregam arquivos nem repetem o pedido', function (string $cenario) {
    admitirIntegradorEstadualNoTeste('CE');
    origemCeLocal($cenario);
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'CE', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id.'/documento')->assertJsonPath('code', 602);
    expect(Storage::disk('local')->allFiles('comprovantes/'.$owner->id))->toBe([]);
    executarJobEstadualApi($id);
    Http::assertSentCount(1);
})->with(['falha', 'identidade', 'hash']);

it('CE reconcilia somente arquivos do mesmo pedido sem POST emissor ou novo lançamento', function () {
    admitirIntegradorEstadualNoTeste('CE');
    origemCeLocal('falha');
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'CE', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $ledger = App\Models\SaldoTransacao::count();
    $saldo = app(SaldoService::class)->getBalance($owner->fresh());
    [$html, $pdf, $envelope] = origemCeLocal();
    Http::fake(['rpa-ce.test/sefaz-ce/recuperar' => Http::response($envelope)]);
    $acao = app(App\Services\Consultas\SefazCe\RecuperarDocumentoApi::class);
    expect($acao->execute($id, $owner->id)['status'])->toBe('SUCESSO');
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 200);
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->streamedContent())->toBe($pdf);
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento?formato=original')->streamedContent())->toBe($html);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recuperar') && $r['responsavel_id'] === (string) $owner->id);
    expect($acao->execute($id, $owner->id)['replay_local'])->toBeTrue()
        ->and($acao->execute($id, $owner->id + 1)['status'])->toBe('SEM_DOCUMENTO')
        ->and(App\Models\SaldoTransacao::count())->toBe($ledger)
        ->and(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
    Http::assertSentCount(1);
});

function origemAlLocal(string $cenario = 'sucesso'): array
{
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazAl/negativa-original.pdf'));
    $envelope = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    if ($cenario === 'falha') {
        $envelope = ['estado' => 'FALHA', 'codigo' => 'AL_EMISSAO_INTEGRADA_EM_MANUTENCAO_OU_ARQUIVO_AUSENTE'];
    }
    config()->set('rpa.sefaz_al.base_url', 'http://rpa-al.test');
    Http::preventStrayRequests();
    Http::fake(['rpa-al.test/sefaz-al/certidao' => Http::response($envelope)]);

    return [$pdf, $envelope];
}

it('AL entrega original por API comum e isola arquivo replay e intenção, transporte local', function () {
    admitirIntegradorEstadualNoTeste('AL');
    [$pdf] = origemAlLocal();
    [$owner, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'AL', 'documento_oficial' => true];
    $key = (string) Str::uuid();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 200)->assertJsonPath('data.0.uf', 'AL')->assertJsonPath('data.0.certidao_codigo', '56AC-A0C2-B761-49C4');
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->streamedContent())->toBe($pdf);
    $n = App\Models\SaldoTransacao::count();
    $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertJsonPath('data.0.protocolo', (string) $id);
    executarJobEstadualApi($id);
    expect(App\Models\SaldoTransacao::count())->toBe($n);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id.'/documento')->assertNotFound();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['responsavel_id'] === (string) $owner->id && Str::isUuid($r['pedido_id']));
});

it('AL recuperação de falha transporta apenas arquivo da mesma intenção sem nova emissão ou débito', function () {
    admitirIntegradorEstadualNoTeste('AL');
    origemAlLocal('falha');
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'AL', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $n = App\Models\SaldoTransacao::count();
    [$pdf, $envelope] = origemAlLocal();
    Http::fake(['rpa-al.test/sefaz-al/recuperar' => Http::response($envelope)]);
    $acao = app(App\Services\Consultas\SefazAl\RecuperarDocumentoApi::class);
    expect($acao->execute($id, $owner->id)['status'])->toBe('SUCESSO');
    Auth::forgetGuards();
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->streamedContent())->toBe($pdf);
    expect($acao->execute($id, $owner->id)['replay_local'])->toBeTrue()->and($acao->execute($id, $owner->id + 1)['status'])->toBe('SEM_DOCUMENTO')->and(App\Models\SaldoTransacao::count())->toBe($n);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recuperar'));
});

function origemScLocal(string $cenario = 'sucesso'): array
{
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSc/negativa-original.pdf'));
    $envelope = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    if ($cenario === 'falha') {
        $envelope = ['estado' => 'FSCHA', 'codigo' => 'SC_EMISSAO_INTEGRADA_EM_MANUTENCAO_OU_ARQUIVO_AUSENTE'];
    }
    config()->set('rpa.sefaz_sc.base_url', 'http://rpa-sc.test');
    Http::preventStrayRequests();
    Http::fake(['rpa-sc.test/sefaz-sc/certidao' => Http::response($envelope)]);

    return [$pdf, $envelope];
}

it('SC entrega original por API comum e isola arquivo replay e intenção, transporte local', function () {
    admitirIntegradorEstadualNoTeste('SC');
    [$pdf] = origemScLocal();
    [$owner, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'SC', 'documento_oficial' => true];
    $key = (string) Str::uuid();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 200)->assertJsonPath('data.0.uf', 'SC')->assertJsonPath('data.0.certidao_codigo', '260140514066776');
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->streamedContent())->toBe($pdf);
    $n = App\Models\SaldoTransacao::count();
    $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertJsonPath('data.0.protocolo', (string) $id);
    executarJobEstadualApi($id);
    expect(App\Models\SaldoTransacao::count())->toBe($n);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id.'/documento')->assertNotFound();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['responsavel_id'] === (string) $owner->id && Str::isUuid($r['pedido_id']));
});

it('SC recuperação de falha transporta apenas arquivo da mesma intenção sem nova emissão ou débito', function () {
    admitirIntegradorEstadualNoTeste('SC');
    origemScLocal('falha');
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'SC', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $n = App\Models\SaldoTransacao::count();
    [$pdf, $envelope] = origemScLocal();
    Http::fake(['rpa-sc.test/sefaz-sc/recuperar' => Http::response($envelope)]);
    $acao = app(App\Services\Consultas\SefazSc\RecuperarDocumentoApi::class);
    expect($acao->execute($id, $owner->id)['status'])->toBe('SUCESSO');
    Auth::forgetGuards();
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->streamedContent())->toBe($pdf);
    expect($acao->execute($id, $owner->id)['replay_local'])->toBeTrue()->and($acao->execute($id, $owner->id + 1)['status'])->toBe('SEM_DOCUMENTO')->and(App\Models\SaldoTransacao::count())->toBe($n);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recuperar'));
});

function origemRrLocal(string $cenario = 'sucesso'): array
{
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazRr/negativa-original.pdf'));
    $envelope = ['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
    if ($cenario === 'falha') {
        $envelope = ['estado' => 'FALHA', 'codigo' => 'RR_EMISSAO_INTEGRADA_EM_MANUTENCAO_OU_ARQUIVO_AUSENTE'];
    }
    config()->set('rpa.sefaz_rr.base_url', 'http://rpa-rr.test');
    Http::preventStrayRequests();
    Http::fake(['rpa-rr.test/sefaz-rr/certidao' => Http::response($envelope)]);

    return [$pdf, $envelope];
}

it('RR entrega original por API comum e isola arquivo replay e intenção, transporte local', function () {
    admitirIntegradorEstadualNoTeste('RR');
    [$pdf] = origemRrLocal();
    [$owner, $token] = contaApiEstadual(false);
    $body = ['cpf_cnpj' => '63112970000107', 'uf' => 'RR', 'documento_oficial' => true];
    $key = (string) Str::uuid();
    $r = $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();
    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertJsonPath('code', 200)->assertJsonPath('data.0.uf', 'RR')->assertJsonPath('data.0.certidao_codigo', '0170E6');
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->streamedContent())->toBe($pdf);
    $n = App\Models\SaldoTransacao::count();
    $this->withToken($token)->withHeader('Idempotency-Key', $key)->postJson('/v1/consultas/cnd-estadual', $body)->assertJsonPath('data.0.protocolo', (string) $id);
    executarJobEstadualApi($id);
    expect(App\Models\SaldoTransacao::count())->toBe($n);
    [, $outro] = contaApiEstadual(false);
    Auth::forgetGuards();
    $this->withToken($outro)->getJson('/v1/consultas/'.$id.'/documento')->assertNotFound();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['responsavel_id'] === (string) $owner->id && Str::isUuid($r['pedido_id']));
});

it('RR recuperação de falha transporta apenas arquivo da mesma intenção sem nova emissão ou débito', function () {
    admitirIntegradorEstadualNoTeste('RR');
    origemRrLocal('falha');
    [$owner, $token] = contaApiEstadual(false);
    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', ['cpf_cnpj' => '63112970000107', 'uf' => 'RR', 'documento_oficial' => true])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    executarJobEstadualApi($id);
    $n = App\Models\SaldoTransacao::count();
    [$pdf, $envelope] = origemRrLocal();
    Http::fake(['rpa-rr.test/sefaz-rr/recuperar' => Http::response($envelope)]);
    $acao = app(App\Services\Consultas\SefazRr\RecuperarDocumentoApi::class);
    expect($acao->execute($id, $owner->id)['status'])->toBe('SUCESSO');
    Auth::forgetGuards();
    expect($this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->streamedContent())->toBe($pdf);
    expect($acao->execute($id, $owner->id)['replay_local'])->toBeTrue()->and($acao->execute($id, $owner->id + 1)['status'])->toBe('SEM_DOCUMENTO')->and(App\Models\SaldoTransacao::count())->toBe($n);
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recuperar'));
});

it('MT com Chrome recebe a intenção do job e entrega o PDF pelo caminho próprio', function () {
    admitirIntegradorEstadualNoTeste('MT');
    [$owner, $token] = contaApiEstadual(false);
    config(['rpa.sefaz_mt.base_url' => 'http://rpa-cjf:3031']);
    $pdf = pdfEstadualCincoUfs('MT');
    Http::fake(['http://rpa-cjf:3031/sefaz-mt/certidao' => Http::response([
        'estado' => 'SUCESSO', 'posts' => 1, 'formato_original' => 'PDF', 'pdf_tipo' => 'ORIGINAL',
        'documento_origem' => '63112970000107', 'certidao_numero' => '0065617687',
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf),
    ])]);

    $resposta = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual', [
        'cpf_cnpj' => '63112970000107', 'uf' => 'MT', 'documento_oficial' => true,
    ])->assertStatus(202);
    $id = (int) $resposta->json('data.0.protocolo');
    executarJobEstadualApi($id);
    Auth::forgetGuards();

    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()
        ->assertJsonPath('data.0.status', 'Negativa')->assertJsonPath('data.0.uf', 'MT');
    $arquivo = $this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->assertDownload();
    expect($arquivo->streamedContent())->toBe($pdf);

    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => $req->url() === 'http://rpa-cjf:3031/sefaz-mt/certidao'
        && $req['responsavel_id'] === (string) $owner->id
        && Illuminate\Support\Str::isUuid($req['pedido_id']));
});

it('PE percorre a API e o download com PDF da CRF ou estorna se o gate fechar antes do job', function (bool $fecharGate) {
    admitirIntegradorEstadualNoTeste('PE');
    config(['rpa.sefaz_pe.base_url' => 'http://rpa-pe.test:3033', 'consultas.infosimples_ativo' => true,
        'consultas.infosimples_token' => 'somente-teste']);
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $dompdf = new \Dompdf\Dompdf;
    $dompdf->loadHtml('<meta charset="utf-8"><pre>CERTIDÃO DE REGULARIDADE FISCAL
CNPJ: 63.112.970/0001-07
Número da Certidão: 2026.000000000001-20
Emitida em 15/12/2026
Válida até 15/03/2027
Situação regular perante a Fazenda Pública Estadual.</pre>');
    $dompdf->render();
    $pdf = $dompdf->output();
    Http::preventStrayRequests();
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => Http::response([
        'estado' => 'SUCESSO', 'formato_original' => 'PDF', 'pdf_tipo' => 'ORIGINAL',
        'situacao' => 'NEGATIVA', 'protocolo' => 'PE-FIXTURE-123', 'irregularidades' => [],
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf),
    ])]);

    $r = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual-pe', [
        'cpf_cnpj' => '63112970000107', 'documento_oficial' => true,
    ])->assertStatus(202);
    $id = (int) $r->json('data.0.protocolo');
    if ($fecharGate) {
        config(['advocacia.fontes_publicas_liberadas' => []]);
    }
    executarJobEstadualApi($id);
    Auth::forgetGuards();

    if ($fecharGate) {
        expect(app(SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
        Http::assertNothingSent();

        return;
    }

    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()
        ->assertJsonPath('data.0.status', 'Negativa')
        ->assertJsonPath('data.0.data_validade', '2027-03-15')
        ->assertJsonPath('data.0.escopo', 'regularidade_fiscal');
    $arquivo = $this->withToken($token)->get('/v1/consultas/'.$id.'/documento')->assertOk()->assertDownload();
    expect($arquivo->streamedContent())->toBe($pdf);
    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => $req['documento'] === '63112970000107' && Illuminate\Support\Str::isUuid($req['pedido_id']));
})->with(['PDF arquivado' => false, 'gate fecha após aceite' => true]);

it('SIDEB mantém a cobrança e publica o desfecho conferido sem PDF', function (array $desfecho, string $status) {
    admitirIntegradorEstadualNoTeste('SP');
    config(['rpa.sefaz_sp.base_url' => 'http://rpa-sp.test']);
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($desfecho + [
        'documento_base_origem' => '63112970', 'origem_respondeu' => true,
    ])]);
    [$owner, $token] = contaApiEstadual(false);
    $saldo = app(SaldoService::class)->getBalance($owner);
    $aceite = $this->withToken($token)->postJson('/v1/consultas/cnd-estadual-sp', [
        'cpf_cnpj' => '63112970000107',
    ])->assertStatus(202);
    $id = (int) $aceite->json('data.0.protocolo');
    $preco = (float) $aceite->json('header.price');
    executarJobEstadualApi($id);
    Auth::forgetGuards();

    $this->withToken($token)->getJson('/v1/consultas/'.$id)->assertOk()->assertJsonPath('code', 200)
        ->assertJsonPath('data.0.status', $status)->assertJsonPath('data.0.documento_url', null)
        ->assertJsonPath('header.billable', true);
    expect($preco)->toBeGreaterThan(0)
        ->and(round($saldo - app(SaldoService::class)->getBalance($owner->fresh()), 2))->toBe($preco);
    Http::assertSentCount(1);
})->with([
    'positiva' => [[
        'estado' => 'POSITIVA', 'certidao_emitida' => false, 'resultado_origem' => 'Positiva',
        'data_consulta_origem' => '15/12/2026 14:47:42',
    ], 'Positiva'],
    'positiva com efeito de negativa' => [[
        'estado' => 'POSITIVA_COM_EFEITO_NEGATIVA', 'certidao_emitida' => true,
        'resultado_origem' => 'PositivaComEfeitoNegativo', 'data_emissao_origem' => '15/12/2026 14:47:42',
    ], 'Positiva com efeito de negativa'],
]);
