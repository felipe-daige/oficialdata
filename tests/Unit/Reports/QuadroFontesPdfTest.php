<?php

use App\Support\CertidaoBadge;
use App\Support\Reports\QuadroFontesPdf;

/**
 * Lote 1135 (13/11/2026): 31 pesquisas processuais viravam 26 páginas de cartões iguais. O quadro
 * resume cada fonte numa linha e só detalha a que tem conteúdo além do veredito.
 */
function quadroBloco(string $chave, string $titulo, ?array $badge, array $itens = [], array $extra = []): array
{
    return array_merge(['chave' => $chave, 'titulo' => $titulo, 'badge' => $badge, 'itens' => $itens, 'listas' => []], $extra);
}

it('agrupa pelo assunto, sobe o que exige leitura e não detalha fonte que só tem veredito', function () {
    $nota = 'Esta consulta é uma PESQUISA, não uma certidão.';
    $limpo = fn (string $chave, string $titulo) => quadroBloco($chave, $titulo, ['label' => 'Sem processos', 'hex' => CertidaoBadge::HEX_REGULAR], [
        ['label' => 'Situação informada', 'valor' => 'Negativa'], ['label' => 'Total de registros', 'valor' => '0'],
    ], ['nota' => $nota, 'ressalvas_leitura' => [['texto' => 'Só o acervo e-SAJ.']]]);

    $quadro = QuadroFontesPdf::de([
        $limpo('tjal', 'TJAL / e-SAJ — Processos do 1º grau'),
        quadroBloco('tjsp', 'TJSP / e-SAJ — Processos do 1º grau', ['label' => 'Indeterminada', 'hex' => CertidaoBadge::HEX_INDETERMINADO, 'motivo' => 'Consulta parcial.'], [
            ['label' => 'Situação informada', 'valor' => 'INDETERMINADO'],
        ], ['nota' => $nota]),
        quadroBloco('tjmg', 'TJMG / eproc — Processos do 1º grau', ['label' => '2 processos', 'hex' => CertidaoBadge::HEX_IRREGULAR], [
            ['label' => 'Total de registros', 'valor' => '2'],
        ], ['listas' => [['titulo' => 'Processos', 'linhas' => ['0001', '0002']]], 'nota' => $nota]),
        quadroBloco('cnd_federal', 'CND Federal', ['label' => 'Regular', 'hex' => CertidaoBadge::HEX_REGULAR], [
            ['label' => 'Validade', 'valor' => '17/03/2027'],
        ]),
    ], fn (string $chave) => $chave === 'cnd_federal' ? 'Certidões federais' : 'Pesquisas processuais');

    expect($quadro['total'])->toBe(4)
        ->and(array_column($quadro['apontamentos'], 'titulo'))->toBe(['TJMG / eproc — Processos do 1º grau'])
        ->and(array_column($quadro['pendentes'], 'titulo'))->toBe(['TJSP / e-SAJ — Processos do 1º grau'])
        ->and($quadro['pendentes'][0]['motivo'])->toBe('Consulta parcial.');

    // Um grupo por assunto; dentro dele, apontamento → não confirmada → limpa.
    expect(array_column($quadro['grupos'], 'tema'))->toBe(['Pesquisas processuais', 'Certidões federais'])
        ->and(array_column($quadro['grupos'][0]['linhas'], 'orgao'))->toBe(['TJMG / eproc', 'TJSP / e-SAJ', 'TJAL / e-SAJ'])
        ->and($quadro['grupos'][0]['linhas'][2]['complemento'])->toBe('Processos do 1º grau')
        ->and($quadro['grupos'][0]['com_registros'])->toBeTrue()
        ->and($quadro['grupos'][1]['com_registros'])->toBeFalse();

    // Só ganha cartão quem tem conteúdo: o apontamento (lista) e a certidão (validade).
    expect(array_column($quadro['detalhados'], 'chave'))->toBe(['tjmg', 'cnd_federal'])
        ->and($quadro['grupos'][0]['linhas'][2]['cartao'])->toBeNull()
        ->and($quadro['grupos'][0]['linhas'][0]['cartao'])->toBe(1);

    // O aviso repetido é dito uma vez, com a contagem, e sai do cartão; a ressalva vira nota numerada.
    expect($quadro['notas'])->toBe([['texto' => $nota, 'fontes' => 3]])
        ->and($quadro['detalhados'][0]['nota'])->toBeNull()
        ->and($quadro['leituras'])->toBe(['Só o acervo e-SAJ.'])
        ->and($quadro['grupos'][0]['linhas'][2]['marcas'])->toBe([1]);
});

it('fonte paga ainda em emissão ou não consultada conta como não confirmada, nunca como limpa', function () {
    $quadro = QuadroFontesPdf::de([
        quadroBloco('inteiro_teor', 'Certidão de inteiro teor', null, [], ['status_consulta' => 'EM_EMISSAO']),
        quadroBloco('crf_fgts', 'CRF FGTS', ['label' => 'Não consultada', 'hex' => CertidaoBadge::HEX_NEUTRO]),
        quadroBloco('jucesp', 'JUCESP', null, [['label' => 'Status da consulta', 'valor' => 'Empresa localizada']]),
    ], fn () => 'Outras consultas');

    expect(array_column($quadro['pendentes'], 'titulo'))->toBe(['Certidão de inteiro teor', 'CRF FGTS'])
        ->and($quadro['apontamentos'])->toBe([])
        ->and($quadro['grupos'][0]['linhas'][2]['rotulo'])->toBe('Empresa localizada');
});

it('valor a receber no Banco Central é achado a favor, fora da conta de apontamentos', function () {
    $quadro = QuadroFontesPdf::de([
        quadroBloco('bcb_valores_receber', 'Banco Central — Valores a Receber', ['label' => 'Valores a receber', 'hex' => CertidaoBadge::HEX_IRREGULAR]),
        quadroBloco('protestos', 'Protestos', ['label' => 'Irregular', 'hex' => CertidaoBadge::HEX_IRREGULAR]),
    ], fn () => 'Outras consultas');

    expect(array_column($quadro['apontamentos'], 'titulo'))->toBe(['Protestos'])
        ->and(array_column($quadro['achados'], 'titulo'))->toBe(['Banco Central — Valores a Receber'])
        ->and($quadro['achados'][0]['hex'])->not->toBe(CertidaoBadge::HEX_IRREGULAR)
        ->and($quadro['achados'][0]['cartao'])->not->toBeNull();
});
