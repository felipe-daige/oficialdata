<?php

use App\Services\Relatorios\Conhecer\CadeiaSocietaria;
use App\Services\Relatorios\Conhecer\ResultadoConhecer;

require_once __DIR__.'/apoio-conhecer.php';

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

// O resultado do Conhecer lido do que os lotes e as buscas locais gravaram. Nada aqui consulta origem.

beforeEach(fn () => config()->set('consultas.ofac_sancoes_provider', 'listas_publicas'));

function creMontar(string $tipo = 'PJ', array $dados = [], array $comp = [], array $ident = []): array
{
    $r = app(ResultadoConhecer::class)->montar(crePedido($tipo, $dados, $comp, $ident));

    // Vale para toda árvore montada neste arquivo.
    array_walk_recursive($r, function ($v) {
        if (is_string($v)) {
            expect($v)->not->toContain('·')->not->toContain('—')
                ->not->toContain('529.982.247-25')->not->toContain('52998224725');
        }
    });
    expect(array_column($r['partes'], 'chave'))->toBe(['identidade', 'vinculos', 'dividas', 'processos', 'trabalhista', 'integridade'])
        ->and(mb_strlen($r['resposta']['frase']))->toBeLessThanOrEqual(90)->toBeGreaterThan(5)
        ->and(count($r['tarefas']))->toBeLessThanOrEqual(5)
        ->and(array_unique(array_column($r['achados'], 'chave')))->toHaveCount(count($r['achados']));
    foreach ($r['tarefas'] as $t) {
        // O passo diz o que achamos; não manda procurar fora nem cita página, que é de quem mostra.
        expect(array_keys($t))->toBe(['chave', 'titulo', 'texto', 'acao', 'alvo', 'achados'])->and($t['texto'].$t['acao'])->not->toMatch('/Pág|Veja|no site|certidão do processo|advogado/u')
            ->and(array_diff($t['achados'], array_column($r['achados'], 'chave')))->toBe([]);
        expect($t['alvo'] === null || in_array($t['alvo'], array_column($r['achados'], 'chave'), true))->toBeTrue();
    }

    return $r;
}

function creParte(array $r, string $chave): array
{
    return collect($r['partes'])->firstWhere('chave', $chave);
}

function creFonte(array $r, string $chave): array
{
    return collect($r['fontes'])->firstWhere('chave', $chave);
}

function creCampos(array $achado): array
{
    return array_column($achado['campos'], 1, 0);
}

function creProcesso(array $extra = []): array
{
    return ['tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'registros' => [
        $extra + ['processo' => '1000001-11.2024.8.26.0100', 'classe' => 'Execução de Título Extrajudicial', 'distribuicao' => '05/02/2024 às 10:00 - Livre']]]];
}

it('tudo limpo: Nada Contra, seis partes certas e nenhuma tarefa', function (string $tipo) {
    $r = creMontar($tipo);

    expect($r['resposta'])->toMatchArray(['codigo' => 'nada', 'rotulo' => 'Nada Contra', 'motivos' => []])
        ->and(array_column($r['partes'], 'tom'))->toBe(array_fill(0, 6, 'ok'))
        ->and($r['tarefas'])->toBe([])->and($r['achados'])->toBe([])
        ->and($r['totais']['responderam'])->toBe($r['totais']['total'])
        ->and($r['pergunta'])->toBe('Posso Aceitar Este Cliente?')
        ->and($r['credito'])->toBeNull()->and($r)->not->toHaveKey('decisao');
})->with(['PJ', 'PF']);

it('as perguntas são as da empresa e as da pessoa', function () {
    expect(array_column(creMontar('PJ')['partes'], 'pergunta'))->toBe(['A Empresa Existe?', 'Quem Manda Nela?', 'Deve Para Alguém?',
        'Está Sendo Processada?', 'Deve a Funcionários?', 'Tem Sanção ou Político?'])
        ->and(array_column(creMontar('PF')['partes'], 'pergunta'))->toBe(['O CPF Está Regular?', 'Tem Empresas?', 'Deve Para Alguém?',
            'Está Sendo Processada?', 'Deve a Funcionários?', 'Tem Sanção ou É Político?']);
});

