<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\GarantiaSafraFonte;
use App\Services\Consultas\Providers\PortalTransparenciaProvider;
use App\Services\Consultas\ResultadoDetalhePresenter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'consultas.providers.portal_transparencia.api_key' => 'teste',
        'consultas.providers.portal_transparencia.base_url' => 'https://api.portaldatransparencia.gov.br/api-de-dados',
        'consultas.providers.portal_transparencia.pausa_ms' => 0,
        'consultas.providers.portal_transparencia.max_registros' => 2000,
        'consultas.providers.portal_transparencia.backoff_ms' => 0,
    ]);
    $this->fonte = new GarantiaSafraFonte;
    $this->provider = new PortalTransparenciaProvider;
    $this->pagina = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/portal-transparencia/garantia-safra.json')), true, flags: JSON_THROW_ON_ERROR);
});

it('aceita só PF e envia o NIS quando disponível, preservando zeros', function () {
    expect($this->fonte->aceitaPessoa())->toBe(['PF'])
        ->and($this->fonte->params(['cpf' => '123.000.000-45']))->toBe(['codigo' => '12300000045', '_tipo_documento' => 'CPF'])
        ->and($this->fonte->params(['documento' => '12300000045', 'nis' => '000.00000.00-1']))->toBe(['codigo' => '00000000001', '_tipo_documento' => 'NIS']);
});

it('confere o alvo, traduz a resposta pública anonimizada e consulta até o fim', function (array $alvo) {
    Http::fakeSequence()->push($this->pagina)->push([]);
    $params = $this->fonte->params($alvo);
    $r = $this->provider->consultar($this->fonte->slug(), $params);
    $bloco = $this->fonte->normalizar($r->raw, $r->status)['garantia_safra'];

    Http::assertSent(fn (Request $req) => $req->hasHeader('chave-api-dados', 'teste')
        && $req->url() === 'https://api.portaldatransparencia.gov.br/api-de-dados/safra-codigo-por-cpf-ou-nis?codigo='.$params['codigo'].'&pagina=1');
    Http::assertSentCount(2);
    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->paginas[0]['params'])->toBe(['codigo' => $params['codigo'], 'pagina' => 1])
        ->and($bloco['relacao_parcial'])->toBeFalse()
        ->and($bloco['recebeu'])->toBeTrue()
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['valor_total'])->toBe(1200.0)
        ->and($bloco['registros'][0])->toBe([
            'mes_referencia' => '2024-04',
            'ano' => 2024,
            'municipio' => 'QUIXERAMOBIM',
            'uf' => 'CE',
            'valor' => 1200.0,
            'situacao' => 'Pagamento registrado no Portal da Transparência',
        ]);
})->with([[['cpf' => '12300000045']], [['nis' => '00000000001']]]);

it('soma as parcelas de todas as páginas em centavos', function () {
    $segunda = $this->pagina;
    $segunda[0]['dataMesReferencia'] = '2023-01-01';
    $segunda[0]['valor'] = 100.15;
    Http::fakeSequence()->push($this->pagina)->push($segunda)->push([]);
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000001']);
    $bloco = $this->fonte->normalizar($r->raw, $r->status)['garantia_safra'];

    expect($bloco['total_registros'])->toBe(2)
        ->and($bloco['valor_total'])->toBe(1300.15)
        ->and($bloco['registros'][1]['ano'])->toBe(2023);
});

it('identifica o documento da consulta quando a primeira página vem vazia', function (array $alvo, string $tipo) {
    Http::fakeSequence()->push([]);
    $params = $this->fonte->params($alvo);
    $r = $this->provider->consultar($this->fonte->slug(), $params);
    $bloco = $this->fonte->normalizar($r->raw, $r->status)['garantia_safra'];

    expect($r->status)->toBe('nao_encontrado')
        ->and($bloco['recebeu'])->toBeFalse()
        ->and($bloco['mensagem'])->toBe("Nenhum pagamento do Garantia-Safra encontrado para este {$tipo} no Portal da Transparência");
})->with([
    'CPF' => [['cpf' => '12300000045'], 'CPF'],
    'NIS tem prioridade sobre CPF' => [['cpf' => '12300000045', 'nis' => '00000000001'], 'NIS'],
]);

it('não afirma ausência em falha de acesso ou da API', function (int $http) {
    Http::fake(['*' => Http::response('', $http)]);
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000001']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($this->fonte->normalizar($r->raw, $r->status)['garantia_safra'])->not->toHaveKey('recebeu');
})->with([401, 403, 429, 500]);

it('descarta a relação se a página seguinte falhar', function () {
    Http::fakeSequence()->push($this->pagina)->pushStatus(500);
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000001']);

    expect($r->status)->toBe('retry')->and($r->raw)->not->toHaveKey('data');
});

it('recusa pagamento de outro beneficiário', function () {
    Http::fakeSequence()->push($this->pagina);
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '11111111111']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
});

