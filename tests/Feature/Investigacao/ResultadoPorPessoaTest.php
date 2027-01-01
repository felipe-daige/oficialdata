<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Consultas\Fontes\Advocacia\PepCguFonte;
use App\Services\Investigacao\ResultadoPorPessoa;
use App\Support\AccountContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    $this->titular = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->titular);
    $membro = app(AccountService::class)->ensureForOwner($this->titular);
    app()->instance(AccountContext::class, new AccountContext($this->titular, $this->titular, $membro->account, $membro));
});

/** Lote concluído, um resultado por linha, na ordem dada. */
function resultadoPorPessoaLote(int $u, array $fontes, array $linhas): ConsultaLote
{
    $lote = ConsultaLote::create(['user_id' => $u, 'status' => 'concluido', 'total_participantes' => count($linhas),
        'fontes_selecionadas' => $fontes]);
    foreach ($linhas as $linha) {
        ConsultaResultado::forceCreate($linha + ['consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'consultado_em' => now()]);
    }

    return $lote;
}

function resultadoPorPessoaProcesso(string $polo, int $n): array
{
    return ['numero_cnj' => sprintf('%07d-45.2025.8.26.0100', $n), 'classe' => 'Procedimento Comum Cível',
        'tribunal' => 'TJSP', 'orgao_julgador' => '2ª Vara Cível', 'data_distribuicao' => '2025-02-01', 'polo' => $polo];
}

function resultadoPorPessoaProtesto(): array
{
    return ['registros' => [['cartorio' => '1º Tabelionato de Campinas', 'cidade' => 'Campinas', 'uf' => 'SP',
        'data_protesto' => '2025-03-10', 'valor_protestado' => 'R$ 2.300,00']], 'total_registros' => 1];
}

it('agrupa por pessoa_id, depois documento, depois resultado', function () {
    $u = $this->titular->id;
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u, 'documento' => '11144477735', 'nome' => 'Ana Exemplo']);
    $lote = resultadoPorPessoaLote($u, ['protestos'], [
        ['pessoa_id' => $pessoa, 'resultado_dados' => ['protestos' => ['registros' => []]]],
        ['alvo_documento' => '529.982.247-25', 'resultado_dados' => ['protestos' => ['registros' => []]]],
        ['resultado_dados' => ['protestos' => ['registros' => []]]],
    ]);
    $semNada = $lote->resultados()->orderByDesc('id')->value('id');
    $servico = app(ResultadoPorPessoa::class);

    expect(array_keys($servico->agrupar($lote)))->toBe(['p:'.$pessoa, 'd:52998224725', 'r:'.$semNada])
        ->and(array_column($servico->ler($lote)['pessoas'], 'chave'))->toBe(['p:'.$pessoa, 'd:52998224725', 'r:'.$semNada]);
});

it('protesto com registro vira achado de restrição', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['protestos' => resultadoPorPessoaProtesto()]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'][0]['tom'])->toBe('restricao')
        ->and($p['achados'][0]['selo'])->toBe('Consta')
        ->and($p['nivel'])->toBe('restricao');
});

