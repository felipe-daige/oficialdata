<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Investigacao\FichaPessoa;
use App\Services\Investigacao\ResultadoPorPessoa;
use App\Services\Investigacao\SancaoEstudio;
use App\Services\Investigacao\SeloResultado;
use App\Support\AccountContext;
use Illuminate\Support\Facades\DB;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => $this->travelTo('2026-12-30 12:00:00'));

function sancaoCeis(array $dados = []): array
{
    return $dados + ['uf' => 'RS', 'tipo' => 'Impedimento de contratar', 'processo' => '24.0.1', 'data_inicio' => '2025-09-15',
        'data_termino' => '2027-09-14', 'nome_informado' => 'EMPRESA MODELO LTDA', 'orgao_sancionador' => 'Prefeitura Modelo',
        'fundamentacao_legal' => 'LEI 8666 - ART. 87, III;', 'data_transito_julgado' => null];
}

function sancaoCampos(array $registro): array
{
    return array_column($registro['campos'], 'valor', 'rotulo');
}

it('lê a sanção com órgão, vigência e todos os campos', function () {
    $l = SancaoEstudio::ler('ceis', ['status' => 'Positiva', 'total_registros' => 3, 'registros' => [
        sancaoCeis(), sancaoCeis(['data_inicio' => '01/02/2020', 'data_termino' => '01/02/2022']), sancaoCeis(['data_termino' => null]),
    ]]);

    expect($l)->toMatchArray(['total' => 3, 'vigentes' => 1, 'por_orgao' => true])
        ->and(array_column($l['registros'], 'selo'))->toBe([['at', 'Vigente'], ['nao', 'Encerrada'], null])
        ->and(array_column($l['registros'], 'periodo'))->toBe(['Até 14/09/2027', 'Até 01/02/2022', 'Desde 15/09/2025'])
        ->and($l['registros'][0]['titulo'])->toBe('Prefeitura Modelo')
        ->and(sancaoCampos($l['registros'][0]))->toMatchArray(['Processo' => '24.0.1', 'Início' => '15/09/2025',
            'Término' => '14/09/2027', 'Fundamentação Legal' => 'LEI 8666 - ART. 87, III']);
});

it('a sanção que termina hoje ainda vale em São Paulo', function () {
    $this->travelTo('2026-12-31 01:00:00');
    $l = SancaoEstudio::ler('ceis', ['status' => 'Positiva', 'registros' => [sancaoCeis(['data_termino' => '2026-12-30'])]]);

    expect($l['registros'][0]['selo'])->toBe(['at', 'Vigente']);
});

it('mostra o registro de cada fonte', function (string $chave, array $registro, string $titulo, array $campos) {
    $r = SancaoEstudio::ler($chave, ['status' => 'Positiva', 'registros' => [$registro]])['registros'][0];

    expect($r['titulo'])->toBe($titulo)->and(sancaoCampos($r))->toMatchArray($campos);
})->with([
    'cnep' => ['cnep', sancaoCeis(['tipo' => 'Multa', 'valor_multa' => '7.110,28']), 'Prefeitura Modelo', ['Valor da Multa' => 'R$ 7.110,28']],
    'cepim' => ['cepim', ['motivo' => 'MOTIVO QUALQUER', 'convenio' => 'CV 1/2005', 'orgao_superior' => 'Ministério Modelo - Unidades com vínculo direto'],
        'Ministério Modelo', ['Convênio' => 'CV 1/2005']],
    'leniência' => ['leniencia', ['descricao' => '3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013', 'orgao_sancionador' => 'Controladoria-Geral da União'],
        'Controladoria-Geral da União', ['Descrição' => 'ACORDO DE LENIÊNCIA, LEI 12.846/2013']],
    'improbidade' => ['improbidade', ['nome' => 'EMPRESA MODELO LTDA', 'cpf_cnpj' => '11222333000181', 'processo' => '00111873420094058400', 'condenacao' => null],
        'Processo 0011187-34.2009.4.05.8400', ['Documento' => '11.222.333/0001-81']],
    'TCU' => ['tcu_contas_irregulares', ['processo' => '015.398/2002-5', 'acordao' => '1386/2010-PL', 'data_transito_julgado' => '10/12/2010'],
        'Acórdão 1386/2010-PL', ['Processo' => '015.398/2002-5', 'Trânsito em Julgado' => '10/12/2010']],
    'trabalho escravo' => ['sit_trabalho_escravo', ['nome' => 'Empresa Modelo', 'estabelecimento' => 'Fazenda Modelo', 'trabalhadores_envolvidos' => 4],
        'Empresa Modelo', ['Estabelecimento' => 'Fazenda Modelo', 'Trabalhadores' => '4']],
    'OFAC' => ['ofac_sancoes', ['name' => 'MODEL CORP', 'program' => 'SDGT', 'list' => 'SDN'], 'MODEL CORP', ['Programa' => 'SDGT', 'Lista' => 'SDN']],
    'ONU' => ['onu_sancoes', ['first_name' => 'JOHN', 'second_name' => 'DOE', 'reference_number' => 'QDi.1'], 'JOHN DOE', ['Referência' => 'QDi.1']],
]);

