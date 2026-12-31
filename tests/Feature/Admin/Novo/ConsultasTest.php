<?php

use App\Models\CertidaoEmailQuarentena;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\User;
use App\Support\HoraBr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('protege a trilha e a planilha da consulta', function () {
    $this->get(route('app.admin.consultas'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('app.admin.consultas', ['exportar' => 'csv']))->assertForbidden();
});

it('renderiza a lista nova, os filtros e os totais pelo dia de Brasília', function () {
    $this->travelTo(now(HoraBr::FUSO)->setTime(14, 0));
    $inicio = now(HoraBr::FUSO)->startOfDay()->utc();
    $lotes = [];
    foreach (['api', null] as $origem) {
        [$id, $alvo, $user] = montarLoteParticipante();
        $lotes[] = $id;
        DB::table('consulta_lotes')->where('id', $id)->update([
            'origem' => $origem, 'status' => ConsultaLote::STATUS_CONCLUIDO,
            'created_at' => $origem ? $inicio : $inicio->copy()->subSecond(),
        ]);
        DB::table('consulta_resultados')->insert([
            'consulta_lote_id' => $id, 'participante_id' => $alvo, 'consultado_em' => now(),
            'resultado_dados' => json_encode(['_fontes_meta' => ['cnd_federal' => ['status' => 'sucesso', 'codigo' => 200]]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Sem filtro, a tela abre no recorte Hoje (desenho aprovado): os chips são os recortes.
    $this->actingAs($this->admin)->get(route('app.admin.consultas'))
        ->assertOk()->assertViewIs('admin.consultas')
        ->assertViewHas('recorte', 'hoje')
        ->assertViewHas('chips', fn ($chips) => $chips['hoje']['contagem'] === 1 && $chips['hoje']['atual']
            && $chips['7dias']['contagem'] === 2 && $chips['api']['contagem'] === 1 && $chips['falha']['contagem'] === null)
        ->assertSeeInOrder(['Hoje', '7 dias', 'Pela API', 'Com Falha', 'Penduradas'])
        ->assertSee('href="'.route('app.admin.consultas', ['periodo' => '7dias']).'"', false)
        ->assertSee('href="'.e(route('app.admin.consultas', ['periodo' => '7dias', 'origem' => 'api'])).'"', false)
        ->assertSee('href="'.e(route('app.admin.consultas', ['periodo' => '7dias', 'falha' => 1])).'"', false)
        ->assertViewHas('lotes', fn ($lista) => $lista->total() === 1 && $lista->first()->id === $lotes[0])
        ->assertSee(route('app.admin.consultas', ['gaveta' => 'trilha', 'lote' => $lotes[0]]));

    $this->get(route('app.admin.consultas', ['periodo' => '7dias']))
        ->assertOk()->assertViewHas('recorte', '7dias')->assertViewHas('lotes', fn ($lista) => $lista->total() === 2);

    $this->get(route('app.admin.consultas', ['periodo' => '7dias', 'origem' => 'api']))
        ->assertOk()->assertViewHas('recorte', 'api')
        ->assertViewHas('lotes', fn ($lista) => $lista->total() === 1 && $lista->first()->id === $lotes[0]);

    // "Com falha" recorta as fontes que falharam: nenhum dos dois pedidos falhou.
    $this->get(route('app.admin.consultas', ['periodo' => '7dias', 'falha' => 1]))
        ->assertOk()->assertViewHas('recorte', 'falha')->assertViewHas('lotes', fn ($lista) => $lista->total() === 0);
    DB::table('consulta_resultados')->where('consulta_lote_id', $lotes[1])->update([
        'resultado_dados' => json_encode(['_fontes_meta' => ['cnd_federal' => ['status' => 'fatal', 'codigo' => 620]]]),
    ]);
    $this->get(route('app.admin.consultas', ['periodo' => '7dias', 'falha' => 1]))
        ->assertOk()->assertViewHas('lotes', fn ($lista) => $lista->total() === 1 && $lista->first()->id === $lotes[1]);

    // Filtro explícito (busca, conta, fonte) vale para todo o histórico, não só para hoje.
    $this->get(route('app.admin.consultas', ['origem' => 'api']))
        ->assertOk()->assertViewHas('recorte', 'filtro')
        ->assertViewHas('lotes', fn ($lista) => $lista->total() === 1 && $lista->first()->id === $lotes[0]);

    $this->get(route('app.admin.consultas', ['q' => 'inexistente']))
        ->assertOk()->assertViewHas('lotes', fn ($lista) => $lista->total() === 0);
    $this->get(route('app.admin.consultas', ['de' => '2026-15-99']))
        ->assertSessionHasErrors('de');
    $this->get(route('app.admin.consultas', ['user' => $user, 'escopo' => 'conta']))
        ->assertOk()->assertViewHas('lotes', fn ($lista) => $lista->total() === 1 && $lista->first()->id === $lotes[1]);

    DB::table('users')->where('id', $user)->update(['name' => '=nome_teste']);
    $csv = $this->get(route('app.admin.consultas', ['user' => $user, 'exportar' => 'csv']))
        ->assertOk()->assertDownload('consultas-pagina-1.csv')->streamedContent();
    expect($csv)->toContain('Pedido;')->toContain("'=nome_teste");
});

it('Com falha mostra a falha parcial e não dá ao pedido o nome da fonte que falhou', function () {
    [$id, $alvo] = montarLoteParticipante();
    DB::table('consulta_lotes')->where('id', $id)->update(['status' => ConsultaLote::STATUS_CONCLUIDO, 'created_at' => now()]);
    $meta = ['cnd_federal' => ['status' => 'fatal', 'codigo' => 620]];
    foreach (['cndt', 'cnd_estadual', 'cnd_municipal', 'crf_fgts', 'sintegra', 'certidao_tcu', 'cgu_cnc', 'protestos', 'devedores_pgfn'] as $fonte) {
        $meta[$fonte] = ['status' => 'sucesso', 'codigo' => 200];
    }
    DB::table('consulta_resultados')->insert([
        'consulta_lote_id' => $id, 'participante_id' => $alvo, 'consultado_em' => now(),
        'resultado_dados' => json_encode(['_fontes_meta' => $meta]),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs($this->admin)->get(route('app.admin.consultas', ['periodo' => '7dias', 'falha' => 1]))
        ->assertOk()->assertViewHas('recorte', 'falha')
        ->assertViewHas('lotes', fn ($lista) => $lista->total() === 1
            && $lista->first()->situacao === 'Falha Parcial'
            && $lista->first()->produto === null
            && array_sum($lista->first()->desfechos) === 10)
        ->assertSee('Falha Parcial')->assertDontSee('>Falhou<', false);
});

it('links antigos de lote, aba e gasto sem cliente continuam na trilha detalhada', function () {
    $this->actingAs($this->admin);
    foreach ([['lote' => 1], ['aba' => 'fora'], ['execucao' => 'sem_cliente']] as $parametros) {
        $this->get(route('app.admin.consultas', $parametros))
            ->assertOk()->assertViewIs('admin.trilha')->assertSee('data-gaveta-aberta="trilha"', false);
    }
});

it('Hoje e Consultas oferecem os mesmos formulários das filas e devolvem à origem', function () {
    $pendencia = ConsultaPendencia::create([
        'user_id' => User::factory()->create()->id, 'fonte' => 'cnd_federal',
        'status' => ConsultaPendencia::STATUS_AGUARDANDO, 'valor_retido' => 6,
    ]);
    $item = CertidaoEmailQuarentena::create([
        'message_id' => (string) Str::uuid(), 'remetente' => 'teste@example.test', 'assunto' => 'Teste de fila',
        'motivo' => CertidaoEmailQuarentena::MOTIVO_SEM_MATCH, 'recebido_em' => now(),
        'anexo_path' => 'testes/pendente.pdf',
    ]);

    $this->actingAs($this->admin);
    foreach (['app.admin.index', 'app.admin.consultas'] as $rota) {
        $this->get(route($rota, ['fila' => 'pendencias-fontes']))
            ->assertOk()->assertSee('data-gaveta-aberta="fila-pendencias-fontes"', false)
            ->assertSee(route('app.admin.pendencias-fontes.retestar', $pendencia), false)
            ->assertSee(route('app.admin.pendencias-fontes.estornar', $pendencia), false)
            ->assertSee(route('app.admin.pendencias-fontes.liberar', $pendencia), false)
            ->assertSee(route('app.admin.certidoes-quarentena.anexo', $item), false)
            ->assertSee(route('app.admin.certidoes-quarentena.descartar', $item), false);
    }

    // No lado da tela, a pendurada já traz o Retentar e a certidão abre a gaveta de ligar.
    $this->get(route('app.admin.consultas'))->assertOk()
        ->assertSee('data-abrir="fila-pendencias-fontes"', false)
        ->assertSee('data-abrir="fila-certidoes-quarentena"', false)
        ->assertSeeInOrder(['Penduradas', 'Retentar', 'Certidões por E-mail', 'Ligar']);

    $this->from(route('app.admin.consultas'))->post(route('app.admin.pendencias-fontes.retestar', $pendencia))
        ->assertRedirect(route('app.admin.consultas'));

    $this->post(route('app.admin.certidoes-quarentena.descartar', $item), ['_admin_tela' => 'consultas'])
        ->assertRedirect(route('app.admin.consultas', ['fila' => 'certidoes-quarentena']));
    expect($item->fresh()->resolvido_em)->not->toBeNull();
});
