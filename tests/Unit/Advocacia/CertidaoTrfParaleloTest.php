<?php

use App\Services\Consultas\Cjf\AnteciparCertidoesCjf;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfEleitoralFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;
use App\Services\Consultas\Providers\RpaCjfProvider;
use App\Services\Rpa\RpaClient;

/**
 * Certidões do CJF do mesmo alvo pedidas JUNTAS, em paralelo (2026-09-28): 3 tipos em ~14 s contra
 * ~35 s em sequência. O laço do job não muda — o que se prova aqui é que cada fonte recebe a
 * resposta certa, uma vez só, e que qualquer falha cai no caminho antigo, uma a uma.
 */
function rpaCjfLote(array $resultados = [], bool $explode = false): RpaClient
{
    return new class($resultados, $explode) extends RpaClient
    {
        public array $lotes = [];

        public array $unitarias = [];

        public function __construct(private array $resultados, private bool $explode) {}

        public function configurado(): bool
        {
            return true;
        }

        public function cjfCertidoes(string $documento, array $pedidos): array
        {
            if ($this->explode) {
                throw new RuntimeException('robô fora do ar');
            }
            $this->lotes[] = compact('documento', 'pedidos');

            return ['estado' => 'SUCESSO', 'resultados' => array_intersect_key($this->resultados, array_flip(array_column($pedidos, 'tipo')))];
        }

        public function cjfCertidao(string $tipo, string $documento, string $email, ?string $nomeSocial = null, array $orgaos = [], ?string $anexarA = null): array
        {
            $this->unitarias[] = compact('tipo', 'documento', 'email', 'orgaos', 'anexarA');

            return ['estado' => 'SUCESSO', 'pdf' => false, 'tipo' => $tipo, 'orgaos_pedidos' => [], 'orgaos_emitidos' => [], 'tentativas' => []];
        }
    };
}

function resultadoCjfPdf(string $tipo): array
{
    return ['estado' => 'SUCESSO', 'pdf' => true, 'tipo' => $tipo, 'arquivo' => "rpa/cjf/{$tipo}.pdf", 'texto' => "texto {$tipo}", 'orgaos_pedidos' => [], 'orgaos_emitidos' => [], 'tentativas' => []];
}

beforeEach(function () {
    RpaCjfProvider::esquecerAntecipados();
    config()->set('rpa.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf_direta', 'certidao_trf_criminal_direta', 'certidao_trf_eleitoral']);
});

afterEach(fn () => RpaCjfProvider::esquecerAntecipados());

it('provider: resposta antecipada é servida UMA vez, com o e-mail que foi à origem', function () {
    $rpa = rpaCjfLote(['CIV' => resultadoCjfPdf('CIV'), 'CRIM' => resultadoCjfPdf('CRIM')]);
    $provider = new RpaCjfProvider($rpa);

    expect($provider->antecipar('084.036.521-78', [
        ['tipo' => 'CIV', 'email' => 'certidoes-aaa@oficialdata.com.br'],
        ['tipo' => 'CRIM', 'email' => 'certidoes-bbb@oficialdata.com.br'],
    ]))->toBe(2);

    // O laço chama com um e-mail NOVO (params() gera outro) — vale o que foi ao CJF.
    $r = $provider->consultar('cjf/certidao-unificada', ['tipo' => 'CRIM', 'documento' => '08403652178', 'email' => 'certidoes-zzz@oficialdata.com.br']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['arquivo_rpa'])->toBe('rpa/cjf/CRIM.pdf')
        ->and($r->raw['email_usado'])->toBe('certidoes-bbb@oficialdata.com.br')
        ->and($rpa->unitarias)->toBe([]);

    // Consumida: a 2ª chamada do mesmo tipo vai ao robô.
    $provider->consultar('cjf/certidao-unificada', ['tipo' => 'CRIM', 'documento' => '08403652178', 'email' => 'certidoes-zzz@oficialdata.com.br']);
    expect($rpa->unitarias)->toHaveCount(1);
});

it('provider: reconsulta de região nunca usa a resposta antecipada', function () {
    $rpa = rpaCjfLote(['CIV' => resultadoCjfPdf('CIV'), 'CRIM' => resultadoCjfPdf('CRIM')]);
    $provider = new RpaCjfProvider($rpa);
    $provider->antecipar('08403652178', [['tipo' => 'CIV', 'email' => 'a@x.com'], ['tipo' => 'CRIM', 'email' => 'b@x.com']]);

    $provider->consultar('cjf/certidao-unificada', ['tipo' => 'CIV', 'documento' => '08403652178', 'email' => 'c@x.com', 'orgaos' => ['TRF-4']]);

    expect($rpa->unitarias)->toHaveCount(1)
        ->and($rpa->unitarias[0]['orgaos'])->toBe(['TRF-4']);
});

it('provider: resposta antecipada velha não é servida (outro lote, mesmo documento)', function () {
    $rpa = rpaCjfLote(['CIV' => resultadoCjfPdf('CIV'), 'CRIM' => resultadoCjfPdf('CRIM')]);
    $provider = new RpaCjfProvider($rpa);
    $provider->antecipar('08403652178', [['tipo' => 'CIV', 'email' => 'a@x.com'], ['tipo' => 'CRIM', 'email' => 'b@x.com']]);

    $this->travel(11)->minutes();
    $r = $provider->consultar('cjf/certidao-unificada', ['tipo' => 'CIV', 'documento' => '08403652178', 'email' => 'c@x.com']);

    expect($rpa->unitarias)->toHaveCount(1)
        ->and($r->raw['email_usado'])->toBe('c@x.com');
});

