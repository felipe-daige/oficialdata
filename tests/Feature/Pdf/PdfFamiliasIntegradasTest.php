<?php

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\User;
use App\Services\Investigacao\DossieExport;
use App\Services\Investigacao\RelatorioAcervo;
use App\Support\Bem;
use App\Support\PdfReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('renderiza acervo e investigação preservando achados e proveniência', function (string $cenario, int $quantidade) {
    Http::preventStrayRequests();
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user);
    $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Pessoa demonstrativa', 'tipo_pessoa' => 'PF', 'documento' => '52998224725']);

    if ($quantidade > 0) {
        $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 3.60, 'fontes_selecionadas' => ['pesquisa_previa_bens']]);
        ConsultaResultado::create(['consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'status' => 'sucesso', 'consultado_em' => '2026-10-14 10:00:00', 'resultado_dados' => []]);
    }
    foreach (range(1, max(1, $quantidade)) as $numero) {
        if ($quantidade === 0) {
            break;
        }
        BemEncontrado::create([
            'user_id' => $user->id, 'cliente_id' => $cliente->id,
            'alvo_tipo' => BemEncontrado::ALVO_CLIENTE, 'alvo_documento' => $cliente->documento,
            'tipo' => Bem::TIPO_IMOVEL_URBANO, 'identificador' => 'Matrícula DEMO-'.str_pad((string) $numero, 4, '0', STR_PAD_LEFT),
            'descricao' => $cenario === 'extenso' ? str_repeat('Descrição completa do imóvel demonstrativo. ', 4) : 'Imóvel demonstrativo',
            'confianca' => 'INDICIO', 'fonte' => 'pesquisa_previa_bens',
            'consultado_em' => $cenario === 'parcial' ? null : '2026-10-14 10:00:00',
        ]);
    }
    $investigacao = Investigacao::create(['user_id' => $user->id, 'alvo_cliente_id' => $cliente->id, 'alvo_documento' => $cliente->documento, 'alvo_nome' => $cliente->nome, 'nome' => 'Caso demonstrativo '.$cenario, 'finalidade_lgpd' => 'EXECUCAO', 'grafo' => []]);
    $caso = app(DossieExport::class)->montar($investigacao, comImagens: false, comLeitura: false);
    $acervo = app(RelatorioAcervo::class);
    $entradas = [
        'reports.acervo.periodo' => $acervo->porPeriodo($user, '2026-10-01', '2026-10-31'),
        'reports.acervo.alvo' => $acervo->porAlvo($user, $cliente->documento, $cliente->nome),
        'reports.dossie-investigacao.relatorio' => $caso,
        'reports.dossie-investigacao.apresentacao' => $caso,
    ];
    foreach ($entradas as $view => $dados) {
        $html = view($view, $dados)->render();
        expect($html)->toContain('não');
        if ($view !== 'reports.acervo.periodo') {
            expect($html)->toContain('529');
        }
        $bytes = str_ends_with($view, 'apresentacao') ? PdfReport::renderPaisagem($view, $dados)->output() : PdfReport::render($view, $dados)->output();
        expect($bytes)->toStartWith('%PDF');
        if ($quantidade > 0 && ! str_ends_with($view, 'apresentacao') && ! ($view === 'reports.acervo.periodo' && $cenario === 'parcial')) {
            expect($html)->toContain('DEMO-'.str_pad((string) $quantidade, 4, '0', STR_PAD_LEFT));
        }
    }
})->with(['vazio' => ['vazio', 0], 'parcial' => ['parcial', 1], 'positivo' => ['positivo', 3], 'extenso' => ['extenso', 30]]);
