<?php

use App\Models\BemEncontrado;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Investigacao\RelatorioAcervo;
use App\Support\Bem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('renderiza o acervo preservando achados e proveniência', function (string $cenario, int $quantidade) {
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
    $acervo = app(RelatorioAcervo::class);
    $ultimo = 'DEMO-'.str_pad((string) $quantidade, 4, '0', STR_PAD_LEFT);
    foreach (['periodo' => $acervo->pdf($user, '2026-10-01', '2026-10-31'), 'alvo' => $acervo->pdfDoAlvo($user, $cliente->documento, $cliente->nome)] as $tipo => $bytes) {
        expect($bytes)->toStartWith('%PDF');
        $texto = preg_replace('/\s+/u', ' ', (new Symfony\Component\Process\Process(['pdftotext', '-raw', '-', '-']))->setInput($bytes)->mustRun()->getOutput());
        expect($texto)->toContain($quantidade === 0 ? 'Nenhum Registro' : 'Consultou');
        if ($tipo === 'alvo') {
            expect($texto)->toContain('529.982.247-25');
        }
        if ($quantidade > 0 && ! ($tipo === 'periodo' && $cenario === 'parcial')) {
            expect($texto)->toContain($ultimo);
        }
    }
})->with(['vazio' => ['vazio', 0], 'parcial' => ['parcial', 1], 'positivo' => ['positivo', 3], 'extenso' => ['extenso', 30]]);
