<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Models\XmlImportacao;
use App\Models\XmlNota;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create(['credits' => 100]);
    $this->actingAs($this->user);
});

/** Cria uma empresa própria (Cliente PJ) para o usuário do teste. */
function empresaPropria(User $user): Cliente
{
    return Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);
}

test('rotas de alteracao da empresa propria nao existem', function () {
    $empresa = empresaPropria($this->user);
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000100',
        'nome' => 'Outro Cliente',
        'razao_social' => 'Outro Cliente Ltda',
        'is_empresa_propria' => false,
    ]);

    $this->get('/app/minha-empresa/configurar')->assertNotFound();
    $this->postJson('/app/minha-empresa/definir-principal', ['cliente_id' => $cliente->id])
        ->assertNotFound();

    expect($empresa->fresh()->is_empresa_propria)->toBeTrue()
        ->and($cliente->fresh()->is_empresa_propria)->toBeFalse();
});

test('cockpit nao oferece acao para alterar empresa propria', function () {
    $empresa = empresaPropria($this->user);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertDontSee('Alterar empresa');
    $response->assertDontSee('/app/minha-empresa/configurar', false);
    $response->assertSee('/app/consultas?clientes='.$empresa->id, false);
    expect(Participante::where('user_id', $this->user->id)
        ->where('documento', $empresa->documento)
        ->exists())->toBeFalse();
});

test('cockpit usa fluxo vertical estavel sem o grid assimetrico anterior', function () {
    empresaPropria($this->user);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('data-empresa-layout="stack"', false);
    $response->assertSee('data-cockpit-identidade', false);
    $response->assertSee('data-cockpit-indicadores', false);
    $response->assertSee('data-empresa-indicadores', false);
    $response->assertSee('data-perfil-cnpj-flow', false);
    $response->assertSee('data-perfil-card="alertas"', false);
    $response->assertSee('data-perfil-card="cadastro"', false);
    $response->assertSee('data-perfil-card="score"', false);
    $response->assertSee('data-perfil-card="certidoes"', false);
    $response->assertSee('data-empresa-gestao', false);
    $response->assertSee('Nenhuma atividade informada');
    $response->assertSee('Nenhum integrante informado');
    $response->assertSee('Score não calculado');
    $response->assertDontSee('data-empresa-overview-grid', false);
    $response->assertDontSee('xl:col-span-7', false);
});

test('rotas do cockpit respondem 404 quando a empresa propria nao existe', function () {
    $this->get('/app/minha-empresa')->assertNotFound();
    $this->get('/app/minha-empresa/historico')->assertNotFound();
});

test('metodo empresaPropria do user retorna empresa correta', function () {
    // Criar duas empresas
    Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '44444444000144',
        'nome' => 'Empresa A',
        'razao_social' => 'Empresa A Ltda',
        'is_empresa_propria' => false,
    ]);

    $empresaPrincipal = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '55555555000155',
        'nome' => 'Empresa B',
        'razao_social' => 'Empresa B Ltda',
        'is_empresa_propria' => true,
    ]);

    $resultado = $this->user->empresaPropria();

    expect($resultado)->not->toBeNull();
    expect($resultado->id)->toBe($empresaPrincipal->id);
    expect($resultado->razao_social)->toBe('Empresa B Ltda');
});

test('metodo empresaPropria retorna null quando nao existe', function () {
    $resultado = $this->user->empresaPropria();
    expect($resultado)->toBeNull();
});

test('scope empresaPropria no model Cliente funciona', function () {
    Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '66666666000166',
        'nome' => 'Empresa Scope',
        'razao_social' => 'Empresa Scope Ltda',
        'is_empresa_propria' => true,
    ]);

    Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '77777777000177',
        'nome' => 'Outra',
        'razao_social' => 'Outra Ltda',
        'is_empresa_propria' => false,
    ]);

    $resultado = Cliente::where('user_id', $this->user->id)
        ->empresaPropria()
        ->get();

    expect($resultado)->toHaveCount(1);
    expect($resultado->first()->razao_social)->toBe('Empresa Scope Ltda');
});

test('dashboard mostra empresa quando configurada', function () {
    // Cria cliente e participante manualmente
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Dashboard',
        'razao_social' => 'Empresa Dashboard Ltda',
        'is_empresa_propria' => true,
    ]);

    // Criar participante que o controller espera
    Participante::create([
        'cliente_id' => donoTeste($this->user->id),
        'user_id' => $this->user->id,
        'cnpj' => '12345678000199',
        'razao_social' => 'Empresa Dashboard Ltda',
        'origem_tipo' => 'PROPRIO',
    ]);

    // Use session driver array for testing to avoid database session issues
    $response = $this->withSession(['_token' => 'test-token'])
        ->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('Empresa Dashboard Ltda');
})->skip('Database session conflicts with RefreshDatabase trait');

