<?php

use App\Services\Consultas\Contracts\FonteSemMovimentacoes;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Services\Consultas\Providers\PdpjProvider;

/**
 * PDPJ/CNJ por tribunal (18/11/2026): provider sobre a fila do atendente e fonte por tribunal.
 * Contrato medido em docs/provedores/cnj/README.md.
 */
function pdpjTransporteFalso(array $respostas, bool $disponivel = true): object
{
    $falso = new class($respostas, $disponivel) extends PdpjTransporte
    {
        public array $chamadas = [];

        public function __construct(private array $respostas, private bool $vivo) {}

        public function disponivel(): bool
        {
            return $this->vivo;
        }

        public function sessaoValida(): bool
        {
            return $this->vivo;
        }

        public function buscar(string $documento, string $jtr, ?string $searchAfter = null): ?array
        {
            $this->chamadas[] = [$documento, $jtr, $searchAfter];

            return array_shift($this->respostas);
        }
    };
    app()->instance(PdpjTransporte::class, $falso);

    return $falso;
}

function pdpjItem(string $sigla = 'TJES', string $numero = '5000001-11.2025.8.08.0024', array $extra = []): array
{
    return array_replace_recursive([
        'numeroProcesso' => $numero, 'nivelSigilo' => 0, 'siglaTribunal' => $sigla,
        'tramitacoes' => [[
            'ativo' => true, 'nivelSigilo' => 0, 'valorAcao' => 15000.5,
            'dataHoraAjuizamento' => '2025-03-10T10:00:00.000', 'dataHoraUltimaDistribuicao' => '2025-03-11T09:00:00.000',
            'grau' => ['sigla' => 'G1', 'nome' => '1º grau', 'numero' => 1],
            'classe' => [['codigo' => 7, 'descricao' => 'PROCEDIMENTO COMUM CÍVEL']],
            'assunto' => [['codigo' => 1, 'descricao' => 'Indenização por Dano Moral', 'hierarquia' => 'x']],
            'orgaoJulgador' => ['id' => 1, 'nome' => '1ª Vara Cível de Vitória'],
            'ultimoMovimento' => ['dataHora' => '2026-11-10T12:00:00.000', 'descricao' => 'Juntada de Petição'],
            'partes' => [
                ['polo' => 'ATIVO', 'tipoParte' => 'AUTOR', 'nome' => 'FULANO DE TAL', 'sigilosa' => false,
                    'documentosPrincipais' => [['numero' => '11122233344', 'tipo' => 'CPF']],
                    'representantes' => [['tipoRepresentacao' => 'ADVOGADO', 'nome' => 'ADV UM', 'oab' => [['numero' => '12345', 'uf' => 'ES']]]]],
                ['polo' => 'PASSIVO', 'tipoParte' => 'RÉU', 'nome' => 'EMPRESA ALVO LTDA', 'sigilosa' => false,
                    'documentosPrincipais' => [['numero' => '63112970000107', 'tipo' => 'CNPJ']], 'representantes' => []],
            ],
        ]],
    ], $extra);
}

beforeEach(function () {
    config(['consultas.providers.pdpj.habilitado' => true]);
});

it('mapeia a relação do tribunal em linhas, com o alvo, o polo e o último ato', function () {
    $t = pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'searchAfter' => ['1', '2'], 'content' => [pdpjItem()]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjes', ['documento' => '63.112.970/0001-07']);
    $linha = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($t->chamadas)->toBe([['63112970000107', '808', null]])
        ->and($linha['processo'])->toBe('5000001-11.2025.8.08.0024')
        ->and($linha['classe'])->toBe('PROCEDIMENTO COMUM CÍVEL')
        ->and($linha['vara'])->toBe('1ª Vara Cível de Vitória')
        ->and($linha['distribuicao'])->toBe('11/03/2025')
        ->and($linha['situacao'])->toBe('Em tramitação · último ato em 10/11/2026: Juntada de Petição')
        ->and($linha['partes_rotulos'])->toBe(['Autor', 'Réu'])
        ->and($linha['Réu'])->toBe('EMPRESA ALVO LTDA')
        ->and($linha['parte_consultada'])->toBe('EMPRESA ALVO LTDA')
        ->and($linha['parte_consultada_polo'])->toBe('Réu')
        ->and($linha['advogados'])->toBe(['ADV UM (OAB 12345/ES)'])
        // Documento de terceiro não sai do provider.
        ->and(json_encode($r->raw))->not->toContain('11122233344');
});

