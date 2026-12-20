<?php

use App\Services\Djen\TjbaMilitanciaCarteira;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => Http::preventStrayRequests());

function atuacaoMilitanciaTeste(int $evento = 1): array
{
    return ['numProcesso' => '00112610720248050001', 'numOAB' => '60205', 'ufOAB' => 'BA',
        'situacaoProcesso' => 'Arquivado', 'dtHabInicio' => $evento === 1 ? '22/01/2024' : '23/01/2024'];
}

it('conta processos únicos separadamente dos registros de atuação e mantém todos os períodos', function () {
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 2, 'totalPaginas' => 1,
        'itens' => [atuacaoMilitanciaTeste(), atuacaoMilitanciaTeste(2)]]);
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026');
    expect($r['total_linhas'])->toBe(2)->and($r['total_processos'])->toBe(1)
        ->and($r['processos'][0]['atuacoes'])->toHaveCount(2)->and($r['relacao_integral'])->toBeTrue();
    Http::assertSent(fn ($req) => $req['numOAB'] === '60205' && $req['ufOAB'] === 'BA');
});

it('rejeita filtro divergente sem aceitar a carteira', function () {
    $item = atuacaoMilitanciaTeste();
    $item['numOAB'] = '123';
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 1, 'totalPaginas' => 1, 'itens' => [$item]]);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026'))->toThrow(RuntimeException::class, 'OAB');
});

it('preserva identificador R1 da origem associado ao CNJ sem inventar grau', function () {
    $item = atuacaoMilitanciaTeste();
    $item['numProcesso'] .= 'R1';
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 1, 'totalPaginas' => 1, 'itens' => [$item]]);
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026');
    expect($r['processos'][0]['processo'])->toBe('00112610720248050001')
        ->and($r['processos'][0]['atuacoes'][0]['identificador_origem'])->toBe('00112610720248050001R1')
        ->and($r['processos'][0])->not->toHaveKey('grau');
});

it('percorre toda a relação maior que mil linhas e recusa total que muda entre páginas', function () {
    $primeira = ['paginaAtual' => 0, 'totalItens' => 1001, 'totalPaginas' => 2,
        'itens' => array_fill(0, 1000, atuacaoMilitanciaTeste())];
    $ultima = ['paginaAtual' => 1, 'totalItens' => 1001, 'totalPaginas' => 2, 'itens' => [atuacaoMilitanciaTeste(2)]];
    Http::fakeSequence()->push($primeira)->push($ultima)->push($primeira)->push(array_replace($ultima, ['totalItens' => 1002]));
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026');
    expect($r['total_linhas'])->toBe(1001)->and($r['paginas'])->toBe(2)->and($r['total_processos'])->toBe(1);
    Http::assertSent(fn ($req) => $req['pagina'] === 1);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026'))->toThrow(RuntimeException::class, 'contagem mudou');
});

it('rejeita página incompleta e valida o período antes de chamar a origem', function () {
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 2, 'totalPaginas' => 1, 'itens' => [atuacaoMilitanciaTeste()]]);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/2000', '04/10/2026'))->toThrow(RuntimeException::class, 'incompleta');
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '31/02/2026', '04/10/2026'))->toThrow(RuntimeException::class, 'datas');
    Http::assertSentCount(1);
});

function paginaMilitanciaTeste(int $pagina, int $total): array
{
    $itens = [];
    for ($i = $pagina * 1000 + 1; $i <= min($total, ($pagina + 1) * 1000); $i++) {
        $itens[] = ['numProcesso' => sprintf('%07d0020268050001', $i), 'numOAB' => '060205', 'ufOAB' => 'BA',
            'nome' => 'NOME DA MILITÂNCIA', 'dtHabInicio' => '22/01/2024'];
    }

    return ['paginaAtual' => $pagina, 'totalItens' => $total, 'totalPaginas' => (int) ceil($total / 1000), 'itens' => $itens];
}