it('PEP encontrada não vira achado de restrição', function () {
    $bloco = app(PepCguFonte::class)->normalizar(['data' => [[
        'resultados' => [['nome' => 'AARAO FICTICIO NETO', 'cpf_mascarado' => '***.982.247-**', 'funcao' => 'VEREADOR', 'search_score' => 100]],
        'competencia' => '2026-10',
    ]]]);
    expect($bloco['pep_cgu']['status'])->toBe('Positiva');
    $lote = resultadoPorPessoaLote($this->titular->id, ['pep_cgu'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => $bloco],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'])->toBe([])
        ->and($p['nivel'])->toBe('limpo')
        ->and($p['cobertura']['respondidas'])->toBe(1)
        ->and(collect($p['assuntos'])->pluck('fontes')->collapse()->pluck('estado')->all())->toBe(['Encontrado']);
});

it('processo só vira achado quando a pessoa é ré', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['tjsp_esaj_primeiro_grau'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['tjsp_esaj_primeiro_grau' => ['registros' => [
            resultadoPorPessoaProcesso('Passivo', 1), resultadoPorPessoaProcesso('Passivo', 2), resultadoPorPessoaProcesso('Ativo', 3),
        ]]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'])->toHaveCount(2)
        ->and(array_column($p['achados'], 'selo'))->toBe(['Parte ré', 'Parte ré'])
        ->and($p['veredito'])->toBe('Parte ré em 2 processos')
        ->and($p['achados'][0])->toMatchArray(['titulo' => 'Procedimento Comum Cível', 'frase' => 'TJSP, 2ª Vara Cível',
            'data' => '01/02/2025', 'ref' => '0000001-45.2025.8.26.0100', 'tom' => 'alerta', 'assunto' => 'processos']);
});

it('corta em 10 processos e soma o resto', function () {
    $processos = array_map(fn ($n) => resultadoPorPessoaProcesso('Passivo', $n), range(1, 13));
    $lote = resultadoPorPessoaLote($this->titular->id, ['tjsp_esaj_primeiro_grau'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['tjsp_esaj_primeiro_grau' => ['registros' => $processos]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];
    $ultimo = end($p['achados']);

    expect($p['achados'])->toHaveCount(11)
        ->and($ultimo['mais'])->toBe(3)
        ->and($ultimo['titulo'])->toBe('E mais 3 processos')
        ->and($ultimo['chave'])->toBe('tjsp_esaj_primeiro_grau')
        ->and($p['veredito'])->toBe('Parte ré em 13 processos')
        ->and($p['contagem']['achados'])->toBe(13);
});

it('projeta lado e andamento pelo CNJ com a leitura do laudo', function () {
    $u = $this->titular->id;
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u, 'documento' => '52998224725', 'nome' => 'Ana Exemplo']);
    $fonte = 'tjsp_esaj_primeiro_grau';
    $processo = fn ($n) => array_diff_key(resultadoPorPessoaProcesso('Passivo', $n), ['polo' => true]);
    $lote = resultadoPorPessoaLote($u, [$fonte], [
        ['pessoa_id' => $pessoa, 'alvo_documento' => '52998224725', 'resultado_dados' => [$fonte => ['registros' => [
            $processo(1) + ['parte_consultada' => 'Executada: Ana Exemplo', 'situacao' => 'Em andamento'],
            $processo(2) + ['partes' => 'Autora: Ana Exemplo; Réu: João Exemplo'],
            $processo(3) + ['partes' => 'Autora: Outra Pessoa; Réu: João Exemplo', 'situacao' => 'Arquivado'],
            array_replace($processo(4), ['classe' => 'Agravo de Instrumento', 'parte_consultada' => 'Polo Passivo: Ana Exemplo']),
            $processo(5) + ['parte_consultada' => 'Ré: Ana Exemplo'],
            $processo(5) + ['parte_consultada' => 'Autora: Ana Exemplo'],
        ]]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect((array) $p['processos'])->toBe([
        '00000014520258260100' => ['papel' => 'cobrada', 'ativo' => true],
        '00000024520258260100' => ['papel' => 'autora', 'ativo' => false],
        '00000054520258260100' => ['papel' => null, 'ativo' => false],
    ])->and($p['achados'])->toHaveCount(1);
});

it('publica o PDF arquivado e as datas da certidão na linha da fonte', function () {
    $u = $this->titular->id;
    $arquivo = "comprovantes/{$u}/cnd.pdf";
    Storage::disk('local')->put($arquivo, '%PDF-1.4');
    $lote = resultadoPorPessoaLote($u, ['cnd_federal', 'cndt'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => [
            'cnd_federal' => ['status' => 'Negativa', 'comprovante_arquivo' => $arquivo,
                'emissao_data' => '2026-12-31', 'data_validade' => '29/06/2027'],
            'cndt' => ['status' => 'Negativa', 'comprovante_arquivo' => "comprovantes/{$u}/ausente.pdf",
                'comprovante' => 'https://example.test/certidao.pdf'],
        ]],
    ]);
    $fontes = collect(app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0]['assuntos'])->pluck('fontes')->collapse()->keyBy('chave');

    expect($fontes['cnd_federal']['pdf'])->toBe($fontes['cnd_federal']['comprovante_url'])
        ->toContain('/comprovante/cnd_federal')
        ->and($fontes['cnd_federal']['emissao'])->toBe('31/12/2026')
        ->and($fontes['cnd_federal']['validade'])->toBe('29/06/2027')
        ->and($fontes['cndt']['pdf'])->toBeNull()
        ->and($fontes['cndt']['emissao'])->toBeNull()
        ->and($fontes['cndt']['validade'])->toBeNull();
});

it('falha e sem emissão nunca são achado', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['cnd_federal', 'protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => [
            '_fontes_meta' => ['protestos' => ['status' => 'ERRO']],
            'cnd_federal' => ['status_consulta' => 'INDETERMINADO'],
            'protestos' => resultadoPorPessoaProtesto(),
        ]],
    ]);

    $lido = app(ResultadoPorPessoa::class)->ler($lote);
    $p = $lido['pessoas'][0];

    expect($p['achados'])->toBe([])
        ->and($lido['lote']['manchete'])->toBe('Sem Resposta Até Agora')
        ->and($p['contagem']['sem_resposta'])->toBe(2)
        ->and($p['veredito'])->toBe('Nada de atenção em 0 de 2 fontes');
});

