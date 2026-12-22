<?php

use App\Services\Consultas\Rfb\CertidaoPdf;
use App\Services\Consultas\Rfb\CertidoesFila;
use Illuminate\Support\Facades\Storage;

/**
 * Lado Laravel da fila das certidões da Receita, atendida pelo `docker/rpa/ferramentas/cib-atendente.mjs`
 * (módulo `rfb-certidoes.mjs`) no Chrome do CIB. Pedido leva CPF e nascimento; resposta leva o PDF: os dois
 * saem do disco compartilhado assim que deixam de servir.
 */
beforeEach(fn () => Storage::fake('local'));

$batimentoCert = fn (?\Illuminate\Support\Carbon $ts = null) => Storage::disk('local')
    ->put('rpa/rfb-certidoes/status.json', json_encode(['ts' => ($ts ?? now())->toIso8601String(), 'sessao' => 'ATIVA']));

it('sem batimento recente não grava pedido e devolve ATENDENTE_PARADO', function () use ($batimentoCert) {
    expect(app(CertidoesFila::class)->emitir('63112970000107', 'PJ', esperaSegundos: 1)['codigo'])->toBe('ATENDENTE_PARADO');

    $batimentoCert(now()->subMinutes(3));
    expect(app(CertidoesFila::class)->atendenteVivo())->toBeFalse()
        ->and(app(CertidoesFila::class)->emitir('63112970000107', 'PJ', esperaSegundos: 1)['codigo'])->toBe('ATENDENTE_PARADO')
        ->and(Storage::disk('local')->files('rpa/rfb-certidoes/pedidos'))->toBe([]);
});

it('ao desistir apaga o pedido, para o atendente não emitir para ninguém', function () use ($batimentoCert) {
    $batimentoCert();

    $r = app(CertidoesFila::class)->emitir('63112970000107', 'PJ', esperaSegundos: 1);

    expect($r['estado'])->toBe('FALHA')
        ->and($r['codigo'])->toBe('SEM_RESPOSTA_ATENDENTE')
        ->and(Storage::disk('local')->files('rpa/rfb-certidoes/pedidos'))->toBe([]);
});

it('grava o pedido no formato do atendente, lê a resposta e a apaga (ela leva o PDF)', function () use ($batimentoCert) {
    $batimentoCert();
    $vistos = new ArrayObject;
    app()->instance(CertidoesFila::class, new class($vistos) extends CertidoesFila
    {
        public function __construct(private ArrayObject $vistos) {}

        protected function aguardar(): void
        {
            $disco = Storage::disk('local');
            foreach ($disco->files('rpa/rfb-certidoes/pedidos') as $arquivo) {
                $pedido = json_decode((string) $disco->get($arquivo), true);
                $this->vistos[] = $pedido;
                $disco->delete($arquivo);
                $disco->put('rpa/rfb-certidoes/respostas/'.$pedido['id'].'.json', json_encode([
                    'id' => $pedido['id'], 'estado' => 'SUCESSO', 'pdf' => base64_encode('%PDF-1.4'), 'via' => 'segunda-via',
                    'certidao' => ['tipoCertidao' => 'Negativa'], 'tentativas' => 1, 'consultado_em' => now()->toIso8601String(), 'extra' => 'x',
                ]));
            }
        }
    });

    $r = app(CertidoesFila::class)->emitir('111.444.777-35', 'PF', '1990-02-28', '000', 5);

    expect($r['estado'])->toBe('SUCESSO')
        ->and($r['via'])->toBe('segunda-via')
        ->and($r)->not->toHaveKeys(['extra', 'consultado_em', 'id'])
        ->and($vistos[0])->toMatchArray(['tipo' => 'PF', 'ni' => '11144477735', 'nascimento' => '1990-02-28'])
        ->and($vistos[0])->not->toHaveKey('afericao')
        ->and(Storage::disk('local')->files('rpa/rfb-certidoes/respostas'))->toBe([]);
});

it('pedido só leva o que o tipo usa: nascimento é de PF, aferição é de obra', function () {
    $fila = new CertidoesFila;

    expect($fila->pedidoPara('id-1', '63.112.970/0001-07', 'PJ', '1990-02-28', '001'))->not->toHaveKeys(['nascimento', 'afericao'])
        ->and($fila->pedidoPara('id-1', '900012345678', 'OBRA', null, '007'))->toMatchArray(['tipo' => 'OBRA', 'afericao' => '007']);

    // O atendente recusa outro formato como pedido malformado (fatal): a fila converte antes.
    expect($fila->pedidoPara('id-1', '11144477735', 'PF', '28/02/1990', null)['nascimento'])->toBe('1990-02-28')
        ->and($fila->pedidoPara('id-1', '11144477735', 'PF', '1990-02-28 00:00:00', null)['nascimento'])->toBe('1990-02-28');
});

it('lê tipo, código de controle e validade do texto do PDF oficial', function () {
    $negativa = "CERTIDÃO NEGATIVA DE DÉBITOS RELATIVOS AOS TRIBUTOS FEDERAIS E À DÍVIDA\n  ATIVA DA UNIÃO\n"
        ."Emitida às 18:34:08 do dia 01/09/2026 <hora e data de Brasília>.\nVálida até 28/02/2027.\n"
        .'Código de controle da certidão: BD31.E220.FC38.D92C';

    expect(CertidaoPdf::ler($negativa))->toBe(['tipo' => 'Negativa', 'codigo' => 'BD31.E220.FC38.D92C', 'validade' => '2027-02-28'])
        ->and(CertidaoPdf::ler("CERTIDÃO POSITIVA COM EFEITOS DE NEGATIVA DE DÉBITOS\nRELATIVOS")['tipo'])->toBe('Positiva com efeitos de negativa')
        ->and(CertidaoPdf::ler('CERTIDÃO POSITIVA DE DÉBITOS RELATIVOS')['tipo'])->toBe('Positiva')
        ->and(CertidaoPdf::ler('texto qualquer'))->toBe(['tipo' => null, 'codigo' => null, 'validade' => null]);
});
