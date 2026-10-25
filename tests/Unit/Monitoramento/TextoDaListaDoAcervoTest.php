<?php

use App\Support\Monitoramento\RecenciaMovimentacao;
use App\Support\Monitoramento\TextoProcessual;
use App\Support\Monitoramento\TipoMovimentacao;
use Carbon\CarbonImmutable;

/**
 * Texto da lista do acervo em tabela: classe/assunto/comarca limpos, etiqueta do tipo da
 * movimentação e "há quanto tempo". Exemplos tirados dos formatos reais da base (2026-10-25).
 *
 * Spec: docs/produtos/monitoramento-processos/acervo-por-cliente.md#lista-em-tabela--25102026
 */
dataset('classes', [
    ['EXECUÇÃO FISCAL (1116)', 'Execução Fiscal'],
    ['[CÍVEL] EXECUÇÃO FISCAL (1116)', 'Execução Fiscal'],
    ['EMBARGOS À EXECUÇÃO FISCAL', 'Embargos à Execução Fiscal'],
    ['PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL', 'Procedimento do Juizado Especial Cível'],
    ['APELAÇÃO / REMESSA NECESSÁRIA (1728)', 'Apelação / Remessa Necessária'],
    ['Procedimento Comum Cível', 'Procedimento Comum Cível'],
    [null, ''],
]);

test('classe sai sem código, sem prefixo de competência e sem caixa alta', function (?string $bruto, string $esperado) {
    expect(TextoProcessual::classe($bruto))->toBe($esperado);
})->with('classes');

dataset('assuntos', [
    'tronco → folha, parêntese cortado' => ['DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS/ Imposto sobre Circulação de Mercadorias (5946', 'ICMS'],
    'folha → tronco' => ['ICMS/ Imposto sobre Circulação de Mercadorias, Impostos, DIREITO TRIBUTÁRIO', 'ICMS'],
    'folha mais específica fica inteira' => ['DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS/ Imposto sobre Circulação de Mercadorias (5946) - ICMS / Incidência Sobre o Ativo Fixo (10531', 'ICMS / Incidência Sobre o Ativo Fixo'],
    'dois assuntos colados' => ['DIREITO PROCESSUAL CIVIL E DO TRABALHO (8826) - Tutela Provisória (9192) - Tutela de Evidência (12417 DIREITO PROCESSUAL CIVIL E DO TRABALHO (8826) - Mandado de Segurança (12940)…', 'Tutela de Evidência'],
    'ramo depois de vírgula não corta' => ['Confissão/Composição de Dívida, Espécies de Contratos, Obrigações, DIREITO CIVIL', 'Confissão/Composição de Dívida'],
    'lista sem ramo' => ['Acidente de trânsito, Indenização por dano material', 'Acidente de trânsito, Indenização por dano material'],
    'simples' => ['Dívida Ativa', 'Dívida Ativa'],
    'vazio' => ['', ''],
]);

test('assunto vira a folha da árvore', function (string $bruto, string $esperado) {
    expect(TextoProcessual::assunto($bruto))->toBe($esperado);
})->with('assuntos');

test('comarca curta para a coluna do tribunal', function () {
    expect(TextoProcessual::comarca('Foro de Americana'))->toBe('Americana')
        ->and(TextoProcessual::comarca('SALVADOR'))->toBe('Salvador')
        ->and(TextoProcessual::comarca('Brasília - Fórum Des. José Júlio Leal Fagundes'))->toBe('Brasília')
        ->and(TextoProcessual::comarca('Tribunal Regional Federal da 1ª Região'))->toBe('')
        ->and(TextoProcessual::comarca(null))->toBe('');
});

