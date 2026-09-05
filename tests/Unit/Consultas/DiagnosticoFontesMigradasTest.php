<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\Fontes\Advocacia\NirfImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\SigefParcelasFonte;
use App\Services\Consultas\Fontes\CndFederalFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * F4 da spec: os overrides que já existiam espalhados (cada um resolvido à sua maneira) passam a
 * ser declarados pela fonte. Comportamento visível não muda — o que muda é o lugar onde a regra
 * mora, para que a fonte nº 60 não repita o erro do `620` do NIRF.
 *
 * Estes testes travam a DIVISÃO decidida em 2026-07-30: `normalizar()` decide o ESTADO (persistido),
 * `diagnosticoDe()` decide o TEXTO e a AÇÃO (renderização). Ver docs/plataforma/camada-consultas/diagnostico-por-fonte.md.
 */

/** Card de falha de uma fonte, a partir do registro fino de `_fontes_erro`. */
function cardDeFalha(string $chave, int $codigo, string $status = 'erro_participante'): array
{
    $r = new ConsultaResultado;
    $r->resultado_dados = [
        '_fontes_erro' => [
            $chave => ['origem' => 'infosimples', 'codigo' => $codigo, 'status' => $status, 'tentativas' => 0],
        ],
    ];

    return collect((new ResultadoDetalhePresenter)->blocos($r, [$chave]))->firstWhere('chave', $chave) ?? [];
}

test('NIRF: o 620 continua INDETERMINADO com a mensagem da Receita (estado é do normalizar)', function () {
    $raw = ['code' => 620, 'errors' => ['As informações disponíveis na Receita Federal sobre o '
        .'contribuinte 2.516.372-8 são insuficientes para emitir a certidão pela Internet']];

    $bloco = (new NirfImovelFonte)->normalizar($raw, 'erro_participante')['nirf_imovel'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['status'])->not->toBe('Positiva')
        ->and($bloco['mensagem'])->toContain('insuficientes para emitir a certidão');
});

test('NIRF: o card do 620 fala da Receita, nunca de autorização em portal', function () {
    // O texto GLOBAL do 620 manda "resolver uma autorização prévia no portal do próprio órgão".
    // Nesta fonte não existe portal nenhum — foi o defeito que custou R$ 0,26 ao cliente.
    $card = cardDeFalha('nirf_imovel', 620);

    expect($card['badge']['label'])->toBe('Receita não emitiu a certidão')
        ->and($card['mensagem'])->toContain('insuficientes')
        ->and($card['mensagem'])->not->toContain('autorização prévia no portal');
});

test('GOV.BR: o 620 de autorização continua orientando a autorizar, com a URL', function () {
    $raw = ['errors' => ['É necessário autorizar a primeira vez manualmente o gov.br para ter acesso '
        .'ao serviço que você solicitou (https://sigef.incra.gov.br/consultar/parcelas - faça login)']];
    $fonte = new SigefParcelasFonte;

    // Estado (persistido) segue no normalizar, acionável e com a URL...
    $bloco = $fonte->normalizar($raw, 'erro_participante')['sigef_parcelas'];
    expect($bloco['status'])->toBe('AUTORIZACAO_PENDENTE')
        ->and($bloco['url_autorizacao'])->toBe('https://sigef.incra.gov.br/consultar/parcelas');

    // ...e o diagnóstico (texto/ação) diz a mesma coisa, com a URL dentro do texto do card.
    $d = $fonte->diagnosticoDe(620, $raw);
    expect($d['texto'])->toContain('GOV.BR')
        ->and($d['texto'])->toContain('https://sigef.incra.gov.br/consultar/parcelas')
        ->and($d['responsavel'])->toBe('usuario');
});

test('GOV.BR: sem a mensagem da origem o override se cala e o global responde', function () {
    // O mesmo 620 também cobre dado inválido. Afirmar "vá autorizar no gov.br" sem a mensagem que
    // confirma seria o erro-espelho do que esta feature veio consertar.
    $fonte = new SigefParcelasFonte;

    expect($fonte->diagnosticoDe(620))->toBeNull()
        ->and($fonte->diagnosticoDe(620, ['errors' => ['Dados não conferem.']]))->toBeNull()
        // O card só tem o código em mãos (`_fontes_erro` não guarda o raw) → texto global de hoje.
        ->and(cardDeFalha('sigef_parcelas', 620)['badge']['label'])->toBe('Bloqueada na origem');
});

test('CND Federal: o 611 nunca vira irregularidade, e repetir não é a orientação', function () {
    $d = (new CndFederalFonte)->diagnosticoDe(611);

    expect($d['rotulo'])->toBe('Certidão não emitida pela internet')
        ->and($d['texto'])->toContain('NÃO')
        ->and(mb_strtolower($d['texto']))->toContain('não significa débito nem irregularidade')
        ->and($d['responsavel'])->toBe('origem');

    // E o card usa o texto da fonte, não o genérico de instabilidade ("refaça a consulta").
    $card = cardDeFalha('cnd_federal', 611, 'indeterminado');
    expect($card['badge']['label'])->toBe('Certidão não emitida pela internet');
});

test('as fontes migradas não respondem por códigos que não são delas', function () {
    // Override é cirúrgico: fora do código que a origem reinterpreta, quem responde é o global.
    expect((new NirfImovelFonte)->diagnosticoDe(606))->toBeNull()
        ->and((new CndFederalFonte)->diagnosticoDe(620))->toBeNull()
        ->and((new SigefParcelasFonte)->diagnosticoDe(615))->toBeNull();
});