test('dashboard reflete consulta gravada no cliente da empresa propria', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);

    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-minha-empresa-cliente',
        'processado_em' => now(),
    ]);

    // Pós-cutover: consulta com alvo cliente grava cliente_id, participante_id fica NULL.
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'participante_id' => null,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cndt' => ['status' => 'NEGATIVA', 'validade' => now()->addMonths(3)->toDateString()],
            'consultas_realizadas' => ['cadastro', 'cndt'],
        ],
        'consultado_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('ATIVA');
    // CND Negativa é classificada como Regular pelo badge canônico (sem débitos).
    $response->assertSee('Regular');
    $response->assertDontSee('Nenhuma consulta registrada');
});

test('dashboard usa score persistido no cliente quando participante nao tem', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);

    \App\Models\ParticipanteScore::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'score_total' => 87,
        'classificacao' => 'baixo',
        'ultima_consulta_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    // Barra de risco: número do score + escala "/ 100" + badge da classificação.
    $response->assertSee('87');
    $response->assertSee('/ 100');
    $response->assertSee('BAIXO');
    $response->assertDontSee('NÃO AVALIADO');
});

test('alertas usam data_validade formato BR e avisam certidao vencendo', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);

    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-minha-empresa-validade',
        'processado_em' => now(),
    ]);

    // Payload real das fontes usa data_validade em formato BR (d/m/Y).
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'crf_fgts' => ['status' => 'REGULAR', 'data_validade' => now()->addDays(3)->format('d/m/Y')],
            'cndt' => ['status' => 'Negativa', 'data_validade' => '24/08/2099'],
        ],
        'consultado_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    // Alerta de vencimento próximo dispara (antes: chave 'validade' inexistente → nunca).
    $response->assertSee('Vence em');
    $response->assertDontSee('Nenhum alerta no momento');
    // Coluna Validade renderiza a data BR corretamente (não "Não informado", não mês/dia trocado).
    $response->assertSee('24/08/2099');
});

test('alerta de fonte com falha aparece nos alertas operacionais', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);

    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-minha-empresa-fonte-erro',
        'processado_em' => now(),
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            '_fontes_erro' => ['cnd_federal' => ['codigo' => 615, 'origem' => 'integracao', 'status' => 'retry', 'tentativas' => 8]],
        ],
        'consultado_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('CND Federal', false);
    $response->assertSee('não foi concluída');
    $response->assertDontSee('Nenhum alerta no momento');
});

test('historico lista consulta gravada no cliente da empresa propria', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Propria',
        'razao_social' => 'Empresa Propria Ltda',
        'is_empresa_propria' => true,
    ]);

    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-minha-empresa-hist-cliente',
        'processado_em' => now(),
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'participante_id' => null,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'mensagem' => 'Consulta gravada no alvo cliente.',
        ],
        'consultado_em' => now(),
    ]);

    $this->get('/app/minha-empresa/historico')
        ->assertOk()
        ->assertSee('Consulta gravada no alvo cliente.');
});

test('historico da minha empresa exibe mensagem operacional da consulta no cliente', function () {
    $cliente = Cliente::create([
        'user_id' => $this->user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '12345678000199',
        'nome' => 'Empresa Historico',
        'razao_social' => 'Empresa Historico Ltda',
        'is_empresa_propria' => true,
    ]);

    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-minha-empresa-historico',
        'processado_em' => now(),
    ]);

    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'participante_id' => null,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'mensagem' => 'Consulta conciliada com base no acervo de EFD.',
        ],
        'consultado_em' => now(),
    ]);

    $this->get('/app/minha-empresa/historico')
        ->assertOk()
        ->assertSee('Consulta conciliada com base no acervo de EFD.');
});