it('dívida na PGFN pede conferência, com credor, valor e data', function () {
    $r = creMontar(dados: ['pgfn_devedores' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'total_divida' => 480000.0, 'posicao' => '30/09/2026',
        'registros' => [['descricao' => 'Previdenciário', 'total' => 480000.0, 'debitos' => [
            ['inscricao' => '80224165738', 'valor_divida' => 480000.0, 'situacao' => 'ATIVA AJUIZADA', 'data_inscricao' => '2023-04-10']]]]]]);
    $divida = $r['achados'][0];

    expect($r['resposta']['codigo'])->toBe('conferir')
        ->and(creParte($r, 'dividas'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Sim, R$ 480.000,00'])
        ->and($divida)->toMatchArray(['tipo' => 'divida', 'titulo' => 'Dívida de R$ 480.000,00', 'tom' => 'alerta'])
        ->and(creCampos($divida))->toMatchArray(['Credor' => 'União, Dívida Ativa (PGFN)', 'Valor' => 'R$ 480.000,00', 'Data' => '10/04/2023', 'Inscrição' => '80224165738'])
        ->and($r['tarefas'][0]['alvo'])->toBe($divida['chave'])
        ->and(collect($r['linha_do_tempo'])->firstWhere('ano', 2023)['texto'])->toContain('Dívida');
});

it('dívida da revenda, sem data por inscrição, diz Não Informado', function () {
    $r = creMontar(dados: ['cadin_nacional' => ['status' => 'Positiva', 'nada_consta' => false, 'valor_total' => 'R$ 6.011,53',
        'registros' => [['origem' => 'Procuradoria-Geral da Fazenda Nacional', 'inscricao' => '132', 'valor' => 'R$ 6.011,53']]]]);

    expect(creCampos($r['achados'][0]))->toMatchArray(['Credor' => 'Procuradoria-Geral da Fazenda Nacional', 'Valor' => 'R$ 6.011,53', 'Data' => 'Não Informado']);
});

it('diz o lado no processo só quando o tribunal o escreveu', function (array $registro, string $titulo, string $tom, string $parte) {
    $r = creMontar(dados: creProcesso($registro));

    expect($r['achados'][0])->toMatchArray(['tipo' => 'processo', 'titulo' => $titulo, 'tom' => $tom])
        ->and(creParte($r, 'processos'))->toMatchArray(['tom' => 'conferir', 'resposta' => $parte])
        ->and($r['resposta']['codigo'])->toBe('conferir');
})->with([
    'passivo em cobrança' => [['parte_consultada' => 'Executado: ALFA COMERCIO LTDA'], 'Está Sendo Cobrada', 'alerta', 'Sim, 1 Vez'],
    'passivo em outra ação' => [['parte_consultada' => 'Réu: ALFA COMERCIO LTDA', 'classe' => 'Procedimento Comum Cível'], 'Está Sendo Processada', 'alerta', 'Sim, 1 Vez'],
    'polo em campo próprio' => [['polo' => 'Passivo'], 'Está Sendo Cobrada', 'alerta', 'Sim, 1 Vez'],
    'ativo' => [['parte_consultada' => 'Exequente: ALFA COMERCIO LTDA'], 'Está Cobrando', 'neutro', '1 Processo Encontrado'],
    'sem lado' => [[], 'Processo Encontrado', 'neutro', '1 Processo Encontrado'],
    'nome nos dois lados' => [['partes' => 'Autor: ALFA COMERCIO LTDA; Réu: ALFA COMERCIO LTDA'], 'Processo Encontrado', 'neutro', '1 Processo Encontrado'],
    'recurso não diz o lado' => [['parte_consultada' => 'Apelado: ALFA COMERCIO LTDA', 'classe' => 'Apelação Cível'], 'Processo Encontrado', 'neutro', '1 Processo Encontrado'],
]);

it('o mesmo processo em dois sistemas conta uma vez, e lados que divergem não dizem nenhum', function () {
    $trf = 'trf3_pje_primeiro_grau';
    $outro = fn (string $polo) => [$trf => creProcesso(['parte_consultada' => $polo.': ALFA COMERCIO LTDA'])['tjsp_esaj_primeiro_grau']];
    $aqui = creProcesso(['parte_consultada' => 'Executado: ALFA COMERCIO LTDA']);

    expect(creParte(creMontar(dados: $aqui + $outro('Executado')), 'processos')['resposta'])->toBe('Sim, 1 Vez')
        ->and(creParte(creMontar(dados: $aqui + $outro('Exequente')), 'processos')['resposta'])->toBe('1 Processo Encontrado');
});

it('campo que o tribunal não trouxe sai Não Informado', function () {
    $campos = creCampos(creMontar(dados: creProcesso())['achados'][0]);

    expect($campos)->toMatchArray(['Número' => '1000001-11.2024.8.26.0100', 'Classe' => 'Execução de Título Extrajudicial', 'Início' => '05/02/2024',
        'Valor' => 'Não Informado', 'Assunto' => 'Não Informado', 'Vara' => 'Não Informado', 'Juiz' => 'Não Informado', 'Situação' => 'Não Informado']);
});

it('processo de falência pesa quando a pessoa não é quem pede', function (array $registro, bool $tem) {
    $chaves = array_column(creMontar(dados: creProcesso($registro))['resposta']['motivos'], 'chave');

    expect(in_array('falencia', $chaves, true))->toBe($tem);
})->with([
    'requerida' => [['classe' => 'Falência de Empresários', 'parte_consultada' => 'Requerido: ALFA COMERCIO LTDA'], true],
    'sem lado' => [['classe' => 'Recuperação Judicial'], true],
    'a própria empresa pede recuperação' => [['classe' => 'Recuperação Judicial', 'parte_consultada' => 'Requerente: ALFA COMERCIO LTDA'], true],
    'credora que pede' => [['classe' => 'Falência de Empresários', 'parte_consultada' => 'Requerente: ALFA COMERCIO LTDA'], false],
    'outra classe' => [['parte_consultada' => 'Executado: ALFA COMERCIO LTDA'], false],
]);

it('fonte caída nunca sai como Nada Consta', function () {
    $r = creMontar(dados: ['cndt' => null, '_fontes_erro' => ['cndt' => ['status' => 'fatal']], '_fontes_meta' => ['cndt' => ['status' => 'fatal']]]);

    expect($r['resposta']['codigo'])->toBe('falta')
        ->and(creParte($r, 'trabalhista'))->toMatchArray(['tom' => 'sem', 'resposta' => 'Sem Resposta'])
        ->and(creFonte($r, 'cndt'))->toMatchArray(['situacao' => 'nao_respondeu', 'rotulo' => 'Sem Resposta', 'tom' => 'neutro'])
        ->and($r['fontes'][0]['chave'])->toBe('cndt')
        ->and($r['totais']['total'] - $r['totais']['responderam'])->toBe(1);
});

it('fonte não consultada sai Não Consultado, com o motivo', function () {
    $r = creMontar(dados: ['cndt' => null, '_fontes_excluidas' => ['cndt' => ['motivo' => 'x', 'detalhe' => 'Só atende CNPJ ativo.']]],
        comp: ['indisponiveis' => ['ceis']]);
    // O CEIS está na composição e respondeu: indisponível repetido não vira segunda linha.
    expect(creFonte($r, 'cndt'))->toMatchArray(['rotulo' => 'Não Consultado', 'motivo' => 'Só atende CNPJ ativo.'])
        ->and(creParte($r, 'trabalhista'))->toMatchArray(['tom' => 'sem', 'resposta' => 'Não Consultado'])
        ->and(collect($r['fontes'])->where('chave', 'ceis'))->toHaveCount(1);
});

it('fonte fora do ar no pedido também aparece e segura a resposta', function () {
    $r = creMontar(dados: ['cndt' => null], comp: ['principal' => ['SP' => array_values(array_diff(CRE_FONTES['PJ'], ['cndt']))], 'indisponiveis' => ['cndt']]);

    expect(creFonte($r, 'cndt'))->toMatchArray(['situacao' => 'nao_consultada', 'rotulo' => 'Não Consultado'])
        ->and(creFonte($r, 'cndt')['motivo'])->not->toBeEmpty()
        ->and($r['resposta']['codigo'])->toBe('falta');
});

it('pessoa sem UF: processos não consultados, nunca Nada Contra', function () {
    $r = creMontar('PF', comp: ['processos' => []], ident: ['uf' => null]);

    expect(creParte($r, 'processos')['tom'])->toBe('sem')->and($r['resposta']['codigo'])->toBe('falta');
});

it('CPF que a Receita não confirmou nunca é regular', function (array $dados, array $comp, array $ident, string $resposta) {
    $r = creMontar('PF', $dados, $comp, $ident);

    expect(creParte($r, 'identidade')['resposta'])->toBe($resposta)
        ->and($r['resposta']['codigo'])->not->toBe('nada');
})->with([
    'fora do ar' => [['cadastro_pf' => null], [], ['situacao' => null, 'nascimento_confirmado' => false], 'Não Consultado'],
    'sem data' => [['cadastro_pf' => null], [], ['situacao' => null, 'nascimento_iso' => null], 'Não Consultado'],
    'não respondeu' => [['cadastro_pf' => null], [], ['situacao' => null, 'confirmacoes' => 1], 'Sem Resposta'],
    'não encontrado' => [['cadastro_pf' => ['status' => 'NAO_ENCONTRADO']], [], ['situacao' => null], 'Não Confirmado'],
    'pendente' => [['cadastro_pf' => ['nome' => 'F', 'status' => 'PENDENTE DE REGULARIZAÇÃO']], [], ['situacao' => 'PENDENTE DE REGULARIZAÇÃO'], 'Pendente de Regularização'],
]);

it('vermelho só com Restrição Encontrada', function () {
    $r = creMontar(dados: ['situacao_cadastral' => 'BAIXADA'], ident: ['situacao' => 'BAIXADA']);
    expect($r['resposta']['codigo'])->toBe('parar')
        ->and(creParte($r, 'identidade'))->toMatchArray(['tom' => 'parar', 'resposta' => 'Baixada'])
        ->and($r['achados'][0])->toMatchArray(['tipo' => 'cadastro', 'tom' => 'restricao']);

    $r = creMontar('PF', ident: ['falecido' => true]);
    expect(creParte($r, 'identidade'))->toMatchArray(['tom' => 'parar', 'resposta' => 'Óbito Registrado']);

    $r = creMontar(dados: ['ceis' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [['tipo' => 'Suspensão', 'orgao_sancionador' => 'Prefeitura', 'data_inicio' => '01/02/2025']]]]);
    expect($r['resposta']['codigo'])->toBe('parar')->and(creParte($r, 'integridade')['tom'])->toBe('parar')
        ->and($r['achados'][0]['tipo'])->toBe('sancao')->and($r['achados'][0]['tom'])->toBe('restricao')
        ->and(creCampos($r['achados'][0]))->toMatchArray(['Órgão Sancionador' => 'Prefeitura', 'Término' => 'Não Informado']);
});

