<?php

use App\Services\Consultas\Fontes\CndObraFonte;
use App\Services\Consultas\Providers\RfbCertidoesProvider;
use App\Services\Rpa\RpaClient;
use App\Support\Cno;
use Illuminate\Support\Facades\Cache;

/**
 * Certidão de Regularidade Fiscal de Obra (CNO) — a linha A52 do checklist de imóvel urbano.
 *
 * Sai da MESMA SPA da `cnd_federal_direta` (rota `#/home/cno`), então o que estes testes protegem
 * não é o robô — é o que a certidão de OBRA tem de diferente da certidão de PESSOA, e cada caso
 * aqui é uma armadilha real:
 *
 *   1. **O DV do CNO não é o mod-11 de CPF/CNPJ.** Escrever "o de sempre" reprovaria número que a
 *      Receita aceita, e o sintoma seria a fonte ficar INDISPONÍVEL sem explicação. O oráculo é o
 *      próprio bundle da origem (`validarObra`), conferido em 200 números.
 *   2. **A entrada é a OBRA, não o consulente.** Sem CNO a fonte não chama e não cobra.
 *   3. **A aferição é opcional para nós e obrigatória para a origem** — o padrão é `000`.
 *   4. **Recusa da origem nunca vira "a obra deve".** `NaoCadastrado` e `AfericaoCancelada` são
 *      recusa do identificador; sem PDF não há veredito.
 *   5. **O veredito é sobre a OBRA.** Ele não pode entrar na régua de regularidade do alvo — quem
 *      consulta pode ser o comprador, que não deve nada.
 */
beforeEach(function () {
    Cache::flush();
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_obra']);
    config()->set('consultas.fontes.cnd_obra', 1.00);
});

/**
 * CNO com DV válido, calculado pelo algoritmo da origem — nunca inventado à mão.
 *
 * Escrever um número "que parece CNO" no teste produziria um DV errado, e o teste passaria a medir
 * o caminho do erro achando que mede o do acerto.
 */
function cnoValido(string $onzeDigitos = '00000000012'): string
{
    $pesos = [7, 4, 1, 8, 5, 2, 1, 6, 3, 7, 4];
    $soma = 0;

    foreach ($pesos as $i => $peso) {
        $soma += ((int) $onzeDigitos[$i]) * $peso;
    }

    return $onzeDigitos.((10 - (intdiv($soma, 10) % 10 + $soma % 10) % 10) % 10);
}

/** Cliente de RPA que devolve resposta fixa e GUARDA o que recebeu — sem sair para a rede. */
function rpaObraFake(array $resposta): RpaClient
{
    return new class($resposta) extends RpaClient
    {
        public array $recebido = [];

        public function __construct(private array $resposta)
        {
            parent::__construct();
        }

        public function cndFederalEmitir(string $ni, string $tipo = 'PJ', ?string $nascimento = null, int $teto = 40, ?string $afericao = null): array
        {
            $this->recebido = compact('ni', 'tipo', 'nascimento', 'teto', 'afericao');

            return $this->resposta;
        }
    };
}

it('🔴 o DV do CNO é o da origem, não o mod-11 de CPF/CNPJ', function () {
    $valido = cnoValido();

    expect(Cno::valido($valido))->toBeTrue();

    // Trocar o DV por qualquer outro dígito reprova — é o que impede uma corrida de dezenas de
    // minutos contra o captcha da Receita para ouvir "não cadastrado" no fim.
    $outroDv = (string) (((int) $valido[11] + 1) % 10);
    expect(Cno::valido(substr($valido, 0, 11).$outroDv))->toBeFalse();
});

it('🔴 CNO só de zeros é recusado, mesmo passando no DV da origem', function () {
    // Ponto cego do algoritmo: soma zero → DV zero → `000000000000` passa na conta da Receita, que
    // só responde `NaoCadastrado` DEPOIS de a corrida de robô inteira ter acontecido. E o caminho
    // não é hipotético: `normalizar()` completa com zeros, então digitar um único `0` chega aqui.
    expect(Cno::valido('000000000000'))->toBeFalse()
        ->and(Cno::valido('0'))->toBeFalse();
});

