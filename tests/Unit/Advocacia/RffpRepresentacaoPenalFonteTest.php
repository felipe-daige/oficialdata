<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\RffpRepresentacaoPenalFonte;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Rffp\RelatorioRffp;

/** Fonte `rfb_representacao_penal` (RFFP da Receita) sobre o envelope do `RfbRffpProvider`. */
$raw = function (): array {
    $relatorio = RelatorioRffp::ler(file_get_contents(base_path('tests/Fixtures/Rffp/relatorio-raiz.txt')));

    return ['code' => 200, 'data' => $relatorio['registros'], 'data_count' => 3, 'pesquisa' => $relatorio['pesquisa'],
        'periodo' => $relatorio['periodo'], 'emitido_em' => $relatorio['emitido_em'], 'comprovante_bytes_base64' => base64_encode('%PDF-1.6')];
};

it('achado é Positiva com as representações, o período e o PDF para o comprovante', function () use ($raw) {
    $bloco = (new RffpRepresentacaoPenalFonte)->normalizar($raw())['rfb_representacao_penal'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_registros'])->toBe(3)
        ->and($bloco['registros'][0]['processo'])->toBe('10530.111111/2023-53')
        ->and($bloco['registros'][1]['responsaveis'])->toContain('CICRANA DAS GRACAS (PRESIDENTE)')
        ->and($bloco['periodo'])->toBe('14/11/2018 a 22/12/2026')
        ->and($bloco['pesquisa'])->toBe('CNPJ RAIZ: 11.222.333/xxxx-xx')
        ->and($bloco['comprovante_bytes_base64'])->toBe(base64_encode('%PDF-1.6'))
        ->and($bloco['mensagem'])->toBe('A Receita Federal encaminhou 3 representações fiscais para fins penais ao Ministério Público Federal.')
        ->and($bloco['mensagem'])->not->toContain('—');
});

it('nada consta é Negativa com a frase da Receita, e falha não vira nada consta', function () {
    $fonte = new RffpRepresentacaoPenalFonte;
    $negativa = $fonte->normalizar(['code' => 612, 'data' => []], 'nao_encontrado')['rfb_representacao_penal'];

    expect($negativa['status'])->toBe('Negativa')
        ->and($negativa['total_registros'])->toBe(0)
        ->and($negativa['mensagem'])->toContain('não tem representação fiscal para fins penais');

    $falha = $fonte->normalizar([], 'retry');
    expect(data_get($falha, 'rfb_representacao_penal.status'))->not->toBe('Negativa')
        ->and(data_get($falha, 'rfb_representacao_penal.nada_consta'))->not->toBeTrue();
});

it('fica registrada, aberta ao público, PF e PJ, e ligada ao provider próprio', function () {
    $fonte = app(FonteRegistry::class)->get('rfb_representacao_penal');

    expect($fonte)->toBeInstanceOf(RffpRepresentacaoPenalFonte::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and(app(ProviderResolver::class)->resolver('rfb_rffp')->nome())->toBe('rfb_rffp')
        ->and(in_array('rfb_rffp', config('consultas.providers_gratuitos'), true))->toBeTrue();

    config(['advocacia.fontes_publicas_liberadas' => []]);
    expect($fonte->pronta())->toBeFalse();
});

it('o card mostra cada representação numa linha com processo, unidade, data, responsáveis e o crime', function () use ($raw) {
    $resultado = new \App\Models\ConsultaResultado;
    $resultado->resultado_dados = (new RffpRepresentacaoPenalFonte)->normalizar($raw());

    $bloco = collect((new \App\Services\Consultas\ResultadoDetalhePresenter)->blocos($resultado))->firstWhere('chave', 'rfb_representacao_penal');
    $linhas = collect($bloco['listas'] ?? [])->flatMap(fn ($l) => $l['linhas'] ?? [])->implode("\n");

    expect($bloco)->not->toBeNull()
        ->and($linhas)->toContain('Processo: 10530.111111/2023-53')
        ->and($linhas)->toContain('Unidade da Receita: DRF-FEIRA DE SANTANA')
        ->and($linhas)->toContain('Encaminhada em: 06/08/2025')
        ->and($linhas)->toContain('Responsáveis: FULANO DE TAL NETO (DIRETOR)')
        ->and($linhas)->toContain('Tipificação: CÓDIGO PENAL, ART. 337-A')
        ->and($linhas)->not->toContain('—');
});