it('nome parecido traz o que comparar e não afirma que é a pessoa', function () {
    $r = creMontar(comp: ['listas' => ['uk_sancoes' => ['status' => 'Negativa', 'nada_consta' => true],
        'ue_sancoes' => ['status' => 'Positiva', 'nada_consta' => false, 'versao' => '2026-12-28', 'registros' => [
            ['nome_principal' => 'ALFA COMMERCE LLC', 'search_score' => 91, 'programa' => 'RUS', 'referencia' => 'EU.1', 'data_inclusao' => '2024-02-23']]]]]);
    $a = $r['achados'][0];

    expect($a)->toMatchArray(['tipo' => 'nome', 'titulo' => 'Nome Parecido', 'tom' => 'alerta'])
        ->and(creCampos($a))->toMatchArray(['Nome Pesquisado' => 'ALFA COMERCIO LTDA', 'Nome na Lista' => 'ALFA COMMERCE LLC', 'Nascimento' => 'Não Informado',
            'País' => 'Não Informado', 'Semelhança' => '91%', 'Versão da Lista' => '28/12/2026'])
        ->and(creParte($r, 'integridade'))->toMatchArray(['tom' => 'conferir', 'resposta' => '1 Nome Parecido'])
        ->and(creFonte($r, 'ue_sancoes'))->toMatchArray(['rotulo' => 'Nome Parecido', 'versao' => '28/12/2026', 'site' => config('listas_publicas.sites.ue')])
        ->and(creFonte($r, 'ofac_sancoes')['versao'])->toBe('20/12/2026')
        ->and(creFonte($r, 'cndt')['versao'])->toBeNull();
});

it('achado de sócio leva o nome dele, a data e o país da lista', function () {
    $r = creMontar(comp: ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [], 'achados' => [
        ['nome' => 'MARIA SOUZA', 'lista' => 'ofac', 'score' => 95, 'versao' => '2026-12-20', 'dados' => ['name' => 'SOUZA, Maria', 'address' => 'Caracas, Venezuela', 'remarks' => 'DOB 07 Aug 1970; POB Caracas']],
        ['nome' => 'MARIA SOUZA', 'lista' => 'pep', 'score' => 100, 'versao' => '2026-11', 'dados' => ['nome' => 'MARIA SOUZA', 'funcao' => 'VEREADOR', 'orgao' => 'MUN. DE SANTOS', 'inicio' => '01/01/2021', 'fim' => '31/12/2024']],
    ]]]);
    [$nome, $cargo] = $r['achados'];

    expect(creCampos($nome))->toMatchArray(['Nome Pesquisado' => 'MARIA SOUZA', 'Nome na Lista' => 'SOUZA, Maria', 'Nascimento' => '07 Aug 1970', 'País' => 'Caracas, Venezuela'])
        ->and($cargo)->toMatchArray(['titulo' => 'Possível Cargo Público', 'tom' => 'neutro'])
        ->and(creCampos($cargo))->toMatchArray(['Função' => 'VEREADOR', 'Fim' => '31/12/2024'])
        ->and(json_encode($cargo, JSON_UNESCAPED_UNICODE))->not->toMatch('/restri|irregular/iu')
        ->and(creParte($r, 'integridade')['tom'])->toBe('conferir')
        ->and($r['resposta']['codigo'])->toBe('conferir');
});

