<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Render do card de `jucesp_completa` e `sivisa_sp`, conferido em chromium headless em 2026-07-31.
 * As duas fontes subiram vendendo em 2026-07-30 **sem que o card fosse olhado** — o que estes
 * testes travam saiu do PNG, não de ler código:
 *
 * - o histórico de atos saía na ordem da origem (2015, 2019, 2013), contradizendo o campo
 *   `Último ato`, que já era a maior data;
 * - o tipo do ato saía em slug cru (`alteracao-dados-cadastrais`);
 * - a participação do sócio no EVENTO era descartada — "quem saiu" sem "quanto tinha", que é
 *   metade do motivo de comprar a ficha completa;
 * - a SIVISA exibia o CNPJ em 14 dígitos crus enquanto a JUCESP exibia formatado, no mesmo lote;
 * - `Razão social` e `Nome fantasia` foram acrescentadas no fim da lista de rótulos e por isso
 *   caíam depois de situação, licença e atividade: o nome da empresa era o 6º campo do card.
 */
function blocoFonteDeDados(string $chave, array $payload): array
{
    $user = User::factory()->create();
    $lote = ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0,
        'fontes_selecionadas' => [$chave],
    ]);

    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id,
        'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => [$chave => $payload],
    ]);

    $blocos = app(ResultadoDetalhePresenter::class)->blocos($resultado, [$chave]);

    return collect($blocos)->firstWhere('chave', $chave) ?? [];
}

/** Linhas da lista "Histórico de atos na Junta", na ordem em que o card as exibe. */
function linhasHistoricoJucesp(array $arquivamentos): array
{
    $bloco = blocoFonteDeDados('jucesp_completa', [
        'identificadores' => ['cnpj' => '12.345.678/9012-34'],
        'dados' => ['total_arquivamentos' => count($arquivamentos)],
        'arquivamentos' => $arquivamentos,
        'status_consulta' => 'SUCESSO',
    ]);

    $lista = collect($bloco['listas'] ?? [])->firstWhere('titulo', 'Histórico de atos na Junta');

    return $lista['linhas'] ?? [];
}

test('histórico de atos sai do mais recente para o mais antigo, não na ordem da origem', function () {
    $linhas = linhasHistoricoJucesp([
        ['numdoc' => '111.111/11-1', 'sessao' => '16/04/2015', 'eventos' => []],
        ['numdoc' => '222.222/22-2', 'sessao' => '07/03/2019', 'eventos' => []],
        ['numdoc' => '333.333/33-3', 'sessao' => '28/05/2013', 'eventos' => []],
    ]);

    expect($linhas)->toHaveCount(3)
        ->and($linhas[0])->toStartWith('Sessão: 07/03/2019')
        ->and($linhas[1])->toStartWith('Sessão: 16/04/2015')
        ->and($linhas[2])->toStartWith('Sessão: 28/05/2013');
});

test('ato sem data legível vai para o fim da lista, mas não some', function () {
    $linhas = linhasHistoricoJucesp([
        ['numdoc' => '999.999/99-9', 'sessao' => '', 'eventos' => []],
        ['numdoc' => '222.222/22-2', 'sessao' => '07/03/2019', 'eventos' => []],
    ]);

    expect($linhas)->toHaveCount(2)
        ->and($linhas[0])->toStartWith('Sessão: 07/03/2019')
        ->and($linhas[1])->toContain('999.999/99-9');
});

test('tipo do ato é traduzido, e slug desconhecido vira texto legível em vez de sumir', function () {
    $linhas = linhasHistoricoJucesp([
        ['numdoc' => '222.222/22-2', 'sessao' => '07/03/2019', 'eventos' => [],
            'tipos' => 'alteracao-dados-cadastrais, redistribuicao-capital'],
        ['numdoc' => '111.111/11-1', 'sessao' => '16/04/2015', 'eventos' => [], 'tipos' => 'retirada'],
        ['numdoc' => '333.333/33-3', 'sessao' => '28/05/2013', 'eventos' => [], 'tipos' => 'evento-que-ainda-nao-vimos'],
    ]);

    expect($linhas[0])->toContain('Alteração de dados cadastrais, Redistribuição de capital')
        ->and($linhas[0])->not->toContain('alteracao-dados-cadastrais')
        ->and($linhas[1])->toContain('Retirada')
        ->and($linhas[2])->toContain('Evento que ainda nao vimos');
});

test('a participação do sócio no evento aparece na linha do ato', function () {
    // Shape NORMALIZADO (`JucespFonteBase::capital()`): valor numérico + moeda. A origem manda
    // `"100.000,00"` em string suja e é o normalizador que resolve — o presenter só vê isto.
    // A moeda `$` da JUCESP é REAL, não dólar (junta comercial brasileira).
    $linhas = linhasHistoricoJucesp([[
        'numdoc' => '111.111/11-1', 'sessao' => '16/04/2015', 'tipos' => 'retirada',
        'eventos' => [[
            'tipo' => 'retirada', 'nome' => 'PEDRO ANTIGO', 'cpf' => '333.333.333-33',
            'situacao' => 'SÓCIO',
            'participacao' => ['moeda' => '$', 'valor' => 100000.0],
        ]],
    ]]);

    // `Dinheiro::brl()` usa espaço NÃO-QUEBRÁVEL entre "R$" e o número; asserção com espaço comum
    // digitado à mão nunca casa. A moeda sai do helper, não de string literal.
    expect($linhas[0])->toContain('PEDRO ANTIGO')
        ->and($linhas[0])->toContain('participação '.\App\Support\Dinheiro::brl(100000.0));
});

test('CNPJ de 14 dígitos crus da origem é exibido com máscara', function () {
    $bloco = blocoFonteDeDados('sivisa_sp', [
        'identificadores' => ['cnpj' => '49832902000183', 'razao_social' => 'FRUTBALL LTDA'],
        'dados' => ['situacao_licenca' => 'DOCUMENTOS PROTOCOLADOS'],
        'status_consulta' => 'SUCESSO',
    ]);

    $itens = collect($bloco['itens'] ?? [])->pluck('valor', 'label')->all();

    expect($itens['CNPJ'])->toBe('49.832.902/0001-83');
});

test('razão social e nome fantasia vêm antes dos atributos da licença', function () {
    $bloco = blocoFonteDeDados('sivisa_sp', [
        'identificadores' => [
            'cnpj' => '49832902000183',
            'razao_social' => 'FRUTBALL LTDA',
            'nome_fantasia' => 'FRUTBALL',
        ],
        'dados' => [
            'situacao_licenca' => 'DOCUMENTOS PROTOCOLADOS',
            'licenca_sanitaria' => '354560501-472-000113-1-2',
            'atividade_economica' => 'COMÉRCIO VAREJISTA DE DOCES',
        ],
        'status_consulta' => 'SUCESSO',
    ]);

    $labels = collect($bloco['itens'] ?? [])->pluck('label')->values()->all();

    expect(array_search('Razão social', $labels, true))
        ->toBeLessThan(array_search('Situação da licença', $labels, true))
        ->and(array_search('Nome fantasia', $labels, true))
        ->toBeLessThan(array_search('Licença sanitária', $labels, true));
});