it('diz o que a sanção impede, até quando e quanto falta', function (array $dados, array $meio, array $fim, ?int $parte) {
    $linha = SancaoEstudio::ler('ceis', ['status' => 'Positiva', 'registros' => [sancaoCeis($dados)]])['registros'][0]['linha'];

    expect($linha['meio'])->toBe($meio)->and($linha['fim'])->toBe($fim)->and($linha['parte'])->toBe($parte);
})->with([
    'inidoneidade longa' => [['tipo' => 'Declaração de Inidoneidade com prazo determinado', 'data_inicio' => '2025-09-20', 'data_termino' => '2099-09-19'],
        ['Inidoneidade', 'Vale em todo o país'], ['Até 19/09/2099', 'Faltam 72 anos'], 2],
    'inidoneidade sem prazo' => [['tipo' => 'Declaração de Inidoneidade sem prazo determinado', 'data_termino' => null],
        ['Inidoneidade', 'Vale em todo o país'], ['Sem Prazo', 'Até ser retirada'], 100],
    'impedimento da 14.133' => [['fundamentacao_legal' => 'LEI 14133 - ART. 156, III - X', 'data_inicio' => '2025-02-14', 'data_termino' => '2027-02-14'],
        ['Impedimento', 'Vale no governo que puniu'], ['Até 14/02/2027', 'Falta 1 mês'], 94],
    'suspensão da 13.303' => [['tipo' => 'Suspensão', 'fundamentacao_legal' => 'LEI 13303 - ART. 83, III - X', 'data_termino' => '2026-12-30'],
        ['Suspensão', 'Vale só no órgão que puniu'], ['Até 30/12/2026', 'Termina Hoje'], 100],
    'lei antiga não afirma alcance' => [['tipo' => 'Suspensão', 'data_inicio' => '2020-01-01', 'data_termino' => '2022-01-01'],
        ['Suspensão', ''], ['Até 01/01/2022', 'Encerrada'], 100],
]);

it('só a inidoneidade em vigor avisa que não pode contratar', function () {
    $inidonea = ['tipo' => 'Declaração de Inidoneidade'];
    $ler = fn (array ...$registros) => SancaoEstudio::ler('ceis', ['status' => 'Positiva', 'registros' => array_map(fn ($d) => sancaoCeis($d), $registros)]);

    expect($ler([])['aviso'])->toBeNull()
        ->and($ler($inidonea + ['data_termino' => '2022-01-01'])['aviso'])->toBeNull()
        ->and($ler($inidonea)['aviso']['texto'])->toBe('É uma inidoneidade, até 14/09/2027.')
        ->and($ler($inidonea, $inidonea + ['processo' => '2', 'data_termino' => '2031-10-29'])['aviso']['texto'])->toBe('São 2 inidoneidades, a mais longa até 29/10/2031.')
        ->and($ler($inidonea, $inidonea + ['processo' => '2', 'data_termino' => null])['aviso']['texto'])->toBe('São 2 inidoneidades, uma delas sem prazo.');
});