it('404 "Não foram encontrados registros" é negativo real; outro 404 não é', function () {
    pdpjTransporteFalso([['http' => 404, 'corpo' => ['status' => 404, 'message' => 'Não foram encontrados registros']]]);
    expect(app(PdpjProvider::class)->consultar('pdpj/processos/tjpi', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado');

    pdpjTransporteFalso([['http' => 404, 'corpo' => ['message' => 'Not Found']]]);
    expect(app(PdpjProvider::class)->consultar('pdpj/processos/tjpi', ['documento' => '63112970000107'])->status)->toBe('retry');
});

it('recusa a relação inteira se uma linha for de outro tribunal (filtro ignorado)', function () {
    pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 2, 'content' => [pdpjItem(), pdpjItem('TJSP', '1000001-11.2025.8.26.0100')]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjes', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry')->and($r->raw)->toBe([]);
});

it('o card mostra só a tramitação do tribunal pedido, nunca a do STJ que subiu junto', function () {
    // Medido em 18/11/2026: 1 de 100 linhas do TJAM e do TJPR traz uma tramitação do STJ (grau 3, ativa).
    $item = pdpjItem('TJAM', '0600001-11.2020.8.04.0001');
    $item['tramitacoes'][0]['tribunal'] = ['sigla' => 'TJAM', 'jtr' => '804'];
    $item['tramitacoes'][0]['ativo'] = false;
    $item['tramitacoes'][] = array_replace($item['tramitacoes'][0], [
        'ativo' => true, 'tribunal' => ['sigla' => 'STJ', 'jtr' => '300'],
        'grau' => ['sigla' => 'SUP', 'nome' => '3° Grau', 'numero' => 3],
        'orgaoJulgador' => ['id' => 9, 'nome' => 'PRESIDÊNCIA'],
    ]);
    pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [$item]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjam', ['documento' => '63112970000107']);
    $linha = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($linha['vara'])->toBe('1ª Vara Cível de Vitória')
        ->and($linha['grau'])->toBe(1)
        ->and($linha['graus'])->toBe([1]);
});

it('processo do tribunal só com tramitação alheia entra sem herdar a capa da outra', function () {
    $item = pdpjItem('TJAM', '0600001-11.2020.8.04.0001');
    $item['tramitacoes'][0]['tribunal'] = ['sigla' => 'STJ', 'jtr' => '300'];
    pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [$item]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjam', ['documento' => '63112970000107']);
    $linha = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($linha['processo'])->toBe('0600001-11.2020.8.04.0001')
        ->and($linha)->not->toHaveKey('vara')
        ->and($linha)->not->toHaveKey('parte_consultada');
});

it('linha do próprio tribunal sem tramitação nenhuma não derruba a relação', function () {
    // Medido em 18/11/2026: 2 de 100 linhas do TJRR vêm sem `tramitacoes`.
    $vazia = ['numeroProcesso' => '0800001-11.2024.8.04.0001', 'nivelSigilo' => 0, 'siglaTribunal' => 'TJAM', 'tramitacoes' => []];
    pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 2, 'content' => [pdpjItem('TJAM', '0600001-11.2020.8.04.0001'), $vazia]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjam', ['documento' => '63112970000107']);

    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'processo'))->toBe(['0600001-11.2020.8.04.0001', '0800001-11.2024.8.04.0001']);
});