it('imóvel encontrado sem restrição não é achado', function () {
    $imovel = fn ($n) => ['matricula' => (string) (4520 + $n), 'cartorio' => '2º Registro de Imóveis de Campinas', 'uf' => 'SP', 'cidade' => 'Campinas'];
    $lote = resultadoPorPessoaLote($this->titular->id, ['pesquisa_previa_bens'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['pesquisa_previa_bens' => ['registros' => array_map($imovel, [1, 2, 3])]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'])->toBe([])
        ->and($p['nivel'])->toBe('limpo')
        ->and($p['veredito'])->toBe('3 bens encontrados')
        ->and($p['inventario']['quantidade'])->toBe(3)
        ->and($p['bens'])->toHaveCount(3)
        ->and($p['assuntos'][0]['fontes'][0]['fato'])->toBe('3 Imóveis')
        ->and($p['assuntos'][0]['fontes'][0]['itens'])->toHaveCount(3)->each->toBeString();
});

it('veículo com renajud vira achado de alerta', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['veicular_proprietario_atual'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['veicular_proprietario_atual' => ['registros' => [
            ['placa' => 'ABC1D23', 'modelo' => 'Fiat Uno', 'renajud' => 'Sim'],
            ['placa' => 'XYZ9A87', 'modelo' => 'VW Gol', 'renajud' => 'Não'],
        ]]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'])->toHaveCount(1)
        ->and($p['achados'][0]['tom'])->toBe('alerta')
        ->and($p['achados'][0]['selo'])->toBe('Renajud')
        ->and($p['achados'][0]['ref'])->toBe('ABC1D23')
        ->and($p['nivel'])->toBe('alerta')
        ->and($p['veredito'])->toBe('1 bem com restrição, com 1 bem encontrado')
        ->and($p['inventario']['quantidade'])->toBe(2)
        ->and(array_column($p['bens'], 'ref'))->toBe(['XYZ9A87']);
});

it('veículo único sem lista, com restrição, vira achado de alerta', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['confirmacao_veicular'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['confirmacao_veicular' => [
            'placa' => 'ABC1D23', 'marca_modelo' => 'Fiat Uno', 'restricoes' => ['Bloqueio Judicial'],
            'total_registros' => 1, 'total_restricoes' => 1,
        ]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'])->toHaveCount(1)
        ->and($p['achados'][0]['tom'])->toBe('alerta')
        ->and($p['achados'][0]['ref'])->toBe('ABC1D23')
        ->and($p['nivel'])->not->toBe('limpo')
        ->and($p['bens'])->toBe([]);
});

it('parcelas do SIGEF contam como bens encontrados', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['sigef_parcelas'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['sigef_parcelas' => [
            'status' => 'Positiva', 'total_registros' => 2, 'parcelas' => [
                ['codigo_parcela' => 'a1b2-c3d4', 'denominacao' => 'Fazenda Boa Vista', 'municipio' => 'Unaí', 'uf' => 'MG'],
                ['codigo_parcela' => 'e5f6-a7b8', 'municipio' => 'Unaí', 'uf' => 'MG'],
            ],
        ]]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['achados'])->toBe([])
        ->and($p['bens'])->toHaveCount(2)
        ->and(array_column($p['bens'], 'ref'))->toBe(['a1b2-c3d4', 'e5f6-a7b8'])
        ->and($p['bens'][0]['titulo'])->toBe('Imóvel rural Fazenda Boa Vista')
        ->and($p['inventario']['quantidade'])->toBe(2);
});

it('manchete conta os achados do lote', function () {
    $u = $this->titular->id;
    $servico = app(ResultadoPorPessoa::class);
    $processos = array_map(fn ($n) => resultadoPorPessoaProcesso('Passivo', $n), range(1, 3));
    $dois = resultadoPorPessoaLote($u, ['tjsp_esaj_primeiro_grau', 'protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['tjsp_esaj_primeiro_grau' => ['registros' => $processos]]],
        ['alvo_documento' => '11144477735', 'resultado_dados' => ['protestos' => resultadoPorPessoaProtesto()]],
    ]);
    $limpo = resultadoPorPessoaLote($u, ['protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['protestos' => ['registros' => []]]],
    ]);
    $um = resultadoPorPessoaLote($u, ['protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['protestos' => resultadoPorPessoaProtesto()]],
    ]);

    $doisLimpos = resultadoPorPessoaLote($u, ['protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['protestos' => ['registros' => []]]],
        ['alvo_documento' => '11144477735', 'resultado_dados' => ['protestos' => ['registros' => []]]],
    ]);

    $lido = $servico->ler($dois);

    // Ninguém pedindo cuidado não vira "0 de 2 Pessoas Pedem Cuidado".
    expect($servico->ler($doisLimpos)['lote']['manchete'])->toBe('Nada de Atenção');
    expect($lido['lote']['manchete'])->toBe('2 de 2 Pessoas Pedem Cuidado')
        ->and($lido['lote']['achados'])->toBe(4)
        ->and($lido['lote']['apoio'])->toBe('Consulta nº '.number_format($dois->id, 0, ',', '.').', 2 fontes, 4 pontos de atenção')
        ->and($servico->ler($limpo)['lote']['manchete'])->toBe('Nada de Atenção')
        ->and($servico->ler($limpo)['lote']['apoio'])->toBe('Consulta nº '.number_format($limpo->id, 0, ',', '.').', 1 fonte, 0 pontos de atenção')
        ->and($servico->ler($um)['lote']['manchete'])->toBe('1 Ponto de Atenção');

    // A logo vai como caminho servido (a do PDF é data URI e a tela não a carrega).
    $logo = $servico->ler($um)['pessoas'][0]['assuntos'][0]['fontes'][0]['logo'];
    expect($logo)->toStartWith('/images/orgaos/')->and($servico->ler($um)['pessoas'][0]['achados'][0]['logo'])->toBe($logo);
});

it('fonte repetida na mesma pessoa vira uma linha e vence a concluída', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['protestos'], [
        ['alvo_documento' => '52998224725', 'consultado_em' => now()->subHour(), 'resultado_dados' => ['protestos' => resultadoPorPessoaProtesto()]],
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['_fontes_meta' => ['protestos' => ['status' => 'ERRO']], 'protestos' => []]],
    ]);

    $lido = app(ResultadoPorPessoa::class)->ler($lote);
    $fontes = collect($lido['pessoas'][0]['assuntos'])->pluck('fontes')->collapse();

    expect($lido['pessoas'])->toHaveCount(1)
        ->and($fontes->pluck('chave')->all())->toBe(['protestos'])
        ->and($fontes->first()['estado'])->toBe('Consta')
        ->and($lido['pessoas'][0]['contagem'])->toBe(['fontes' => 1, 'achados' => 1, 'sem_resposta' => 0]);
});

it('alvo sem documento usa o rótulo do alvo', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['veicular_proprietario_atual'], [
        ['resultado_dados' => ['_alvo_contexto' => ['placa' => 'ABC1D23'],
            'veicular_proprietario_atual' => ['registros' => [['placa' => 'ABC1D23', 'modelo' => 'Fiat Uno']]]]],
    ]);
    $id = $lote->resultados()->value('id');

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['chave'])->toBe('r:'.$id)
        ->and($p['pessoa_id'])->toBeNull()
        ->and($p['nome'])->toBeNull()
        ->and($p['documento'])->toBeNull()
        ->and($p['rotulo'])->toBe('Placa ABC1D23');
});

