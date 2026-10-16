<?php

use App\Jobs\ProcessarConsultaJob;
use App\Jobs\VarrerProcessosJob;
use App\Models\ConsultaResultado;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\User;
use App\Services\Monitoramento\VarreduraProcessos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * O TRF1 pela PLATAFORMA, não pela fonte isolada: `ProcessarConsultaJob` (consulta da tela) e
 * `VarreduraProcessos` (monitoramento por número), com o provider real e as respostas reais da
 * origem gravadas em fixture. Prova as costuras que a unidade não vê: o bloco do card, os processos
 * gravados no grau certo e as movimentações com a data certa.
 */
if (! function_exists('trf1Fixture')) {
    function trf1Fixture(string $nome): string
    {
        return file_get_contents(base_path('tests/Fixtures/Trf1Pje/'.$nome));
    }
}

if (! function_exists('trf1PaginaEventos')) {
    function trf1PaginaEventos(int $de, int $ate, int $total): string
    {
        $linhas = '';
        foreach (range($de, $ate) as $i) {
            $linhas .= '<tr><td>'.sprintf('%02d', $i % 28 + 1).'/09/2026 10:00:00 - Movimento '.$i.'</td></tr>';
        }

        return '<?xml version="1.0"?><html><body><div><table id="j_id150:processoEvento" class="rich-table"><tbody>'
            .$linhas.'</tbody></table><span class="pull-right text-muted">'.$total.' resultados encontrados</span></div></body></html>';
    }
}

if (! function_exists('trf1Relacao')) {
    function trf1Relacao(int $de, int $ate, int $total, bool $limite = false, string $movimento = '(14/10/2026 11:51:42)'): string
    {
        $linhas = '';
        foreach ($de <= $ate ? range($de, $ate) : [] as $i) {
            $n = str_pad((string) $i, 7, '0', STR_PAD_LEFT).'-00.2025.4.01.3600';
            $link = "openPopUp('Consulta pública','/consultapublica/ConsultaPublica/DetalheProcessoConsultaPublica/listView.seam?ca=ab".$i."')";
            $linhas .= '<tr class="rich-table-row"><td class="rich-table-cell" id="fPP:processosTable:'.$i.':j_id259"><a onclick="'.$link.'"></a></td>'
                .'<td class="rich-table-cell" id="fPP:processosTable:'.$i.':j_id261">PROCEDIMENTO COMUM CÍVEL <a onclick="'.$link.'"><b class="btn-block">ProceComCiv '.$n.' - Tarifa</b></a> AUTOR '.$i.' X ENERGISA MATO GROSSO</td>'
                .'<td class="rich-table-cell" id="fPP:processosTable:'.$i.':j_id267">Conclusos para decisão '.$movimento.'</td></tr>';
        }
        $mensagem = $total === 0 ? '<dt class="alert alert-danger"><span class="rich-messages-label">Sua pesquisa não encontrou nenhum processo disponível.</span></dt>' : '<dt></dt>';

        return '<?xml version="1.0"?><html><body><dl id="fPP:j_id252" class="rich-messages">'.$mensagem.'</dl>'
            .($limite ? '<div class="alert alert-danger">Sua consulta retornou muitos processos e somente os 30 primeiros serão exibidos. Por favor, refine sua pesquisa.</div>' : '')
            .'<table class="rich-table" id="fPP:processosTable"><tfoot><tr><td><span class="text-muted">'.($total > 0 ? $total.' ' : '').'resultados encontrados</span></td></tr></tfoot>'
            .'<tbody id="fPP:processosTable:tb">'.$linhas.'</tbody></table></body></html>';
    }
}

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf1_pje_processos']);
    config()->set('consultas.providers.trf1_pje.habilitado', true);
    config()->set('consultas.providers.trf1_pje.pausa_retentativa_ms', 0);
    Http::preventStrayRequests();
});

function rodarTrf1NoMotor(): array
{
    [$loteId, $participanteId, $userId] = montarLoteParticipante();

    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['trf1_pje_processos'],
        alvo: ['cnpj' => '19131243000197', 'documento' => '19131243000197', 'tipo_pessoa' => 'PJ', 'razao_social' => 'PART', 'uf' => 'MT'],
        etapas: ['Preparando consulta', 'Processos'],
    );

    return [(array) (ConsultaResultado::where('consulta_lote_id', $loteId)->first()?->resultado_dados ?? []), $userId];
}