it('STJ: aceita processo de origem estadual pela tramitação no STJ e mostra a do STJ', function () {
    // Medido em 18/11/2026: com `tribunal=300`, 200/200 linhas trazem tramitação `STJ`, com
    // `siglaTribunal` da origem (TJSP, TRF4…).
    $item = pdpjItem('TJSP', '1000001-11.2019.8.26.0100');
    $item['tramitacoes'][0]['tribunal'] = ['sigla' => 'TJSP', 'jtr' => '826'];
    $item['tramitacoes'][] = array_replace($item['tramitacoes'][0], [
        'tribunal' => ['sigla' => 'STJ', 'jtr' => '300'],
        'grau' => ['sigla' => 'SUP', 'nome' => '3° Grau', 'numero' => 3],
        'orgaoJulgador' => ['id' => 9, 'nome' => 'SEGUNDA TURMA'],
    ]);
    $t = pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [$item]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/stj', ['documento' => '63112970000107']);
    $linha = $r->raw['data'][0]['processos'][0];
    $fonte = app(FonteRegistry::class)->get('pdpj_processos_stj');

    expect($r->status)->toBe('sucesso')
        ->and($t->chamadas[0][1])->toBe('300')
        ->and($linha['vara'])->toBe('SEGUNDA TURMA')
        ->and($linha['graus'])->toBe([3])
        ->and($fonte->grausAtendidos())->toBe([3])
        ->and($fonte->origemPorExtenso())->toStartWith('O Superior Tribunal de Justiça (STJ)');
});

it('TSE: aceita processo de origem no TRE pela tramitação no TSE, grau 3', function () {
    // Medido em 21/11/2026: com `tribunal=600`, 100% das linhas com tramitação `TSE`; o TRE vem junto
    // como tramitação de origem (e o filtro `tribunal=6TR` dá 404 — TRE não entra).
    $item = pdpjItem('TRESE', '0600001-11.2024.6.25.0001');
    $item['tramitacoes'][0]['tribunal'] = ['sigla' => 'TRESE', 'jtr' => '625'];
    $item['tramitacoes'][] = array_replace($item['tramitacoes'][0], [
        'tribunal' => ['sigla' => 'TSE', 'jtr' => '600'],
        'grau' => ['sigla' => 'SUP', 'nome' => '3° Grau', 'numero' => 3],
        'orgaoJulgador' => ['id' => 9, 'nome' => 'GABINETE DO MINISTRO'],
    ]);
    $t = pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [$item]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tse', ['documento' => '63112970000107']);
    $linha = $r->raw['data'][0]['processos'][0];
    $fonte = app(FonteRegistry::class)->get('pdpj_processos_tse');

    expect($r->status)->toBe('sucesso')
        ->and($t->chamadas[0][1])->toBe('600')
        ->and($linha['vara'])->toBe('GABINETE DO MINISTRO')
        ->and($linha['graus'])->toBe([3])
        ->and($fonte->grausAtendidos())->toBe([3])
        ->and($fonte->reserva())->toBeFalse()
        ->and($fonte->origemPorExtenso())->toStartWith('O Tribunal Superior Eleitoral (TSE)');
});

it('TJMs: Justiça Militar estadual de SP, MG e RS, com UF no mapa e os dois graus', function () {
    // J=9 com o TR da Justiça Estadual, medido em 21/11/2026 (100/100 números `9.26` no TJMSP).
    foreach (['tjmsp' => ['9.26', '926', 'SP'], 'tjmmg' => ['9.13', '913', 'MG'], 'tjmrs' => ['9.21', '921', 'RS']] as $sigla => [$segmento, $jtr, $uf]) {
        $fonte = app(FonteRegistry::class)->get('pdpj_processos_'.$sigla);
        expect($fonte->tribunaisAtendidos())->toBe([$segmento])
            ->and($fonte->grausAtendidos())->toBe([1, 2])
            ->and($fonte->reserva())->toBeFalse()
            ->and($fonte->origemPorExtenso())->toContain('Tribunal de Justiça Militar')
            ->and(config('consultas.providers.pdpj.tribunais.'.$sigla.'.jtr'))->toBe($jtr)
            ->and(config('advocacia.esferas.pdpj_processos_'.$sigla))->toBe('estadual')
            ->and(\App\Support\Monitoramento\TribunalCnj::sigla($segmento))->toBe(strtoupper($sigla))
            ->and(\App\Support\Monitoramento\TribunalCnj::ufs($segmento))->toBe([$uf])
            ->and(PdpjProcessosFonte::reservasPorGrau())->not->toContain('pdpj_processos_'.$sigla.'_g1');
    }

    $item = pdpjItem('TJMSP', '0000001-11.2024.9.26.0010');
    $item['tramitacoes'][0]['tribunal'] = ['sigla' => 'TJMSP', 'jtr' => '926'];
    $t = pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [$item]]]]);
    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjmsp', ['documento' => '63112970000107']);

    expect($r->status)->toBe('sucesso')->and($t->chamadas[0][1])->toBe('926')
        ->and(\App\Support\Monitoramento\TribunalCnj::ufs('6.00'))->toBe([]);
});