test('kpi de notas conta base unificada XML e EFD', function () {
    $cliente = empresaPropria($this->user);

    $impEfd = EfdImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'tipo_efd' => 'EFD ICMS/IPI',
        'filename' => 'i.txt',
        'status' => 'concluido',
        'iniciado_em' => now(),
    ]);
    $impXml = XmlImportacao::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'status' => 'concluido',
        'tipo_documento' => 'NFE',
    ]);

    // 2 EFD + 3 XML, chaves distintas → base unificada = 5 (contra 3 se contasse só XML).
    foreach (['a', 'b'] as $i => $c) {
        EfdNota::create([
            'user_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'importacao_id' => $impEfd->id,
            'numero' => 100 + $i,
            'serie' => '1',
            'modelo' => '55',
            'data_emissao' => '2024-01-15',
            'valor_desconto' => 0,
            'cancelada' => false,
            'origem_arquivo' => 'fiscal',
            'tipo_operacao' => 'saida',
            'valor_total' => 1000,
            'chave_acesso' => str_pad($c, 44, $c),
        ]);
    }
    foreach (['x', 'y', 'z'] as $i => $c) {
        XmlNota::create([
            'user_id' => $this->user->id,
            'cliente_id' => $cliente->id,
            'importacao_xml_id' => $impXml->id,
            'tipo_documento' => 'NFE',
            'numero_documento' => 200 + $i,
            'serie' => 1,
            'data_emissao' => '2024-01-15 10:00:00',
            'tipo_nota' => XmlNota::TIPO_SAIDA,
            'emit_documento' => '12345678000199',
            'emit_razao_social' => 'EMPRESA PROPRIA',
            'dest_documento' => '13305697000150',
            'dest_razao_social' => 'DESTINATARIO XYZ',
            'valor_total' => 300,
            'chave_acesso' => str_pad($c, 44, $c),
        ]);
    }

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('5 notas registradas');
});

test('empresa nao monitorada mostra CTA de monitorar', function () {
    empresaPropria($this->user);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('Monitorar minha empresa');
});

test('empresa monitorada mostra badge MONITORADA', function () {
    $cliente = empresaPropria($this->user);
    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();

    \App\Models\MonitoramentoAssinatura::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'plano_id' => $plano->id,
        'status' => 'ativo',
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('MONITORADA');
    $response->assertDontSee('Monitorar minha empresa');
});

test('dashboard mostra o histórico de consultas sem os cards fiscais', function () {
    empresaPropria($this->user);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('data-perfil-card="historico"', false);
    $response->assertDontSee('data-perfil-card="notas"', false);
    $response->assertDontSee('data-perfil-card="relacionamento"', false);
});

test('sem consulta mostra CTA de primeira consulta e usa /painel', function () {
    empresaPropria($this->user);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('Fazer 1ª consulta');
    $response->assertSee('/app/consultas', false);
});

test('score alto usa cor distinta do medio', function () {
    $cliente = empresaPropria($this->user);
    \App\Models\ParticipanteScore::create([
        'user_id' => $this->user->id,
        'cliente_id' => $cliente->id,
        'score_total' => 70,
        'classificacao' => 'alto',
        'ultima_consulta_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    $response->assertSee('ALTO');
    $response->assertSee('#dc2626', false); // alto é vermelho; médio permanece âmbar
});

test('certidao positiva pura vira Irregular via CertidaoBadge e expoe comprovante', function () {
    $cliente = empresaPropria($this->user);
    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-badge',
        'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cnd_federal' => ['status' => 'Positiva', 'comprovante' => 'https://exemplo/pdf'],
        ],
        'consultado_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    // CertidaoBadge classifica "Positiva" pura como Irregular (não mostra "POSITIVA" cru).
    $response->assertSee('Irregular');
    // Link do comprovante presente.
    $response->assertSee('https://exemplo/pdf', false);
});

test('certidoes usam o card retratil canonico do participante, sem tabela', function () {
    $cliente = empresaPropria($this->user);
    $plano = MonitoramentoPlano::porCodigo('gratuito') ?? MonitoramentoPlano::firstOrFail();
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id,
        'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1,
        'creditos_cobrados' => 0,
        'tab_id' => 'tab-card-retratil',
        'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'cliente_id' => $cliente->id,
        'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => [
            'situacao_cadastral' => 'ATIVA',
            'cndt' => ['status' => 'NEGATIVA', 'data_validade' => '24/08/2099'],
            'crf_fgts' => ['status' => 'REGULAR', 'data_validade' => now()->addMonths(2)->format('d/m/Y')],
            'consultas_realizadas' => ['cadastro', 'cndt', 'crf_fgts'],
        ],
        'consultado_em' => now(),
    ]);

    $response = $this->get('/app/minha-empresa');

    $response->assertOk();
    // Cards retráteis do partial canônico (detalhe-blocos): chevron + toggle colapsado.
    $response->assertSee('detalhe-chevron', false);
    $response->assertSee('aria-expanded="false"', false);
    $response->assertSee('Ver detalhes');
    // Fontes renderizadas pelo presenter canônico.
    $response->assertSee('CNDT');
    $response->assertSee('24/08/2099');
    // Tabela antiga de certidões morreu.
    $response->assertDontSee('Última Emissão');
});
