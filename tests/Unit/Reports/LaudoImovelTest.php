<?php

use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\Semaforo;
use App\Services\Relatorios\SemaforoImovel;
use App\Support\Reports\LaudoImovel;

/*
 * O laudo da Ficha traduz o relatório para quem compra. Ele não pode discordar do semáforo oficial nem
 * dar verde ao que ninguém respondeu: é um PDF que decide a compra de um imóvel.
 */

function laudoLinha(string $grupo, string $situacao, string $chave = 'fonte_x', ?string $texto = null): array
{
    return ['chave' => $chave, 'rotulo' => 'Fonte X', 'uf' => null, 'grupo' => $grupo, 'situacao' => $situacao, 'status_texto' => $texto];
}

/** Monta os dados como MontarRelatorioImovel e passa pelo semáforo de verdade. */
function laudoDados(array $sobrepor = [], array $linhas = [], array $alertas = []): array
{
    $pessoa = ['papel' => 'vendedor', 'nome' => 'MARIA DA SILVA', 'documento' => '52998224725', 'linhas' => $linhas, 'processos' => []];
    $pessoa['semaforo'] = (new Semaforo)->avaliar($linhas);
    $d = array_replace([
        'conferencia' => ['vendedores' => [['nome' => 'MARIA DA SILVA', 'documento' => '52998224725', 'resultado' => 'confere', 'por' => 'CPF']], 'nao_informados' => []],
        'leituraDados' => ['onus_vigentes' => []], 'vendedores' => [$pessoa], 'achadosMatricula' => [], 'donos' => [], 'donosSemDocumento' => [],
        'prefeitura' => [], 'processosOnus' => [],
        'semResposta' => array_map(fn ($l) => $l['rotulo'].' (MARIA DA SILVA)', array_values(array_filter($linhas, fn ($l) => $l['situacao'] === 'nao_respondeu'))),
    ], $sobrepor);
    $d['semaforo'] = app(SemaforoImovel::class)->avaliar([
        'leitura_status' => $d['leituraDados'] === null ? 'falhou' : 'concluida', 'onus_vigentes' => $d['leituraDados']['onus_vigentes'] ?? [],
        'alertas_leitura' => $alertas, 'conferencia' => $d['conferencia'], 'processos_onus' => $d['processosOnus'], 'prefeitura' => $d['prefeitura'],
        'vendedores_cor' => array_map(fn ($v) => ['nome' => $v['nome'], 'cor' => $v['semaforo']['cor'], 'papel' => $v['papel']], [...$d['vendedores'], ...$d['achadosMatricula']]),
        'donos_acao_anterior' => array_values(array_filter($d['donos'], fn ($x) => ($x['acao_anterior'] ?? []) !== [])),
        'sem_resposta' => $d['semResposta'],
    ]);

    return $d;
}

function laudoQuadro(array $d, string $pergunta): array
{
    return collect(LaudoImovel::quadros($d))->first(fn ($q) => str_contains($q['pergunta'], $pergunta));
}

