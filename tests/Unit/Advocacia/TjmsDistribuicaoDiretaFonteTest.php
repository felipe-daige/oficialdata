<?php

use App\Services\Consultas\Fontes\Advocacia\TjmsCivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte;

/**
 * TJMS cível: caminho de execução da `certidao_tjms`. Saía do SAJ (modelo 91) até 23/11/2026, quando o
 * tribunal o retirou; hoje sai do portal eproc, e o contrato do pedido está em
 * `TjmsEprocDiretaFonteTest`. Aqui ficam preço, gates, natureza e as regras da base SAJ.
 */
beforeEach(function () {
    config()->set('advocacia.email_solicitante', 'certidoes@oficialdata.com.br');
    config()->set('advocacia.catchall_pedidos', true);
    config()->set('consultas.providers.saj_certidoes.portais.tjms', 'https://esaj.tjms.jus.br');
    config()->set('consultas.providers.saj_certidoes.protocolo_direto', false);
    config()->set('services.capsolver.key', 'chave-teste');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('preço é do PRODUTO: o mesmo da vendida, e nunca zero', function () {
    expect((new TjmsCivelDiretaFonte)->custoCreditos())
        ->toBeGreaterThan(0.0)
        ->toBe((new TjmsPedidoFonte)->custoCreditos());
});

test('liberar liga a conferência; o protocolo continua na chave própria', function () {
    $fonte = new TjmsCivelDiretaFonte;
    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', false);
    expect($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjms_direta']);
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->protocoloPronto())->toBeFalse();

    config()->set('consultas.providers.eproc_certidoes.protocolo_direto', true);
    expect($fonte->protocoloPronto())->toBeTrue();
});

/** O eproc não declara vigência; o prazo impresso (360 dias) é de conferência de autenticidade. */
test('a certidão do eproc não promete validade', function () {
    $bloco = (new TjmsCivelDiretaFonte)->mapearObter([
        'certidao_codigo' => '13763', 'nada_consta' => true, 'registros' => 'AÇÕES CÍVEIS',
        'instancia' => 'Comarcas e Turmas Recursais (Primeiro Grau)', 'documento_confere' => true,
        'emissao_data' => '23/11/2026', 'comprovante_bytes_base64' => 'JVBERi0=',
    ])['bloco'];

    expect($bloco['status'])->toBe('Negativa')->and($bloco['data_validade'])->toBeNull();
});

/**
 * 🔴 Tribunal cujo PDF ninguém abriu não tem padrão de natureza, e inventar um faria TODA certidão
 * dele voltar INDETERMINADO. O default da base tem de deixar passar.
 */
test('tribunal sem padrão medido não inventa divergência', function () {
    $fonte = new class extends App\Services\Consultas\Fontes\Advocacia\SajDistribuicaoDiretaFonteBase
    {
        public function chave(): string
        {
            return 'certidao_tjxx_direta';
        }

        protected function tribunal(): string
        {
            return 'tjxx';
        }

        protected function modelo(): string
        {
            return '1';
        }
    };

    expect($fonte->mapearObter([
        'certidao_codigo' => 'XX-1', 'nada_consta' => true, 'registros' => 'FRASE QUE NINGUEM MEDIU AINDA',
    ])['bloco']['status'])->toBe('Negativa');
});
