<?php

use App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;

it('separa o status do envio STJ STF da situação dos autos', function (string $envio, string $situacao) {
    $html = '<span id="span_proc_numero">0000001-00.2026.8.09.0001</span>'
        .'<fieldset id="stjstf"><legend>STJ | STF</legend><div>Status</div><span>'.$envio.'</span></fieldset>'
        .'<fieldset><legend>Outras Informações</legend><div>Status</div><span class="span1">'.$situacao.'</span></fieldset>';

    expect((new ProjudiTjgoResultadoParser)->ficha($html)['situacao'])->toBe($situacao);
})->with([
    ['Falha', 'Ativo'],
    ['Sucesso', 'Ativo'],
    ['Sucesso', 'Arquivado'],
]);

it('não inventa situação processual quando só há status do envio STJ STF', function () {
    $html = '<span id="span_proc_numero">0000001-00.2026.8.09.0001</span>'
        .'<fieldset id="stjstf"><legend>STJ | STF</legend><div>Status</div><span>Sucesso</span></fieldset>';

    expect((new ProjudiTjgoResultadoParser)->ficha($html))->not->toHaveKey('situacao');
});

/**
 * FICHA do processo no Projudi (TJGO) — `POST /BuscaProcesso` com `Id_Processo`.
 *
 * Capturas REAIS de 2026-09-22, com CPF de advogado, nome de pessoa física e coluna de servidor
 * trocados por marcadores: `1grau` e `julgado_2grau` da busca do Banco do Brasil, `camara` da busca
 * do Estado de Goiás (`7085858-12.2011.8.09.0051`, parado na 3ª Câmara Cível). Ver
 * docs/provedores/tjgo/projudi.md.
 */