it('retoma a coleta sem repetir a página, junta R1 e atuações de páginas distintas em blocos privados e só libera após validar tudo', function () {
    $primeira = paginaMilitanciaTeste(0, 1004);
    $ultima = paginaMilitanciaTeste(1, 1004);
    // Mesma atuação repetida, outra atuação do mesmo CNJ e o recurso com o identificador integral.
    $ultima['itens'][0] = $primeira['itens'][0];
    $ultima['itens'][1] = array_replace($primeira['itens'][0], ['nome' => 'OUTRA GRAFIA', 'dtHabInicio' => '23/01/2024']);
    $ultima['itens'][2] = array_replace($primeira['itens'][0], ['numProcesso' => $primeira['itens'][0]['numProcesso'].'R1']);
    Http::fakeSequence()->push($primeira)->push($ultima);

    $carteira = new TjbaMilitanciaCarteira;
    $chave = 'geracao-teste';
    $consulta = fn (?float $prazo = null, ?callable $progresso = null) => $carteira->consultar(
        'BA60205', '01/01/1900', '20/12/2026', $progresso, $chave, $prazo,
    );
    // O worker pode parar logo após o checkpoint da primeira página.
    expect(fn () => $consulta(null, fn () => throw new RuntimeException('interrompido')))->toThrow(RuntimeException::class, 'interrompido');
    $pendente = $consulta(microtime(true) + 1);
    expect($pendente)->toMatchArray(['relacao_integral' => false, 'paginas' => 2, 'paginas_lidas' => 1])
        ->and($pendente)->not->toHaveKey('processos')
        ->and(fn () => $carteira->lerBloco($chave, 0))->toThrow(RuntimeException::class);
    Http::assertSentCount(1);

    $completa = $consulta();
    expect($completa)->toMatchArray(['relacao_integral' => true, 'paginas_lidas' => 2, 'paginas' => 2,
        'total_linhas' => 1004, 'total_processos' => 1001, 'nome' => 'NOME DA MILITÂNCIA', 'inicio' => '01/01/1900', 'fim' => '20/12/2026'])
        ->and($completa['blocos'])->toBeGreaterThanOrEqual(3)
        ->and($completa)->not->toHaveKey('processos')
        ->and($consulta())->toBe($completa);
    $todos = [];
    for ($b = 0; $b < $completa['blocos']; $b++) {
        $lote = $carteira->lerBloco($chave, $b);
        expect(count($lote))->toBeBetween(1, 500);
        array_push($todos, ...$lote);
    }
    $porCnj = array_column($todos, null, 'processo');
    $cnj = $primeira['itens'][0]['numProcesso'];
    expect($todos)->toHaveCount(1001)->and($porCnj)->toHaveCount(1001)
        ->and($porCnj[$cnj]['atuacoes'])->toHaveCount(3)
        ->and(array_column($porCnj[$cnj]['atuacoes'], 'identificador_origem'))->toBe([$cnj, $cnj, $cnj.'R1'])
        ->and(fn () => $carteira->lerBloco($chave, $completa['blocos']))->toThrow(RuntimeException::class)
        ->and(fn () => $carteira->lerBloco('outra-geracao', 0))->toThrow(RuntimeException::class);
    $carteira->limpar($chave);
    expect(fn () => $carteira->lerBloco($chave, 0))->toThrow(RuntimeException::class);
    Http::assertSentCount(2);
});

it('não inicia GET sem tempo e não reutiliza checkpoint de inscrição ou período diferente', function () {
    Http::fakeSequence()->push(paginaMilitanciaTeste(0, 1001));
    $carteira = new TjbaMilitanciaCarteira;
    $pendente = $carteira->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'execucao', microtime(true) - 1);
    expect($pendente)->toMatchArray(['relacao_integral' => false, 'paginas_lidas' => 0]);
    Http::assertNothingSent();
    expect(fn () => $carteira->consultar('BA60205', '01/01/1900', '20/12/2026',
        fn () => throw new RuntimeException('pausa'), 'execucao'))->toThrow(RuntimeException::class, 'pausa');
    expect(fn () => $carteira->consultar('SP60205', '01/01/1900', '20/12/2026', null, 'execucao'))->toThrow(RuntimeException::class)
        ->and(fn () => $carteira->consultar('BA60205', '01/01/1900', '21/12/2026', null, 'execucao'))->toThrow(RuntimeException::class);
    Http::assertSentCount(1);
});

it('na retomada rejeita divergências antes de publicar qualquer bloco', function (string $erro) {
    $primeira = paginaMilitanciaTeste(0, 2000);
    $ultima = paginaMilitanciaTeste(1, 2000);
    match ($erro) {
        'repetida' => $ultima['itens'] = $primeira['itens'],
        'filtro' => $ultima['itens'][0]['ufOAB'] = 'SP',
        'contagem' => $ultima['totalItens'] = 1999,
        'incompleta' => array_pop($ultima['itens']),
        'cnj' => $ultima['itens'][0]['numProcesso'] = '123',
    };
    Http::fakeSequence()->push($primeira)->push($ultima);
    $carteira = new TjbaMilitanciaCarteira;
    expect(fn () => $carteira->consultar('BA60205', '01/01/1900', '20/12/2026',
        fn () => throw new RuntimeException('pausa'), 'execucao'))->toThrow(RuntimeException::class, 'pausa');
    expect(fn () => $carteira->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'execucao'))->toThrow(RuntimeException::class)
        ->and(fn () => $carteira->lerBloco('execucao', 0))->toThrow(RuntimeException::class);
    Http::assertSentCount(2);
})->with(['repetida', 'filtro', 'contagem', 'incompleta', 'cnj']);