dataset('movimentacoes', [
    ['Expedida/certificada a intimação eletrônica - Despacho/Decisão Refer. ao Evento 12', 'Intimação', 'laranja'],
    ['Conclusos para decisão', 'Aguardando decisão', 'ambar'],
    ['Autos Conclusos — P/ DESPACHO', 'Aguardando decisão', 'ambar'],
    ['Suspensão/Sobrestamento do Processo', 'Suspenso', 'ambar'],
    ['Término da suspensão do processo', 'Retomado', 'verde'],
    ['Distribuído por sorteio', 'Distribuído', 'verde'],
    ['Redistribuído por direcionamento', 'Expediente', 'neutro'],
    ['Extinta a execução ou o cumprimento da sentença', 'Encerramento', 'roxo'],
    ['Transitado em Julgado', 'Encerramento', 'roxo'],
    ['Decisão interlocutória', 'Decisão', 'roxo'],
    ['Proferido despacho de mero expediente', 'Despacho', 'roxo'],
    ['Expedição de sentença.', 'Sentença', 'roxo'],
    ['Remetidos os Autos (em grau de recurso) para o 2º Grau', 'Mudou de instância', 'azul'],
    ['Recebidos os autos do Tribunal de Justiça', 'Mudou de instância', 'azul'],
    ['Recebidos os Autos do Juiz de Direito', 'Expediente', 'neutro'],
    ['AGRAVO INTERNO', 'Recurso', 'azul'],
    ['Baixa Definitiva', 'Arquivado', 'cinza'],
    ['Processo desarquivado', 'Retomado', 'verde'],
    ['Certidão de Publicação Expedida Relação: 2555/2026', 'Publicação', 'laranja'],
    ['Prazo alterado automaticamente em razão de feriado', 'Prazo', 'laranja'],
    ['Suspensão do prazo', 'Prazo', 'laranja'],
    ['Juntada de Petição de embargos de declaração', 'Expediente', 'neutro'],
    ['Solicitado o envio dos autos', 'Expediente', 'neutro'],
    ['Autos incluídos no Juízo 100% Digital', 'Expediente', 'neutro'],
]);

test('etiqueta do tipo pela palavra que vem primeiro', function (string $texto, string $rotulo, string $cor) {
    expect(TipoMovimentacao::de($texto))->toMatchArray(['rotulo' => $rotulo, 'cor' => $cor]);
})->with('movimentacoes');

test('há quanto tempo, no dia de São Paulo', function () {
    $hoje = CarbonImmutable::parse('2026-10-25 10:00', 'America/Sao_Paulo');

    expect(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2026-10-25'), $hoje))->toBe('hoje')
        ->and(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2026-10-24'), $hoje))->toBe('ontem')
        ->and(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2026-10-21'), $hoje))->toBe('há 4 dias')
        ->and(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2026-08-20'), $hoje))->toBe('há 2 meses')
        ->and(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2025-10-27'), $hoje))->toBe('há 1 ano')
        ->and(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2025-05-12'), $hoje))->toBe('há 1 ano')
        ->and(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2023-10-01'), $hoje))->toBe('há 3 anos')
        ->and(RecenciaMovimentacao::cortes($hoje))->toBe(['recente' => '2026-09-25', 'parado' => '2026-04-26']);

    // 01:00 UTC ainda é dia 24 em São Paulo.
    $madrugada = CarbonImmutable::parse('2026-10-25 01:00', 'UTC');
    expect(RecenciaMovimentacao::relativo(CarbonImmutable::parse('2026-10-24'), $madrugada))->toBe('hoje');
});

test('nome de parte sai da caixa alta e mantém siglas', function () {
    expect(TextoProcessual::nome('ESTADO DE MINAS GERAIS'))->toBe('Estado de Minas Gerais')
        ->and(TextoProcessual::nome('INSTITUTO NACIONAL DO SEGURO SOCIAL - INSS'))->toBe('Instituto Nacional do Seguro Social - INSS')
        ->and(TextoProcessual::nome('BUNGE ALIMENTOS S A'))->toBe('Bunge Alimentos S/A')
        ->and(TextoProcessual::nome('Atacadão S/A'))->toBe('Atacadão S/A')
        ->and(TextoProcessual::nome(null))->toBe('');
});

test('assunto sem ponta solta e siglas sem vogal preservadas', function () {
    expect(TextoProcessual::assunto('DIREITO TRIBUTÁRIO (14) - Impostos (5916) - ICMS / Incidência Sobre o Ativo Fixo (10531 -'))
        ->toBe('ICMS / Incidência Sobre o Ativo Fixo')
        ->and(TextoProcessual::assunto('CF 1988; CTN; SUM 589 STF'))->toBe('CF 1988; CTN; Sum 589 STF');
});
