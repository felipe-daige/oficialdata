<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\SncrCcirDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte;
use App\Services\Consultas\Incra\CcirDocumento;
use App\Services\Consultas\Incra\CcirFila;
use App\Services\Consultas\Providers\IncraCcirProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * CCIR do Incra por robô próprio (tela pública do SNCR). O que estes testes protegem:
 *   1. O PDF oficial vira o mesmo `data[0]` da revenda, com as matrículas separadas.
 *   2. Recusa da origem e atendente parado nunca cobram nem viram "o imóvel não tem CCIR".
 *   3. Portão fechado ou atendente parado: a `sncr_ccir` não troca de caminho.
 */
beforeEach(function () {
    Cache::flush();
});

function textoCcirExemplo(): string
{
    return (string) file_get_contents(base_path('tests/Fixtures/Incra/ccir-exemplo.txt'));
}

function filaCcirFake(array $resposta, bool $vivo = true): CcirFila
{
    return new class($resposta, $vivo) extends CcirFila
    {
        public array $pedidos = [];

        public function __construct(private array $resposta, private bool $vivo) {}

        public function emitir(array $pedido, ?int $esperaSegundos = null): array
        {
            $this->pedidos[] = $pedido;

            return $this->resposta;
        }

        public function atendenteVivo(): bool
        {
            return $this->vivo;
        }
    };
}

it('lê o CCIR oficial: imóvel, matrículas, vínculos, declarante, controle, taxa e titulares', function () {
    $d = CcirDocumento::ler(textoCcirExemplo(), ['situacao_ccir' => 'CCIR Quitado', 'situacao_pagamento' => 'Quitado']);
    $imovel = $d['dados_imovel_rural'];

    expect($d['codigo_imovel'])->toBe('123.456.789.012-3')
        ->and($d['exercicio'])->toBe('2026')
        ->and($imovel['denominacao_imovel'])->toBe('Fazenda Exemplo')
        ->and($imovel['area_total'])->toBe('15.979,5893')
        ->and($imovel['classificacao_fundiaria'])->toBe('Grande Propriedade Produtiva')
        ->and($imovel['data_processamento_ultima_declaracao'])->toBe('06/06/2024')
        ->and($imovel['area_certificada'])->toBe('0,0000')
        ->and($imovel['indicacoes_localizacao_imovel'])->toBe('Rodovia BR-000 Km 100')
        ->and($imovel['municipio_sede'])->toBe('SONORA')
        ->and($imovel['uf'])->toBe('MS')
        ->and($imovel['modulo_fiscal'])->toBe('60,0000')
        ->and($imovel['fracao_minima_pacelamento'])->toBe('4,00')
        ->and($imovel['area_medida'])->toBe('15.979,5893')
        ->and($d['_registros'])->toHaveCount(3)
        ->and($d['_registros'][2])->toBe(['cartorio_uf_municipio' => 'MS/SONORA', 'data_registro' => '24/07/2012', 'cns_oficio' => '12345',
            'matricula' => '515', 'registro' => 'R-0', 'livro_ficha' => '2', 'area' => '1.195,3791'])
        ->and($d['vinculacoes'])->toBe(['cib' => '12345678'])
        ->and($d['dados_declarante'])->toBe(['nome' => 'AGROPECUARIA EXEMPLO S/A', 'cpf_cnpj' => '11.222.333/0001-81', 'nacionalidade' => 'BRASILEIRA', 'total_pessoas_relacionadas_imovel' => '1'])
        ->and($d['dados_controle'])->toBe(['data_lancamento' => '18/05/2026', 'numero_ccir' => '12345678901', 'data_geracao_ccir' => '10/06/2026'])
        ->and($d['taxa_servicos_cadastrais']['valor_cobrado'])->toBe('212,20')
        ->and($d['situacao_pagamento'])->toBe('Quitado')
        ->and($d['numero_autenticidade'])->toBe('12345.67890.12345.67890')
        ->and($d['dados_titulares'])->toBe([['cpf_cnpj' => '11.222.333/0001-81', 'nome' => 'AGROPECUARIA EXEMPLO S/A', 'condicao' => 'Proprietario Ou Posseiro Individual', 'detencao_percentual' => '100,00']])
        ->and($d['observacoes'][2])->toStartWith('IMÓVEL NÃO POSSUI DADOS GEOGRÁFICOS');
});

it('sem o texto do PDF, a página da tela ainda dá código, nome, cidade e situação', function () {
    $d = CcirDocumento::ler('', ['codigo_imovel' => '123.456.789.012-3', 'denominacao' => 'Fazenda Exemplo', 'municipio_sede' => 'SONORA',
        'numero_ccir' => '12345678901', 'situacao_ccir' => 'CCIR Quitado', 'situacao_pagamento' => 'Quitado', 'valor_total' => 'R$212,20']);

    expect($d['codigo_imovel'])->toBe('123.456.789.012-3')
        ->and($d['dados_imovel_rural']['denominacao_imovel'])->toBe('Fazenda Exemplo')
        ->and($d['dados_controle']['numero_ccir'])->toBe('12345678901')
        ->and($d['taxa_servicos_cadastrais']['valor_total'])->toBe('212,20');
});