it('completa com zeros à esquerda, como a tela da origem faz', function () {
    // Quem digita `123` no campo recebe `00.000.00000/03` de volta: o número é o mesmo, e uma
    // grafia só é o que permite comparar o contexto persistido na reconsulta.
    expect(Cno::normalizar('123'))->toBe('000000000123')
        ->and(Cno::normalizar('00.000.00000/12'))->toBe('000000000012')
        ->and(Cno::formatar('000000000012'))->toBe('00.000.00000/12');
});

it('🔴 sem CNO a fonte fica indisponível — não chama a origem e não cobra', function () {
    $fonte = new CndObraFonte(rpaObraFake([]));

    expect($fonte->aplicavelPara(['documento' => '60746948000112']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('CNO')
        // O motivo diz de onde o número NÃO sai: é a pergunta que o cliente faz primeiro.
        ->and($fonte->motivoIndisponivel([]))->toContain('matrícula');
});

it('🔴 CNO com DV errado não chega ao robô', function () {
    $fonte = new CndObraFonte(rpaObraFake([]));
    $errado = substr(cnoValido(), 0, 11).(string) (((int) cnoValido()[11] + 3) % 10);

    expect($fonte->aplicavelPara(['cno' => $errado]))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['cno' => $errado]))->toContain('dígito verificador');
});

it('manda OBRA e a aferição para a origem — e o padrão é 000', function () {
    $fonte = new CndObraFonte(rpaObraFake([]));
    $cno = cnoValido();

    $params = $fonte->params(['cno' => Cno::formatar($cno), 'documento' => '60746948000112']);

    // 🔴 O `ni` da chamada é o CNO, NUNCA o documento do consulente: é a obra que se consulta.
    expect($params['ni'])->toBe($cno)
        ->and($params['tipo'])->toBe('OBRA')
        ->and($params['afericao'])->toBe('000');

    expect($fonte->params(['cno' => $cno, 'afericao' => '7'])['afericao'])->toBe('007');
});

it('🔴 o provider recusa CNO inválido antes de gastar robô', function () {
    $rpa = rpaObraFake(['estado' => 'SUCESSO', 'pdf' => base64_encode('%PDF')]);
    $valido = cnoValido();
    $r = (new RfbCertidoesProvider($rpa))->consultar('receita-federal/certidoes', [
        'ni' => substr($valido, 0, 11).(string) (((int) $valido[11] + 5) % 10),
        'tipo' => 'OBRA',
    ]);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        // Nem chegou a chamar o contêiner: uma corrida custa dezenas de minutos.
        ->and($rpa->recebido)->toBe([]);
});

it('entrega a certidão da obra sem cobrar, e ecoa de QUAL obra ela é', function () {
    $cno = cnoValido();
    $rpa = rpaObraFake([
        'estado' => 'SUCESSO',
        'pdf' => base64_encode('%PDF-1.4 certidao de obra'),
        'via' => 'emissao',
        'nome' => 'OBRA DE EDIFICACAO',
        'certidao' => [
            'numeroControle' => 'A1B2.C3D4.E5F6.7890',
            'tipoCertidao' => 'Negativa',
            'dataValidade' => '2027-03-08',
        ],
    ]);

    $r = (new RfbCertidoesProvider($rpa))->consultar('receita-federal/certidoes', [
        'ni' => $cno,
        'tipo' => 'OBRA',
        'afericao' => '000',
    ]);

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        // 🔴 A origem NÃO repete o CNO na resposta. Sem o eco, o card não diria de qual obra fala —
        // e quem consultou três obras no mesmo lote não distinguiria os documentos.
        ->and($r->raw['cno'])->toBe($cno)
        ->and($r->raw['afericao'])->toBe('000');

    // A aferição chega ao robô, que a digita no segundo campo obrigatório da tela.
    expect($rpa->recebido['tipo'])->toBe('OBRA')
        ->and($rpa->recebido['afericao'])->toBe('000');

    $bloco = (new CndObraFonte)->normalizar($r->raw)['cnd_obra'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['cno'])->toBe(Cno::formatar($cno))
        ->and($bloco['via'])->toBe('emissao');
});