it('busca por CNPJ pelo motor: card com instância, processos gravados no grau da instância mais recente', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()
        ->push($form)->push(trf1Relacao(1, 2, 2, false, '(01/01/2025 10:00:00)'))   // 1º grau
        ->push($form)->push(trf1Relacao(2, 3, 2, false, '(03/08/2026 09:00:00)'));  // 2º grau: o 2 subiu em recurso

    [$dados, $userId] = rodarTrf1NoMotor();
    $bloco = $dados['trf1_pje_processos'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['total_registros'])->toBe(4)
        ->and(array_column($bloco['registros'], 'instancia'))->toContain('1º grau', '2º grau')
        ->and($bloco['mensagem'])->not->toContain('Relação parcial')
        ->and($bloco['registros'][0]['partes'])->toStartWith('Ativo: AUTOR ')->and($bloco['registros'][0]['partes'])->not->toContain('Partes:');

    $p = Processo::where('user_id', $userId)->where('numero_cnj', '00000020020254013600')->firstOrFail();
    expect(Processo::where('user_id', $userId)->count())->toBe(3)
        ->and($p->fonte_chave)->toBe('trf1_pje_processos')->and($p->grau)->toBe(2)
        // 🔴 03/08 é 3 de agosto: no formato americano viraria 8 de março.
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->pluck('data')->map(fn ($d) => substr((string) $d, 0, 10))->all())
        ->toContain('2026-08-03');
});

it('relação parcial pelo motor: Positiva, com os períodos não verificados no card', function () {
    $form = trf1Fixture('formulario.html');
    $falha = trf1Fixture('relacao-falha.html');
    Http::fakeSequence()->push($form)->push($falha)->push($form)->push($falha)->push($form)->push($falha)
        ->push($form)->push(trf1Relacao(1, 3, 3));

    $bloco = rodarTrf1NoMotor()[0]['trf1_pje_processos'] ?? [];

    expect($bloco['status'] ?? null)->toBe('Positiva')
        ->and($bloco['mensagem'])->toContain('Relação parcial')
        ->and($bloco['mensagem'])->toContain('no 1º grau não puderam ser verificadas');
});

it('origem que não confirma nada não vira Negativa no card nem processo gravado', function () {
    $form = trf1Fixture('formulario.html');
    $falha = trf1Fixture('relacao-falha.html');
    Http::fakeSequence()->push($form)->push($falha)->push($form)->push($falha)->push($form)->push($falha)
        ->push($form)->push(trf1Fixture('relacao-vazia.html'));

    [$dados, $userId] = rodarTrf1NoMotor();

    expect($dados['trf1_pje_processos']['status'] ?? null)->not->toBe('Negativa')
        ->and($dados['_fontes_erro'] ?? [])->toHaveKey('trf1_pje_processos')
        ->and(Processo::where('user_id', $userId)->count())->toBe(0);
});

it('vazio confirmado pela origem nos dois graus: Negativa', function () {
    $form = trf1Fixture('formulario.html');
    Http::fakeSequence()->push($form)->push(trf1Fixture('relacao-vazia.html'))->push($form)->push(trf1Fixture('relacao-vazia.html'));

    expect(rodarTrf1NoMotor()[0]['trf1_pje_processos']['status'] ?? null)->toBe('Negativa');
});

it('monitoramento por número: a varredura acha o TRF1, abre a ficha e grava grau, fonte e movimentações', function () {
    gratuitoPorVerificacao();
    Bus::fake([VarrerProcessosJob::class]);
    $user = User::factory()->create();
    donoTeste($user->id);
    Http::fakeSequence()->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-numero-2g.html'))
        ->push(trf1Fixture('ficha-2g.html'))->push(trf1PaginaEventos(16, 21, 21))
        ->push(trf1Fixture('formulario.html'))->push(trf1Fixture('relacao-vazia.html'));
    $p = Processo::create(['user_id' => $user->id, 'numero_cnj' => '10048951120264010000', 'tribunal' => '4.01', 'monitorado' => true]);

    $r = app(VarreduraProcessos::class)->executar(collect([$p]));
    $p->refresh();

    expect($r['chamadas'])->toBe(1)
        ->and($p->fonte_chave)->toBe('trf1_pje_processos')->and($p->grau)->toBe(2)
        ->and($p->classe)->toBe('AGRAVO DE INSTRUMENTO (202)')
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->count())->toBe(21)
        // A primeira da ficha real é de 06/04/2026 17:00 (dia ≤ 12: no formato americano seria 4 de junho).
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->whereDate('data', '2026-04-06')->exists())->toBeTrue()
        ->and(ProcessoMovimentacao::where('processo_id', $p->id)->whereDate('data', '2026-06-04')->exists())->toBeFalse();
});