it('placa e telefone pelo atalho, no documento da empresa própria, não viram a empresa', function (string $fonte, array $alvo, string $rotulo) {
    $u = $this->titular->id;
    $propria = Cliente::create(['user_id' => $u, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'Escritório Exemplo Ltda', 'is_empresa_propria' => true]);
    // A forma gravada pelo atalho (ConsultaEspecificaController::cotar): a empresa própria é a referência de execução.
    $lote = resultadoPorPessoaLote($u, [$fonte], [
        ['cliente_id' => $propria->id, 'alvo_documento' => '11222333000181', 'resultado_dados' => [
            '_alvo_contexto' => $alvo + ['tipo' => 'cliente', 'id' => $propria->id, 'documento' => '11222333000181', 'tipo_pessoa' => 'PJ'],
            $fonte => ['status_consulta' => 'SUCESSO', 'nome' => 'Titular Exemplo'],
        ]],
    ]);
    $resultado = $lote->resultados()->first();

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($resultado->pessoa_id)->not->toBeNull()
        ->and($p['chave'])->toBe('r:'.$resultado->id)
        ->and($p['pessoa_id'])->toBeNull()
        ->and($p['nome'])->toBeNull()
        ->and($p['documento'])->toBeNull()
        ->and($p['rotulo'])->toBe($rotulo);
})->with([
    'placa' => ['confirmacao_veicular', ['placa' => 'ABC1D23'], 'Placa ABC1D23'],
    'telefone' => ['titular_telefone', ['telefone' => '11987654321'], 'Telefone (11) 98765-4321'],
]);