function pdpjItemGraus(string $numero, array $graus, string $sigla = 'TRF5'): array
{
    $item = pdpjItem($sigla, $numero);
    $base = $item['tramitacoes'][0];
    $item['tramitacoes'] = array_map(fn (int $g) => array_replace($base, [
        'tribunal' => ['sigla' => $sigla], 'grau' => ['sigla' => 'G'.$g, 'numero' => $g],
        'orgaoJulgador' => ['id' => $g, 'nome' => "Órgão do {$g}º grau"],
    ]), $graus);

    return $item;
}

it('reserva por grau: só processos com tramitação no grau pedido, mostrando a dele', function () {
    $t = pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 2, 'content' => [
        pdpjItemGraus('0800001-11.2024.4.05.8100', [2]),
        pdpjItemGraus('0800002-11.2024.4.05.8100', [1, 2]),
    ]]]]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/trf5/g1', ['documento' => '63112970000107']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($t->chamadas[0][1])->toBe('405')
        ->and(array_column($d['processos'], 'processo'))->toBe(['0800002-11.2024.4.05.8100'])
        ->and($d['processos'][0]['vara'])->toBe('Órgão do 1º grau')
        ->and($d['processos'][0]['graus'])->toBe([1])
        ->and($d['total_encontrado'])->toBe(1)
        ->and($d['paginas'])->toBe(1);
});

it('reserva por grau varre as páginas: página sem o grau não é negativo', function () {
    $cheia = array_fill(0, 100, pdpjItemGraus('0800001-11.2024.4.05.8100', [2]));
    $t = pdpjTransporteFalso([
        ['http' => 200, 'corpo' => ['total' => 101, 'searchAfter' => ['1', '2'], 'content' => $cheia]],
        ['http' => 200, 'corpo' => ['total' => 101, 'content' => [pdpjItemGraus('0800009-11.2024.4.05.8100', [1])]]],
    ]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/trf5/g1', ['documento' => '63112970000107']);

    expect($r->status)->toBe('sucesso')
        ->and(array_column($t->chamadas, 2))->toBe([null, '1,2'])
        ->and(array_column($r->raw['data'][0]['processos'], 'processo'))->toBe(['0800009-11.2024.4.05.8100'])
        ->and($r->raw['data'][0]['relacao_parcial'] ?? false)->toBeFalse();
});

it('reserva por grau: relação inteira sem o grau é negativo; acima do teto é parcial', function () {
    pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [pdpjItemGraus('0800001-11.2024.4.05.8100', [2])]]]]);
    expect(app(PdpjProvider::class)->consultar('pdpj/processos/trf5/g1', ['documento' => '63112970000107'])->status)->toBe('nao_encontrado');

    config(['consultas.providers.pdpj.pagina_maxima' => 2]);
    $cheia = array_fill(0, 100, pdpjItemGraus('0800001-11.2024.4.05.8100', [1, 2]));
    $t = pdpjTransporteFalso([
        ['http' => 200, 'corpo' => ['total' => 900, 'searchAfter' => ['1', '2'], 'content' => $cheia]],
        ['http' => 200, 'corpo' => ['total' => 900, 'searchAfter' => ['3', '4'], 'content' => $cheia]],
    ]);
    $r = app(PdpjProvider::class)->consultar('pdpj/processos/trf5/g1', ['documento' => '63112970000107']);

    expect(count($t->chamadas))->toBe(2)
        ->and($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'])->toHaveCount(100)
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(200)
        ->and($r->raw['data'][0]['relacao_parcial'])->toBeTrue()
        ->and(app(FonteRegistry::class)->get('pdpj_processos_trf5_g1')->normalizar($r->raw, $r->status)['pdpj_processos_trf5_g1']['mensagem'])
        ->toContain('1º grau');
});

