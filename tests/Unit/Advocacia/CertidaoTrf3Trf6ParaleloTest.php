<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3CriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3EleitoralFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3Fonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CivelFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6EleitoralFonte;
use App\Services\Consultas\JusticaFederal\AnteciparCertidoesTrf;
use App\Services\Consultas\Providers\RpaTrf3Provider;
use App\Services\Consultas\Providers\RpaTrf6Provider;
use App\Services\Consultas\Trf6\EprocCertidaoCliente;
use App\Services\Rpa\RpaClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Certidões do TRF3 e do TRF6 do mesmo alvo pedidas JUNTAS (2026-09-29), irmãs do CJF
 * (`CertidaoTrfParaleloTest`). O laço do job não muda — o que se prova aqui é que cada fonte recebe
 * a resposta certa, uma vez só, e que qualquer falha cai no caminho antigo, uma a uma.
 */
function rpaTrfParalelo(array $trf3 = [], array $trf6 = [], bool $explodeTrf3 = false): RpaClient
{
    return new class($trf3, $trf6, $explodeTrf3) extends RpaClient
    {
        public array $lotes = [];

        public array $unitarias = [];

        public function __construct(private array $trf3, private array $trf6, private bool $explodeTrf3) {}

        public function configurado(): bool
        {
            return true;
        }

        public function trf3Certidoes(string $documento, array $tipos, string $abrangencia = 'REGIONAL'): array
        {
            if ($this->explodeTrf3) {
                throw new RuntimeException('robô fora do ar');
            }
            $this->lotes[] = ['trf3', $documento, $tipos];

            return ['estado' => 'SUCESSO', 'resultados' => array_intersect_key($this->trf3, array_flip($tipos))];
        }

        public function trf6Certidoes(string $documento, array $pedidos): array
        {
            $this->lotes[] = ['trf6', $documento, $pedidos];

            return ['estado' => 'SUCESSO', 'resultados' => array_intersect_key($this->trf6, array_flip(array_column($pedidos, 'tipo')))];
        }

        public function trf3Certidao(string $documento, string $tipo = 'CIVEL', string $abrangencia = 'REGIONAL'): array
        {
            $this->unitarias[] = ['trf3', $tipo];

            return ['estado' => 'SUCESSO', 'emitida' => false, 'motivo' => 'origem-nao-emite', 'mensagem' => 'unitária'];
        }

        public function trf6Certidao(string $documento, string $tipo, ?string $eprocArquivo = null): array
        {
            $this->unitarias[] = ['trf6', $tipo, $eprocArquivo];

            return ['estado' => 'SUCESSO', 'pje' => ['situacao' => 'consta', 'pedido_id' => 1], 'eproc' => null, 'arquivo' => null];
        }
    };
}

function eprocTrfParalelo(array $porTipo): EprocCertidaoCliente
{
    return new class($porTipo) extends EprocCertidaoCliente
    {
        public array $lotes = [];

        public array $unitarias = [];

        public function __construct(private array $porTipo) {}

        public function emitirVarios(string $documento, array $tipos): array
        {
            $this->lotes[] = $tipos;

            return array_combine($tipos, array_map(fn ($t) => $this->porTipo[$t], $tipos));
        }

        public function emitir(string $documento, string $tipo): array
        {
            $this->unitarias[] = $tipo;

            return $this->porTipo[$tipo];
        }
    };
}

function trf3Emitida(string $tipo): array
{
    return ['estado' => 'SUCESSO', 'emitida' => false, 'motivo' => 'origem-nao-emite', 'mensagem' => "lote {$tipo}"];
}

function trf6Pje(string $tipo): array
{
    return ['estado' => 'SUCESSO', 'pje' => ['situacao' => 'consta', 'pedido_id' => 7], 'eproc' => null, 'arquivo' => "rpa/trf6/{$tipo}.pdf"];
}

beforeEach(function () {
    RpaTrf3Provider::esquecerAntecipados();
    RpaTrf6Provider::esquecerAntecipados();
    config()->set('rpa.token', 'test-token');
    config()->set('rpa.trf3.base_url', 'http://rpa-cjf:3000');
    config()->set('rpa.trf6.base_url', 'http://rpa-cjf:3000');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf3_direta', 'certidao_trf3_criminal', 'certidao_trf3_eleitoral', 'certidao_trf6_civel_direta', 'certidao_trf6_criminal_direta', 'certidao_trf6_eleitoral']);
});

afterEach(function () {
    RpaTrf3Provider::esquecerAntecipados();
    RpaTrf6Provider::esquecerAntecipados();
});

// ── TRF3 ────────────────────────────────────────────────────────────────────────────────────────