it('🔴 CNO não cadastrado é recusa do identificador — nunca "a obra deve"', function () {
    $r = (new RfbCertidoesProvider(rpaObraFake([
        'estado' => 'FALHA',
        'pdf' => null,
        'codigo' => 'NaoCadastrado',
        'mensagem' => 'CNO não localizado.',
    ])))->consultar('receita-federal/certidoes', ['ni' => cnoValido(), 'tipo' => 'OBRA']);

    // `erro_participante` e não `retry`: retentar devolve a mesma frase, e gastar outra corrida de
    // robô contra uma resposta que já chegou é queimar minutos do cliente por nada.
    expect($r->status)->toBe('erro_participante')
        ->and($r->billable)->toBeFalse();

    $bloco = (new CndObraFonte)->normalizar($r->raw, $r->status)['cnd_obra'];

    // O bloco EXISTE para o card dizer isso — sem ele a fonte sumiria da tela, que foi o defeito
    // do lote 564 na CND Federal.
    expect($bloco['status'])->toBe('INDISPONIVEL')
        ->and($bloco['status'])->not->toBe('Positiva');
});

it('🔴 aferição cancelada e situação impeditiva não acusam débito da obra', function () {
    $cancelada = (new RfbCertidoesProvider(rpaObraFake([
        'estado' => 'FALHA', 'pdf' => null, 'codigo' => 'AfericaoCancelada',
    ])))->consultar('receita-federal/certidoes', ['ni' => cnoValido(), 'tipo' => 'OBRA']);

    expect($cancelada->status)->toBe('erro_participante')->and($cancelada->billable)->toBeFalse();

    $impeditiva = (new RfbCertidoesProvider(rpaObraFake([
        'estado' => 'FALHA', 'pdf' => null, 'codigo' => 'SituacaoCadastralImpeditiva',
    ])))->consultar('receita-federal/certidoes', ['ni' => cnoValido(), 'tipo' => 'OBRA']);

    // Mesma família do `611`: a origem não emite, e o motivo é o cadastro — não a dívida.
    expect($impeditiva->status)->toBe('indeterminado')->and($impeditiva->billable)->toBeFalse();

    $bloco = (new CndObraFonte)->normalizar($impeditiva->raw, $impeditiva->status)['cnd_obra'];
    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('🔴 captcha recusado estorna e não vira veredito', function () {
    $r = (new RfbCertidoesProvider(rpaObraFake([
        'estado' => 'FALHA', 'pdf' => null, 'codigo' => '023', 'tentativas' => 6,
    ])))->consultar('receita-federal/certidoes', ['ni' => cnoValido(), 'tipo' => 'OBRA']);

    // `retry` é o status que ESTORNA (`ResultadoFonte::ehFalhaEstornavel`): trocar por
    // `indeterminado` para "ficar bonito na tela" faria o cliente pagar por uma consulta que não
    // entregou certidão.
    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse();

    $bloco = (new CndObraFonte)->normalizar($r->raw, $r->status)['cnd_obra'];
    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('🔴 sem documento não há veredito, mesmo em resposta de sucesso', function () {
    $bloco = (new CndObraFonte)->normalizar(['tipo' => 'Negativa'])['cnd_obra'];

    // O `tipo` sozinho não prova emissão: sem PDF e sem número de certidão, chamar de "Negativa"
    // afirmaria um documento que não existe.
    expect($bloco['status'])->toBe('INDETERMINADO');
});

it('🔴 a certidão da obra fica FORA da régua de regularidade do consulente', function () {
    // Quem consulta pode ser o comprador, que não deve nada — o veredito é da OBRA. Somar isso ao
    // `situacaoGeral` do alvo (que é o que `CERTIDOES_BADGE` alimenta) marcaria de irregular quem
    // apenas investigou uma construção com débito.
    $reflexao = new ReflectionClass(\App\Services\Consultas\ResultadoDetalhePresenter::class);
    $badge = $reflexao->getConstant('CERTIDOES_BADGE');

    expect($badge)->not->toContain('cnd_obra')
        // Mas ela APARECE no strip do resultado, senão a consulta paga ficaria invisível.
        ->and($reflexao->getConstant('SIGLAS'))->toHaveKey('cnd_obra')
        ->and($reflexao->getConstant('ORDEM'))->toContain('cnd_obra');
});

it('a fonte só se anuncia pronta com liberação de produto', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new CndObraFonte(rpaObraFake([])))->pronta())->toBeFalse();
});