it('registra as variantes por grau das reservas', function () {
    $fonte = app(FonteRegistry::class)->get('pdpj_processos_trf5_g1');

    expect($fonte)->toBeInstanceOf(PdpjProcessosFonte::class)
        ->and($fonte->reserva())->toBeTrue()
        ->and($fonte->grausAtendidos())->toBe([1])
        ->and($fonte->tribunaisAtendidos())->toBe(['4.05'])
        ->and($fonte->slug())->toBe('pdpj/processos/trf5/g1')
        // Tribunal de card: a variante por grau é card vendido (02/12/2026), não reserva.
        ->and(app(FonteRegistry::class)->get('pdpj_processos_tjes_g1')->reserva())->toBeFalse()
        ->and(app(FonteRegistry::class)->get('pdpj_processos_stj_g1'))->toBeNull();
});

it('sem atendente ou com erro do atendente é retry, sem cobrança', function () {
    pdpjTransporteFalso([null]);
    expect(app(PdpjProvider::class)->consultar('pdpj/processos/tjrs', ['documento' => '63112970000107'])->status)->toBe('retry');

    pdpjTransporteFalso([['erro' => 'PDPJ indisponível ou sessão expirada.']]);
    expect(app(PdpjProvider::class)->consultar('pdpj/processos/tjrs', ['documento' => '63112970000107'])->status)->toBe('retry');
});

it('a página N segue o cursor encadeado da origem', function () {
    $cheia = array_fill(0, 100, pdpjItem());
    $t = pdpjTransporteFalso([
        ['http' => 200, 'corpo' => ['total' => 250, 'searchAfter' => ['111', '222'], 'content' => $cheia]],
        ['http' => 200, 'corpo' => ['total' => 250, 'searchAfter' => ['333', '444'], 'content' => $cheia]],
        ['http' => 200, 'corpo' => ['total' => 250, 'searchAfter' => ['555', '666'], 'content' => [pdpjItem()]]],
    ]);

    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjes', ['documento' => '63112970000107', 'pagina' => 3]);

    expect(array_column($t->chamadas, 2))->toBe([null, '111,222', '333,444'])
        ->and($r->raw['data'][0]['pagina_atual'])->toBe(3)
        ->and($r->raw['data'][0]['paginas'])->toBe(3)
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(250);
});

it('tribunal fora da config e documento inválido são fatais sem chamar a origem', function () {
    $t = pdpjTransporteFalso([]);
    expect(app(PdpjProvider::class)->consultar('pdpj/processos/tjxx', ['documento' => '63112970000107'])->status)->toBe('fatal')
        ->and(app(PdpjProvider::class)->consultar('pdpj/processos/tjes', ['documento' => '123'])->status)->toBe('fatal')
        ->and($t->chamadas)->toBe([]);
});

it('registra uma fonte por tribunal, fora do monitoramento por número', function () {
    foreach (PdpjProcessosFonte::TRIBUNAIS as $sigla => [$segmento]) {
        $fonte = app(FonteRegistry::class)->get('pdpj_processos_'.$sigla);
        expect($fonte)->toBeInstanceOf(PdpjProcessosFonte::class)
            ->and($fonte)->toBeInstanceOf(FonteSemMovimentacoes::class)
            ->and($fonte->tribunaisAtendidos())->toBe([$segmento])
            ->and($fonte->aceitaNumeroProcesso())->toBeFalse()
            ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
            ->and($fonte->provider())->toBe('pdpj')
            ->and($fonte->slug())->toBe('pdpj/processos/'.$sigla)
            ->and(config('consultas.providers.pdpj.tribunais.'.$sigla.'.jtr'))->toMatch('/^\d{3}$/');
    }
});

it('só fica pronta com liberação e batimento vivo; CNPJ e CPF', function () {
    $fonte = app(FonteRegistry::class)->get('pdpj_processos_tjes');
    $liberadas = (array) config('advocacia.fontes_publicas_liberadas');

    config(['advocacia.fontes_publicas_liberadas' => array_values(array_diff($liberadas, ['pdpj_processos_tjes']))]);
    pdpjTransporteFalso([], true);
    expect($fonte->pronta())->toBeFalse();

    config(['advocacia.fontes_publicas_liberadas' => [...$liberadas, 'pdpj_processos_tjes']]);
    expect($fonte->pronta())->toBeTrue();
    pdpjTransporteFalso([], false);
    expect($fonte->pronta())->toBeFalse();

    expect($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '11122233344']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '123']))->toBeFalse();

    config(['consultas.providers.pdpj.pessoas' => ['PJ']]);
    expect($fonte->aplicavelPara(['documento' => '11122233344']))->toBeFalse();
});