it('TRF3 provider: resposta do lote é servida UMA vez; a 2ª vai ao robô sozinha', function () {
    $rpa = rpaTrfParalelo(trf3: ['CIVEL' => trf3Emitida('CIVEL'), 'CRIMINAL' => trf3Emitida('CRIMINAL')]);
    $provider = new RpaTrf3Provider($rpa);

    expect($provider->antecipar('084.036.521-78', ['CIVEL', 'CRIMINAL']))->toBe(2);

    $r = $provider->consultar('trf3/certidao', ['documento' => '08403652178', 'tipo' => 'CRIMINAL']);
    expect($r->raw['errors'][0])->toContain('evento inesperado')
        ->and($rpa->unitarias)->toBe([]);

    $provider->consultar('trf3/certidao', ['documento' => '08403652178', 'tipo' => 'CRIMINAL']);
    expect($rpa->unitarias)->toBe([['trf3', 'CRIMINAL']]);
});

it('🔴 TRF3 provider: tipo que FALHOU no lote não é guardado — vai ao robô sozinho, como antes', function () {
    $rpa = rpaTrfParalelo(trf3: [
        'CIVEL' => trf3Emitida('CIVEL'),
        'CRIMINAL' => ['estado' => 'FALHA', 'codigo' => 'FONTE_EM_MANUTENCAO', 'mensagem' => 'O TRF3 não respondeu à emissão', 'recuperavel' => true],
    ]);
    $provider = new RpaTrf3Provider($rpa);

    expect($provider->antecipar('08403652178', ['CIVEL', 'CRIMINAL']))->toBe(1);

    $provider->consultar('trf3/certidao', ['documento' => '08403652178', 'tipo' => 'CRIMINAL']);
    expect($rpa->unitarias)->toBe([['trf3', 'CRIMINAL']]);
});

it('TRF3 provider: resposta antecipada velha não é servida (outro lote, mesmo documento)', function () {
    $rpa = rpaTrfParalelo(trf3: ['CIVEL' => trf3Emitida('CIVEL'), 'CRIMINAL' => trf3Emitida('CRIMINAL')]);
    $provider = new RpaTrf3Provider($rpa);
    $provider->antecipar('08403652178', ['CIVEL', 'CRIMINAL']);

    $this->travel(11)->minutes();
    $provider->consultar('trf3/certidao', ['documento' => '08403652178', 'tipo' => 'CIVEL']);

    expect($rpa->unitarias)->toBe([['trf3', 'CIVEL']]);
});

// ── TRF6 ────────────────────────────────────────────────────────────────────────────────────────

it('TRF6 provider: eproc dos tipos em lote, PJe numa chamada só com o PDF do eproc de cada tipo', function () {
    $rpa = rpaTrfParalelo(trf6: ['civel' => trf6Pje('civel'), 'criminal' => trf6Pje('criminal')]);
    $eproc = eprocTrfParalelo([
        'civel' => ['situacao' => 'negativa', 'codigo' => 'A', 'arquivo' => 'rpa/trf6/eproc-civel.pdf'],
        'criminal' => ['situacao' => 'consta', 'codigo' => 'B'],
    ]);
    $provider = new RpaTrf6Provider($rpa, $eproc);

    expect($provider->antecipar('08403652178', ['civel', 'criminal']))->toBe(2)
        ->and($eproc->lotes)->toBe([['civel', 'criminal']])
        ->and($rpa->lotes)->toBe([['trf6', '08403652178', [
            ['tipo' => 'civel', 'eproc_arquivo' => 'rpa/trf6/eproc-civel.pdf'],
            ['tipo' => 'criminal', 'eproc_arquivo' => null],
        ]]]);

    $r = $provider->consultar('trf6/certidao', ['documento' => '08403652178', 'tipo' => 'civel']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['arquivo_rpa'])->toBe('rpa/trf6/civel.pdf')
        ->and($r->raw['data'][0]['eproc']['situacao'])->toBe('negativa')
        ->and($eproc->unitarias)->toBe([])
        ->and($rpa->unitarias)->toBe([]);
});

it('TRF6 provider: PJe que falhou no lote vai ao robô sozinho, com o eproc JÁ emitido (não repete o eproc)', function () {
    $rpa = rpaTrfParalelo(trf6: [
        'civel' => trf6Pje('civel'),
        'criminal' => ['estado' => 'FALHA', 'codigo' => 'CAPTCHA_RECUSADO', 'mensagem' => 'token recusado', 'recuperavel' => true],
    ]);
    $eproc = eprocTrfParalelo([
        'civel' => ['situacao' => 'negativa', 'codigo' => 'A', 'arquivo' => 'rpa/trf6/eproc-civel.pdf'],
        'criminal' => ['situacao' => 'negativa', 'codigo' => 'B', 'arquivo' => 'rpa/trf6/eproc-criminal.pdf'],
    ]);
    $provider = new RpaTrf6Provider($rpa, $eproc);
    $provider->antecipar('08403652178', ['civel', 'criminal']);

    $provider->consultar('trf6/certidao', ['documento' => '08403652178', 'tipo' => 'criminal']);

    expect($rpa->unitarias)->toBe([['trf6', 'criminal', 'rpa/trf6/eproc-criminal.pdf']])
        ->and($eproc->unitarias)->toBe([]);
});