it('junta o ato repetido só com o mesmo processo, período e sanção', function () {
    $l = SancaoEstudio::ler('ceis', ['status' => 'Positiva', 'registros' => [
        sancaoCeis(), sancaoCeis(['orgao_sancionador' => 'PREF. MODELO', 'processo' => '24.0/1']), sancaoCeis(['data_termino' => '2028-01-01']),
        sancaoCeis(['tipo' => 'Declaração de Inidoneidade']), sancaoCeis(['processo' => null]), sancaoCeis(['processo' => null]),
    ]]);
    $junta = array_column(array_column($l['registros'], 'linha'), 'junta');

    expect($junta[0])->toBe($junta[1])->not->toBe($junta[2])->not->toBe($junta[3])
        ->and([$junta[4], $junta[5]])->toBe([null, null])
        ->and($l['selo'])->toBe(['at', '5 Vigentes'])->and($l['vigentes'])->toBe(6);
});

it('escreve o nome do Ibama e a sigla do estado como se lê', function (string $chave, array $registro, string $nome) {
    expect(SancaoEstudio::ler($chave, ['status' => 'Positiva', 'registros' => [$registro]])['registros'][0]['linha']['nome'])->toBe($nome);
})->with([
    ['ceis', sancaoCeis(['orgao_sancionador' => 'INST.BRAS.DO MEIO AMB.E DOS REC.NAT.RENOVAV.']), 'Ibama'],
    ['sit_trabalho_escravo', ['nome' => 'Modelo', 'estabelecimento' => 'FAZENDA MODELO, MUNICÍPIO DE CORUMBÁ/MS'], 'Fazenda Modelo, Município de Corumbá/MS'],
]);

it('soma cada multa uma vez', function () {
    $l = SancaoEstudio::ler('cnep', ['status' => 'Positiva', 'registros' => [
        sancaoCeis(['tipo' => 'Multa', 'valor_multa' => '7.110,28']), sancaoCeis(['tipo' => 'Publicação extraordinária da decisão condenatória', 'valor_multa' => '0,00']),
        sancaoCeis(['tipo' => 'Multa', 'valor_multa' => '189.040,33', 'processo' => '2']),
    ]]);

    expect($l['selo'])->toBe(['at', 'R$ 196.150,61 em Multas']);
});

it('acordo de leniência não aparece como punição', function () {
    $l = SancaoEstudio::ler('leniencia', ['status' => 'Positiva', 'registros' => [['orgao_sancionador' => 'Controladoria-Geral da União',
        'situacao' => 'Em Execução', 'data_inicio' => '31/05/2019', 'data_termino' => '30/01/2025', 'empresas' => 'MODELO S.A.; MODELO DOIS LTDA']]]);

    expect($l['selo'])->toBe(['achou', '1 Acordo'])->and($l['aviso']['forte'])->toBe('Acordo não é punição.')
        ->and($l['registros'][0]['linha'])->toMatchArray(['apoio' => '2 empresas no acordo', 'meio' => ['Em Execução', 'Desde 31/05/2019'],
            'fim' => ['Até 30/01/2025', 'Prazo Vencido'], 'tom' => 'fora']);
});

it('lista por nome pede confirmação e mostra a semelhança', function () {
    $l = SancaoEstudio::ler('ofac_sancoes', ['status' => 'Positiva', 'registros' => [['name' => 'MODEL CORP', 'program' => 'CUBA', 'list' => 'SDN', 'search_score' => 82]]]);

    expect($l['selo'])->toBe(['at', '1 Nome'])->and($l['aviso']['forte'])->toBe('Só o nome coincide.')
        ->and($l['registros'][0]['linha'])->toMatchArray(['fim' => ['82%', 'Nome Parecido'], 'parte' => 82]);
});

it('multa zerada não vira multa', function () {
    $l = SancaoEstudio::ler('cnep', ['status' => 'Positiva', 'registros' => [sancaoCeis(['valor_multa' => '0,00'])]]);

    expect(sancaoCampos($l['registros'][0]))->not->toHaveKey('Valor da Multa');
});

