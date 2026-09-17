<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Consultas\Fontes\Advocacia\TjrjCivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjrjFalenciaDiretaFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O card do TJRJ como o cliente o vê depois da ETAPA 2 — não o "Em andamento" da etapa 1.
 *
 * `FontesNovasRenderizamCardTest` passa o payload pelo `normalizar()`, que numa fonte de duas etapas
 * só produz o bloco do protocolo. O que o cliente recebe é o bloco de `mapearObter()`, que o
 * `CertidaoPedidoService` escreve por cima no `resultado_dados` do lote. Os dados aqui são os que o
 * provider leu das duas certidões REAIS de 2026-09-17.
 */
beforeEach(function () {
    config()->set('consultas.providers.tjrj_certidoes.url', 'https://www3.tjrj.jus.br/CJE');
    config()->set('advocacia.fontes_publicas_liberadas', array_merge(
        (array) config('advocacia.fontes_publicas_liberadas', []),
        ['certidao_tjrj_civel', 'certidao_tjrj_falencia'],
    ));
});

function cardTjrj(string $chave, array $bloco): array
{
    $lote = ConsultaLote::create([
        'user_id' => User::factory()->create()->id, 'plano_id' => null, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 1.0, 'fontes_selecionadas' => [$chave],
    ]);
    $resultado = ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => null, 'cliente_id' => null, 'status' => 'sucesso',
        'resultado_dados' => [$chave => $bloco, 'consultas_realizadas' => [$chave],
            '_alvo_contexto' => ['documento' => '63112970000107', 'tipo_pessoa' => 'PJ']],
    ]);

    return (array) collect(app(ResultadoDetalhePresenter::class)->blocos($resultado, [$chave]))->firstWhere('chave', $chave);
}

it('entrega o card da certidão CÍVEL negativa com o CIC, a comarca e as ressalvas', function () {
    $bloco = (new TjrjCivelDiretaFonte)->mapearObter([
        'numero_requerimento' => '2026.6932155.102-1', 'nada_consta' => true, 'natureza' => 'Cível',
        'comarca' => 'Capital', 'periodo' => '14/09/2006 a 14/09/2026',
        'documento_certidao' => '63112970000107', 'documento_consultado' => '63112970000107',
        'certidao_codigo' => 'CADQ66207-ADK', 'emissao_data' => '17/09/2026', 'data_validade' => '16/12/2026',
        'validade_dias' => 90, 'comprovante_bytes_base64' => base64_encode('%PDF-1.7'),
    ])['bloco'];

    $card = cardTjrj('certidao_tjrj_civel', $bloco);
    $json = json_encode($card, JSON_UNESCAPED_UNICODE);

    expect($card)->not->toBe([])
        ->and($json)->toContain('CADQ66207-ADK')
        ->and($json)->toContain('NADA CONSTA')
        ->and($json)->toContain('Comarca da Capital')
        // As ressalvas que o PRÓPRIO documento declara chegam à tela, pela mesma fonte dos e-mails.
        ->and($json)->toContain('semelhança')
        ->and($json)->toContain('em curso')
        ->and($json)->toContain('comarca da sede');
});

it('entrega o card da certidão de FALÊNCIA do interior', function () {
    $bloco = (new TjrjFalenciaDiretaFonte)->mapearObter([
        'numero_requerimento' => '2026.6932157.971-1', 'nada_consta' => true, 'natureza' => 'Falência e Concordata',
        'comarca' => 'Petrópolis', 'periodo' => '14/09/2006 a 14/09/2026',
        'documento_certidao' => '63112970000107', 'documento_consultado' => '63112970000107',
        'certidao_codigo' => 'CADF81839-YQH', 'emissao_data' => '17/09/2026', 'data_validade' => '16/12/2026',
        'validade_dias' => 90, 'comprovante_bytes_base64' => base64_encode('%PDF-1.7'),
    ])['bloco'];

    $json = json_encode(cardTjrj('certidao_tjrj_falencia', $bloco), JSON_UNESCAPED_UNICODE);

    expect($json)->toContain('CADF81839-YQH')
        ->and($json)->toContain('na Comarca de Petrópolis')
        ->and($json)->toContain('falências');
});

it('mostra "Em andamento" com o número do requerimento enquanto a etapa 2 não chegou', function () {
    $bloco = (new TjrjCivelDiretaFonte)->normalizar(['data' => [['numero_requerimento' => '2026.6932155.102-1']]]);

    $json = json_encode(cardTjrj('certidao_tjrj_civel', $bloco['certidao_tjrj_civel']), JSON_UNESCAPED_UNICODE);

    expect($json)->toContain('Em andamento')
        ->and($json)->toContain('2026.6932155.102-1');
});