it('TRF6 provider: documento recusado no eproc não vai ao PJe, nem no lote nem depois', function () {
    $rpa = rpaTrfParalelo(trf6: ['civel' => trf6Pje('civel')]);
    $recusa = ['situacao' => null, 'documento_recusado' => true, 'erro' => 'CPF inválido'];
    $provider = new RpaTrf6Provider($rpa, eprocTrfParalelo(['civel' => $recusa, 'criminal' => $recusa]));

    $provider->antecipar('08403652178', ['civel', 'criminal']);
    $r = $provider->consultar('trf6/certidao', ['documento' => '08403652178', 'tipo' => 'civel']);

    expect($r->status)->toBe('fatal')
        ->and($rpa->lotes)->toBe([])
        ->and($rpa->unitarias)->toBe([]);
});

// ── Serviço ─────────────────────────────────────────────────────────────────────────────────────

it('antecipar: CPF com os 3 tipos de cada tribunal = um pedido por tribunal', function () {
    $rpa = rpaTrfParalelo(
        trf3: ['CIVEL' => trf3Emitida('CIVEL'), 'CRIMINAL' => trf3Emitida('CRIMINAL'), 'ELEITORAL' => trf3Emitida('ELEITORAL')],
        trf6: ['civel' => trf6Pje('civel'), 'criminal' => trf6Pje('criminal'), 'eleitoral' => trf6Pje('eleitoral')],
    );
    $eproc = eprocTrfParalelo(array_fill_keys(['civel', 'criminal', 'eleitoral'], ['situacao' => 'consta', 'codigo' => 'X']));
    app()->instance(RpaTrf3Provider::class, new RpaTrf3Provider($rpa));
    app()->instance(RpaTrf6Provider::class, new RpaTrf6Provider($rpa, $eproc));

    $n = app(AnteciparCertidoesTrf::class)->executar([
        new CertidaoTrf3Fonte, new CertidaoTrf3CriminalFonte, new CertidaoTrf3EleitoralFonte,
        new CertidaoTrf6CivelFonte, new CertidaoTrf6CriminalFonte, new CertidaoTrf6EleitoralFonte,
    ], ['documento' => '08403652178', 'cpf' => '08403652178', 'tipo_pessoa' => 'PF']);

    expect($n)->toBe(6)
        ->and($rpa->lotes)->toHaveCount(2)
        ->and($rpa->lotes[0])->toBe(['trf3', '08403652178', ['CIVEL', 'CRIMINAL', 'ELEITORAL']])
        ->and(array_column($rpa->lotes[1][2], 'tipo'))->toBe(['civel', 'criminal', 'eleitoral']);
});

it('antecipar: CNPJ não leva as eleitorais, e 1 certidão só de um tribunal não antecipa', function () {
    $rpa = rpaTrfParalelo(trf3: ['CIVEL' => trf3Emitida('CIVEL'), 'CRIMINAL' => trf3Emitida('CRIMINAL')]);
    app()->instance(RpaTrf3Provider::class, new RpaTrf3Provider($rpa));
    app()->instance(RpaTrf6Provider::class, new RpaTrf6Provider($rpa, eprocTrfParalelo([])));
    $alvo = ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'tipo_pessoa' => 'PJ'];

    app(AnteciparCertidoesTrf::class)->executar([
        new CertidaoTrf3Fonte, new CertidaoTrf3CriminalFonte, new CertidaoTrf3EleitoralFonte,
        new CertidaoTrf6CivelFonte, new CertidaoTrf6EleitoralFonte,
    ], $alvo);

    expect($rpa->lotes)->toBe([['trf3', '63112970000107', ['CIVEL', 'CRIMINAL']]]);
});

it('antecipar: pula o que o retry já persistiu e o que não está liberado', function () {
    $rpa = rpaTrfParalelo(trf3: ['CIVEL' => trf3Emitida('CIVEL'), 'CRIMINAL' => trf3Emitida('CRIMINAL')]);
    app()->instance(RpaTrf3Provider::class, new RpaTrf3Provider($rpa));
    $antecipar = app(AnteciparCertidoesTrf::class);
    $alvo = ['documento' => '08403652178', 'cpf' => '08403652178', 'tipo_pessoa' => 'PF'];

    expect($antecipar->executar([new CertidaoTrf3Fonte, new CertidaoTrf3CriminalFonte], $alvo, ['certidao_trf3_direta']))->toBe(0);

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($antecipar->executar([new CertidaoTrf3Fonte, new CertidaoTrf3CriminalFonte], $alvo))->toBe(0)
        ->and($rpa->lotes)->toBe([]);
});

