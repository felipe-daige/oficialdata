<?php

use App\Models\ConsultaResultado;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\QuodRestritivoAcoesFonte;
use App\Services\Consultas\Providers\SollosProvider;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const QUOD_RESPOSTA = 'resultados.quodVerifiqPJ.VerifiQPJResponseEx.Response';
const QUOD_NEGATIVAS = QUOD_RESPOSTA.'.Records.QdpjVerifiQPJOutput.0.Restrictive.Negative';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->raw = json_decode(file_get_contents(base_path('tests/Fixtures/sollos/quod-restritivo-acoes-pj.json')), true, flags: JSON_THROW_ON_ERROR);
    $this->fonte = new QuodRestritivoAcoesFonte;
});

it('registra a fonte interna com gate de depósito e sem venda avulsa', function () {
    // tests/Pest.php mexe nas listas no beforeEach: aqui vale a config versionada.
    $versionada = require config_path('advocacia.php');

    expect(app(FonteRegistry::class)->get($this->fonte->chave()))->toBeInstanceOf(QuodRestritivoAcoesFonte::class)
        ->and($this->fonte->custoCreditos())->toBe(0.89)
        ->and($versionada['fontes_exigem_deposito'])->toContain('quod_restritivo_acoes')
        // Liberada só para o `pronta()` responder dentro do KYC.
        ->and($versionada['fontes_publicas_liberadas'])->toContain('quod_restritivo_acoes');

    // Sem card: fora de todo grupo do catálogo e do metadado de card, e nunca selecionável, nem no ar.
    config([
        'consultas.sollos_ativo' => true,
        'consultas.providers.sollos.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => $versionada['fontes_publicas_liberadas'],
    ]);
    expect($this->fonte->pronta())->toBeTrue();
    foreach ($versionada['grupos'] as $nome => $grupo) {
        expect((array) ($grupo['fontes'] ?? []))->not->toContain('quod_restritivo_acoes', "grupo {$nome}");
    }
    expect($versionada['catalogo_fontes'])->not->toHaveKey('quod_restritivo_acoes')
        ->and(app(CatalogoFontesAvulsas::class)->chavesDisponiveis())->not->toContain('quod_restritivo_acoes')
        ->and(app(CatalogoFontesAvulsas::class)->chavesDisponiveis('PJ'))->not->toContain('quod_restritivo_acoes');
});

it('usa o id, o documento e o custo do tipo de pessoa', function ($tipo, $doc, $campo, $id, $custo) {
    config(['consultas.providers.sollos.token' => 'teste', 'consultas.providers.sollos.base_url' => 'https://sollos.test']);
    Http::fake(['sollos.test/*' => Http::response(['success' => true, 'resultados' => []])]);
    $alvo = ['tipo_pessoa' => $tipo, 'documento' => $doc];
    $resp = (new SollosProvider)->consultar($this->fonte->slugPara($alvo), $this->fonte->params($alvo));

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && $r->url() === "https://sollos.test/consultas/executar/{$id}"
        && $r->data() === [$campo => $doc]);
    expect($resp->price)->toBe($custo);
})->with([['PF', '52998224725', 'cpf', '32', 0.69], ['PJ', '00000000000191', 'cnpj', '34', 0.89]]);

it('lê as quatro relações da #34 sem copiar o envelope privado', function () {
    $b = $this->fonte->normalizar($this->raw)['quod_restritivo_acoes'];
    expect($b['status'])->toBe('Positiva')
        ->and($b['acoes']['quantidade'])->toBe(3)
        ->and($b['acoes']['itens'][0])->toMatchArray([
            'numero' => '0000003-00.2026.8.00.0000', 'tipo' => 'ACAO MONITORIA',
            'autor' => 'AUTOR DE TESTE 0', 'vara' => '16 VARA CIVEL DE BRASILIA',
            'comarca' => 'BRASILIA', 'uf' => 'DF', 'distribuido_em' => '14/08/2026',
        ])
        ->and($b['falencias']['quantidade'])->toBe(1)
        ->and($b['falencias']['itens'][0]['situacao'])->toBe('REQUERIDA')
        ->and($b['negativacoes']['quantidade'])->toBe(2)
        ->and($b['negativacoes']['valor_total'])->toBe(13653.68)
        ->and($b['ccf']['quantidade'])->toBe(0)
        ->and(json_encode($b))->not->toContain('CpfCnpj', 'Restrictive');
});

