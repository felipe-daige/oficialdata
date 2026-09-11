<?php

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Monitoramento\TribunalRouter;

/**
 * O acervo (`processos`) é alimentado a partir da consulta por UM portão só:
 * `ProcessarConsultaJob` grava quando `$fonte instanceof FonteProcessual`. Fonte processual que não
 * implementa a interface roda, cobra e o processo NÃO entra no acervo — silenciosamente, porque não
 * há erro: o card aparece completo e só o acervo fica sem a linha.
 *
 * Auditoria de 2026-09-10: das fontes que o produto classifica como pesquisa processual, 66
 * implementavam e 10 não. Este arquivo existe para que a conta não volte a divergir sem alguém
 * decidir.
 */

// ------------------------------------------------------ SEEU: medido no smoke de 2026-09-10

/**
 * Resposta REAL do `cnj/seeu/processos` (smoke pago, CNPJ do INSS, `code 200`, `price 0.24`).
 * Dois dos 7 processos que vieram — o suficiente para cravar a forma, sem inchar o arquivo.
 */
function seeuRawMedido(): array
{
    return ['data' => [[
        'processos_encontrados' => [
            [
                'numero_processo' => '0002869-07.2015.4.01.3310',
                'partes' => [
                    ['nome' => 'Autoridade', 'valor' => 'UNIÃO FEDERAL'],
                    ['nome' => 'Executado', 'valor' => 'TAMARA MATOS ARAUJO'],
                ],
                'data_distribuicao' => '10/05/2017',
                'classe_processual' => 'Execução da Pena (Pena Restritiva de Direitos)',
            ],
            [
                'numero_processo' => '5003251-73.2021.4.04.7204',
                'partes' => [['nome' => 'Executado', 'valor' => 'FULANO DE TAL']],
                'data_distribuicao' => '01/03/2021',
                'classe_processual' => 'Execução da Pena',
            ],
        ],
    ]]];
}

it('leva o processo do SEEU para o acervo, na forma que o smoke mediu', function () {
    $fonte = new CnjSeeuProcessosFonte;

    expect($fonte)->toBeInstanceOf(FonteProcessual::class);

    $registros = $fonte->registrosDe(seeuRawMedido());

    expect($registros)->toHaveCount(2)
        // 🔴 `numero_processo`, não `processo`: medido. Chave errada aqui grava processo SEM
        // número, e registro sem número não casa com nada no acervo.
        ->and($fonte->chaveNumeroNoRegistro())->toBe('numero_processo');

    $dados = $fonte->dadosProcessoDe($registros[0]);

    expect($dados['classe'])->toBe('Execução da Pena (Pena Restritiva de Direitos)')
        // dd/mm/aaaa lido por DataBr: `Carbon::parse('10/05/2017')` leria 5 de outubro.
        ->and($dados['distribuicao_em'])->toStartWith('2017-05-10')
        ->and($dados['grau'])->toBe(1)
        ->and($dados['polos'])->toHaveKey('partes');
});

/**
 * 🔴 O SEEU é ÍNDICE NACIONAL, não porta de tribunal — medido: os 7 processos do smoke vieram de
 * três tribunais na MESMA resposta (`4.01`, `4.03`, `4.04`).
 *
 * `TribunalRouter` varre o registry atrás de `FonteProcessual` e casa por `tribunaisAtendidos()`.
 * Declarar aqueles três faria o roteador escolher o SEEU para monitorar um processo do TRF1 — e o
 * SEEU só conhece EXECUÇÃO PENAL, uma fatia estreita, não o acervo do tribunal. A lista vazia é a
 * verdade medida, e é o que separa "alimenta o acervo" de "atende o tribunal".
 */
it('nao entra no roteamento do monitoramento, porque nao e porta de tribunal', function () {
    $fonte = new CnjSeeuProcessosFonte;

    expect($fonte->tribunaisAtendidos())->toBe([]);

    // Um dos números medidos, no grau que a fonte declara: o roteador não pode devolver o SEEU.
    $resolvida = app(TribunalRouter::class)->resolver('00028690720154013310', 1);

    expect($resolvida)->not->toBeInstanceOf(CnjSeeuProcessosFonte::class);
});

// ------------------------------------------------------ a guarda que impede o buraco de voltar

/**
 * Fontes processuais que NÃO alimentam o acervo, cada uma por um motivo DECIDIDO em 2026-09-10.
 * Entrada nova aqui exige decisão humana — é esse o ponto da lista.
 */
const SEM_ACERVO_POR_DECISAO = [
    // Processo ADMINISTRATIVO: não tem número CNJ, tribunal nem grau — as três colunas em que
    // `processos` é modelado. E o monitoramento varre POR TRIBUNAL e vende POR PROCESSO: no acervo
    // eles ganhariam "Monitorar também" que varredura nenhuma honra, que é cobertura falsa.
    'carf_processo',
    'comprot_processo',
    'cade_processos',
    'cvm_processo_administrativo',
    'mp_sp_inquerito_civil',
    // Judiciais ainda FECHADAS na vitrine (manutenção), sem contrato medido que permita declarar
    // tribunal e grau sem inventar:
    //  - `tse_processos`: smoke devolveu 603 — slug não habilitado no token. Pedir liberação à
    //    InfoSimples está vedado ([[feedback-construir-nunca-pedir-liberacao]]), então o caminho é
    //    construir nativo ou tirar da vitrine. Decisão pendente.
    //  - `trf5_processos`: smoke devolveu 615 (origem fora do ar). Inconclusivo, sem cobrança.
    //  - `trf2_processos`: contrato confirmado (612, params `{cnpj}`, preço real R$ 0,24), mas o
    //    alvo do smoke veio NEGATIVO — a forma do registro segue não medida.
    'tse_processos',
    'trf5_processos',
    'trf2_processos',
    // Índice NACIONAL do CNJ, fora da vitrine: mesmo problema de roteamento do SEEU, e sem card
    // que o cliente possa selecionar hoje. Decisão própria quando entrar na vitrine.
    'datajud_historico',
];

/**
 * 🔴 A regra: fonte que o produto mostra como PESQUISA PROCESSUAL alimenta o acervo. Quem não
 * alimenta está na lista acima, com o motivo escrito.
 *
 * Sem esta guarda, a fonte processual nova nasce sem `FonteProcessual`, roda, cobra, e o processo
 * some do acervo sem um erro sequer — foi exatamente assim que as 10 se acumularam.
 */
test('toda fonte processual alimenta o acervo, salvo as excecoes decididas', function () {
    $registry = app(FonteRegistry::class);
    $presenter = app(ResultadoDetalhePresenter::class);
    $ordem = (new ReflectionClass(ResultadoDetalhePresenter::class))->getConstant('ORDEM');

    $semAcervo = [];

    foreach ($ordem as $chave) {
        if (! $presenter->ehPesquisaProcessual($chave)) {
            continue;
        }

        $fonte = $registry->get($chave);

        if ($fonte !== null && ! $fonte instanceof FonteProcessual) {
            $semAcervo[] = $chave;
        }
    }

    sort($semAcervo);
    $esperadas = SEM_ACERVO_POR_DECISAO;
    sort($esperadas);

    expect($semAcervo)->toBe($esperadas);
});

/** A lista de exceções não pode apodrecer: chave que saiu do produto sai daqui junto. */
test('toda excecao declarada ainda existe como fonte registrada', function () {
    $registry = app(FonteRegistry::class);

    foreach (SEM_ACERVO_POR_DECISAO as $chave) {
        expect($registry->get($chave))->not->toBeNull("fonte {$chave} não existe mais");
    }
});