it('pede ao atendente o trio do imóvel e o titular com a natureza, e mapeia o CCIR como a vendida', function () {
    $fila = filaCcirFake(['status' => 'sucesso', 'texto' => textoCcirExemplo(), 'tela' => ['situacao_ccir' => 'CCIR Quitado'], 'arquivo' => 'rpa/ccir/ccir-x.pdf', 'rodadas' => 0]);
    $fonte = new SncrCcirDiretaFonte($fila);
    $alvo = ['documento' => '11222333000181', 'natureza_juridica' => '2054 - Sociedade Anônima Fechada', 'codigo_imovel' => '123.456.789.012-3', 'uf_sede' => 'ms', 'municipio_sede' => 'Sonora'];

    $r = (new IncraCcirProvider($fila))->consultar($fonte->slug(), $fonte->params($alvo));
    $bloco = $fonte->normalizar($r->raw, $r->status)['sncr_ccir_direta'];

    expect($fila->pedidos[0])->toBe(['codigo' => '123.456.789.012-3', 'uf' => 'MS', 'municipio' => 'Sonora', 'documento' => '11222333000181', 'natureza' => 'Sociedade Anônima Fechada'])
        ->and($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['numero_ccir'])->toBe('12345678901')
        ->and($bloco['dados']['denominacao_imovel'])->toBe('Fazenda Exemplo')
        ->and($bloco['dados']['area_total_ha'])->toBe('15.979,5893')
        ->and($bloco['dados']['registros'])->toHaveCount(3)
        ->and($bloco['dados']['cib_vinculado'])->toBe('12345678')
        ->and($bloco['dados']['situacao_ccir'])->toBe('CCIR Quitado')
        ->and($fonte->arquivoDoRpa($bloco))->toBe('rpa/ccir/ccir-x.pdf');
});

it('recusa do Incra e atendente parado não cobram; silêncio é retry', function (array $resposta, bool $vivo, string $status, ?bool $origem) {
    $fila = filaCcirFake($resposta, $vivo);
    $params = (new SncrCcirDiretaFonte($fila))->params(['documento' => '12345678909', 'codigo_imovel' => '1234567890123', 'uf_sede' => 'MS', 'municipio_sede' => 'Sonora']);

    $r = (new IncraCcirProvider($fila))->consultar('incra/ccir-emissao', $params);

    expect($r->status)->toBe($status)
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBe($origem);
})->with([
    'titular divergente' => [['status' => 'dados_divergentes', 'mensagem' => 'Dados informados divergentes com o cadastro.'], true, 'fatal', true],
    'imóvel inativo' => [['status' => 'imovel_inativo', 'mensagem' => 'Imóvel não está ativo.'], true, 'fatal', true],
    'atendente parado' => [['status' => 'indisponivel'], false, 'fatal', null],
    'travou' => [['status' => 'erro', 'mensagem' => 'a emissão travou'], true, 'retry', null],
]);

it('a fila grava o pedido no formato do atendente e devolve a resposta dele', function () {
    Storage::fake('local');
    Storage::disk('local')->put('rpa/ccir/status.json', json_encode(['ts' => now()->toIso8601String()]));
    $fila = new class extends CcirFila
    {
        protected function aguardar(): void
        {
            $disco = Storage::disk('local');
            foreach ($disco->files('rpa/ccir/pedidos') as $arquivo) {
                $pedido = json_decode($disco->get($arquivo), true);
                $disco->put("rpa/ccir/respostas/{$pedido['id']}.json", json_encode(['id' => $pedido['id'], 'status' => 'sucesso', 'tela' => ['uf' => $pedido['uf']], 'extra' => 'x']));
                $disco->delete($arquivo);
            }
        }
    };

    $r = $fila->emitir(['codigo' => '123.456.789.012-3', 'uf' => 'ms', 'municipio' => ' Sonora ', 'documento' => '123.456.789-09', 'natureza' => 'ignorada'], 5);

    expect($r)->toBe(['status' => 'sucesso', 'tela' => ['uf' => 'MS']])
        ->and($fila->pedidoPara('x', ['documento' => '12345678909', 'natureza' => 'X']))->not->toHaveKey('natureza');
});

it('portão: só troca a sncr_ccir liberada, com atendente vivo e entrada completa', function () {
    $direta = new SncrCcirDiretaFonte(filaCcirFake([]));
    $vendida = new SncrCcirFonte;
    app()->instance(FonteRegistry::class, new FonteRegistry([$vendida, $direta]));
    $alvo = ['documento' => '12345678909', 'codigo_imovel' => '1234567890123', 'uf_sede' => 'MS', 'municipio_sede' => 'Sonora'];

    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($vendida);

    config()->set('advocacia.fontes_publicas_liberadas', ['sncr_ccir_direta']);
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($direta)
        ->and(app(CaminhoDiretoResolver::class)->efetiva($vendida, ['documento' => '12345678909']))->toBe($vendida);

    $parada = new SncrCcirDiretaFonte(filaCcirFake([], vivo: false));
    app()->instance(FonteRegistry::class, new FonteRegistry([$vendida, $parada]));
    expect(app(CaminhoDiretoResolver::class)->efetiva($vendida, $alvo))->toBe($vendida);
});