it('não consulta por CNPJ', function () {
    Http::fake();
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000000000']);

    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('trata resposta fora do contrato como falha, inclusive HTTP 200 com objeto', function () {
    Http::fakeSequence()->push('{}')->push([['valor' => null]])->push([], 206);
    foreach (range(1, 3) as $tentativa) {
        $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000001']);
        expect($r->status)->toBe('retry');
    }
});

it('confirma o benefício e restringe o valor e a quantidade aos pagamentos lidos até o teto', function () {
    config(['consultas.providers.portal_transparencia.max_registros' => 2]);
    $lote = $this->pagina;
    foreach (['2023-03-01' => 100.15, '2022-02-01' => 500.00] as $data => $valor) {
        $lote[] = array_replace($this->pagina[0], ['dataMesReferencia' => $data, 'valor' => $valor]);
    }
    Http::fakeSequence()->push($lote);
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000001']);
    $dados = $this->fonte->normalizar($r->raw, $r->status);
    $bloco = $dados['garantia_safra'];

    expect($r->raw['_relacao_completa'])->toBeFalse()
        ->and($bloco['status'])->toBe('SUCESSO')
        ->and($bloco['recebeu'])->toBeTrue()
        ->and($bloco['relacao_parcial'])->toBeTrue()
        ->and($bloco['registros'])->toHaveCount(2)
        ->and($bloco['total_registros'])->toBe(2)
        ->and($bloco['valor_total'])->toBe(1300.15)
        ->and($bloco['mensagem'])->toBe('O Portal da Transparência registrou pagamentos do Garantia-Safra para esta pessoa. A lista mostra os 2 primeiros.');

    $resultado = new ConsultaResultado;
    $resultado->status = ConsultaResultado::STATUS_SUCESSO;
    $resultado->resultado_dados = $dados;
    $blocos = (new ResultadoDetalhePresenter)->blocos($resultado, ['garantia_safra']);
    $card = collect($blocos)->firstWhere('chave', 'garantia_safra');
    $itens = collect($card['itens'])->pluck('valor', 'label');
    expect((int) $itens['Pagamentos nos 2 primeiros'])->toBe(2)
        ->and($itens['Valor total nos 2 primeiros'])->toBe(\App\Support\Dinheiro::brl(1300.15));
});

it('mantém o resultado indeterminado sem página válida', function (array $raw) {
    $bloco = $this->fonte->normalizar($raw)['garantia_safra'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('recebeu');
})->with([
    'sem resposta' => [[]],
    'lista parcial vazia' => [['data' => [], '_relacao_completa' => false]],
    'sem indicação de completude' => [['data' => [['valor' => 5]]]],
    'parcela inválida' => [['data' => [['valor' => null]], '_relacao_completa' => false]],
]);

it('registra a consulta sem custo de provedor na CGU só para PF e mantém a venda fechada mesmo com chave', function () {
    $fonte = app(FonteRegistry::class)->get('garantia_safra');
    expect($fonte)->toBeInstanceOf(GarantiaSafraFonte::class)
        ->and($fonte->pronta())->toBeFalse()
        ->and($fonte->provider())->toBe('portal_transparencia')
        ->and(config('advocacia.fontes_publicas_liberadas'))->not->toContain('garantia_safra')
        ->and(config('advocacia.catalogo_fontes.garantia_safra.tipos_pessoa'))->toBe(['PF'])
        ->and(config('advocacia.custo_provedor.garantia_safra'))->toEqual(0)
        ->and(config('advocacia.esferas.garantia_safra'))->toBe('federal')
        ->and(config('advocacia.grupos.imoveis_rural.fontes'))->toContain('garantia_safra')
        ->and(config('consultas.fonte_etapa.garantia_safra'))->toBe('imoveis')
        ->and(config('consultas.fonte_nome.garantia_safra'))->toBe('Portal da Transparência: Garantia-Safra')
        ->and(config('orgaos.por_fonte.garantia_safra'))->toBe('cgu');
});

it('apresenta os pagamentos e o total sem selo de regularidade', function () {
    Http::fakeSequence()->push($this->pagina)->push([]);
    $r = $this->provider->consultar($this->fonte->slug(), ['codigo' => '00000000001']);
    $resultado = new ConsultaResultado;
    $resultado->status = ConsultaResultado::STATUS_SUCESSO;
    $resultado->resultado_dados = $this->fonte->normalizar($r->raw, $r->status);

    $blocos = (new ResultadoDetalhePresenter)->blocos($resultado, ['garantia_safra']);
    $card = collect($blocos)->firstWhere('chave', 'garantia_safra');
    $total = collect($card['itens'])->firstWhere('label', 'Valor total');
    expect($card)->not->toBeNull()
        ->and($card['badge'])->toBeNull()
        ->and($total['valor'])->toBe(\App\Support\Dinheiro::brl(1200))
        ->and($card['listas'][0]['linhas'][0])->toContain('04/2024', 'CE', '1.200,00', 'Pagamento registrado');
});