it('antecipar: cível + criminal + eleitoral de um CPF saem num pedido só', function () {
    $rpa = rpaCjfLote(['CIV' => resultadoCjfPdf('CIV'), 'CRIM' => resultadoCjfPdf('CRIM'), 'ELE' => resultadoCjfPdf('ELE')]);
    app()->instance(RpaCjfProvider::class, new RpaCjfProvider($rpa));

    $n = app(AnteciparCertidoesCjf::class)->executar(
        [new CertidaoTrfFonte, new CertidaoTrfCriminalFonte, new CertidaoTrfEleitoralFonte],
        ['documento' => '08403652178'],
    );

    expect($n)->toBe(3)
        ->and($rpa->lotes)->toHaveCount(1)
        ->and(array_column($rpa->lotes[0]['pedidos'], 'tipo'))->toBe(['CIV', 'CRIM', 'ELE']);
});

it('antecipar: CNPJ não leva a eleitoral (o CJF recusa), e com 1 certidão só não antecipa', function () {
    $rpa = rpaCjfLote(['CIV' => resultadoCjfPdf('CIV'), 'CRIM' => resultadoCjfPdf('CRIM')]);
    app()->instance(RpaCjfProvider::class, new RpaCjfProvider($rpa));
    $antecipar = app(AnteciparCertidoesCjf::class);

    $antecipar->executar([new CertidaoTrfFonte, new CertidaoTrfCriminalFonte, new CertidaoTrfEleitoralFonte], ['documento' => '63112970000107']);
    expect(array_column($rpa->lotes[0]['pedidos'], 'tipo'))->toBe(['CIV', 'CRIM']);

    // CNPJ + só a eleitoral + cível = uma certidão aplicável → nada a juntar.
    expect($antecipar->executar([new CertidaoTrfFonte, new CertidaoTrfEleitoralFonte], ['documento' => '63112970000107']))->toBe(0)
        ->and($rpa->lotes)->toHaveCount(1);
});

it('antecipar: pula o que o retry já persistiu e o que não está liberado', function () {
    $rpa = rpaCjfLote(['CIV' => resultadoCjfPdf('CIV'), 'CRIM' => resultadoCjfPdf('CRIM')]);
    app()->instance(RpaCjfProvider::class, new RpaCjfProvider($rpa));
    $antecipar = app(AnteciparCertidoesCjf::class);

    // Cível já persistida numa tentativa anterior: sobra 1, não antecipa.
    expect($antecipar->executar([new CertidaoTrfFonte, new CertidaoTrfCriminalFonte], ['documento' => '08403652178'], ['certidao_trf_direta']))->toBe(0);

    // Fora da liberação a revenda roda — nada vai ao robô.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($antecipar->executar([new CertidaoTrfFonte, new CertidaoTrfCriminalFonte], ['documento' => '08403652178']))->toBe(0)
        ->and($rpa->lotes)->toBe([]);
});

it('antecipar: robô fora do ar não derruba o job — nada guardado, cada fonte vai sozinha', function () {
    app()->instance(RpaCjfProvider::class, new RpaCjfProvider(rpaCjfLote(explode: true)));

    expect(app(AnteciparCertidoesCjf::class)->executar(
        [new CertidaoTrfFonte, new CertidaoTrfCriminalFonte],
        ['documento' => '08403652178'],
    ))->toBe(0);
});

it('fonte: o PDF tardio casa pelo e-mail que FOI ao CJF, não pelo do último params()', function () {
    $fonte = new CertidaoTrfCivelDiretaFonte;
    $alvo = ['documento' => '08403652178'];
    $fonte->params($alvo); // gera um endereço que NÃO foi usado

    $bloco = $fonte->normalizar(['pdf' => false, 'documento' => '08403652178', 'email_usado' => 'certidoes-antecipado@oficialdata.com.br'])['certidao_trf_direta'];

    expect($fonte->correlacaoEmail($alvo, $bloco)['email_envio'])->toBe('certidoes-antecipado@oficialdata.com.br');
});

it('rede observa apenas pedidos paralelos reais e limpa a atividade ao terminar', function () {
    app()->instance(RpaCjfProvider::class, new RpaCjfProvider(rpaCjfLote(explode: true)));
    $eventos = [];
    $notificar = function (array $chaves) use (&$eventos) {
        $eventos[] = $chaves;
    };
    app(AnteciparCertidoesCjf::class)->executar(
        [new CertidaoTrfFonte, new CertidaoTrfCriminalFonte], ['documento' => '08403652178'], [], $notificar,
    );
    expect($eventos)->toBe([['certidao_trf_direta', 'certidao_trf_criminal_direta'], []]);
    $eventos = [];
    app(AnteciparCertidoesCjf::class)->executar([new CertidaoTrfFonte], ['documento' => '08403652178'], [], $notificar);
    expect($eventos)->toBe([]);
});