it('cartório no documento da empresa própria não vira pessoa', function () {
    $u = $this->titular->id;
    $propria = Cliente::create(['user_id' => $u, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'razao_social' => 'Escritório Exemplo Ltda', 'is_empresa_propria' => true]);
    $lote = resultadoPorPessoaLote($u, ['registradores_matricula'], [
        ['cliente_id' => $propria->id, 'alvo_documento' => '11222333000181', 'resultado_dados' => [
            '_alvo_contexto' => ['documento' => '11222333000181', 'imovel_matricula' => '4521', 'imovel_cartorio' => '2', 'imovel_uf' => 'SP'],
            'registradores_matricula' => ['status' => 'Emitida', 'dados' => ['cartorio' => '2º Registro de Imóveis']],
        ]],
    ]);
    $resultado = $lote->resultados()->first();

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($resultado->pessoa_id)->not->toBeNull()
        ->and($p['chave'])->toBe('r:'.$resultado->id)
        ->and($p['pessoa_id'])->toBeNull()
        ->and($p['nome'])->toBeNull()
        ->and($p['rotulo'])->toBe('Matrícula 4521, 2º RI, SP');
});

it('ordena pessoas por gravidade', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['protestos'], [
        ['alvo_documento' => '11144477735', 'resultado_dados' => ['protestos' => ['registros' => []]]],
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['protestos' => resultadoPorPessoaProtesto()]],
    ]);

    $pessoas = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'];

    expect(array_column($pessoas, 'chave'))->toBe(['d:52998224725', 'd:11144477735'])
        ->and(array_column($pessoas, 'nivel'))->toBe(['restricao', 'limpo']);
});

it('assuntos seguem a ordem da ficha', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['tjsp_esaj_primeiro_grau', 'protestos'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => [
            'tjsp_esaj_primeiro_grau' => ['registros' => [resultadoPorPessoaProcesso('Ativo', 1)]],
            'protestos' => resultadoPorPessoaProtesto(),
        ]],
    ]);

    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect(array_column($p['assuntos'], 'chave'))->toBe(['protestos', 'processos']);
});

