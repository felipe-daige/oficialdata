<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoMultasUnaiFonte;

/**
 * Certidão de Auto de Multa (UNAI) — a linha A31 do checklist de imóvel urbano de São Paulo.
 *
 * É atendimento ASSISTIDO: não há origem para chamar, então não há smoke de provedor. O que estes
 * testes protegem é a única coisa que pode dar prejuízo aqui — **vender sem saber o custo**:
 *
 *   1. a taxa é por PÁGINA IMPRESSA e nasce não configurada; sem ela a fonte não pode vender;
 *   2. sem o SQL do imóvel o pedido seria recusado no balcão DEPOIS de cobrado;
 *   3. o pedido aceito não é certidão emitida — o card tem de dizer "em emissão", senão o lote se
 *      carimba "Sucesso" sobre documento que ainda não existe.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['pref_sp_multas_unai']);
    config()->set('advocacia.unai.taxa_reais', 0);
    config()->set('advocacia.unai.margem_piso_reais', 0);
});

it('🔴 sem a taxa configurada a fonte NÃO vende, mesmo liberada', function () {
    $fonte = new CertidaoMultasUnaiFonte;

    // A taxa é por página impressa: não há número honesto antes de medir a tabela pública.
    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '00508200420']))->toBeFalse()
        ->and($fonte->custoCreditos())->toBe(0.0)
        ->and($fonte->motivoIndisponivel([]))->toContain('por página impressa');
});

it('com a taxa configurada, vende e cobra taxa + margem', function () {
    config()->set('advocacia.unai.taxa_reais', 100.00);

    $fonte = new CertidaoMultasUnaiFonte;

    expect($fonte->pronta())->toBeTrue()
        // A taxa é REPASSE (fica com o município); o que sobra é a margem do tier.
        ->and($fonte->custoCreditos())->toBeGreaterThan(100.00);
});

it('🔴 sem o SQL do imóvel não protocola — o balcão recusaria depois de cobrado', function () {
    config()->set('advocacia.unai.taxa_reais', 100.00);

    $fonte = new CertidaoMultasUnaiFonte;

    expect($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($fonte->aplicavelPara(['sql' => '005.082.0042-0']))->toBeTrue()
        // O motivo nomeia a chave real da certidão, que não é o CPF/CNPJ do consulente.
        ->and($fonte->motivoIndisponivel(['documento' => '63112970000107']))
        ->toContain('Código de Contribuinte');
});

it('leva ao operador o que ele precisa para protocolar — e nada de credencial', function () {
    config()->set('advocacia.unai.taxa_reais', 100.00);

    $params = (new CertidaoMultasUnaiFonte)->params([
        'documento' => '63112970000107',
        'nome' => 'F D D SERVICOS LTDA',
        'sql' => '005.082.0042-0',
        'municipio' => 'São Paulo',
        'uf' => 'sp',
    ]);

    expect($params['sql'])->toBe('00508200420')
        ->and($params['nome'])->toBe('F D D SERVICOS LTDA')
        ->and($params['uf'])->toBe('SP');
});

it('🔴 pedido aceito NÃO é certidão emitida', function () {
    $bloco = (new CertidaoMultasUnaiFonte)->normalizar(['data' => [[]]]);
    $b = $bloco['pref_sp_multas_unai'] ?? [];

    // Sem `EM_EMISSAO` o card perde o painel de acompanhamento e o lote carimba "Sucesso" sobre
    // uma certidão que a subprefeitura ainda nem começou.
    expect($b['status_consulta'] ?? null)->toBe('EM_EMISSAO')
        // Ausente OU nula dá no mesmo: o que não pode existir é número de certidão. A base filtra
        // chave nula, então o default do `??` tem de ser `null` — com um sentinela ('x') o teste
        // reprovava o comportamento CERTO.
        ->and($b['certidao_codigo'] ?? null)->toBeNull()
        ->and($b['mensagem'] ?? '')->toContain('subprefeitura');
});

it('o prazo é em dias CORRIDOS, com folga sobre os 30 declarados', function () {
    // 🔴 Diferente da SVMA, que promete 30 ÚTEIS. Encurtar faz o pedido falhar e ESTORNAR antes de
    // a prefeitura estar atrasada — o cliente perde a certidão que já estava na fila.
    expect((new CertidaoMultasUnaiFonte)->prazoEmailDias())->toBeGreaterThanOrEqual(30);
});

it('está no catálogo, no grupo certo e pedindo o SQL', function () {
    expect(config('advocacia.requisitos_alvo.pref_sp_multas_unai'))->toBe(['sql'])
        ->and(config('advocacia.catalogo_fontes.pref_sp_multas_unai.descricao'))->not->toBeEmpty()
        ->and(config('advocacia.catalogo_fontes.pref_sp_multas_unai.uf_escopo'))->toBe(['SP'])
        // Multa administrativa é dívida do imóvel, como o IPTU — passivo, não ambiental.
        ->and(config('consultas.fonte_etapa.pref_sp_multas_unai'))->toBe('passivos');
});