it('normaliza positivo com registros e a ressalva da fonte', function () {
    pdpjTransporteFalso([['http' => 200, 'corpo' => ['total' => 1, 'content' => [pdpjItem()]]]]);
    $r = app(PdpjProvider::class)->consultar('pdpj/processos/tjes', ['documento' => '63112970000107']);
    $bloco = app(FonteRegistry::class)->get('pdpj_processos_tjes')->normalizar($r->raw, $r->status)['pdpj_processos_tjes'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(1)
        ->and($bloco['registros'][0]['processo'])->toBe('5000001-11.2025.8.08.0024')
        ->and($bloco['registros'][0]['parte_consultada'])->toBe('Réu: EMPRESA ALVO LTDA')
        ->and($bloco['tem_mais_paginas'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('PDPJ');
});

it('fica disponível com QUALQUER sessão viva: principal ou reserva', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $disco = \Illuminate\Support\Facades\Storage::disk('local');
    $agora = now()->toIso8601String();
    $velho = now()->subMinutes(30)->toIso8601String();
    $transporte = new PdpjTransporte;

    expect($transporte->disponivel())->toBeFalse();

    $disco->put('rpa/pdpj/status.json', json_encode(['ts' => $agora, 'ok' => false]));
    $disco->put('rpa/pdpj/status-reserva.json', json_encode(['ts' => $agora, 'ok' => true]));
    expect($transporte->disponivel())->toBeTrue();

    $disco->put('rpa/pdpj/status-reserva.json', json_encode(['ts' => $velho, 'ok' => true]));
    expect($transporte->disponivel())->toBeFalse();

    $disco->put('rpa/pdpj/status.json', json_encode(['ts' => $agora, 'ok' => true]));
    expect($transporte->disponivel())->toBeTrue();

    config(['consultas.providers.pdpj.status_arquivos' => ['../fora.json', 'status-reserva.json']]);
    expect($transporte->disponivel())->toBeFalse();
});

// 20/11/2026: o CNJ devolve 503 de madrugada com a NOSSA sessão válida. A fonte segue no plano (a
// documentação para de piscar e a resposta da API lista o tribunal) e a consulta falha rápido como
// `retry`, sem cobrança, dizendo que o problema é do CNJ.
it('503 do CNJ com sessão válida: fonte no plano, consulta falha rápido sem cobrar', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $disco = \Illuminate\Support\Facades\Storage::disk('local');
    $agora = now()->toIso8601String();
    $transporte = new PdpjTransporte;

    $disco->put('rpa/pdpj/status.json', json_encode(['ts' => $agora, 'ok' => false, 'sessao' => 'INDEFINIDO', 'motivo' => 'sonda respondeu 503']));
    expect($transporte->disponivel())->toBeFalse()
        ->and($transporte->sessaoValida())->toBeTrue()
        ->and($transporte->buscar('29979036000140', '8.08'))->toBeNull();

    $r = (new \App\Services\Consultas\Providers\PdpjProvider($transporte))->consultar('pdpj/processos/tjes', ['documento' => '29979036000140']);
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('CNJ');

    // Sessão caída de verdade (SSO): fonte sai do plano, como antes.
    $disco->put('rpa/pdpj/status.json', json_encode(['ts' => $agora, 'ok' => false, 'sessao' => 'EXPIRADA', 'motivo' => 'sem token do portal (aba em sso.cloud.pje.jus.br)']));
    expect($transporte->sessaoValida())->toBeFalse();

    // Batimento velho nunca vale, nem com motivo de 503.
    $disco->put('rpa/pdpj/status.json', json_encode(['ts' => now()->subMinutes(30)->toIso8601String(), 'ok' => false, 'motivo' => 'sonda respondeu 503']));
    expect($transporte->sessaoValida())->toBeFalse();
});

it('503 de UM tribunal no CNJ: retry sem cobrança dizendo que é o CNJ', function () {
    $r = (new \App\Services\Consultas\Providers\PdpjProvider(pdpjTransporteFalso([['http' => 503, 'corpo' => ['status' => 503, 'error' => 'Service Unavailable']]])))
        ->consultar('pdpj/processos/tjes', ['documento' => '29979036000140']);
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('CNJ não respondeu para este tribunal')->and($r->billable)->toBeFalse();
});