it('antecipar: TRF3 fora do ar não tira do TRF6 o pedido conjunto, nem derruba o job', function () {
    $rpa = rpaTrfParalelo(trf6: ['civel' => trf6Pje('civel'), 'criminal' => trf6Pje('criminal')], explodeTrf3: true);
    app()->instance(RpaTrf3Provider::class, new RpaTrf3Provider($rpa));
    app()->instance(RpaTrf6Provider::class, new RpaTrf6Provider($rpa, eprocTrfParalelo(array_fill_keys(['civel', 'criminal'], ['situacao' => 'consta', 'codigo' => 'X']))));

    $eventos = [];
    $notificar = function (array $chaves) use (&$eventos) {
        $eventos[] = $chaves;
    };
    $n = app(AnteciparCertidoesTrf::class)->executar([
        new CertidaoTrf3Fonte, new CertidaoTrf3CriminalFonte, new CertidaoTrf6CivelFonte, new CertidaoTrf6CriminalFonte,
    ], ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'tipo_pessoa' => 'PJ'], [], $notificar);

    expect($n)->toBe(2)
        ->and(array_column($rpa->lotes, 0))->toBe(['trf6'])
        ->and($eventos)->toBe([['certidao_trf3_direta', 'certidao_trf3_criminal'], [], ['certidao_trf6_civel_direta', 'certidao_trf6_criminal_direta'], []]);
});

// ── eproc em lote ───────────────────────────────────────────────────────────────────────────────

it('eproc em lote: cada tipo na própria sessão; negativa baixa o PDF, análise é CONSTA', function () {
    $pagina = fn (string $componente, array $props) => '<div id="app" data-page="'
        .htmlspecialchars(json_encode(['component' => $componente, 'props' => $props, 'url' => '/', 'version' => 'cecca587']), ENT_QUOTES)
        .'"></div>';
    Http::fake(['certidao.trf6.jus.br/*' => function (Request $req) use ($pagina) {
        $url = $req->url();

        return match (true) {
            str_contains($url, '/captcha/api/default') => Http::response(['key' => password_hash('17', PASSWORD_BCRYPT, ['cost' => 4])]),
            str_contains($url, '/certidao/download/NEG') => Http::response("%PDF-1.7\n% eproc\n"),
            str_contains($url, '/certidao/NEG') => Http::response($pagina('Certidao/Negativa', ['certidao' => ['codigo' => 'NEG']])),
            str_contains($url, '/certidao/CON') => Http::response('', 302, ['Location' => 'https://certidao.trf6.jus.br/analise/CON']),
            str_contains($url, '/analise/CON') => Http::response($pagina('Analise/FormularioPJ', ['codigo' => 'CON'])),
            $req->method() === 'POST' => Http::response('', 302, ['Location' => 'https://certidao.trf6.jus.br/certidao/'.($req['tipoCertidao'] === 'civel' ? 'NEG' : 'CON')]),
            default => Http::response($pagina('Consulta/Index', ['errors' => []])),
        };
    }]);

    $r = (new EprocCertidaoCliente)->emitirVarios('63112970000107', ['civel', 'criminal', 'fiscal']);

    expect(array_keys($r))->toBe(['civel', 'criminal', 'fiscal'])
        ->and($r['civel']['situacao'])->toBe('negativa')
        ->and($r['civel']['arquivo'])->toStartWith('rpa/trf6/trf6-eproc-civel-63112970000107-')
        ->and($r['criminal'])->toBe(['situacao' => 'consta', 'codigo' => 'CON'])
        ->and($r['fiscal']['situacao'])->toBeNull();

    // Formulário, captcha, POST, tela e PDF (negativa) | 302 + análise (consta) — nada para o inválido.
    Http::assertSentCount(10);
    Http::assertSent(fn (Request $req) => $req->method() === 'POST' && $req['tipoCertidao'] === 'criminal' && $req['captcha'] === '17');
    @unlink(storage_path('app/'.$r['civel']['arquivo']));
});

it('eproc: vários captchas resolvidos em processos paralelos dão a mesma resposta que em série', function () {
    $chaves = ['civel' => password_hash('24', PASSWORD_BCRYPT, ['cost' => 4]), 'criminal' => password_hash('31', PASSWORD_BCRYPT, ['cost' => 4]), 'eleitoral' => password_hash('abc', PASSWORD_BCRYPT, ['cost' => 4])];

    expect(EprocCertidaoCliente::resolverCaptchas($chaves))->toBe(['civel' => 24, 'criminal' => 31, 'eleitoral' => null])
        ->and(EprocCertidaoCliente::resolverCaptchas(['civel' => $chaves['civel']]))->toBe(['civel' => 24]);
});
