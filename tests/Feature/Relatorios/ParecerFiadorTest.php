<?php

use App\Services\Relatorios\ConferenciaVendedor;
use App\Services\Relatorios\ParecerFiador;
use App\Services\Relatorios\ParecerLocacao;
use App\Services\Relatorios\SugestaoGarantia;
use Tests\Support\FiadorTeste;

/*
 * R4 com fiador, Task 3: o parecer do fiador e a sugestão de garantia são REGRA, nunca IA
 * (docs/produtos/relatorios/r4-inquilino.md). Puro: sem banco, sem fonte.
 */

if (! function_exists('fiadorFatos')) {
    /** Fiador limpo: dono único conferido, sem ônus, pessoa verde. */
    function fiadorFatos(array $troca = []): array
    {
        $fiador = ['documento' => FiadorTeste::FIADOR, 'nome' => 'JOAO FIADOR DA SILVA'];

        return array_replace([
            'estado' => 'pronto',
            'nome' => 'JOAO FIADOR DA SILVA',
            'leitura_status' => 'concluida',
            'conferencia' => (new ConferenciaVendedor)->conferir([$fiador], [['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR]]),
            'onus_vigentes' => [],
            'alertas_leitura' => [],
            'pessoa' => (new ParecerLocacao)->avaliar(FiadorTeste::fatos(['papel' => 'fiador'])),
        ], $troca);
    }

    function fiadorTextos(array $parecer): string
    {
        return collect($parecer['gatilhos'])->pluck('texto')->implode(' | ');
    }
}

it('fiador dono, sem ônus e limpo é verde', function () {
    $p = (new ParecerFiador)->avaliar(fiadorFatos());

    expect($p['cor'])->toBe('verde')->and($p['rotulo'])->toBe('Fiador confirmado')->and($p['gatilhos'])->toBe([]);
});

it('cada gatilho vermelho acende sozinho', function (array $troca, string $texto) {
    $p = (new ParecerFiador)->avaliar(fiadorFatos($troca));

    expect($p['cor'])->toBe('vermelho')
        ->and($p['rotulo'])->toBe('Fiador não serve como garantia')
        ->and(fiadorTextos($p))->toContain($texto);
})->with([
    'não é dono' => [fn () => ['conferencia' => (new ConferenciaVendedor)->conferir([['documento' => FiadorTeste::FIADOR, 'nome' => 'JOAO FIADOR DA SILVA']], [['nome' => 'OUTRA PESSOA', 'documento' => FiadorTeste::CONJUGE]])],
        'O fiador JOAO FIADOR DA SILVA não consta como dono atual na matrícula.'],
    'penhora' => [['onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'Av.3']]], 'Penhora em vigor (Av.3): o imóvel não serve de garantia como está.'],
    'indisponibilidade' => [['onus_vigentes' => [['tipo' => 'indisponibilidade', 'ato' => 'Av.4']]], 'Indisponibilidade em vigor (Av.4): o imóvel não serve de garantia como está.'],
    'impenhorabilidade' => [['onus_vigentes' => [['tipo' => 'impenhorabilidade', 'ato' => 'R.1']]], 'Cláusula de impenhorabilidade em vigor (R.1): o imóvel não serve de garantia como está.'],
    'titular falecido' => [['alertas_leitura' => [['codigo' => 'titular_falecido', 'texto' => 'Consta óbito do titular (Av.5).']]], 'Consta óbito do titular (Av.5).'],
    'venda após constrição' => [['alertas_leitura' => [['codigo' => 'venda_apos_constricao', 'texto' => 'Transmissão registrada depois de penhora.']]], 'Transmissão registrada depois de penhora.'],
    'pessoa vermelha' => [fn () => ['pessoa' => (new ParecerLocacao)->avaliar(FiadorTeste::fatos(['papel' => 'fiador', 'locacao' => ['reu' => 1]]))],
        'Fiador: Ação de despejo ou cobrança de aluguel contra o fiador: 1 processo(s)'],
]);

it('cada gatilho amarelo acende sozinho', function (array $troca, string $texto) {
    $p = (new ParecerFiador)->avaliar(fiadorFatos($troca));

    expect($p['cor'])->toBe('amarelo')
        ->and($p['rotulo'])->toBe('Fiador com ressalvas')
        ->and(fiadorTextos($p))->toContain($texto);
})->with([
    'não verificável' => [fn () => ['conferencia' => (new ConferenciaVendedor)->conferir([['documento' => FiadorTeste::FIADOR, 'nome' => 'JOAO']], [])],
        'Não foi possível conferir o fiador com a matrícula; confira o PDF anexo.'],
    'hipoteca' => [['onus_vigentes' => [['tipo' => 'hipoteca', 'ato' => 'R.6']]], 'Hipoteca em vigor (R.6): o imóvel já garante outra dívida.'],
    'alienação fiduciária' => [['onus_vigentes' => [['tipo' => 'alienacao_fiduciaria', 'ato' => 'R.7']]], 'Alienação fiduciária em vigor (R.7): o imóvel já garante outra dívida.'],
    'usufruto' => [['onus_vigentes' => [['tipo' => 'usufruto', 'ato' => 'R.8']]], 'Usufruto em vigor (R.8): outra pessoa tem o direito de usar o imóvel.'],
    'consolidação fiduciária' => [['alertas_leitura' => [['codigo' => 'consolidacao_fiduciaria', 'texto' => 'Propriedade consolidada no credor.']]], 'Propriedade consolidada no credor.'],
    'leitura não concluída' => [['leitura_status' => 'ilegivel'], 'Não conseguimos ler a matrícula com segurança; confira o PDF anexo.'],
    'sem matrícula' => [['estado' => 'sem_matricula'], 'O cartório não entregou a matrícula do imóvel do fiador; o valor dela foi devolvido.'],
    'em conferência' => [['estado' => 'conferencia'], 'A matrícula do imóvel do fiador ainda não chegou: se o cartório entregar, ela fica disponível no pedido; se não, o valor dela volta ao seu saldo.'],
    'ação averbada' => [['onus_vigentes' => [['tipo' => 'acao_averbada', 'ato' => 'Av.9']]], 'Ação averbada em vigor (Av.9): confira o impacto na garantia.'],
    'ônus sem tipo conhecido' => [['onus_vigentes' => [['tipo' => 'outro', 'ato' => 'Av.10']]], 'Outro em vigor (Av.10): confira o impacto na garantia.'],
    'pessoa amarela' => [fn () => ['pessoa' => (new ParecerLocacao)->avaliar(FiadorTeste::fatos(['papel' => 'fiador', 'renda' => null]))],
        'Fiador: A base não estimou a renda do fiador: peça comprovante de renda'],
]);

it('outro dono sem estado civil na matrícula: só a parte do fiador responde, sem acusar o fiador', function () {
    $conferencia = (new ConferenciaVendedor)->conferir([['documento' => FiadorTeste::FIADOR, 'nome' => 'JOAO FIADOR DA SILVA']], [
        ['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR], ['nome' => 'ANA CONJUGE DA SILVA', 'documento' => FiadorTeste::CONJUGE],
    ]);
    $p = (new ParecerFiador)->avaliar(fiadorFatos(['conferencia' => $conferencia]));

    expect($p['cor'])->toBe('amarelo')
        ->and(fiadorTextos($p))->toBe('ANA CONJUGE DA SILVA também é dono do imóvel: só a parte do fiador responde pela dívida.');
});

/*
 * Pessoas da matrícula no fiador (14/12/2026): outorga do cônjuge pela qualificação, outros donos, quem a
 * matrícula mostra e o processo da penhora.
 */
const FPF_IRMAO = '12345678909';

if (! function_exists('fpfDonos')) {
    function fpfDonos(array ...$outros): array
    {
        return (new ConferenciaVendedor)->conferir([['documento' => FiadorTeste::FIADOR, 'nome' => 'JOAO FIADOR DA SILVA']],
            [['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR], ...$outros]);
    }
}

it('fiador casado: o cônjuge precisa assinar a fiança', function (array $troca, string $texto) {
    $p = (new ParecerFiador)->avaliar(fiadorFatos($troca));

    expect($p['cor'])->toBe('amarelo')
        ->and(fiadorTextos($p))->toBe($texto);
})->with([
    'com o nome do cônjuge' => [['outorga' => ['situacao' => 'exigida', 'conjuge_nome' => 'ANA CONJUGE DA SILVA', 'conjuge_documento' => FiadorTeste::CONJUGE]],
        'O fiador é casado com ANA CONJUGE DA SILVA: o cônjuge precisa assinar a fiança junto, senão a garantia não vale (Súmula 332 do STJ).'],
    'sem o nome' => [['outorga' => ['situacao' => 'exigida', 'conjuge_nome' => null, 'conjuge_documento' => null]],
        'O fiador é casado: o cônjuge precisa assinar a fiança junto, senão a garantia não vale (Súmula 332 do STJ).'],
]);

it('separação convencional ou estado civil desconhecido não acendem o cônjuge', function (?string $situacao) {
    $p = (new ParecerFiador)->avaliar(fiadorFatos(['outorga' => ['situacao' => $situacao, 'conjuge_nome' => 'ANA', 'conjuge_documento' => null]]));

    expect($p['cor'])->toBe('verde')->and($p['gatilhos'])->toBe([]);
})->with(['dispensada' => ['dispensada'], 'desconhecido' => [null]]);

it('outro dono que não é o cônjuge: só a parte do fiador responde, com a fração', function () {
    $p = (new ParecerFiador)->avaliar(fiadorFatos([
        'conferencia' => fpfDonos(['nome' => 'PEDRO IRMAO', 'documento' => FPF_IRMAO]),
        'proprietarios' => [['nome' => 'JOAO FIADOR DA SILVA', 'documento' => FiadorTeste::FIADOR, 'fracao' => '50%'], ['nome' => 'PEDRO IRMAO', 'documento' => FPF_IRMAO, 'fracao' => '50%']],
    ]));

    expect($p['cor'])->toBe('amarelo')
        ->and(fiadorTextos($p))->toBe('PEDRO IRMAO também é dono do imóvel (50%): só a parte do fiador responde pela dívida.');
});

it('cônjuge que também é dono: um gatilho só, o da assinatura', function () {
    $p = (new ParecerFiador)->avaliar(fiadorFatos([
        'conferencia' => fpfDonos(['nome' => 'ANA CONJUGE DA SILVA', 'documento' => FiadorTeste::CONJUGE]),
        'outorga' => ['situacao' => 'exigida', 'conjuge_nome' => 'ANA CONJUGE DA SILVA', 'conjuge_documento' => FiadorTeste::CONJUGE],
    ]));

    expect($p['gatilhos'])->toHaveCount(1)
        ->and(fiadorTextos($p))->toBe('O fiador é casado com ANA CONJUGE DA SILVA: o cônjuge precisa assinar a fiança junto, senão a garantia não vale (Súmula 332 do STJ).');
});

it('pessoa achada pela matrícula vira gatilho amarelo, nunca vermelho', function (array $achado, ?string $texto) {
    $p = (new ParecerFiador)->avaliar(fiadorFatos(['achados' => [$achado]]));

    if ($texto === null) {
        expect($p['cor'])->toBe('verde')->and($p['gatilhos'])->toBe([]);

        return;
    }
    expect($p['cor'])->toBe('amarelo')->and(fiadorTextos($p))->toBe($texto);
})->with([
    'cônjuge vermelho' => [['nome' => 'ANA CONJUGE DA SILVA', 'papel' => 'conjuge', 'cor' => 'vermelho'],
        'Cônjuge do fiador ANA CONJUGE DA SILVA: alto risco nas certidões e processos; dívidas dele podem alcançar o imóvel.'],
    'outro dono amarelo' => [['nome' => 'PEDRO IRMAO', 'papel' => 'co_dono', 'cor' => 'amarelo'],
        'Outro dono PEDRO IRMAO: pontos de atenção nas certidões e processos; a parte dele pode ser penhorada e o imóvel ir a leilão inteiro.'],
    'verde' => [['nome' => 'PEDRO IRMAO', 'papel' => 'co_dono', 'cor' => 'verde'], null],
]);

it('penhora com o processo arquivado continua vermelha e pede a baixa no cartório', function () {
    $p = (new ParecerFiador)->avaliar(fiadorFatos([
        'onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'Av.5', 'processo' => '0001234-56.2019.8.12.0001']],
        'processos_onus' => [['numero' => '00012345620198120001', 'consultado' => true, 'situacao' => 'arquivado']],
    ]));

    expect($p['cor'])->toBe('vermelho')
        ->and(fiadorTextos($p))->toBe('O processo 0001234-56.2019.8.12.0001 terminou, mas a penhora continua registrada na matrícula: o imóvel só serve de garantia depois da baixa no cartório.');
});

it('textos do pretendente não mudam e os do fiador falam do fiador', function () {
    $sujo = ['locacao' => ['reu' => 1, 'sem_polo' => 1], 'outros_reu' => 1, 'renda' => null];
    $pretendente = (new ParecerLocacao)->avaliar(FiadorTeste::fatos($sujo));
    $fiador = (new ParecerLocacao)->avaliar(FiadorTeste::fatos($sujo + ['papel' => 'fiador']));

    expect(fiadorTextos($pretendente))->toContain('contra o pretendente', 'verificar se o pretendente é réu', 'em que o pretendente pode ser réu', 'renda do pretendente')
        ->and(fiadorTextos($pretendente))->not->toContain('fiador')
        ->and(fiadorTextos($fiador))->toContain('contra o fiador', 'verificar se o fiador é réu', 'em que o fiador pode ser réu', 'renda do fiador')
        ->and(fiadorTextos($fiador))->not->toContain('pretendente')
        ->and((new ParecerLocacao)->avaliar(FiadorTeste::fatos(['renda' => null]))['sugestao'])->toBe(ParecerLocacao::SUGESTAO)
        ->and((new ParecerLocacao)->avaliar(FiadorTeste::fatos(['renda' => null, 'papel' => 'fiador']))['sugestao'])->toBeNull();
});

it('sugestão de garantia cobre as combinações', function (string $inquilino, ?string $fiador, ?string $texto) {
    expect(SugestaoGarantia::texto($inquilino, $fiador))->toBe($texto);
})->with([
    'sem fiador, verde' => ['verde', null, null],
    'sem fiador, amarelo' => ['amarelo', null, ParecerLocacao::SUGESTAO],
    'sem fiador, vermelho' => ['vermelho', null, null],
    'fiador vermelho, inquilino verde' => ['verde', 'vermelho', 'O fiador não serve como garantia como está: peça outro fiador, seguro-fiança ou caução.'],
    'fiador vermelho, inquilino amarelo' => ['amarelo', 'vermelho', 'O fiador não serve como garantia como está: peça outro fiador, seguro-fiança ou caução.'],
    'fiador vermelho, inquilino vermelho' => ['vermelho', 'vermelho', 'O fiador não serve como garantia como está: peça outro fiador, seguro-fiança ou caução.'],
    'inquilino vermelho, fiador verde' => ['vermelho', 'verde', 'Inquilino com alto risco: a lei aceita uma garantia só por contrato. Compare a fiança com seguro-fiança ou caução e fique com a mais forte.'],
    'inquilino vermelho, fiador amarelo' => ['vermelho', 'amarelo', 'Inquilino com alto risco: a lei aceita uma garantia só por contrato. Compare a fiança com seguro-fiança ou caução e fique com a mais forte.'],
    'inquilino amarelo, fiador verde' => ['amarelo', 'verde', 'O fiador tem imóvel conferido e não tem apontamentos: a fiança cobre os pontos de atenção do inquilino.'],
    'inquilino verde, fiador verde' => ['verde', 'verde', 'Inquilino aprovado e fiador com imóvel conferido: a fiança atende ao contrato.'],
    'fiador amarelo, inquilino verde' => ['verde', 'amarelo', 'Fiança com ressalvas: resolva os pontos do fiador ou peça seguro-fiança ou caução.'],
    'fiador amarelo, inquilino amarelo' => ['amarelo', 'amarelo', 'Fiança com ressalvas: resolva os pontos do fiador ou peça seguro-fiança ou caução.'],
]);

it('nenhum texto tem travessão', function () {
    $todos = [];
    foreach ([['estado' => 'sem_matricula'], ['estado' => 'conferencia'], ['leitura_status' => 'ilegivel'],
        ['conferencia' => (new ConferenciaVendedor)->conferir([['documento' => FiadorTeste::FIADOR, 'nome' => 'J']], [['nome' => 'X', 'documento' => FiadorTeste::CONJUGE]])],
        ['onus_vigentes' => [['tipo' => 'penhora', 'ato' => 'Av.1'], ['tipo' => 'hipoteca', 'ato' => 'R.2'], ['tipo' => 'usufruto', 'ato' => 'R.3']]],
        ['pessoa' => (new ParecerLocacao)->avaliar(FiadorTeste::fatos(['papel' => 'fiador', 'locacao' => ['reu' => 1, 'sem_polo' => 1], 'outros_reu' => 1, 'renda' => null]))]] as $troca) {
        $p = (new ParecerFiador)->avaliar(fiadorFatos($troca));
        $todos[] = $p['rotulo'];
        $todos[] = fiadorTextos($p);
    }
    foreach (['verde', 'amarelo', 'vermelho'] as $i) {
        foreach ([null, 'verde', 'amarelo', 'vermelho'] as $f) {
            $todos[] = (string) SugestaoGarantia::texto($i, $f);
        }
    }

    expect(implode("\n", $todos))->not->toContain('—');
});