it('PEP é indício: motivo, parte, achado, fonte e tarefa falam em confirmar', function () {
    $r = creMontar('PF', comp: ['listas' => ['pep_cgu' => ['status' => 'Positiva', 'nada_consta' => false, 'versao' => '2026-11',
        'registros' => [['nome' => 'FULANO DE TAL', 'funcao' => 'VEREADOR', 'orgao' => 'MUN. DE SANTOS']]]]
        + array_fill_keys(['ue_sancoes', 'uk_sancoes'], ['status' => 'Negativa', 'nada_consta' => true])]);

    expect($r['resposta']['motivos'][0]['texto'])->toBe('Consta na lista de cargos públicos, falta confirmar')
        ->and(creParte($r, 'integridade'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Possível Cargo Público'])
        ->and($r['achados'][0]['titulo'])->toBe('Possível Cargo Público')
        ->and(creFonte($r, 'pep_cgu')['rotulo'])->toBe('Possível Cargo')
        ->and($r['tarefas'][0])->toMatchArray(['titulo' => 'Confirmar o Cargo Público',
            'texto' => 'Consta na lista de cargos públicos, falta confirmar', 'acao' => 'Pergunte se o cargo é mesmo da pessoa.']);
});

it('sócio que não foi procurado segura a resposta', function (array $listas) {
    $r = creMontar(comp: ['listas_socios' => $listas + ['achados' => [], 'sem_resposta' => [], 'nao_procurados' => []]]);

    expect($r['resposta']['codigo'])->toBe('falta')->and(creParte($r, 'integridade')['tom'])->toBe('sem');
})->with([[['sem_resposta' => ['pep']]], [['nao_procurados' => [['nome' => 'X', 'lista' => 'pep', 'motivo' => 'sem_cpf']]]]]);

it('busca local que nem rodou não sai limpa', function () {
    $r = creMontar(comp: ['listas' => [], 'listas_socios' => null, 'cadeia' => null]);

    expect($r['resposta']['codigo'])->not->toBe('nada')->and(creParte($r, 'vinculos')['tom'])->toBe('sem')
        ->and(creFonte($r, 'ue_sancoes')['rotulo'])->toBe('Sem Resposta');
});

it('a cadeia sai com o aviso, o corte e o motivo', function () {
    $cadeia = crePedido()->composicao['cadeia'];
    $r = creMontar(comp: ['cadeia' => array_replace($cadeia, ['pessoas' => array_fill(0, 30, $cadeia['pessoas'][0]), 'completa' => false, 'cortada' => true, 'motivo' => 'Sócio no exterior'])]);

    expect($r['cadeia'])->toMatchArray(['completa' => false, 'cortada' => true, 'motivo' => 'Sócio no exterior', 'aviso' => CadeiaSocietaria::AVISO])
        ->and($r['cadeia']['pessoas'][0]['mascara'])->toBe('***.982.247-**')
        ->and(creParte($r, 'vinculos'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Mais de 30 Pessoas, Falta Confirmar'])
        ->and($r['empresas'])->toBe([]);
});

it('pessoa mostra as empresas dela, sem os sócios', function () {
    $r = creMontar('PF', dados: ['participacao_societaria' => ['status' => 'Positiva', 'nada_consta' => false, 'participacoes' => [
        ['razao_social' => 'BETA LTDA', 'cnpj' => '11222333000181', 'qualificacao_descricao' => 'Sócio', 'data_entrada' => '2019-05-02', 'situacao_cadastral' => 'ATIVA',
            'socios' => [['nome' => 'OUTRO', 'cpf_cnpj' => '529.982.247-25']]]], 'encerradas' => []]]);

    expect($r['empresas'])->toHaveCount(1)
        ->and($r['empresas'][0])->toMatchArray(['nome' => 'BETA LTDA', 'cnpj' => '11.222.333/0001-81', 'entrada' => '02/05/2019'])
        ->and(creParte($r, 'vinculos'))->toMatchArray(['tom' => 'ok', 'resposta' => 'Sim, 1 Empresa'])
        ->and($r['cadeia'])->toBeNull()
        ->and($r['resposta']['codigo'])->toBe('nada');
});

it('CPF de terceiro no texto do tribunal sai mascarado', function () {
    $r = creMontar(dados: creProcesso(['partes' => 'Autor: MARIA SOUZA - CPF: 529.982.247-25 · Dr. João — OAB; Réu: ALFA COMERCIO LTDA',
        'situacao' => 'Em andamento · CPF-52998224725']));

    expect(creCampos($r['achados'][0])['Partes'])->toContain('MARIA SOUZA')->toContain('***.982.247-**');
});

it('o CPF consultado aparece inteiro', function () {
    expect(creMontar('PF')['alvo'])->toMatchArray(['nome' => 'FULANO DE TAL', 'documento' => '111.444.777-35', 'tipo_pessoa' => 'PF']);
});

it('crédito é informativo e aparece com o que veio', function () {
    $comp = ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => true], 'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj']]];
    $r = creMontar(dados: ['credito_score_pj' => ['status' => 'Positiva', 'nada_consta' => false, 'score' => 512, 'score_faixa' => 'Regular',
        'registros' => [['informante' => 'BANCO X', 'valor' => 'R$ 100,00']]]], comp: $comp);

    expect($r['credito']['score'])->toMatchArray(['score' => 512])->and(creFonte($r, 'credito_score_pj'))->toMatchArray(['rotulo' => 'Consta', 'tom' => 'alerta', 'parte' => 'dividas']);

    $r = creMontar(comp: $comp);
    expect($r['resposta']['codigo'])->toBe('falta')->and(creParte($r, 'dividas')['resposta'])->toBe('Falta 1 Resposta');
});

it('a linha do tempo junta abertura, sócios e processos por ano', function () {
    $tempo = creMontar(dados: creProcesso())['linha_do_tempo'];

    expect(array_column($tempo, 'ano'))->toBe(collect($tempo)->pluck('ano')->sort()->values()->all())
        ->and($tempo)->toContain(['ano' => 2024, 'texto' => '1 Processo Novo'])
        ->and(array_column($tempo, 'texto'))->toContain('Empresa Aberta');
});

it('nome em falência para, mesmo com o cadastro ativo', function () {
    $r = creMontar(ident: ['nome' => 'MASSA FALIDA DE ALFA LTDA']);

    expect($r['resposta']['codigo'])->toBe('parar')->and(creParte($r, 'identidade'))->toMatchArray(['tom' => 'parar', 'resposta' => 'Ativa, Confira o Nome']);
});

it('um achado com dois motivos vira uma tarefa', function () {
    expect(creMontar(dados: creProcesso(['classe' => 'Recuperação Judicial']))['tarefas'])->toHaveCount(1);
});

it('muitos achados: cinco tarefas, e a falta de resposta continua entre elas', function () {
    $consta = ['status' => 'Positiva', 'nada_consta' => false];
    $r = creMontar(dados: array_fill_keys(['pgfn_devedores', 'cadin_nacional', 'ceis', 'cnep', 'onu_sancoes', 'tcu_cnp'], $consta) + ['cndt' => ['status' => 'INDETERMINADO']]);

    expect($r['tarefas'])->toHaveCount(5)->and(end($r['tarefas'])['chave'])->toBe('falta')
        ->and(creFonte($r, 'cndt')['rotulo'])->toBe('Sem Conclusão');
});