it('soma somente dívidas informadas e distingue os bens dos pontos de atenção', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['protestos', 'pesquisa_previa_bens'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => [
            'protestos' => resultadoPorPessoaProtesto(),
            'pesquisa_previa_bens' => ['registros' => [['matricula' => '785', 'cidade' => 'Curitiba', 'uf' => 'PR']]],
        ]],
    ]);
    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];

    expect($p['dividas']['centavos'])->toBe(230000)
        ->and($p['inventario']['locais'])->toBe(['Curitiba/PR'])
        ->and($p['veredito'])->toContain('Protesto', '1 bem encontrado')
        ->and($p['cobertura']['respondidas'])->toBe(2)
        ->and(collect($p['assuntos'])->pluck('fontes')->collapse()->pluck('familia')->sort()->values()->all())
        ->toBe(['bens', 'dividas']);
});

it('devolve a contagem se a dívida não traz valor e distingue fonte pendente de resultado negativo', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['protestos', 'ofac'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => [
            'protestos' => ['registros' => [['cartorio' => 'Campinas', 'data_protesto' => '2025-03-10']], 'total_registros' => 1],
            'ofac' => ['status_consulta' => 'EM_ANDAMENTO'],
        ]],
    ]);
    $p = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0];
    $fonte = collect($p['assuntos'])->pluck('fontes')->collapse()->firstWhere('chave', 'ofac');

    expect($p['dividas']['centavos'])->toBeNull()
        ->and($p['dividas']['quantidade'])->toBe(1)
        ->and($p['cobertura']['andamento'])->toBe(1)
        ->and($p['inventario']['buscou'])->toBeFalse()
        ->and($fonte)->toHaveKey('familia', null);
});

it('fonte de dívida sem resposta deixa a faixa em aberto', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['protestos', 'pgfn_devedores'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => [
            'protestos' => resultadoPorPessoaProtesto(),
            'pgfn_devedores' => ['status_consulta' => 'EM_ANDAMENTO'],
        ]],
    ]);
    $d = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0]['dividas'];

    expect($d['respondeu'])->toBeTrue()
        ->and($d['sem_resposta'])->toBe(1)
        ->and($d['centavos'])->toBe(230000);
});

it('total zerado com registros do CADIN cai para a contagem', function () {
    $lote = resultadoPorPessoaLote($this->titular->id, ['cadin_nacional'], [
        ['alvo_documento' => '52998224725', 'resultado_dados' => ['cadin_nacional' => [
            'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 2, 'valor_total' => 'R$ 0,00',
            'registros' => [['origem' => 'Receita Federal'], ['origem' => 'INSS']],
        ]]],
    ]);
    $d = app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0]['dividas'];

    expect($d['centavos'])->toBeNull()
        ->and($d['quantidade'])->toBe(2)
        ->and($d['sem_resposta'])->toBe(0);
});

it('não soma o CADIN por cima da dívida ativa que ele repete', function () {
    $pgfn = ['status' => 'Positiva', 'total_divida' => 'R$ 500,00', 'registros' => [['total' => 500, 'debitos' => [['inscricao' => '001', 'valor_divida' => 500]]]]];
    $cadin = ['status' => 'Positiva', 'total_registros' => 1, 'valor_total' => 'R$ 500,00', 'registros' => [['origem' => 'Dívida ativa da União (PGFN)', 'valor' => 'R$ 500,00']]];
    $ler = fn (array $dados) => app(ResultadoPorPessoa::class)->ler(resultadoPorPessoaLote($this->titular->id, array_keys($dados), [
        ['alvo_documento' => '52998224725', 'resultado_dados' => $dados],
    ]))['pessoas'][0]['dividas'];

    expect($ler(['pgfn_devedores' => $pgfn, 'cadin_nacional' => $cadin])['centavos'])->toBe(50000)
        ->and($ler(['cadin_nacional' => $cadin])['centavos'])->toBe(50000);
});
