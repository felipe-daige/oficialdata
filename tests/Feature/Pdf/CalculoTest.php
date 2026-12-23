<?php

use App\Models\CalculoAtualizacao;
use App\Models\Cliente;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Support\Pdf\Calculo;
use App\Support\Pdf\TextoPdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Process\Process;

uses(DatabaseTransactions::class);

beforeEach(function () {
    config(['app.url' => 'https://oficialdata.com.br']);
    $this->amostra = require base_path('tests/Fixtures/pdf/calculo.php');
    $this->ator = User::factory()->create(['name' => 'Marina Duarte Albuquerque', 'oab_numero' => '312456', 'oab_uf' => 'SP']);
    Cliente::create(['user_id' => $this->ator->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181', 'nome' => 'Duarte e Albuquerque Advogados', 'is_empresa_propria' => true]);
    $this->processo = fn (string $classe, array $polos, array $andamentos = []) => tap(Processo::create([
        'user_id' => $this->ator->id, 'numero_cnj' => '10084563120258260100', 'numero_formatado' => '1008456-31.2025.8.26.0100',
        'tribunal' => 'TJSP', 'classe' => $classe, 'vara' => '3ª Vara Cível', 'foro' => 'Foro Central Cível', 'polos' => $polos,
    ]), function (Processo $p) use ($andamentos) {
        foreach ($andamentos as $data => $texto) {
            ProcessoMovimentacao::create(['processo_id' => $p->id, 'data' => $data, 'texto' => $texto, 'hash' => sha1($texto)]);
        }
    });
});

function textoCalculoPdf(string $bytes, string $modo = '-layout'): string
{
    return (new Process(['pdftotext', $modo, '-', '-']))->setInput($bytes)->mustRun()->getOutput();
}

/**
 * Régua de todas as páginas próprias: nada fora da área útil, nada depois do topo do rodapé, nenhum
 * número encostado no vizinho e nenhuma letra abaixo de 12 px.
 *
 * @return list<string> o texto de cada página
 */
function conferirReguaCalculo(string $bytes, int $anexas = 0): array
{
    $xml = new DOMDocument;
    $xml->loadXML(textoCalculoPdf($bytes, '-bbox'), LIBXML_NONET);
    $paginas = $xml->getElementsByTagName('page');
    $total = $paginas->length;
    $fora = $colados = [];
    foreach ($paginas as $i => $pagina) {
        if ($i >= $total - $anexas) {
            break;
        }
        $rodape = [];
        $anterior = null;
        foreach ($pagina->getElementsByTagName('word') as $palavra) {
            [$x, $y, $direita, $base] = array_map(fn ($a) => (float) $palavra->getAttribute($a) / .75, ['xMin', 'yMin', 'xMax', 'yMax']);
            if ($x < 55.5 || $direita > 738.5 || $y < 32 || $base > 1092) {
                $fora[] = [$i + 1, $palavra->textContent, $x, $y];
            }
            if ($base > 1058) {
                $rodape[] = $palavra->textContent;
            } elseif ($anterior && abs($anterior[1] - $y) < 2 && $x - $anterior[2] < 2 && $x > $anterior[2] - 1
                && preg_match('/\d$/', $anterior[0]) && preg_match('/^[\d−-]/u', $palavra->textContent)) {
                $colados[] = [$i + 1, $anterior[0], $palavra->textContent];
            }
            $anterior = [$palavra->textContent, $y, $direita];
        }
        expect(implode(' ', $rodape))->toMatch('/Página '.($i + 1).' de '.$total.'$/u');
    }
    expect($fora)->toBe([])->and($colados)->toBe([]);
    preg_match_all('/([\d.]+) Tf/', TextoPdf::de($bytes), $tamanhos);
    expect(min(array_map('floatval', $tamanhos[1])))->toBeGreaterThanOrEqual(9.0);

    return explode("\f", rtrim(textoCalculoPdf($bytes), "\f"));
}

it('cabe a execução de quatro lançamentos no simples e abre a conta de cada um no completo', function () {
    [$form, $memoria] = ($this->amostra['execucao'])();
    $processo = ($this->processo)('Execução de Título Extrajudicial', ['Exeqte' => 'Comercial Paulista de Tecidos Ltda', 'Exectdo' => 'Rafael Monteiro Siqueira']);

    $simples = conferirReguaCalculo(Calculo::memoria($form, $memoria, 'simples', $this->ator, null, $processo));
    expect($simples)->toHaveCount(1);
    expect($simples[0])->toContain('Memória de Cálculo', 'Execução de Título Extrajudicial', '1008456-31.2025.8.26.0100', 'Exequente',
        'Comercial Paulista de Tecidos Ltda', 'Total Devido em 15/12/2026', 'Os Itens do Art. 798 do CPC', 'Bens à Penhora', 'Não Pesquisados',
        'Demonstrativo do Débito', 'Pagamento com Sinal de Menos', 'Parcela 1 do Contrato', '48.500,00', '− 30.000,00', 'Custas Iniciais',
        'Duarte e Albuquerque Advogados', 'OAB/SP 312.456', 'Confira este Documento', 'Honorários de 10%')
        ->not->toContain('Como Cada Valor Foi Calculado', ' · ', '—');
    expect($simples[0])->toContain(number_format($memoria['total_devido_cents'] / 100, 2, ',', '.'));

    $completo = conferirReguaCalculo(Calculo::memoria($form, $memoria, 'completo', $this->ator, null, $processo));
    expect(count($completo))->toBeGreaterThan(1);
    $resto = implode("\n", array_slice($completo, 1));
    expect($resto)->toContain('Como Cada Valor Foi Calculado', 'A Regra de Cada Coluna', 'De Onde Vêm os Índices', 'IPCA, do IBGE',
        'Base Legal', 'Código de Processo Civil, art. 798.', 'Fator =', 'Abate do Total');
});

it('mostra as datas do cumprimento com o andamento lido e as verbas do Art. 523', function () {
    [$form, $memoria] = ($this->amostra['cumprimento'])();
    $processo = ($this->processo)('Cumprimento de Sentença', ['Exeqte' => 'Beatriz Santos Lima', 'Exectdo' => 'Auto Center Zona Norte Ltda'],
        ['2024-09-03' => 'Citação realizada', '2025-06-12' => 'Sentença de procedência', '2026-10-20' => 'Intimação para pagamento']);

    $paginas = conferirReguaCalculo(Calculo::memoria($form, $memoria, 'completo', $this->ator, null, $processo));
    expect($paginas[0])->toContain('Cumprimento de Sentença', 'Os Itens do Art. 524 do CPC', 'Correção Desde', 'Juros Desde', 'Citação',
        'Multa, Art. 523, §1º', 'Honorários, Art. 523, §1º', 'Base do Art. 523, com as Custas', 'Honorários da Sentença');
    $resto = implode("\n", array_slice($paginas, 1));
    expect($resto)->toContain('Datas do Processo', 'Lida dos Andamentos', 'Sentença', '15 Dias do Art. 523', 'Súmula 54',
        'Custas Não Levam Juros de Mora');
});

it('resume 58 lançamentos e 4 partes na P1 e transporta o subtotal para a página certa', function () {
    [$form, $memoria] = ($this->amostra['limite'])();
    $processo = ($this->processo)('Execução de Título Extrajudicial', [
        'Exeqte' => 'Banco Industrial e Comercial do Interior Paulista S.A.',
        'Exectdo' => ['Indústria Metalúrgica Vale do Paraíba Ltda', 'José Carlos Ferreira da Silva Neto', 'Maria Aparecida Ferreira da Silva'],
    ]);

    $paginas = conferirReguaCalculo(Calculo::memoria($form, $memoria, 'completo', $this->ator, null, $processo));
    $total = number_format($memoria['total_devido_cents'] / 100, 2, ',', '.');
    expect($paginas[0])->toContain('Resumo por Tipo', 'Polo', 'CPF ou CNPJ', 'Indústria Metalúrgica Vale do Paraíba Ltda',
        'Maria Aparecida Ferreira da Silva', 'O IPCA de 12/2026 ainda não saiu:', $total)
        ->and(strlen($total))->toBeGreaterThan(15);
    // O aviso do motor pode descer para a continuação; o índice atrasado fica na P1.
    expect(implode("\n", $paginas))->toContain('A Taxa Legal (Lei 14.905) só vale a partir de 30/08/2024');
    $continua = implode("\n", array_slice($paginas, 1));
    expect($continua)->toContain('Linha dos Índices', 'Mês Sem Índice Publicado', 'Demonstrativo Completo', 'Duplicata Mercantil 4157');

    $transportes = 0;
    foreach ($paginas as $i => $pagina) {
        if (preg_match('/A Transportar para a Pág\. (\d+)/u', $pagina, $m)) {
            $transportes++;
            expect((int) $m[1])->toBe($i + 2);
            expect($paginas[$i + 1])->toContain('Transportado da Pág. '.($i + 1));
        }
    }
    expect($transportes)->toBeGreaterThan(0);
    preg_match('/Lista Completa na Página (\d+)/u', $paginas[0], $lista);
    expect($paginas[(int) $lista[1] - 1])->toContain('Demonstrativo Completo');
});

it('recorta a lista acima de 150 lançamentos, declara o recorte e soma todos abaixo de 128 MiB', function () {
    [$form, $memoria] = ($this->amostra['limite'])(160);
    gc_collect_cycles();
    memory_reset_peak_usage();
    $pdf = Calculo::memoria($form, $memoria, 'simples', $this->ator);
    expect(memory_get_peak_usage(true))->toBeLessThan(128 * 1024 * 1024);

    $paginas = conferirReguaCalculo($pdf);
    expect($paginas[0])->toContain('Recortado:', 'a lista mostra 150 de 160 lançamentos', number_format($memoria['total_devido_cents'] / 100, 2, ',', '.'));
    expect(end($paginas))->toContain('Fim do Recorte, 150 de 160.')->not->toContain('Duplicata Mercantil 4250');
});

it('estima o custo de 18 meses com picos, contas e o líquido do reembolso', function () {
    [$form, $memoria] = ($this->amostra['custo'])(18);

    $paginas = conferirReguaCalculo(Calculo::custo($form, $memoria, $this->ator));
    expect($paginas)->toHaveCount(2);
    expect($paginas[0])->toContain('Custo do Processo', 'Estimativa, Não É Cobrança', 'Ação Revisional, Construtora Horizonte',
        '5012345-67.2026.8.26.0114', 'Custo Líquido em 18 Meses', 'Reembolsável', 'Para Onde Vai o Dinheiro', 'Quando o Dinheiro Sai',
        'Custo de Cada Mês', 'Perito Contábil', number_format($memoria['custo_liquido_cents'] / 100, 2, ',', '.'));
    // As premissas descem para a página 2 quando o gráfico ocupa a sobra da P1.
    expect($paginas[1])->toContain('Premissas', 'Dias Úteis por Mês', 'A Conta de Cada Custo', '2 Pessoas × 1,5 h por Dia Útil × 21 Dias Úteis', '× 50% Deste',
        '1 × R$ 18.500,00, no Mês 6', 'R$ 150,00 por Mês × 18 Meses', '12 h no Total × R$ 60,00, no Mês 3', 'Custo Líquido',
        number_format($memoria['total_cents'] / 100, 2, ',', '.'));
});

it('agrupa por trimestre o custo de 60 meses', function () {
    [$form, $memoria] = ($this->amostra['custo'])(60, 9);

    $paginas = conferirReguaCalculo(Calculo::custo($form, $memoria, $this->ator));
    expect($paginas[0])->toContain('Por Trimestre', 'Ano 1', 'Ano 5', 'Trimestre do Processo');
});

it('mantém o Nº do cálculo salvo e sobe a versão só quando a conta concluída muda', function () {
    $payload = [
        'titulo' => 'Execução', 'regime' => 'selic_pura', 'data_correcao' => '2024-12-01', 'valor_causa_base_cents' => 0,
        'lancamentos' => [['tipo' => 'debito', 'descricao' => 'Principal', 'valor_cents' => 100000, 'data' => '2024-01-01']],
    ];
    $id = $this->actingAs($this->ator)->postJson(route('app.atualizacao-judicial.store'), $payload)->assertOk()->json('id');
    $calculo = CalculoAtualizacao::findOrFail($id);
    expect($calculo->versao)->toBe(1);

    $this->travel(11)->minutes();
    $this->putJson(route('app.atualizacao-judicial.update', $id), ['titulo' => 'Outro título'] + $payload)->assertOk();
    expect($calculo->fresh()->versao)->toBe(1);

    $this->travel(11)->minutes();
    $mudado = array_replace_recursive($payload, ['lancamentos' => [['valor_cents' => 150000]]]);
    $this->putJson(route('app.atualizacao-judicial.update', $id), $mudado)->assertOk();
    $this->putJson(route('app.atualizacao-judicial.update', $id), array_replace_recursive($mudado, ['lancamentos' => [['valor_cents' => 160000]]]))->assertOk();
    expect($calculo->fresh()->versao)->toBe(2);

    $pdf = fn () => $this->post(route('app.atualizacao-judicial.exportar.pdf'), $mudado + ['calculo_id' => $id, 'modelo_pdf' => 'simples'])
        ->assertOk()->assertHeader('content-disposition', 'attachment; filename="atualizacao-judicial-simples.pdf"')->getContent();
    $texto = textoCalculoPdf($pdf());
    expect($texto)->toContain('Versão 2', 'Marina Duarte Albuquerque, OAB/SP 312.456')
        ->and(preg_match('/OD-[A-F0-9]{4}-[A-F0-9]{4}-[A-F0-9]{4}/', $texto, $numero))->toBe(1);
    expect(textoCalculoPdf($pdf()))->toContain($numero[0]);

    $alheio = User::factory()->create();
    $semDono = textoCalculoPdf($this->actingAs($alheio)->post(route('app.atualizacao-judicial.exportar.pdf'), $mudado + ['calculo_id' => $id])->assertOk()->getContent());
    expect($semDono)->not->toContain($numero[0], 'Versão');
});