dataset('laudo_cenarios', [
    'nada encontrado' => [fn () => laudoDados([], [laudoLinha('protesto', 'negativa')])],
    'protesto' => [fn () => laudoDados([], [laudoLinha('protesto', 'positiva')])],
    'criminal da Justiça Federal' => [fn () => laudoDados([], [laudoLinha('judicial_federal', 'positiva', 'certidao_trf_criminal')])],
    'falência' => [fn () => laudoDados([], [laudoLinha('tj_falencia', 'positiva')])],
    'fonte sem resposta' => [fn () => laudoDados([], [laudoLinha('protesto', 'nao_respondeu')])],
    'certidão fiscal indeterminada' => [fn () => laudoDados([], [laudoLinha('fiscal', 'indeterminada')])],
    'imóvel rural achado (não é risco)' => [fn () => laudoDados([], [laudoLinha('rural', 'positiva')])],
    'base privada (não é risco)' => [fn () => laudoDados([], [laudoLinha('privada', 'positiva')])],
    'penhora' => [fn () => laudoDados(['leituraDados' => ['onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'Av.5']]]])],
    'hipoteca' => [fn () => laudoDados(['leituraDados' => ['onus_vigentes' => [['tipo' => 'hipoteca', 'ato' => 'R.5']]]])],
    'servidão (não acende o sinal)' => [fn () => laudoDados(['leituraDados' => ['onus_vigentes' => [['tipo' => 'servidao', 'ato' => 'R.2']]]])],
    'leitura falhou' => [fn () => laudoDados(['leituraDados' => null])],
    'débito de IPTU' => [fn () => laudoDados(['prefeitura' => [['chave' => 'cnd_imovel_municipal', 'rotulo' => 'IPTU', 'situacao' => 'positiva', 'status_texto' => null]]])],
    'inscrição de IPTU não encontrada' => [fn () => laudoDados(['prefeitura' => [['chave' => 'cnd_imovel_municipal', 'rotulo' => 'IPTU', 'situacao' => 'nao_encontrada', 'status_texto' => null]]])],
    'imóvel tombado' => [fn () => laudoDados(['prefeitura' => [['chave' => 'geosampa_tombamento', 'rotulo' => 'Tombamento', 'situacao' => 'positiva', 'status_texto' => null]]])],
    'prefeitura informativa (não acende)' => [fn () => laudoDados(['prefeitura' => [['chave' => 'geosampa_zoneamento', 'rotulo' => 'Zoneamento', 'situacao' => 'positiva', 'status_texto' => null]]])],
    'vendedor não confere' => [fn () => laudoDados(['conferencia' => ['vendedores' => [['nome' => 'MARIA DA SILVA', 'resultado' => 'nao_confere']], 'nao_informados' => []]])],
    'outro dono não informado' => [fn () => laudoDados(['conferencia' => ['vendedores' => [], 'nao_informados' => [['nome' => 'PEDRO LIMA', 'documento' => '1']]]])],
    'dono falecido (alerta da leitura)' => [fn () => laudoDados([], [], [['codigo' => 'titular_falecido', 'texto' => 'O dono atual consta como falecido.']])],
    'ação anterior à venda' => [fn () => laudoDados(['donos' => [['nome' => 'JOÃO', 'linhas' => [], 'processos' => [['numero' => '1']], 'acao_anterior' => [['numero' => '1']]]]])],
]);

it('o ponto mais grave do laudo tem sempre a cor do semáforo oficial', function (array $d) {
    // Cinza (sem resposta), amarelo e "consta" são o mesmo nível no semáforo; "info" não acende nada.
    $nivel = ['vermelho' => 2, 'consta' => 1, 'amarelo' => 1, 'cinza' => 1, 'info' => 0, 'verde' => 0];
    $pontos = array_map(fn ($p) => $nivel[$p['cor']], LaudoImovel::pontos($d));
    $quadros = array_map(fn ($q) => $nivel[$q['cor']], LaudoImovel::quadros($d));

    expect($pontos === [] ? 0 : max($pontos))->toBe($nivel[$d['semaforo']['cor']])
        ->and(LaudoImovel::sinal($d['semaforo'], LaudoImovel::pontos($d))['cor'])->toBe($d['semaforo']['cor'])
        ->and(in_array(2, $quadros, true) && $d['semaforo']['cor'] !== 'vermelho')->toBeFalse();
})->with('laudo_cenarios');

it('nenhum texto do laudo usa travessão nem promete imóvel livre', function (array $d) {
    $tudo = json_encode([LaudoImovel::pontos($d), LaudoImovel::quadros($d), LaudoImovel::sinal($d['semaforo'], LaudoImovel::pontos($d)), LaudoImovel::GLOSSARIO], JSON_UNESCAPED_UNICODE);

    expect($tudo)->not->toContain('—')->not->toContain('livre')->not->toContain('pode comprar');
})->with('laudo_cenarios');

it('fonte que não respondeu nunca vira "Nada consta"', function () {
    $d = laudoDados([], [laudoLinha('protesto', 'nao_respondeu'), laudoLinha('processos', 'negativa')]);
    expect(laudoQuadro($d, 'dívidas ou processos'))->toMatchArray(['cor' => 'cinza', 'resposta' => 'Faltou resposta']);

    $d = laudoDados(['donos' => [['nome' => 'JOÃO', 'linhas' => [laudoLinha('processos', 'nao_respondeu')], 'processos' => [], 'acao_anterior' => []]]]);
    expect(laudoQuadro($d, 'donos anteriores'))->toMatchArray(['cor' => 'cinza', 'resposta' => 'Faltou resposta']);
});

it('certidão de impostos que não saiu pela internet não acusa dívida', function () {
    $p = LaudoImovel::pontos(laudoDados([], [laudoLinha('fiscal', 'indeterminada')]))[0];

    expect($p['titulo'])->toBe('Certidão de impostos não saiu pela internet')
        ->and($p['detalhe'])->toBe(['Maria da Silva · Fonte X'])
        ->and($p['significa'])->toContain('Não quer dizer que há dívida');
});

it('o quadro do IPTU só olha a certidão de IPTU', function () {
    $geo = ['chave' => 'geosampa_tombamento', 'rotulo' => 'Tombamento', 'situacao' => 'negativa', 'status_texto' => null];
    $iptu = fn (string $s) => ['chave' => 'cnd_imovel_municipal', 'rotulo' => 'IPTU', 'situacao' => $s, 'status_texto' => null];

    expect(laudoQuadro(laudoDados(['prefeitura' => [$geo]]), 'IPTU')['cor'])->toBe('cinza')
        ->and(laudoQuadro(laudoDados(['prefeitura' => [$geo, $iptu('negativa')]]), 'IPTU'))->toMatchArray(['cor' => 'verde', 'resposta' => 'Sim, sem débitos'])
        ->and(laudoQuadro(laudoDados(['prefeitura' => [$iptu('nao_encontrada')]]), 'IPTU'))->toMatchArray(['cor' => 'amarelo', 'resposta' => 'Inscrição não encontrada'])
        ->and(laudoQuadro(laudoDados(['prefeitura' => [$iptu('positiva')]]), 'IPTU'))->toMatchArray(['cor' => 'consta', 'resposta' => 'Não, consta débito']);
});

it('donos anteriores: só ação de antes da venda pesa; sem a leitura, não sabemos', function () {
    $dono = fn (array $x) => laudoDados(['donos' => [array_replace(['nome' => 'JOÃO', 'linhas' => [laudoLinha('processos', 'negativa')], 'processos' => [], 'acao_anterior' => []], $x)]]);

    expect(laudoQuadro($dono([]), 'donos anteriores'))->toMatchArray(['cor' => 'verde', 'resposta' => 'Nada consta'])
        ->and(laudoQuadro($dono(['processos' => [['numero' => '1']]]), 'donos anteriores')['cor'])->toBe('info')
        ->and(laudoQuadro($dono(['processos' => [['numero' => '1']], 'acao_anterior' => [['numero' => '1']]]), 'donos anteriores')['cor'])->toBe('consta')
        ->and(laudoQuadro(laudoDados(['leituraDados' => null]), 'donos anteriores'))->toMatchArray(['cor' => 'cinza', 'resposta' => 'Sem a leitura, não sabemos']);
});

it('penhora de processo encerrado é um ponto só, e manda pedir a baixa', function () {
    $d = laudoDados(['leituraDados' => ['onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'Av.5', 'processo' => '0001234-56.2019.8.12.0001']]],
        'processosOnus' => [['numero' => '00012345620198120001', 'situacao' => 'arquivado', 'consultado' => true]]]);
    $pontos = LaudoImovel::pontos($d);

    expect($pontos)->toHaveCount(1)
        ->and($pontos[0])->toMatchArray(['cor' => 'vermelho', 'titulo' => 'Penhora na matrícula', 'detalhe' => ["Ato\u{00A0}Av.5"]])
        ->and($pontos[0]['fazer'])->toContain('baixa');
});

it('servidão aparece para saber, sem tirar o verde nem virar "Não" seco', function () {
    $d = laudoDados(['leituraDados' => ['onus_vigentes' => [['tipo' => 'servidao', 'ato' => 'R.2']]]]);

    expect($d['semaforo']['cor'])->toBe('verde')
        ->and(LaudoImovel::pontos($d)[0])->toMatchArray(['cor' => 'info', 'titulo' => 'Servidão na matrícula'])
        ->and(laudoQuadro($d, 'penhora'))->toMatchArray(['cor' => 'info', 'resposta' => 'Não, mas há servidão']);
});

it('as consultas sem resposta viram um ponto só, com a contagem do relatório', function () {
    $d = laudoDados([], [laudoLinha('protesto', 'nao_respondeu'), array_replace(laudoLinha('processos', 'nao_respondeu'), ['rotulo' => 'Fonte Y'])]);
    $sem = array_values(array_filter(LaudoImovel::pontos($d), fn ($p) => $p['cor'] === 'cinza'));

    expect($sem)->toHaveCount(1)
        ->and($sem[0]['titulo'])->toBe('2 consultas não responderam')
        ->and($sem[0]['detalhe'])->toBe(['Maria da Silva: Fonte X, Fonte Y'])
        ->and(laudoQuadro($d, 'responderam')['resposta'])->toBe('Não, 2 sem resposta');
});

it('o título conta o que resolver e a frase conta o que falta confirmar', function () {
    $d = laudoDados([], [laudoLinha('protesto', 'positiva'), laudoLinha('processos', 'nao_respondeu')]);
    $s = LaudoImovel::sinal($d['semaforo'], LaudoImovel::pontos($d));

    expect($s['titulo'])->toBe('1 ponto para resolver antes de assinar.')->and($s['frase'])->toContain('1 para confirmar');
});

it('a bolinha da linha segue a régua do semáforo', function () {
    expect(LaudoImovel::corDaLinha(laudoLinha('protesto', 'positiva')))->toBe('consta')
        ->and(LaudoImovel::corDaLinha(laudoLinha('sancao', 'positiva')))->toBe('vermelho')
        ->and(LaudoImovel::corDaLinha(laudoLinha('judicial_federal', 'positiva', 'certidao_trf_criminal')))->toBe('vermelho')
        ->and(LaudoImovel::corDaLinha(laudoLinha('rural', 'positiva')))->toBe('info')
        ->and(LaudoImovel::corDaLinha(laudoLinha('protesto', 'negativa')))->toBe('verde')
        ->and(LaudoImovel::corDaLinha(laudoLinha('protesto', 'nao_respondeu')))->toBe('cinza');
});

it('o que consta sai em vermelho, com o selo "Consta"; dúvida segue laranja (Felipe, 15/12/2026)', function () {
    expect(LaudoImovel::CORES['consta'])->toMatchArray(['ponto' => '#DC2626', 'rotulo' => 'Consta'])
        ->and(LaudoImovel::corDaLinha(laudoLinha('fiscal', 'indeterminada')))->toBe('amarelo')
        ->and(LaudoImovel::corDoOnus('hipoteca'))->toBe('consta')
        ->and(LaudoImovel::corDoOnus('penhora'))->toBe('vermelho')
        ->and(LaudoImovel::corDoOnus('servidao'))->toBe('info');

    $protesto = laudoDados([], [laudoLinha('protesto', 'positiva')]);
    expect(LaudoImovel::pontos($protesto)[0]['cor'])->toBe('consta')
        ->and(laudoQuadro($protesto, 'dívidas ou processos')['cor'])->toBe('consta')
        // O sinal da capa segue o semáforo oficial: consta sem trava é "Atenção", não "Grave".
        ->and(LaudoImovel::sinal($protesto['semaforo'], LaudoImovel::pontos($protesto)))->toMatchArray(['cor' => 'amarelo', 'titulo' => '1 ponto para resolver antes de assinar.']);

    $iptu = laudoDados(['prefeitura' => [['chave' => 'cnd_imovel_municipal', 'rotulo' => 'IPTU', 'situacao' => 'positiva', 'status_texto' => null]]]);
    expect(LaudoImovel::pontos($iptu)[0]['cor'])->toBe('consta')
        ->and(LaudoImovel::corDaPrefeitura($iptu['prefeitura'][0], $iptu['semaforo']['gatilhos']))->toBe('consta');

    $hipoteca = laudoDados(['leituraDados' => ['onus_vigentes' => [['tipo' => 'hipoteca', 'ato' => 'R.5']]]]);
    expect(LaudoImovel::pontos($hipoteca)[0]['cor'])->toBe('consta')
        ->and(laudoQuadro($hipoteca, 'penhora ou dívida')['cor'])->toBe('consta');

    $dono = laudoDados(['donos' => [['nome' => 'JOÃO', 'linhas' => [], 'processos' => [['numero' => '1']], 'acao_anterior' => [['numero' => '1']]]]]);
    expect(collect(LaudoImovel::pontos($dono))->firstWhere('titulo', 'Processo contra dono anterior')['cor'])->toBe('consta');

    // Dúvida não é "consta": segue laranja.
    $naoConferiu = laudoDados(['conferencia' => ['vendedores' => [['nome' => 'MARIA', 'resultado' => 'nao_verificavel']], 'nao_informados' => []]]);
    expect(LaudoImovel::pontos($naoConferiu)[0]['cor'])->toBe('amarelo')
        ->and(LaudoImovel::pontos(laudoDados([], [laudoLinha('fiscal', 'indeterminada')]))[0]['cor'])->toBe('amarelo')
        ->and(laudoQuadro(laudoDados(['prefeitura' => [['chave' => 'cnd_imovel_municipal', 'rotulo' => 'IPTU', 'situacao' => 'nao_encontrada', 'status_texto' => null]]]), 'IPTU')['cor'])->toBe('amarelo');
});

it('nomes saem sem caixa alta, e sigla de empresa fica', function () {
    expect(LaudoImovel::nome('MARIA DA SILVA E SOUZA'))->toBe('Maria da Silva e Souza')
        ->and(LaudoImovel::nome('CONSTRUTORA ÁGUIA LTDA'))->toBe('Construtora Águia LTDA')
        ->and(LaudoImovel::nome('João de Lima'))->toBe('João de Lima')
        ->and(LaudoImovel::nome(null))->toBe('');
});

it('todo item das listas reais diz a quem pedir', function () {
    $quem = fn (array $lista) => array_map(fn ($i) => LaudoImovel::itemDaLista($i)['quem'], $lista);

    expect($quem(MontarRelatorioImovel::CHECKLIST))->toBe(['Síndico', 'Prefeitura', 'Cartório de imóveis', 'Cartório de notas', 'Prefeitura e cartório', 'Vendedor', 'Vendedor'])
        ->and($quem(MontarRelatorioImovel::CHECKLIST_ANUNCIAR))->toBe(['Prefeitura', 'Prefeitura e cartório', 'Dono']);
});