it('conta antes de limitar, ordena pela data e preserva os totais do bureau', function () {
    $grupo = QUOD_NEGATIVAS.'.LawSuitLevelsApontamentos.LawSuitLevelsApontamento.0';
    $acoes = [];
    foreach (range(1, 970) as $i) {
        $acoes[] = ['ProcessNumber' => (string) $i, 'DateDistribution' => [
            'Year' => 2020 + intdiv($i, 336), 'Month' => 1 + intdiv($i, 28) % 12, 'Day' => 1 + $i % 28,
        ]];
    }
    data_set($this->raw, $grupo.'.CountLawsuits', '970');
    data_set($this->raw, $grupo.'.AmountLawsuitTotal', '198389329.52');
    data_set($this->raw, $grupo.'.LawSuitDetails.LawSuitDetail', $acoes);
    $neg = QUOD_NEGATIVAS.'.Apontamentos.Apontamento.0';
    data_set($this->raw, $neg.'.CountApontamento', '102');
    data_set($this->raw, $neg.'.ApontamentoDetails.ApontamentoDetail', array_fill(0, 102, ['Amount' => '2.10']));
    $b = $this->fonte->normalizar($this->raw)['quod_restritivo_acoes'];

    expect($b['acoes']['quantidade'])->toBe(970)
        ->and($b['acoes']['valor_total'])->toBe(198389329.52)
        ->and($b['acoes']['itens'])->toHaveCount(200)
        ->and($b['acoes']['itens'][0]['numero'])->toBe('970')
        ->and($b['negativacoes']['itens'])->toHaveCount(100)
        ->and($b['negativacoes']['quantidade'])->toBe(102);
});

it('exige relações explícitas para um negativo e conta cheque sem fundo sozinho', function () {
    foreach (data_get($this->raw, QUOD_NEGATIVAS) as $k => $lista) {
        data_set($this->raw, QUOD_NEGATIVAS.'.'.$k.'.'.array_key_first($lista), []);
    }
    $b = $this->fonte->normalizar($this->raw)['quod_restritivo_acoes'];
    expect($b)->toMatchArray(['status' => 'Negativa', 'nada_consta' => true]);
    data_set($this->raw, QUOD_NEGATIVAS.'.CCFApontamentos.CCFApontamento', [['CountBounceTotal' => '2']]);
    expect($this->fonte->normalizar($this->raw)['quod_restritivo_acoes']['status'])->toBe('Positiva');
});

it('não transforma erro ou relação ausente em nada consta', function ($chave, $valor) {
    data_set($this->raw, $chave, $valor);
    $b = $this->fonte->normalizar($this->raw)['quod_restritivo_acoes'];
    expect($b['status'])->toBe('INDETERMINADO')->and($b['nada_consta'] ?? false)->toBeFalse();
})->with([[QUOD_RESPOSTA.'.Header.Status', 1], [QUOD_NEGATIVAS.'.Apontamentos', null], [QUOD_RESPOSTA.'.Records', []]]);

it('lê o envelope da PF pela mesma estrutura', function () {
    $raw = json_decode(str_replace(
        ['quodVerifiqPJ', 'VerifiQPJResponseEx', 'QdpjVerifiQPJOutput'],
        ['quodVerifiqPF', 'VerifiQPFResponseEx', 'QdpfVerifiQPFOutput'],
        json_encode($this->raw),
    ), true);
    $b = $this->fonte->normalizar($raw)['quod_restritivo_acoes'];

    expect($b['status'])->toBe('Positiva')->and($b['acoes']['quantidade'])->toBe(3);
});

it('resume as quatro relações no comprovante nosso', function () {
    $b = $this->fonte->normalizar($this->raw)['quod_restritivo_acoes'];

    expect($this->fonte)->toBeInstanceOf(FonteSemComprovanteDaOrigem::class)
        ->and(array_keys($this->fonte->colunasComprovante()))->toBe(['relacao', 'ocorrencias', 'valor'])
        ->and($b['registros'])->toHaveCount(4)
        ->and($b['registros'][0])->toBe(['relacao' => 'Negativações', 'ocorrencias' => 2, 'valor' => 'R$ 13.653,68']);
});

it('mostra o resumo por relação no card do resultado', function () {
    $resultado = new ConsultaResultado(['resultado_dados' => $this->fonte->normalizar($this->raw)]);
    $bloco = collect(app(ResultadoDetalhePresenter::class)->blocos($resultado))->keyBy('chave')['quod_restritivo_acoes'];

    expect($bloco['listas'][0]['linhas'])->toHaveCount(4)
        ->and($bloco['listas'][0]['linhas'][0])->toContain('Negativações', '13.653,68')
        ->and(collect($bloco['itens'])->firstWhere('label', 'Situação informada'))->toBeNull();
});
