<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\NirfImovelFonte;
use App\Services\Consultas\Fontes\NirfImovelDiretaFonte;
use App\Services\Consultas\Providers\RfbCertidoesProvider;
use App\Services\Consultas\Rfb\CertidoesFila;
use Illuminate\Support\Facades\Cache;

/**
 * Certidão de imóvel rural (ITR) pelo robô da Receita: o quarto tipo da tela de certidões.
 *
 * O que estes testes protegem:
 *   1. A entrada é o NIRF/CIB do imóvel (8 caracteres), nunca o documento de quem consulta.
 *   2. Sem número válido não chama a origem e não cobra.
 *   3. Recusa ou falha da origem nunca vira "o imóvel deve ITR".
 *   4. Portão fechado: sem liberação, a `nirf_imovel` segue na revenda.
 */
beforeEach(function () {
    Cache::flush();
});

/** Fila do atendente que guarda o pedido e devolve uma resposta fixa. */
function filaItrFake(array $resposta, bool $vivo = true): CertidoesFila
{
    return new class($resposta, $vivo) extends CertidoesFila
    {
        public array $pedidos = [];

        public function __construct(private array $resposta, private bool $vivo) {}

        public function emitir(string $ni, string $tipo = 'PJ', ?string $nascimento = null, ?string $afericao = null, ?int $esperaSegundos = null): array
        {
            $this->pedidos[] = compact('ni', 'tipo');

            return $this->resposta;
        }

        public function atendenteVivo(): bool
        {
            return $this->vivo;
        }
    };
}

it('pede a certidão pelo número do imóvel, tipo ITR, nunca pelo documento do consulente', function () {
    $fonte = new NirfImovelDiretaFonte(filaItrFake([]));

    $params = $fonte->params(['documento' => '63112970000107', 'nirf' => '2.516.372-8']);

    expect($params['ni'])->toBe('25163728')
        ->and($params['tipo'])->toBe('ITR');
});

it('aceita o CIB com letras e só se aplica com 8 caracteres', function () {
    $fonte = new NirfImovelDiretaFonte(filaItrFake([]));

    expect($fonte->aplicavelPara(['cib' => 'a1b2-c3d4']))->toBeTrue()
        ->and($fonte->params(['cib' => 'a1b2-c3d4'])['ni'])->toBe('A1B2C3D4')
        ->and($fonte->aplicavelPara(['cib' => '1234567']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('NIRF ou o CIB');
});

it('entrega a certidão sem cobrar e com o número do imóvel ecoado', function () {
    $fila = filaItrFake([
        'estado' => 'SUCESSO',
        'pdf' => base64_encode('%PDF-1.4 itr'),
        'via' => 'segunda-via',
        'nome' => 'FAZENDA EXEMPLO',
        'certidao' => [
            'numeroControle' => 'ABCD.1234.EF56.7890',
            'tipoCertidao' => 'Negativa',
            'dataEmissao' => '2026-12-24T10:00:00',
            'dataValidade' => '2027-06-22',
        ],
    ]);
    $provider = new RfbCertidoesProvider($fila);
    $fonte = new NirfImovelDiretaFonte($fila);

    $r = $provider->consultar($fonte->slug(), $fonte->params(['nirf' => '2.516.372-8']));
    $bloco = $fonte->normalizar($r->raw, $r->status)['nirf_imovel_direta'];

    expect($fila->pedidos[0])->toBe(['ni' => '25163728', 'tipo' => 'ITR'])
        ->and($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['nirf'])->toBe('25163728')
        ->and($bloco['valida_ate'])->toBe('2027-06-22')
        ->and($bloco['certidao_codigo'])->toBe('ABCD.1234.EF56.7890');
});

it('número fora do formato não sai para a origem', function () {
    $fila = filaItrFake([]);
    $r = (new RfbCertidoesProvider($fila))->consultar('receita-federal/certidoes', ['ni' => '1234', 'tipo' => 'ITR']);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($fila->pedidos)->toBe([]);
});

it('🔴 sem PDF não há veredito: SemDireitoCertidao é indeterminado e não cadastrado é recusa do número', function () {
    $fonte = new NirfImovelDiretaFonte(filaItrFake([]));

    $semDireito = (new RfbCertidoesProvider(filaItrFake(['estado' => 'FALHA', 'codigo' => 'SemDireitoCertidao'])))
        ->consultar('receita-federal/certidoes', ['ni' => '25163728', 'tipo' => 'ITR']);
    $naoCadastrado = (new RfbCertidoesProvider(filaItrFake(['estado' => 'FALHA', 'codigo' => 'NaoCadastrado'])))
        ->consultar('receita-federal/certidoes', ['ni' => '25163729', 'tipo' => 'ITR']);

    expect($semDireito->status)->toBe('indeterminado')
        ->and($fonte->normalizar($semDireito->raw, $semDireito->status)['nirf_imovel_direta']['status'])->toBe('INDETERMINADO')
        ->and($naoCadastrado->status)->toBe('erro_participante')
        ->and($naoCadastrado->raw['mensagem'])->toContain('imóvel rural')
        ->and($fonte->normalizar($naoCadastrado->raw, $naoCadastrado->status)['nirf_imovel_direta']['status'])->toBe('INDISPONIVEL');
});

it('🔴 portão fechado: a nirf_imovel segue na revenda; liberada e com atendente vivo, sai pelo robô', function () {
    $direta = new NirfImovelDiretaFonte(filaItrFake([]));
    $vendida = new NirfImovelFonte;
    app()->instance(FonteRegistry::class, new FonteRegistry([$vendida, $direta]));

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, ['nirf' => '25163728']))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['nirf_imovel_direta']);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, ['nirf' => '25163728']))->toBe($direta)
        ->and(app(CaminhoDiretoResolver::class)->efetiva($vendida, ['cib' => '123']))->toBe($vendida);
});