it('preserva o contrato síncrono em relações pequenas e vazias, inclusive com chave', function (int $total) {
    $pagina = paginaMilitanciaTeste(0, $total);
    Http::fakeSequence()->push($pagina)->push($pagina);
    $carteira = new TjbaMilitanciaCarteira;
    $antiga = $carteira->consultar('BA60205', '01/01/1900', '20/12/2026');
    $nova = $carteira->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'execucao');
    expect($nova['processos'])->toBe($antiga['processos'])->toHaveCount($total)
        ->and($nova['nome'])->toBe($antiga['nome'])->and($nova['relacao_integral'])->toBeTrue()
        ->and($nova)->not->toHaveKey('blocos');
})->with([0, 1, 500]);

it('mesmo em página única limita cada bloco a 500 CNJs e conta nomes com a mesma regra do leitor síncrono', function () {
    $pagina = paginaMilitanciaTeste(0, 600);
    $pagina['itens'][0]['nome'] = 'GRAFIA MINORITÁRIA';
    Http::fakeSequence()->push($pagina);
    $carteira = new TjbaMilitanciaCarteira;
    $r = $carteira->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'execucao');
    expect($r['nome'])->toBe('NOME DA MILITÂNCIA')->and($r['blocos'])->toBeGreaterThanOrEqual(2)
        ->and($carteira->lerBloco('execucao', 0))->toHaveCount(500);
});

it('agrupa recursos R2 e R3 com o R1 da mesma inscrição sem perder os identificadores', function () {
    $item = atuacaoMilitanciaTeste();
    $cnj = $item['numProcesso'];
    $ids = [$cnj, $cnj.'R1', $cnj.'R2', $cnj.'R3'];
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 4, 'totalPaginas' => 1,
        'itens' => array_map(fn ($id) => ['numProcesso' => $id] + $item, $ids)]);
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'recursos-tjba');
    expect($r['total_linhas'])->toBe(4)
        ->and($r['total_processos'])->toBe(1)
        ->and($r['processos'][0]['processo'])->toBe($cnj)
        ->and(array_column($r['processos'][0]['atuacoes'], 'identificador_origem'))->toBe($ids);
});

it('recusa recurso de outro tribunal ou sufixo ambíguo da Militância', function (string $id) {
    $item = ['numProcesso' => $id] + atuacaoMilitanciaTeste();
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 1, 'totalPaginas' => 1, 'itens' => [$item]]);
    expect(fn () => (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'recurso-invalido'))
        ->toThrow(RuntimeException::class, 'processo TJBA');
})->with(['00112610720248260001R2', '00112610720248050001R', '00112610720248050001R0', '00112610720248050001R1R2']);

it('prioriza para o PJe a grafia mais frequente nas habilitações dos últimos 12 meses e mantém a grafia histórica na CLI', function () {
    $antigo = atuacaoMilitanciaTeste() + ['nome' => 'ADVOGADA EXEMPLO ANTIGA'];
    $recente = ['nome' => 'ADVOGADA EXEMPLO', 'dtHabInicio' => '20/12/2025'] + $antigo;
    $pagina = ['paginaAtual' => 0, 'totalItens' => 6, 'totalPaginas' => 1, 'itens' => [
        $antigo, ['dtHabInicio' => '19/12/2025'] + $antigo, ['dtHabInicio' => '21/12/2026'] + $antigo,
        ['dtHabInicio' => '01/05/2026'] + $antigo, $recente, ['dtHabInicio' => '20/12/2026'] + $recente,
    ]];
    Http::fakeSequence()->push($pagina)->push($pagina);
    $leitor = new TjbaMilitanciaCarteira;
    $r = $leitor->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'nomes-recentes');
    expect($r['nome'])->toBe($antigo['nome'])->and($r['nome_pje'])->toBe($recente['nome']);
    $cli = $leitor->consultar('BA60205', '01/01/1900', '20/12/2026');
    expect($cli['nome'])->toBe($antigo['nome'])->and($cli)->not->toHaveKey('nome_pje');
});

it('usa a grafia histórica se não houver habilitação recente válida', function (?string $data) {
    $antigo = atuacaoMilitanciaTeste() + ['nome' => 'ADVOGADA EXEMPLO'];
    $outro = ['nome' => 'OUTRA GRAFIA', 'dtHabInicio' => $data] + $antigo;
    Http::fakeSequence()->push(['paginaAtual' => 0, 'totalItens' => 3, 'totalPaginas' => 1, 'itens' => [$antigo, $antigo, $outro]]);
    $r = (new TjbaMilitanciaCarteira)->consultar('BA60205', '01/01/1900', '20/12/2026', null, 'sem-nome-recente');
    expect($r['nome_pje'])->toBe($antigo['nome']);
})->with([null, 'texto', '19/12/2025', '31/02/2026', '21/12/2026']);
