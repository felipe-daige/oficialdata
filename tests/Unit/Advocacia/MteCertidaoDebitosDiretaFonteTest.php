<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\MteCertidaoDebitosFonte;
use App\Services\Consultas\Mte\CertidaoMteDocumento;
use App\Services\Consultas\Mte\MteCertidaoService;
use App\Services\Consultas\Providers\MteCertidoesProvider;

function mteFixture(string $nome): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Mte/{$nome}.txt"));
}

/** Service falso: devolve a resposta do atendente sem tocar o disco. */
function mteServiceFalso(array $resposta): MteCertidaoService
{
    return new class($resposta) extends MteCertidaoService
    {
        public ?string $pedido = null;

        public function __construct(private array $resposta) {}

        public function emitir(string $documento, int $esperaSegundos = 90): array
        {
            $this->pedido = $documento;

            return $this->resposta;
        }
    };
}

it('lê a positiva: veredito, código, emissão, documento e os processos do anexo', function () {
    $doc = CertidaoMteDocumento::deTexto(mteFixture('positiva_pj'));

    expect($doc->veredito())->toBe(CertidaoMteDocumento::POSITIVA)
        ->and($doc->codigo())->toBe('5JWDKZBCRT')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->documento())->toBe('02558157000162')
        ->and($doc->processos())->toBe([
            '14152.157720/2026-64 (Eletrônico) · estabelecimento 02.558.157/0011-34 · Ag. pagamento / recurso · Art. 429, Caput, da Consolidação das Leis do Trabalho.',
            '14152.031492/2021-99 (Físico) · estabelecimento 02.558.157/0394-50 · Enviado p/ PFN · Art. 630, § 4º da CLT',
        ]);
});

it('lê as negativas de CNPJ e de CPF, sem processos', function () {
    $pj = CertidaoMteDocumento::deTexto(mteFixture('negativa_pj'));
    $pf = CertidaoMteDocumento::deTexto(mteFixture('negativa_pf'));

    expect($pj->veredito())->toBe(CertidaoMteDocumento::NEGATIVA)
        ->and($pj->documento())->toBe('63112970000107')
        ->and($pj->processos())->toBe([])
        ->and($pf->veredito())->toBe(CertidaoMteDocumento::NEGATIVA)
        ->and($pf->documento())->toBe('08403652178');
});

it('🔴 título e frase em conflito, ou frase ausente, NUNCA viram negativa', function () {
    // O título diz NEGATIVA e a frase certifica que CONSTAM: sinal em conflito não cai do lado
    // favorável (mesma lição da `vereditoDe()` da revenda).
    $conflito = str_replace('POSITIVA', 'NEGATIVA', mteFixture('positiva_pj'));
    $semFrase = preg_replace('/nesta data,.*?d[ée]bitos/su', 'xxx', mteFixture('negativa_pj'));

    expect(CertidaoMteDocumento::deTexto($conflito)->veredito())->toBeNull()
        ->and(CertidaoMteDocumento::deTexto((string) $semFrase)->veredito())->toBeNull()
        ->and(CertidaoMteDocumento::deTexto('')->veredito())->toBeNull();
});

it('provider: sucesso vira data[0] com veredito, sem cobrança e com o PDF do volume', function () {
    $service = mteServiceFalso(['status' => 'sucesso', 'arquivo' => 'rpa/mte/x.pdf', 'texto' => mteFixture('positiva_pj'), 'mensagem' => null]);
    $r = (new MteCertidoesProvider($service))->consultar('mte/certidao-debitos', ['documento' => '02.558.157/0001-62']);

    expect($r)->toBeInstanceOf(RespostaProvider::class)
        ->and($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($service->pedido)->toBe('02558157000162')
        ->and($r->raw['data'][0]['veredito'])->toBe('POSITIVA')
        ->and($r->raw['data'][0]['arquivo_rpa'])->toBe('rpa/mte/x.pdf')
        ->and($r->raw['data'][0]['documento_consultado'])->toBe('02558157000162');
});

it('provider: sessão caída e atendente parado são fatais (reenfileirar não traz o login de volta)', function (string $status) {
    $r = (new MteCertidoesProvider(mteServiceFalso(['status' => $status, 'mensagem' => 'x'])))
        ->consultar('mte/certidao-debitos', ['documento' => '63112970000107']);

    expect($r->status)->toBe('fatal')->and($r->billable)->toBeFalse();
})->with(['sessao_expirada', 'indisponivel']);

it('provider: documento recusado pela origem é fatal com a origem tendo respondido', function () {
    $r = (new MteCertidoesProvider(mteServiceFalso(['status' => 'documento_recusado', 'mensagem' => 'O número do CPF/CNPJ informado não é válido ou não foi encontrado.'])))
        ->consultar('mte/certidao-debitos', ['documento' => '63112970000107']);

    expect($r->status)->toBe('fatal')
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->mensagem)->toContain('não é válido');
});

