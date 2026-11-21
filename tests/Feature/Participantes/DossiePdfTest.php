<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\Participantes\DossieParticipanteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->trialAtivo()->create();
    $this->p = Participante::create(['cliente_id' => donoTeste($this->user->id), 'user_id' => $this->user->id, 'documento' => '07863768000138', 'razao_social' => 'ACME DOSSIE LTDA', 'uf' => 'SP', 'crt' => '3']);
    $plano = MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true, 'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $this->p->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'ACME DOSSIE LTDA', 'situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);
    criarNotaEfd($this->user, $this->p, 'saida', '2026-01-10', 500);
});

it('baixa o dossie em pdf do dono', function () {
    $resp = $this->actingAs($this->user)->get("/app/participante/{$this->p->id}/dossie");
    $resp->assertOk();
    $resp->assertHeader('content-type', 'application/pdf');
});

it('baixa o dossie em xlsx do dono com ?formato=xlsx', function () {
    if (! \App\Support\Reports\XlsxReport::disponivel()) {
        $this->markTestSkipped('openspout indisponível neste ambiente');
    }
    $resp = $this->actingAs($this->user)->get("/app/participante/{$this->p->id}/dossie?formato=xlsx");
    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('spreadsheetml.sheet');
});

it('bloqueia dossie de participante de outro usuario', function () {
    $outro = User::factory()->trialAtivo()->create();
    $this->actingAs($outro)->get("/app/participante/{$this->p->id}/dossie")->assertNotFound();
});

it('a view do dossie renderiza secoes de consulta e movimentacao', function () {
    $dados = app(\App\Services\Participantes\DossieParticipanteBuilder::class)->montar($this->p);
    $html = view('reports.dossie.participante', $dados)->render();
    expect($html)->toContain('ACME DOSSIE LTDA')
        ->and($html)->toContain('Movimentações')
        ->and($html)->toContain('Score de Risco')
        ->and($html)->toContain('Infográficos')
        ->and($html)->toContain('Detalhamento');
});

it('dossiê PDF mostra o detalhamento do score por eixo', function () {
    $dados = app(\App\Services\Participantes\DossieParticipanteBuilder::class)->montar($this->p);
    $html = view('reports.dossie.participante', $dados)->render();
    expect($html)->toContain('Eixo')->and($html)->toContain('Judicial')->and($html)->not->toContain('Peso efetivo');
});

it('dossiê PDF do lote 997 sai com selo SCORE DE RISCO crítico, nunca Baixo Risco', function () {
    $dados = app(\App\Services\Participantes\DossieParticipanteBuilder::class)->montar($this->p);
    $a = app(\App\Services\RiskScoreService::class)->avaliar(require base_path('tests/Fixtures/Risco/lote997.php'));
    $dados['score'] = array_merge($dados['score'], $a, [
        'detalhamento' => app(\App\Services\RiskScoreService::class)->detalharEixos($a['eixos']),
    ]);

    $html = view('reports.dossie.participante', $dados)->render();

    expect($html)->toContain('SCORE DE RISCO')
        ->toContain('Risco Crítico')
        ->toContain('113 protesto(s)')
        ->not->toContain('Baixo Risco')
        ->not->toContain('SCORE FISCAL');
});

it('dossiê PDF preenche a barra agregada quando score de risco é crítico 100', function () {
    $dados = app(\App\Services\Participantes\DossieParticipanteBuilder::class)->montar($this->p);
    $dados['score']['score_total'] = 100;
    $dados['score']['classificacao'] = 'critico';

    $html = view('reports.dossie.participante', $dados)->render();

    expect($html)->toContain('width:100%;height:14px')
        ->and($html)->not->toContain('width:0%;height:14px');
});

it('dossiê PDF de CPF sem consulta não inventa score médio e usa o Score de Risco comum', function () {
    $cpf = Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'documento' => '12345678901',
        'razao_social' => 'PESSOA FISICA',
    ]);
    $dados = app(DossieParticipanteBuilder::class)->montar($cpf);

    $html = view('reports.dossie.participante', $dados)->render();

    expect($html)
        ->toContain('SCORE DE RISCO')
        ->not->toContain('Risco de Crédito (CPF)')
        ->not->toContain('SCORE DE CRÉDITO')
        ->not->toContain('>Medio<')
        ->not->toContain('>Médio<');
});

