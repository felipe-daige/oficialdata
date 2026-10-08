<?php

use App\Services\Consultas\Providers\RfbCertidoesProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Cache;

/**
 * O provider que fala com o contêiner de RPA para emitir a CND Federal direto na Receita.
 *
 * 🔴 **Estes testes protegem três invariantes de dinheiro e reputação**, na ordem em que doem:
 *
 *  1. **Nunca cobra.** A origem é gratuita e não há provedor no meio — `price` é `0.0` e `billable`
 *     é `false` até no sucesso. É a única fonte assim, e um `true` aqui passaria despercebido na
 *     revisão e cobraria o cliente por algo que nos custou zero.
 *  2. **Porta fechada nunca vira veredito.** `023` (captcha) e `105` (cadência) significam "não
 *     entrei", não "o contribuinte deve" — `retry`, sem cobrança.
 *  3. **`SemDireitoCertidao` é indeterminado, não irregular.** É o `611`: a origem diz que os dados
 *     DELA são insuficientes. Medido num CNPJ com certidão válida publicada que ainda assim teve a
 *     emissão recusada.
 *
 * Contrato medido: docs/provedores/receita-federal/cnd-federal.md
 */
/** Cliente de RPA que devolve uma resposta fixa, sem sair para a rede. */
function rpaCndFederalFake(array $resposta): RpaClient
{
    return new class($resposta) extends RpaClient
    {
        public function __construct(private array $resposta)
        {
            parent::__construct();
        }

        public function cndFederalEmitir(string $ni, string $tipo = 'PJ', ?string $nascimento = null, int $teto = 40, ?string $afericao = null): array
        {
            return $this->resposta;
        }
    };
}

it('🔴 entrega a certidão sem cobrar — a origem é gratuita', function () {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([
        'estado' => 'SUCESSO',
        'pdf' => base64_encode('%PDF-1.4 certidao'),
        'via' => 'segunda-via',
        'nome' => 'BANCO BRADESCO S.A.',
        'tentativas' => 2,
        'certidao' => [
            'numeroControle' => '4F0D.A9DB.780F.B317',
            'tipoCertidao' => 'Negativa',
            'dataEmissao' => '2026-07-20T12:14:27',
            'dataValidade' => '2027-01-16',
            'situacao' => 'Válida',
        ],
    ]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112', 'tipo' => 'PJ']);

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->raw['tipo'])->toBe('Negativa')
        ->and($r->raw['certidao_codigo'])->toBe('4F0D.A9DB.780F.B317')
        ->and($r->raw['data_validade'])->toBe('2027-01-16')
        ->and($r->raw['via'])->toBe('segunda-via');
});

it('🔴 repassa "Positiva com efeitos de negativa" como a origem declarou', function () {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([
        'estado' => 'SUCESSO',
        'pdf' => base64_encode('%PDF-1.4 certidao'),
        'certidao' => ['tipoCertidao' => 'Positiva com efeitos de negativa'],
    ]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '33000167000101']);

    expect($r->raw['tipo'])->toBe('Positiva com efeitos de negativa');
});

it('🔴 SemDireitoCertidao é indeterminado — jamais irregular, jamais cobrança', function () {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([
        'estado' => 'FALHA',
        'pdf' => null,
        'codigo' => 'SemDireitoCertidao',
        'mensagem' => 'As informações disponíveis na Receita Federal e na PGFN são insuficientes para emitir a certidão pela Internet.',
    ]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '33000167000101']);

    expect($r->status)->toBe('indeterminado')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->raw['mensagem'])->toContain('insuficientes');
});

it('🔴 captcha recusado e limite de cadência viram retry, sem cobrar', function (string $codigo) {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([
        'estado' => 'FALHA',
        'pdf' => null,
        'codigo' => $codigo,
        'tentativas' => 40,
    ]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0);
})->with(['023', '105', '022', '024']);

/**
 * Layout mudou ou o contrato da API quebrou: precisa de mão humana, então `fatal` (que estorna e
 * alerta) em vez de `retry`, que só ficaria repetindo contra uma parede.
 */
it('layout quebrado é fatal, não retry', function (string $codigo) {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([
        'estado' => 'FALHA', 'pdf' => null, 'codigo' => $codigo, 'mensagem' => 'seletor sumiu',
    ]));

    expect($provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112'])->status)->toBe('fatal');
})->with(['SELETOR_AUSENTE', 'FORMA_INESPERADA', '032']);

it('barra CPF sem data de nascimento antes de queimar o teto de tentativas', function () {
    // O fake explodiria se fosse chamado: a barreira tem de acontecer ANTES de falar com o robô.
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '08403652178', 'tipo' => 'PF']);

    expect($r->status)->toBe('fatal')
        ->and($r->raw['_faltando'])->toBe('data_nascimento')
        ->and($r->billable)->toBeFalse();
});

it('documento malformado não chega a sair para a rede', function () {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '123']);

    expect($r->status)->toBe('fatal')
        ->and($r->raw['_faltando'])->toBe('documento')
        ->and($r->price)->toBe(0.0);
});

/**
 * 🔴 Robô que não entrega devolve `retry` — e `retry` é o status que ESTORNA.
 *
 * `ResultadoFonte::ehFalhaEstornavel()` lista `fatal` e `retry`, **não** `indeterminado`. Trocar o
 * status por `indeterminado` para o card ficar bonito faria o cliente PAGAR por uma consulta sem
 * certidão. A visibilidade vem do BLOCO que `CndFederalDiretaFonte::normalizar()` produz em
 * `retry` — status resolve estorno, bloco resolve tela.
 */
it('🔴 sem fallback, o robô que não entrega devolve retry estornável e sem cobrança', function (string $codigo) {
    $provider = new RfbCertidoesProvider(rpaCndFederalFake([
        'estado' => 'FALHA', 'pdf' => null, 'codigo' => $codigo, 'tentativas' => 3,
    ]));

    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112']);

    expect($r->status)->toBe('retry')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        // A mensagem chega ao bloco e vira o texto do card.
        ->and($r->raw['mensagem'])->toContain('Nada foi cobrado');
})->with(['023', '105', 'RPA_INALCANCAVEL', 'DESCONHECIDO', '020']);

/**
 * 🔴 O robô roda UMA VEZ por alvo, por janela.
 *
 * O motor retenta fonte com `retry` e o worker roda com `--tries=3`. Sem o cooldown, cada volta
 * queima o teto do robô (~9 min) — foi o que prendeu o lote 555 em ciclos, com o cliente esperando.
 */
it('🔴 alvo que já falhou encerra na hora, sem chamar o robô de novo', function () {
    Cache::flush();

    $chamadas = 0;
    $rpa = new class($chamadas) extends RpaClient
    {
        public function __construct(public int &$chamadas)
        {
            parent::__construct();
        }

        public function cndFederalEmitir(string $ni, string $tipo = 'PJ', ?string $nascimento = null, int $teto = 40, ?string $afericao = null): array
        {
            $this->chamadas++;

            return ['estado' => 'FALHA', 'pdf' => null, 'codigo' => '023'];
        }
    };

    $provider = new RfbCertidoesProvider($rpa);

    $provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112']);
    $provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112']);
    $r = $provider->consultar('receita-federal/certidoes', ['ni' => '60746948000112']);

    expect($rpa->chamadas)->toBe(1)
        ->and($r->status)->toBe('retry')
        ->and($r->raw['_codigo'])->toBe('COOLDOWN');
});