it('provider: erro passageiro é retry', function () {
    $r = (new MteCertidoesProvider(mteServiceFalso(['status' => 'erro', 'mensagem' => 'emissão travou'])))
        ->consultar('mte/certidao-debitos', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry');
});

it('fonte: positiva lista os processos e aponta o PDF do volume', function () {
    $raw = (new MteCertidoesProvider(mteServiceFalso(['status' => 'sucesso', 'arquivo' => 'rpa/mte/x.pdf', 'texto' => mteFixture('positiva_pj')])))
        ->consultar('mte/certidao-debitos', ['documento' => '02558157000162'])->raw;
    $fonte = new MteCertidaoDebitosDiretaFonte;
    $bloco = $fonte->normalizar($raw)['mte_certidao_debitos_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['certidao_codigo'])->toBe('5JWDKZBCRT')
        ->and($bloco['processos'])->toHaveCount(2)
        ->and($bloco['mensagem'])->toContain('2 processos')
        ->and($fonte->arquivoDoRpa($bloco))->toBe('rpa/mte/x.pdf');
});

it('fonte: negativa diz NÃO CONSTAM', function () {
    $raw = (new MteCertidoesProvider(mteServiceFalso(['status' => 'sucesso', 'arquivo' => 'rpa/mte/y.pdf', 'texto' => mteFixture('negativa_pf')])))
        ->consultar('mte/certidao-debitos', ['documento' => '08403652178'])->raw;
    $bloco = (new MteCertidaoDebitosDiretaFonte)->normalizar($raw)['mte_certidao_debitos_direta'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('NÃO CONSTAM');
});

it('🔴 fonte: certidão em nome de OUTRO documento é INDETERMINADO', function () {
    $raw = (new MteCertidoesProvider(mteServiceFalso(['status' => 'sucesso', 'arquivo' => 'rpa/mte/y.pdf', 'texto' => mteFixture('negativa_pj')])))
        ->consultar('mte/certidao-debitos', ['documento' => '02558157000162'])->raw;
    $bloco = (new MteCertidaoDebitosDiretaFonte)->normalizar($raw)['mte_certidao_debitos_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('fonte: veredito ilegível é INDETERMINADO com o PDF anexo', function () {
    $raw = (new MteCertidoesProvider(mteServiceFalso(['status' => 'sucesso', 'arquivo' => 'rpa/mte/z.pdf', 'texto' => ''])))
        ->consultar('mte/certidao-debitos', ['documento' => '63112970000107'])->raw;
    $bloco = (new MteCertidaoDebitosDiretaFonte)->normalizar($raw)['mte_certidao_debitos_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['arquivo_rpa'])->toBe('rpa/mte/z.pdf');
});

it('🔴 o preço é o do PRODUTO (chave vendida), nunca zero', function () {
    config()->set('consultas.fontes.mte_certidao_debitos', 1.5);

    expect((new MteCertidaoDebitosDiretaFonte)->custoCreditos())->toBe(1.5);
});

it('resolver troca a vendida pela direta só quando liberada E com atendente vivo', function () {
    $vendida = app(FonteRegistry::class)->get('mte_certidao_debitos');
    $alvo = ['documento' => '63112970000107'];
    expect($vendida)->toBeInstanceOf(MteCertidaoDebitosFonte::class);

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['mte_certidao_debitos_direta']);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBeInstanceOf(MteCertidaoDebitosDiretaFonte::class);
});

it('🔴 SEM fallback: liberada e atendente parado, a troca acontece mesmo assim (desfecho honesto, sem cobrar)', function () {
    // Decisão do dono (2026-09-28): o que o caminho direto não entrega NÃO cai na revenda paga.
    // `pronta()` só olha a liberação — sessão caída vira `fatal` no provider, não troca de caminho.
    config()->set('advocacia.fontes_publicas_liberadas', ['mte_certidao_debitos_direta']);

    expect((new MteCertidaoDebitosDiretaFonte)->pronta())->toBeTrue();
});
