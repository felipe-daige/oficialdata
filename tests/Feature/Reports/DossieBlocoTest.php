<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use App\Services\Participantes\DossieParticipanteBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('o bloco reusavel conserva consultas e inclui EFD apenas no perfil fiscal com acervo', function (string $visao, bool $comNotas) {
    $user = User::factory()->trialAtivo()->create(['dashboard_prefs' => ['visao' => $visao]]);
    $this->actingAs($user);
    $p = Participante::create(['cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '07863768000138', 'razao_social' => 'ACME BLOCO LTDA', 'uf' => 'SP', 'crt' => '3']);
    $plano = MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true, 'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => $plano->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'ACME BLOCO LTDA', 'situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);
    if ($comNotas) {
        criarNotaEfd($user, $p, 'saida', '2026-01-10', 500);
    }

    $dados = app(DossieParticipanteBuilder::class)->montar($p);
    $html = view('reports.dossie._bloco', $dados)->render();

    expect($html)->toContain('ACME BLOCO LTDA')
        ->and($html)->toContain('Score de Risco')
        ->and($html)->toContain('Detalhamento');
    if ($visao === 'contador' && $comNotas) {
        expect($html)->toContain('Movimentações')->toContain('Infográficos')->toContain('EFD');
    } else {
        expect($html)->not->toContain('Movimentações')->not->toContain('Infográficos')->not->toContain('EFD')->not->toContain('Impostos');
    }
})->with([
    'contador com acervo' => ['contador', true],
    'contador sem acervo' => ['contador', false],
    'advogado com acervo' => ['advogado', true],
    'imobiliária com acervo' => ['imobiliaria', true],
]);