it('dossiê PDF de CPF consultado mostra as fontes e não põe nota em score sem cobertura', function () {
    $cpf = Participante::create([
        'cliente_id' => donoTeste($this->user->id), 'user_id' => $this->user->id,
        'documento' => '12345678909', 'razao_social' => 'PESSOA FISICA',
    ]);
    $plano = MonitoramentoPlano::ativos()->first();
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-cpfpdf-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $cpf->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'cnd_federal' => ['status' => 'NEGATIVA'],
            'protestos' => ['status' => 'NAO_CONSULTADA', 'status_consulta' => 'INDISPONIVEL'],
        ],
        'consultado_em' => now(),
    ]);

    $dados = app(DossieParticipanteBuilder::class)->montar($cpf);
    $html = view('reports.dossie.participante', $dados)->render();

    expect($dados['score']['classificacao'])->toBe('inconclusivo')
        ->and($html)->toContain('fontes consultadas')
        ->and($html)->not->toContain('NAO_CONSULTADA')
        ->and($html)->not->toContain('0 · Sem apontamentos');
    // Capa: o selo tem altura fixa até a ficha; rótulo longo quebrava em 2 linhas e o resumo
    // vazava por baixo do traço da ficha. Valor curto, o "no que foi consultado" vai ao resumo.
    expect($html)->toContain('<div class="cp-selo-v">Sem apontamentos</div>')
        ->and($html)->toMatch('/<div class="cp-selo-r">No que foi consultado · \d de \d eixos/');
});

it('dossiê PDF lista principais produtos e CFOP detalhado', function () {
    $user = User::factory()->create();
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '07863768000138', 'razao_social' => 'ACME LTDA', 'uf' => 'SP', 'crt' => '3']);
    $cliente = DB::table('clientes')->insertGetId([
        'user_id' => $user->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $imp = EfdImportacao::create(['user_id' => $user->id, 'cliente_id' => $cliente, 'tipo_efd' => 'EFD ICMS/IPI', 'filename' => 'f.txt', 'status' => 'concluido', 'iniciado_em' => now()]);
    $nota = EfdNota::create([
        'user_id' => $user->id, 'cliente_id' => $cliente, 'participante_id' => $p->id,
        'importacao_id' => $imp->id, 'numero' => '1', 'serie' => '1', 'modelo' => '55',
        'origem_arquivo' => 'fiscal', 'tipo_operacao' => 'entrada', 'valor_total' => 1000,
        'valor_desconto' => 0, 'cancelada' => false, 'data_emissao' => '2024-05-01',
    ]);
    DB::table('efd_notas_itens')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id, 'numero_item' => 1,
        'codigo_item' => 'AGUA', 'descricao' => 'AGUA MINERAL', 'quantidade' => 1,
        'unidade_medida' => 'UN', 'valor_unitario' => 1000, 'valor_total' => 1000,
        'cfop' => 1102, 'cst_icms' => '00', 'aliquota_icms' => 18, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('efd_notas_consolidados')->insert([
        'efd_nota_id' => $nota->id, 'user_id' => $user->id, 'cfop' => 1102, 'cst_icms' => '00',
        'aliquota_icms' => 18, 'valor_operacao' => 1000, 'valor_bc_icms' => 1000, 'valor_icms' => 180,
        'valor_bc_icms_st' => 0, 'valor_icms_st' => 0, 'valor_reducao_bc' => 0, 'valor_ipi' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $dados = app(DossieParticipanteBuilder::class)->montar($p);
    $html = view('reports.dossie.participante', $dados)->render();

    expect($html)->toContain('Principais produtos')
        ->toContain('AGUA MINERAL')   // descrição do produto do acervo
        ->toContain('1102');          // CFOP na lista detalhada
});
