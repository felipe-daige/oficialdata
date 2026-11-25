<?php

use App\Services\Consultas\Fontes\Advocacia\TjbaPjePrimeiroGrauFonte;

/**
 * Botão "Completar" (Felipe, 24/11/2026): busca só os períodos de autuação que faltaram e junta no
 * bloco gravado. Receita da junção manual do lote 1170 (html-a7): mensagem e números saem do próprio
 * normalizar sobre um raw sintético; os registros antigos ficam intactos.
 */
function processoTjba(string $cnj, bool $comFicha = false): array
{
    return array_filter([
        'processo' => $cnj, 'classe' => 'PROCEDIMENTO COMUM CÍVEL', 'identidade_confirmada' => true, 'busca_nominal' => false,
        'sistema_origem' => 'PJE1G', 'grau' => 1, 'movimentacoes_nao_servidas' => ! $comFicha,
        'movimentacoes' => $comFicha ? [['data' => '2024-01-02', 'texto' => 'Conclusos']] : null,
    ], fn ($v) => $v !== null);
}

function rawTjba(array $processos, array $pendentes = [], ?array $raiz = null): array
{
    return ['data' => [[
        'processos' => $processos, 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => count($processos),
        'relacao_truncada' => $pendentes !== [], 'periodos_pendentes' => $pendentes, 'relacao_raiz' => $raiz,
        'fichas_truncadas' => count(array_filter($processos, fn ($p) => $p['movimentacoes_nao_servidas'])),
    ]]];
}

beforeEach(function () {
    $this->fonte = new TjbaPjePrimeiroGrauFonte;
    $this->janelaA = ['de' => '2021-06-12', 'ate' => '2021-09-30', 'declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado'];
    $this->janelaB = ['de' => '2024-01-01', 'ate' => '2024-11-07', 'declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado'];
    $this->original = $this->fonte->normalizar(rawTjba(
        [processoTjba('8000001-11.2020.8.05.0001', true), processoTjba('8000002-22.2020.8.05.0001')],
        [$this->janelaA, $this->janelaB], ['declarados' => 50, 'limitada' => true],
    ))['tjba_pje_primeiro_grau'];
});

it('o bloco guarda as janelas pendentes e a raiz, que o botão precisa para pedir o resto', function () {
    expect($this->original['periodos_pendentes'])->toBe([$this->janelaA, $this->janelaB])
        ->and($this->original['relacao_raiz'])->toBe(['declarados' => 50, 'limitada' => true])
        ->and($this->original['relacao_limitada'])->toBeTrue();
});

it('ida e volta: juntar uma complementação vazia sem pedir nada não muda a mensagem', function () {
    $junto = $this->fonte->mesclarComplemento($this->original, rawTjba([]), []);

    expect($junto['mensagem'])->toBe($this->original['mensagem'])
        ->and($junto['registros'])->toBe($this->original['registros']);
});

it('junta os novos por CNJ, mantém os antigos e o pendente que não foi pedido', function () {
    $sobra = ['de' => '2021-08-01', 'ate' => '2021-08-15', 'declarados' => null, 'entregues' => 0, 'motivo' => 'nao_pesquisado'];
    $complemento = rawTjba([processoTjba('8000003-33.2021.8.05.0001'), processoTjba('8000002-22.2020.8.05.0001')], [$sobra]);

    $junto = $this->fonte->mesclarComplemento($this->original, $complemento, [['de' => '2021-06-12', 'ate' => '2021-09-30']]);

    expect(array_column($junto['registros'], 'processo'))->toBe(['8000001-11.2020.8.05.0001', '8000002-22.2020.8.05.0001', '8000003-33.2021.8.05.0001'])
        ->and($junto['registros'][0])->toBe($this->original['registros'][0])
        ->and($junto['total_registros'])->toBe(3)
        ->and($junto['fichas_truncadas'])->toBe(2)
        ->and($junto['periodos_pendentes'])->toBe([$this->janelaB, $sobra])
        ->and($junto['relacao_raiz'])->toBe(['declarados' => 50, 'limitada' => true])
        ->and($junto['relacao_limitada'])->toBeTrue()
        ->and($junto['mensagem'])->toContain('3 processo(s) localizado(s)')->toContain('Lista incompleta');
});

it('pedidas todas as janelas e nada sobrando, a lista deixa de ser incompleta', function () {
    $junto = $this->fonte->mesclarComplemento(
        $this->original,
        rawTjba([processoTjba('8000003-33.2021.8.05.0001')]),
        [['de' => '2021-06-12', 'ate' => '2021-09-30'], ['de' => '2024-01-01', 'ate' => '2024-11-07']],
    );

    expect($junto['periodos_pendentes'])->toBe([])
        ->and($junto['relacao_limitada'])->toBeFalse()
        ->and($junto['status'])->toBe('Positiva')
        ->and($junto['mensagem'])->not->toContain('Lista incompleta')->toContain('3 processo(s) localizado(s)');
});