function tjgoFicha(string $nome): array
{
    // Fixture em ISO-8859-1, como a origem serve; quem converte em produção é o provider.
    $html = file_get_contents(base_path("tests/Fixtures/Consultas/tjgo_projudi_ficha_{$nome}.html"));

    return (new ProjudiTjgoResultadoParser)->ficha(mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1'));
}

it('lê os dados da ficha: classe, assunto, serventia, valor, status e fase', function () {
    $f = tjgoFicha('julgado_2grau');

    expect($f['processo'])->toBe('5389361-43.2013.8.09.0144')
        ->and($f['classe'])->toBe('Procedimento Comum Cível')
        ->and($f['assunto'])->toBe('Abono Pecuniário (Art. 78 Lei 8.112/1990) - Lei 8112/90')
        ->and($f['foro'])->toBe('Silvânia')
        ->and($f['vara'])->toBe('Vara das Fazendas Públicas')
        ->and($f['valor_causa'])->toBe(4775.33)
        ->and($f['valor_acao'])->toBe('R$ 4.775,33')
        ->and($f['data_distribuicao'])->toBe('22/10/2013 09:42:44')
        ->and($f['situacao'])->toBe('Ativo')
        ->and($f['fase_processual'])->toBe('Conhecimento')
        ->and($f['area'])->toBe('Cível');
});

it('marca o grau pela serventia e guarda que o processo já foi julgado no 2º grau', function () {
    $f = tjgoFicha('julgado_2grau');

    expect($f['grau'])->toBe(1)
        ->and($f['julgado_segundo_grau'])->toBeTrue();
});

it('processo sem passagem pelo tribunal sai 1º grau e sem recurso', function () {
    $f = tjgoFicha('1grau');

    expect($f['grau'])->toBe(1)
        ->and($f['julgado_segundo_grau'])->toBeFalse()
        ->and($f)->not->toHaveKey('recursos')
        ->and($f['foro'])->toBe('Goiânia')
        ->and($f['classe'])->toBe('Execução Fiscal');
});

it('processo parado na Câmara: o bloco "Dados Recurso" dá o 2º grau, não a serventia de origem', function () {
    // 🔴 Medido: no 2º grau a ficha NÃO troca `Serventia` pela Câmara — ganha `Serventia Recurso`
    // e o campo antigo vira `Serventia Origem`. A primeira versão procurava só `Serventia` e
    // devolvia o processo SEM grau e SEM vara.
    $f = tjgoFicha('camara');

    expect($f['processo'])->toBe('7085858-12.2011.8.09.0051')
        ->and($f['grau'])->toBe(2)
        ->and($f['vara'])->toBe('3ª Câmara Cível')
        ->and($f['foro'])->toBe('Goiânia')
        ->and($f['serventia_origem'])->toBe('Goiânia - 2ª Vara da Fazenda Pública Estadual')
        ->and($f['recurso_autuado_em'])->toBe('10/07/2026 17:14:31')
        // A classe e o assunto são os do RECURSO (primeiro bloco); a da ação vai à parte.
        ->and($f['classe'])->toBe('Apelação / Remessa Necessária')
        ->and($f['classe_origem'])->toBe('Procedimento Comum Cível')
        ->and($f['valor_causa'])->toBe(77487111.52)
        ->and($f['julgado_segundo_grau'])->toBeTrue()
        ->and($f['recursos'][0])->toBe([
            'classe' => 'Apelação / Remessa Necessária',
            'orgao' => '3ª Câmara Cível',
            'relator' => 'SERGIO BRITO TEIXEIRA E SILVA',
            'distribuido_em' => collect($f['ultimas_movimentacoes'])->first(fn ($m) => str_starts_with($m['movimento'], 'Recurso Distribuído'))['data'],
        ]);
});

it('extrai o recurso das movimentações: classe, órgão, relator e data', function () {
    $f = tjgoFicha('julgado_2grau');

    expect($f['recursos'])->toBe([[
        'classe' => 'Apelação Cível',
        'orgao' => '10ª Câmara Cível',
        'relator' => 'SILVÂNIO DIVINO DE ALVARENGA',
        'distribuido_em' => '21/03/2025',
    ]]);
});

it('lê a trilha inteira de movimentações, da mais nova para a mais antiga', function () {
    $movs = tjgoFicha('julgado_2grau')['ultimas_movimentacoes'];

    expect($movs)->toHaveCount(152)
        ->and($movs[0]['data'])->toBe('02/09/2026')
        ->and($movs[0]['evento'])->toBe(152)
        ->and($movs[0]['movimento'])->toStartWith('Intimação Efetivada — Disponibilizada no primeiro')
        ->and(collect($movs)->firstWhere('evento', 84)['movimento'])
        ->toBe('Recurso Distribuído — 10ª Câmara Cível (Normal) - Distribuído para: SILVÂNIO DIVINO DE ALVARENGA')
        ->and(collect($movs)->firstWhere('evento', 83)['movimento'])->toBe('Nota de Foro Expedida');
});

it('nunca inventa grau: serventia desconhecida ou ausente não afirma instância', function () {
    $parser = new ProjudiTjgoResultadoParser;

    expect($parser->ficha('<html>sem ficha</html>'))->toBe([])
        ->and($parser->orgaoDoRecurso('3ª Câmara Cível (Conexão Relator) 7061504.13.2010'))->toBe(['3ª Câmara Cível', ''])
        ->and($parser->classeDoRecurso('(Recurso PROCESSO CÍVEL -> Recursos -> Recurso Apelação (CPC))'))->toBe('Recurso Apelação (CPC)')
        ->and($parser->grauDaServentia('1ª Turma Recursal dos Juizados Especiais'))->toBeNull()
        ->and($parser->grauDaServentia(''))->toBeNull()
        ->and($parser->grauDaServentia('Gabinete do Desembargador Fulano'))->toBe(2)
        ->and($parser->grauDaServentia('Órgão Especial'))->toBe(2)
        ->and($parser->grauDaServentia('Anápolis - 2ª Vara Cível'))->toBe(1)
        ->and($parser->grauDaServentia('Itapuranga - Juizado Especial Cível'))->toBe(1)
        // Unidade de COMARCA sem "Vara" no nome (medido 2026-09-23, 8 de 45 processos do Estado de
        // Goiás): a comarca na frente é o que a separa de órgão do tribunal.
        ->and($parser->grauDaServentia('Goiânia - Central de Controle, Automação e Expedição de RPVs'))->toBe(1)
        ->and($parser->grauDaServentia('Goiânia - 1ª Turma Recursal dos Juizados Especiais'))->toBeNull()
        ->and($parser->grauDaServentia('Central de Precatórios'))->toBeNull();
});

function tjgoResponsaveis(string $grau): array
{
    $html = file_get_contents(base_path("tests/Fixtures/Consultas/tjgo_projudi_responsaveis_{$grau}.html"));

    return (new ProjudiTjgoResultadoParser)->responsaveis(mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1'));
}

it('lê o JUIZ da página "Responsáveis pelo Processo" — a ficha não traz o magistrado', function () {
    expect(tjgoResponsaveis('1grau'))->toBe(['juiz' => 'Vinícius Caldas da Gama e Abreu']);
});

it('no 2º grau o responsável é o RELATOR, com a substituição do jeito que a origem escreve', function () {
    expect(tjgoResponsaveis('2grau'))->toBe([
        'relator' => 'Sebastião José de Assis Neto substituindo SERGIO BRITO TEIXEIRA E SILVA',
    ]);
});

it('página sem tabela de responsáveis não inventa magistrado', function () {
    expect((new ProjudiTjgoResultadoParser)->responsaveis('<html>erro</html>'))->toBe([]);
});

it('"Magistrado UPJ" é o juiz do processo — nas unidades de processamento conjunto o cargo muda de nome', function () {
    // Medido em 2026-09-22 (Estado de Goiás): 2 de 13 processos de 1º grau saíam SEM juiz porque
    // o parser só aceitava o cargo "Juiz".
    expect(tjgoResponsaveis('upj'))->toBe(['juiz' => 'Mariuccia Benicio Soares Miguel']);
});

it('lê os nomes dos polos quando a consulta por número retorna apenas a ficha', function () {
    $html = file_get_contents(base_path('tests/Fixtures/Consultas/tjgo_projudi_ficha_1grau.html'));
    $p = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html);
    expect($p['polo_ativo'])->toBe('MUNICIPIO DE GOIANIA')
        ->and($p['polo_passivo'])->toContain('BANCO DO BRASIL')
        ->and($p['partes_rotulos'])->toBe(['polo_ativo', 'polo_passivo']);
});