it('base limpa da certidão consolidada nunca conta como ocorrência', function () {
    $base = fn (string $nome, string $resultado) => ['emissor' => 'TCU', 'descricao' => $nome, 'resultado_consulta' => $resultado];
    $limpa = SancaoEstudio::ler('certidao_tcu', ['status' => 'Negativa', 'registros' => [$base('Inidôneos', 'NADA CONSTA'), $base('CNIA', 'Nada Consta')]]);
    $mista = SancaoEstudio::ler('certidao_tcu', ['status' => 'Positiva', 'bases_consultadas' => [$base('Inidôneos', 'CONSTA'), $base('CNIA', 'Indisponível')]]);

    expect($limpa['total'])->toBe(0)->and(array_column($limpa['registros'], 'selo'))->each->toBe(['ok', 'Nada Consta'])
        ->and($limpa['selo'])->toBe(['ok', 'Nada Consta'])->and($mista['selo'])->toBe(['at', '1 de 2 Bases'])
        ->and($mista['total'])->toBe(1)
        ->and(array_column($mista['registros'], 'selo'))->toBe([['at', 'Consta'], ['nao', 'Sem Resposta']]);
});

it('não devolve registro sem ocorrência confirmada nem de outro assunto', function (string $chave, array $bloco) {
    expect(SancaoEstudio::ler($chave, $bloco))->toBeNull();
})->with([
    'negativa' => ['ceis', ['status' => 'Negativa', 'registros' => []]],
    'indeterminada' => ['ceis', ['status' => 'INDETERMINADO', 'registros' => [['uf' => 'RS']]]],
    'outro assunto' => ['protestos', ['registros' => [['cartorio' => '1º']]]],
]);

it('sanção positiva usa o selo de atenção', function (string $chave) {
    expect(SeloResultado::daFonte(['achou' => true, 'chave' => $chave, 'total' => 1, 'resumo' => 'x'])['estado'])->toBe('at');
})->with(['ceis', 'improbidade', 'leniencia', 'sit_trabalho_escravo', 'tcu_contas_irregulares']);

it('leva os registros ao resultado e à ficha, sem linha vazia', function () {
    $u = User::factory()->create(['is_admin' => true]);
    $this->actingAs($u);
    $membro = app(AccountService::class)->ensureForOwner($u);
    app()->instance(AccountContext::class, new AccountContext($u, $u, $membro->account, $membro));
    $lote = ConsultaLote::create(['user_id' => $u->id, 'status' => 'concluido', 'total_participantes' => 1, 'fontes_selecionadas' => ['ceis', 'ceat_trt_digital']]);
    $pessoa = DB::table('pessoas')->insertGetId(['user_id' => $u->id, 'documento' => '11222333000181', 'nome' => 'Empresa Modelo Ltda']);
    foreach (range(1, 2) as $dia) {
        ConsultaResultado::forceCreate(['consulta_lote_id' => $lote->id, 'status' => 'sucesso', 'consultado_em' => now()->subDays($dia),
            'alvo_documento' => '11222333000181', 'pessoa_id' => $pessoa, 'resultado_dados' => [
                'ceis' => ['status' => 'Positiva', 'total_registros' => 65, 'registros' => array_fill(0, 65, sancaoCeis())],
                'ceat_trt_digital' => ['status' => 'Positiva', 'registros' => [['vara' => '1ª Vara', 'processo' => '0010001-11.2020.5.02.0001']]],
            ]]);
    }

    $fontes = collect(app(ResultadoPorPessoa::class)->ler($lote)['pessoas'][0]['assuntos'])->flatMap(fn ($a) => $a['fontes'])->keyBy('chave');
    expect($fontes['ceis']['sancao']['registros'])->toHaveCount(65)
        ->and($fontes['ceis']['itens'])->toHaveCount(20)->each->toContain('Prefeitura Modelo')
        ->and($fontes['ceat_trt_digital']['itens'][0])->toContain('0010001-11.2020.5.02.0001')
        ->and($fontes['ceat_trt_digital']['sancao'])->toBeNull();

    $historico = collect(app(FichaPessoa::class)->paraDocumento($u->id, '11222333000181')['historico'])->firstWhere('chave', 'ceis');
    expect($historico['sancao']['total'])->toBe(65);

    $tela = collect($this->getJson('/app/investigacao/estudio/ficha/'.$pessoa)->assertOk()->json('dados.historico'))->where('chave', 'ceis')->values();
    expect($tela[0]['sancao']['registros'])->toHaveCount(65)
        ->and($tela->filter(fn ($h) => isset($h['sancao'])))->toHaveCount(1);
});