it('a data de nascimento que não bateu não vira CPF que não existe', function (array $dados) {
    $r = creMontar('PF', $dados + ['cadastro_pf' => null], ident: ['situacao' => null, 'confirmacoes' => 1, 'nascimento_confirmado' => false]);

    expect($r['resposta'])->toMatchArray(['codigo' => 'conferir', 'frase' => 'A Receita não confirmou este CPF com a data de nascimento informada.'])
        ->and(creParte($r, 'identidade'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Não Confirmado'])
        ->and(creFonte($r, 'cadastro_pf')['rotulo'])->toBe('Não Confirmado');
})->with([
    'robô' => [['cadastro_pf' => ['status' => 'NAO_ENCONTRADO', 'mensagem' => 'CPF não encontrado na Receita.']]],
    'provedor, 608' => [['_fontes_erro' => ['cadastro_pf' => ['status' => 'erro_participante', 'codigo' => 608,
        'mensagem' => 'Data de nascimento informada 02/08/2026 está divergente da constante na base da Receita Federal']]]],
]);

/** Pedido com crédito e uma negativação no bureau. */
function creComCredito(array $dados = [], array $credito = []): array
{
    return creMontar(dados: $dados + ['credito_score_pj' => $credito + ['status' => 'Positiva', 'nada_consta' => false, 'score' => 512,
        'registros' => [['informante' => 'BANCO X', 'valor' => 'R$ 100,00']]]],
        comp: ['opcoes' => ['modelo' => 'conhecer', 'relacao' => 'cliente', 'credito' => true], 'principal' => ['SP' => [...CRE_FONTES['PJ'], 'credito_score_pj']]]);
}

it('dívida listada no crédito não deixa sair Nada Consta nem Nada Contra', function () {
    $r = creComCredito();

    expect($r['resposta'])->toMatchArray(['codigo' => 'conferir', 'frase' => 'O crédito traz registros de dívida.'])
        ->and(creParte($r, 'dividas'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Nada Público, Veja o Crédito'])
        ->and(array_column($r['tarefas'], 'chave'))->toBe(['credito']);
});

it('com outro motivo, o crédito não entra na resposta mas a parte continua sem negar', function () {
    $r = creComCredito(creProcesso());

    expect(array_column($r['resposta']['motivos'], 'chave'))->toBe(['tjsp_esaj_primeiro_grau'])
        ->and(creParte($r, 'dividas'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Nada Público, Veja o Crédito']);
});

it('dívida pública ou fonte sem resposta mandam na parte, com ou sem crédito', function () {
    $r = creComCredito(['cadin_nacional' => ['status' => 'Positiva', 'nada_consta' => false, 'valor_total' => 'R$ 6.011,53', 'registros' => []]]);
    expect(creParte($r, 'dividas')['resposta'])->toBe('Sim, R$ 6.011,53');

    $r = creComCredito(['pgfn_devedores' => null, '_fontes_erro' => ['pgfn_devedores' => ['status' => 'fatal']]]);
    expect(creParte($r, 'dividas'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Falta 1 Resposta'])
        ->and($r['resposta']['codigo'])->toBe('conferir')
        ->and(array_column($r['resposta']['motivos'], 'chave'))->toBe(['credito', 'pgfn_devedores'])
        ->and(array_column($r['tarefas'], 'chave'))->toBe(['credito', 'falta']);
});

it('com outra parte sem resposta, a dívida no crédito ainda pede conferência', function () {
    $r = creComCredito(['cndt' => null, '_fontes_erro' => ['cndt' => ['status' => 'fatal']]]);

    expect($r['resposta']['codigo'])->toBe('conferir')
        ->and(creParte($r, 'dividas'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Nada Público, Veja o Crédito'])
        ->and(creParte($r, 'trabalhista')['tom'])->toBe('sem');
});

it('score ruim sem dívida listada não muda nada', function () {
    $r = creComCredito(credito: ['status' => 'Negativa', 'nada_consta' => true, 'score' => 80, 'registros' => []]);

    expect($r['resposta']['codigo'])->toBe('nada')->and(creParte($r, 'dividas'))->toMatchArray(['tom' => 'ok', 'resposta' => 'Nada Consta']);
});

it('lista de processos lida em parte diz Pelo Menos e a fonte traz o motivo', function (array $bloco, array $paginacao, string $motivo) {
    $dados = creProcesso(['parte_consultada' => 'Exequente: ALFA COMERCIO LTDA']);
    $dados['tjsp_esaj_primeiro_grau'] += $bloco;
    $r = creMontar(dados: $dados, comp: ['paginacao' => $paginacao]);

    expect(creParte($r, 'processos'))->toMatchArray(['tom' => 'conferir', 'resposta' => 'Pelo Menos 1 Processo'])
        ->and(creFonte($r, 'tjsp_esaj_primeiro_grau')['motivo'])->toContain($motivo);
})->with([
    'página que não chegou' => [['pagina_atual' => 1, 'paginas_coletadas' => [2]], ['tjsp_esaj_primeiro_grau' => ['total_paginas' => 5, 'buscadas_ate' => 3, 'restantes' => 0]], 'leu 2 de 5 páginas'],
    'relação limitada' => [['relacao_limitada' => true], [], 'A origem limitou'],
    'mais páginas' => [['tem_mais_paginas' => true], [], 'A origem limitou'],
    'busca parcial' => [['relacao_parcial' => true], [], 'só parte dos processos'],
]);

it('com a pessoa cobrada, a conta parcial também diz Pelo Menos', function () {
    $dados = creProcesso(['parte_consultada' => 'Executado: ALFA COMERCIO LTDA']);
    $dados['tjsp_esaj_primeiro_grau']['relacao_limitada'] = true;

    expect(creParte(creMontar(dados: $dados), 'processos')['resposta'])->toBe('Sim, Pelo Menos 1 Vez');
});

it('lista parcial sem nenhum processo nunca é limpa', function () {
    $r = creMontar(dados: ['trf3_pje_primeiro_grau' => ['status' => 'Negativa', 'nada_consta' => true, 'relacao_parcial' => true]]);

    expect($r['resposta']['codigo'])->toBe('falta')
        ->and(creParte($r, 'processos'))->toMatchArray(['tom' => 'sem', 'resposta' => 'Falta 1 Resposta'])
        ->and(creFonte($r, 'trf3_pje_primeiro_grau'))->toMatchArray(['rotulo' => 'Sem Conclusão', 'tom' => 'neutro']);
});

it('CPF com espaço em volta do separador também sai mascarado', function (string $cpf) {
    $r = creMontar(dados: creProcesso(['partes' => "Autor: MARIA SOUZA, CPF {$cpf}, fim"]));

    expect(creCampos($r['achados'][0])['Partes'])->toBe('Autor: MARIA SOUZA, CPF ***.982.247-**, fim');
})->with(['529.982.247 - 25', '529 . 982 . 247 - 25', '529 982 247 25', '529.982.247 / 25', '529.982.247 — 25', "529.982.247\u{A0}-\u{A0}25", '52998224725', '529982247 - 25']);

it('o motivo da exclusão e a paginação valem também pela chave do caminho direto', function () {
    // Vendida: tjsp_primeiro_grau; quem roda é a direta. Nenhuma fonte do Conhecer tem caminho direto hoje.
    $leitor = new App\Services\Relatorios\LeitorResultados;

    expect($leitor->motivoExclusao(['_fontes_excluidas' => ['tjsp_esaj_primeiro_grau' => ['detalhe' => 'Só atende CNPJ ativo.']]], 'tjsp_primeiro_grau'))->toBe('Só atende CNPJ ativo.')
        ->and($leitor->parcial('tjsp_primeiro_grau', [], ['tjsp_esaj_primeiro_grau' => ['total_paginas' => 4, 'buscadas_ate' => 1]], 25))
        ->toBe(['faltam' => 3, 'texto' => 'O relatório leu 1 de 4 páginas desta origem; faltam 3 (cerca de 75 processos).']);
});

it('busca de sócios que falhou aparece nas fontes e nos totais', function (array $comp, array $situacoes) {
    $cadeia = crePedido()->composicao['cadeia'];
    if (isset($comp['cadeia'])) {
        $comp['cadeia'] = array_replace($cadeia, $comp['cadeia']);
    }
    $r = creMontar(comp: $comp);

    expect(collect($r['fontes'])->whereIn('chave', ['busca_cadeia', 'busca_socios'])->pluck('situacao', 'chave')->all())->toEqual($situacoes)
        ->and($r['totais'])->toBe(['responderam' => collect($r['fontes'])->whereIn('situacao', ['negativa', 'positiva'])->count(), 'total' => count($r['fontes'])])
        ->and(creParte($r, 'integridade'))->toMatchArray(['tom' => 'sem', 'resposta' => 'Falta Procurar os Sócios'])
        ->and(array_count_values(array_column($r['resposta']['motivos'], 'chave'))['socios'])->toBe(1);
})->with([
    'cadeia' => [['cadeia' => ['pessoas' => [], 'completa' => false, 'falhou' => true], 'listas_socios' => ['achados' => [], 'sem_resposta' => ['pep'], 'nao_procurados' => []]],
        ['busca_cadeia' => 'nao_respondeu', 'busca_socios' => 'nao_consultada']],
    'uma lista' => [['listas_socios' => ['achados' => [], 'sem_resposta' => ['ofac'], 'nao_procurados' => []]], ['busca_socios' => 'nao_respondeu']],
    'sócio sem dado' => [['listas_socios' => ['achados' => [], 'sem_resposta' => [], 'nao_procurados' => [['nome' => 'X', 'lista' => 'pep', 'motivo' => 'sem_cpf']]]], ['busca_socios' => 'indeterminada']],
]);

it('a mesma dívida na PGFN e no CADIN entra uma vez na linha do tempo', function () {
    $cadin = fn (string $origem, string $data) => ['origem' => $origem, 'inscricao' => '1322400449884', 'valor' => 'R$ 100,00', 'data_informacao' => $data];
    $pgfn = ['pgfn_devedores' => ['status' => 'Positiva', 'nada_consta' => false, 'total_divida' => 100.0, 'registros' => [['descricao' => 'Previdenciário', 'total' => 100.0,
        'debitos' => [['inscricao' => '80224165738', 'valor_divida' => 100.0, 'data_inscricao' => '2023-04-10']]]]]];
    $dados = ['cadin_nacional' => ['status' => 'Positiva', 'nada_consta' => false, 'registros' => [
        $cadin('Dívida ativa da União (PGFN)', '26/08/2023'), $cadin('Banco do Brasil', '01/02/2022')]]];
    $dividas = fn (array $r) => collect($r['linha_do_tempo'])->filter(fn ($f) => str_contains($f['texto'], 'Dívida'))->pluck('texto', 'ano')->all();

    expect($dividas(creMontar(dados: $dados + $pgfn)))->toBe([2022 => '1 Dívida Inscrita', 2023 => '1 Dívida Inscrita'])
        // Sem a PGFN, o CADIN conta sozinho.
        ->and($dividas(creMontar(dados: $dados)))->toBe([2022 => '1 Dívida Inscrita', 2023 => '1 Dívida Inscrita']);
});

/** Pedido do Brasil todo: cada tribunal com `ok`, `erro` ou `processo`. */
function creBrasil(array $tribunais, array $dados = [], array $comp = [], string $tipo = 'PJ'): array
{
    $blocos = ['tjsp_esaj_primeiro_grau' => null, 'trf3_pje_primeiro_grau' => null];
    $erros = [];
    foreach ($tribunais as $chave => $como) {
        $blocos[$chave] = match ($como) {
            'ok' => ['status' => 'Negativa', 'nada_consta' => true],
            'processo' => ['status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1, 'registros' => [['processo' => '0000001-11.2026.8.26.0100', 'classe' => 'Execução']]],
            default => null,
        };
        if ($como === 'erro') {
            $erros[$chave] = ['origem' => 'provedor', 'status' => 'erro'];
        }
    }

    return creMontar($tipo, $dados + $blocos + ['_fontes_erro' => $erros], $comp + ['processos' => ['BR' => array_keys($tribunais)], 'fora_do_alcance' => ['Só pesquisam pelo número do processo: TJMG PJe.']]);
}

it('no Brasil todo, tribunais que não responderam são um motivo só, com o lado bom na frase', function () {
    $r = creBrasil(['tjsp_esaj_primeiro_grau' => 'ok', 'tjmg_pje_primeiro_grau' => 'erro', 'tjal_esaj_primeiro_grau' => 'erro', 'tjal_esaj_segundo_grau' => 'erro', 'trf6_eproc_primeiro_grau' => 'erro']);

    expect($r['resposta']['codigo'])->toBe('falta')
        ->and(array_column($r['resposta']['motivos'], 'chave'))->toBe(['tribunais'])
        ->and($r['resposta']['frase'])->toBe('3 tribunais não responderam por completo. Nas outras fontes, nada encontrado.')
        ->and(creParte($r, 'processos'))->toMatchArray(['tom' => 'sem', 'resposta' => 'Faltam 3 Tribunais'])
        ->and($r['tribunais'])->toMatchArray(['total' => 4, 'responderam' => 1, 'fora' => ['Só pesquisam pelo número do processo: TJMG PJe.']])
        ->and($r['tribunais']['lista'][0])->toBe(['sigla' => 'TJSP', 'tom' => 'ok']);
});

it('processo em vários tribunais vira um passo só, com todos dentro', function () {
    $r = creBrasil(['tjsp_esaj_primeiro_grau' => 'processo', 'tjmg_pje_primeiro_grau' => 'processo', 'tjal_esaj_primeiro_grau' => 'processo', 'trf6_eproc_primeiro_grau' => 'ok']);
    $passos = array_values(array_filter($r['tarefas'], fn (array $t) => count($t['achados']) > 0));

    expect($r['resposta']['codigo'])->toBe('conferir')
        ->and(array_column($r['resposta']['motivos'], 'chave'))->toBe(['processos'])
        ->and($passos)->toHaveCount(1)->and($passos[0]['achados'])->toHaveCount(3)
        ->and(creFonte($r, 'tjmg_pje_primeiro_grau')['tom'])->not->toBe('ok');
});

it('todos os tribunais limpos dizem Nenhum Processo Encontrado, nunca que não existe processo', function () {
    $r = creBrasil(['tjsp_esaj_primeiro_grau' => 'ok', 'tjmg_pje_primeiro_grau' => 'ok', 'trf6_eproc_primeiro_grau' => 'ok']);

    expect($r['resposta']['codigo'])->toBe('nada')->and(creParte($r, 'processos')['resposta'])->toBe('Nenhum Processo Encontrado');
});

it('no Brasil todo a parte antiga do TRF4 não segura a resposta, nem de pessoa', function (string $tipo) {
    $chave = 'trf4_processos_primeiro_grau';
    $r = creBrasil([$chave => 'ok', 'tjsp_esaj_primeiro_grau' => 'ok'], [$chave => ['status' => 'Negativa', 'nada_consta' => true, 'relacao_parcial' => true]], tipo: $tipo);

    expect($r['resposta']['codigo'])->toBe('nada')->and(creParte($r, 'processos')['tom'])->toBe('ok');
})->with(['PJ', 'PF']);

/** Relatório de um estado do TRF4, com o bloco que a fonte de verdade grava para a busca por documento. */
function creTrf4(string $uf, array $extra = [], array $paginacao = [], int $antigos = 0, array $processos = [], string $tipo = 'PJ'): array
{
    $chave = 'trf4_processos_primeiro_grau';
    $fonte = app(App\Services\Consultas\FonteRegistry::class)->get($chave);
    $bloco = $fonte->normalizar(['data' => [['forma_consulta' => 'documento', 'processos_numeracao_antiga' => $antigos, 'processos' => $processos]]],
        $processos === [] && $antigos === 0 ? 'nao_encontrado' : 'sucesso')[$chave];
    expect($bloco['relacao_parcial'])->toBeTrue();
    $pedido = crePedido($tipo, dados: [$chave => $extra + $bloco, '_fontes_meta' => [$chave => ['status' => 'sucesso']]],
        comp: ['processos' => [$uf => [$chave]], 'paginacao' => $paginacao]);
    $pedido->update(['ufs' => [$uf]]);

    return app(ResultadoConhecer::class)->montar($pedido);
}

it('TRF4 sem processo: no PR e em SC falta resposta, no RS é Nada Contra com o aviso', function (string $uf, string $codigo, array $parte, string $rotulo, string $motivo) {
    $r = creTrf4($uf);

    expect($r['resposta']['codigo'])->toBe($codigo)
        ->and(creParte($r, 'processos'))->toMatchArray($parte)
        ->and(creFonte($r, 'trf4_processos_primeiro_grau')['rotulo'])->toBe($rotulo)
        ->and(creFonte($r, 'trf4_processos_primeiro_grau')['motivo'])->toContain($motivo);
})->with([
    ['PR', 'falta', ['tom' => 'sem', 'resposta' => 'Sem Resposta'], 'Sem Conclusão', 'só parte dos processos'],
    ['SC', 'falta', ['tom' => 'sem', 'resposta' => 'Sem Resposta'], 'Sem Conclusão', 'só parte dos processos'],
    ['RS', 'nada', ['tom' => 'ok', 'resposta' => 'Nenhum Processo Encontrado'], 'Nada Consta', 'No Paraná e em Santa Catarina'],
]);

it('CPF no RS: a busca do TRF4 só foi provada com CNPJ, então falta resposta', function () {
    $r = creTrf4('RS', tipo: 'PF');

    expect($r['resposta']['codigo'])->toBe('falta')
        ->and(creFonte($r, 'trf4_processos_primeiro_grau'))->toMatchArray(['rotulo' => 'Sem Conclusão', 'tom' => 'neutro']);
});

it('no RS, qualquer outra falta na lista do TRF4 continua pesando', function (array $extra, array $paginacao, int $antigos) {
    $r = creTrf4('RS', $extra, $paginacao, $antigos);

    expect($r['resposta']['codigo'])->toBe('falta')->and(creParte($r, 'processos')['tom'])->toBe('sem');
})->with([
    'página que faltou' => [[], ['trf4_processos_primeiro_grau' => ['total_paginas' => 3, 'buscadas_ate' => 2]], 0],
    'relação limitada' => [['relacao_limitada' => true], [], 0],
    'índice truncado' => [['indice_truncado' => true], [], 0],
    'numeração antiga listada e não guardada' => [[], [], 2],
]);

it('processo achado no TRF4 conta por inteiro no RS e como mínimo no PR', function (string $uf, string $resposta) {
    expect(creParte(creTrf4($uf, processos: [['processo' => '5000021-27.2010.4.04.7101', 'classe' => 'Execução Fiscal']]), 'processos')['resposta'])->toBe($resposta);
})->with([['RS', '1 Processo Encontrado'], ['PR', 'Pelo Menos 1 Processo']]);

/** Bloco que a fonte de verdade grava para uma lista por grau do PDPJ. */
function crePdpj(string $chave, int $lidos, int $total, bool $cortada = false, array $extra = []): array
{
    $processos = array_map(fn (int $i) => ['processo' => sprintf('%07d-11.2024.8.02.0001', $i), 'numero_processo' => sprintf('%07d-11.2024.8.02.0001', $i), 'classe' => 'Execução Fiscal'], $lidos > 0 ? range(1, $lidos) : []);

    return app(App\Services\Consultas\FonteRegistry::class)->get($chave)->normalizar(['data' => [$extra + [
        'processos' => $processos, 'total_encontrado' => $total, 'pagina_atual' => 1, 'paginas' => 1, 'relacao_parcial' => $cortada]]], 'sucesso');
}

it('lista do PDPJ com 100 de 1.962 diz o total e quantos foram lidos', function (bool $cobrada, bool $cortada, array $outra, string $resposta) {
    $dados = crePdpj('pdpj_processos_tjal_g1', 100, 1962, $cortada);
    expect($dados['pdpj_processos_tjal_g1'])->toMatchArray(['total_registros' => 1962])->and($dados['pdpj_processos_tjal_g1']['registros'])->toHaveCount(100);
    if ($cobrada) {
        foreach ($dados['pdpj_processos_tjal_g1']['registros'] as &$r) {
            $r['parte_consultada'] = 'Executado: ALFA COMERCIO LTDA';
        }
        unset($r);
    }
    $r = creMontar(dados: $dados + $outra, comp: ['processos' => ['AL' => ['pdpj_processos_tjal_g1', 'tjsp_esaj_primeiro_grau']]]);

    expect(creParte($r, 'processos'))->toMatchArray(['tom' => 'conferir', 'resposta' => $resposta])
        ->and(creFonte($r, 'pdpj_processos_tjal_g1')['motivo'])->toBe('O tribunal tem '.($cortada ? 'pelo menos ' : '').'1.962 processos e a lista traz 100.');
})->with([
    'sem lado legível' => [false, false, [], '1.962 Processos, 100 Lidos'],
    'pessoa cobrada' => [true, false, [], '1.962 Processos, 100 Lidos'],
    'varredura também cortada' => [false, true, [], 'Pelo Menos 1.962 Processos, 100 Lidos'],
    'outra fonte com processo' => [false, false, creProcesso(), 'Pelo Menos 1.962 Processos, 101 Lidos'],
]);

it('varredura cortada sem nenhum processo falta resposta, e sem corte é limpa', function (string $chave, bool $cortada, string $codigo, string $rotulo) {
    $dados = crePdpj($chave, 0, 0, $cortada);
    expect($dados[$chave]['status'])->toBe('Negativa')->and($dados[$chave]['varredura_cortada'] ?? null)->toBe($cortada ?: null);
    $r = creMontar(dados: $dados, comp: ['processos' => ['ES' => [$chave]]]);

    expect($r['resposta']['codigo'])->toBe($codigo)->and(creFonte($r, $chave)['rotulo'])->toBe($rotulo);
})->with([
    'reserva cortada' => ['pdpj_processos_tjal_g1', true, 'falta', 'Sem Conclusão'],
    'card por grau cortado' => ['pdpj_processos_tjes_g2', true, 'falta', 'Sem Conclusão'],
    'varredura inteira' => ['pdpj_processos_tjes_g2', false, 'nada', 'Nada Consta'],
]);

it('processo repetido entre páginas, com todas lidas, não torna a lista parcial', function (array $coletadas, string $resposta) {
    $dados = creProcesso();
    $dados['tjsp_esaj_primeiro_grau'] = ['total_registros' => 30, 'total_paginas' => 2, 'pagina_atual' => 2, 'paginas_coletadas' => $coletadas] + $dados['tjsp_esaj_primeiro_grau'];

    expect(creParte(creMontar(dados: $dados), 'processos')['resposta'])->toBe($resposta);
})->with([[[1, 2], '1 Processo Encontrado'], [[2], '30 Processos, 1 Lido']]);

it('dívida trabalhista tem tarefa própria, e nome parecido com cargo público diz os dois', function () {
    $r = creMontar(dados: ['cndt' => ['status' => 'Positiva', 'nada_consta' => false], 'cadin_nacional' => ['status' => 'Positiva', 'nada_consta' => false]], comp: ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [], 'achados' => [
        ['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => null, 'dados' => []], ['nome' => 'MARIA SOUZA', 'lista' => 'pep', 'score' => 100, 'versao' => '2026-11', 'dados' => []]]]]);

    expect(array_column($r['tarefas'], 'titulo'))->toContain('Pedir a Quitação Trabalhista')->toContain('Pedir o Comprovante da Dívida')
        ->and(creParte($r, 'integridade')['resposta'])->toBe('1 Nome Parecido e Possível Cargo');
});

it('o próximo passo diz o que achamos e só pede o que depende de quem lê', function (array $dados, array $comp, string $texto, ?string $acao) {
    expect(creMontar(dados: $dados, comp: $comp)['tarefas'][0])->toMatchArray(['texto' => $texto, 'acao' => $acao]);
})->with([
    'processo' => [creProcesso(), [], '1 processo em TJSP, 1º Grau', null],
    'lista cortada' => [['tjsp_esaj_primeiro_grau' => ['total_registros' => 1962] + creProcesso()['tjsp_esaj_primeiro_grau']], [], '1.962 processos em TJSP, 1º Grau, 1 lido', null],
    'sanção' => [['ceis' => ['status' => 'Positiva', 'nada_consta' => false]], [], 'Consta em Empresas Inidôneas (CEIS)', null],
    'dívida' => [['cadin_nacional' => ['status' => 'Positiva', 'nada_consta' => false]], [], 'Há dívida registrada em CADIN Nacional', 'Se já foi paga ou parcelada, peça o recibo ou o acordo.'],
    'nome com nascimento na lista' => [[], ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [], 'achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => null,
        'dados' => ['data_nascimento' => '01/02/1960']]]]], '1 nome parecido entre sócios e administradores', 'Compare a data de nascimento com um documento da pessoa.'],
    'nome sem nada para comparar' => [[], ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [], 'achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => null,
        'dados' => []]]]], '1 nome parecido entre sócios e administradores', 'Pergunte a quem tem o nome se é o mesmo da lista.'],
]);

it('lista em que só o sócio foi achado não diz Nada Consta', function () {
    $r = creMontar(comp: ['listas_socios' => ['sem_resposta' => [], 'nao_procurados' => [], 'achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'uk', 'score' => 90, 'versao' => null, 'dados' => []]]]]);

    expect(creFonte($r, 'uk_sancoes'))->toMatchArray(['situacao' => 'positiva', 'rotulo' => 'Nome Parecido', 'tom' => 'alerta',
        'do_alvo' => ['situacao' => 'negativa', 'rotulo' => 'Nada Consta', 'tom' => 'ok']])
        ->and(creFonte($r, 'ue_sancoes'))->toMatchArray(['rotulo' => 'Nada Consta', 'tom' => 'ok'])
        ->and($r['totais']['responderam'])->toBe($r['totais']['total']);
});

it('lista que não respondeu sobre os sócios conta como sem resposta', function () {
    $r = creMontar(comp: ['listas_socios' => ['sem_resposta' => ['ue'], 'achados' => [], 'nao_procurados' => [['nome' => 'MARIA SOUZA', 'lista' => 'pep', 'motivo' => 'sem_cpf']]]]);

    expect(creFonte($r, 'ue_sancoes'))->toMatchArray(['situacao' => 'nao_respondeu', 'rotulo' => 'Sem Resposta', 'tom' => 'neutro', 'motivo' => 'A lista não respondeu sobre os sócios.',
        'do_alvo' => ['situacao' => 'negativa', 'rotulo' => 'Nada Consta', 'tom' => 'ok']])
        ->and(creFonte($r, 'pep_cgu'))->toMatchArray(['rotulo' => 'Não Procurado', 'motivo' => 'Faltam dados de algum sócio para procurar nesta lista.'])
        // Reino Unido e as outras seguem respondidas: faltam estas duas e a linha da busca dos sócios.
        ->and($r['totais']['total'] - $r['totais']['responderam'])->toBe(3);
});

it('lista que só achou um sócio não conta como resposta sobre a empresa', function () {
    $comp = ['listas_socios' => ['achados' => [['nome' => 'MARIA SOUZA', 'lista' => 'ofac', 'dados' => ['name' => 'MARIA SOUZA'], 'score' => 96]], 'sem_resposta' => [], 'nao_procurados' => []]];
    $limpo = creMontar('PJ', [], $comp);
    $r = creMontar('PJ', ['ofac_sancoes' => null, '_fontes_erro' => ['ofac_sancoes' => ['origem' => 'provedor', 'status' => 'erro']]], $comp);

    // O rótulo e o tom seguem os do sócio; só a conta muda.
    expect(creFonte($r, 'ofac_sancoes'))->toMatchArray(['rotulo' => 'Nome Parecido', 'tom' => 'alerta'])
        ->and(creFonte($r, 'ofac_sancoes')['do_alvo']['rotulo'])->toBe('Sem Resposta')
        ->and($r['totais'])->toBe(['responderam' => $limpo['totais']['responderam'] - 1, 'total' => $limpo['totais']['total']]);
});
