<?php

use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMgFonte;
use App\Services\Consultas\Providers\SefazMgCdtProvider;
use App\Services\Consultas\SefazMg\SefazMgSessao;
use Illuminate\Support\Facades\Http;

/**
 * CND estadual de MG pelo caminho DIRETO (CDT da SEFAZ-MG, certificado A1 por mTLS).
 * Contrato medido em 2026-08-28 — cada caso aqui é uma armadilha da origem, não hipótese:
 *
 *   1. uma chamada entrega veredito, dados e o PDF em base64, tudo junto;
 *   2. `403 Erro de permissão` é a certidão restrita ao contribuinte (regra de sigilo da SEFAZ-MG);
 *   3. `inscricaoEstadual` vem `"-"` até para a CEMIG: publicar o travessão seria pior que nada;
 *   4. o veredito sai de `situacao`, NUNCA de `debitos` estar vazio;
 *   5. o token dura 5 min e pode vencer no meio de um lote: `401` relogа uma vez, não estorna;
 *   6. só MG — em qualquer outra UF a fonte se cala e o produto segue pelo provedor.
 */
beforeEach(function () {
    config()->set('consultas.providers.sefaz_mg.base_url', 'https://cdt.test');
    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_mg']);
    config()->set('consultas.certificado_a1.caminho', 'certificados/sistema/teste.pfx');
    config()->set('consultas.fontes.cnd_estadual_direta_mg', 1.00);
});

/** Sessão que já vem autenticada — o login tem teste próprio em `SefazMgSessaoTest`. */
function sessaoSefazMgFake(?string ...$tokens): SefazMgSessao
{
    return new class($tokens ?: [null]) extends SefazMgSessao
    {
        public array $pedidos = [];

        public function __construct(private array $tokens) {}

        public function token(bool $forcarNovo = false): ?string
        {
            $this->pedidos[] = $forcarNovo;

            return array_shift($this->tokens) ?? null;
        }

        public function temCertificado(): bool
        {
            return true;
        }
    };
}

/** A resposta do CDT como a origem entrega: tudo num corpo só, PDF incluso. */
function corpoCdt(string $situacao = 'Negativa', array $extra = []): array
{
    return array_merge([
        'codigoAutenticidade' => 'F954F411DAAF5CEF2BD4C72A4921DF3D',
        'dataEmissao' => '28/08/2026',
        'dataValidade' => '26/11/2026',
        'situacao' => $situacao,
        'identificacao' => '17155730000164',
        'inscricaoEstadual' => '-',
        'tipoIdentificacao' => 'CNPJ',
        'nomeIdentificacao' => 'COMPANHIA ENERGETICA DE MINAS GERAIS-CEMIG',
        'debitos' => [],
        'certidao' => [
            'nomeArquivo' => 'cdt_17155730000164_28_08_2026.pdf',
            'tipoArquivo' => 'application/pdf',
            'conteudo' => base64_encode('%PDF-1.4 conteudo'),
        ],
    ], $extra);
}

it('emite a certidão e traz o PDF na mesma resposta', function () {
    Http::fake(['cdt.test/api/consultar/cnpj/17155730000164' => Http::response(corpoCdt())]);

    $resposta = (new SefazMgCdtProvider(sessaoSefazMgFake('TOK')))
        ->consultar('sefaz-mg/cdt', ['documento' => '17155730000164', 'tipo' => 'cnpj']);

    expect($resposta->status)->toBe('sucesso')
        // Origem gratuita: `billable` e `price` são declaração, não omissão — é o que faz a
        // detecção de saúde ler esta fonte sem inventar cobrança.
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['situacao'])->toBe('Negativa')
        ->and($resposta->raw['certidao_pdf_base64'])->toBe(base64_encode('%PDF-1.4 conteudo'))
        ->and($resposta->raw['certidao_pdf_sha256'])->toBe(hash('sha256', '%PDF-1.4 conteudo'));

    $bloco = (new CndEstadualDiretaMgFonte)->normalizar($resposta->raw)['cnd_estadual_direta_mg'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['uf'])->toBe('MG')
        ->and($bloco['data_validade'])->toBe('26/11/2026')
        ->and($bloco['certidao_codigo'])->toBe('F954F411DAAF5CEF2BD4C72A4921DF3D')
        ->and($bloco['contribuinte'])->toBe('COMPANHIA ENERGETICA DE MINAS GERAIS-CEMIG')
        // O PDF vai para o job arquivar e sai do bloco antes do banco.
        ->and($bloco['comprovante_bytes_base64'])->toBe(base64_encode('%PDF-1.4 conteudo'))
        // ⚠️ `"-"` não é inscrição estadual. Medido: a CEMIG volta assim.
        ->and($bloco)->not->toHaveKey('inscricao_estadual');
});

it('traduz positiva com efeito de negativa para o vocabulário da casa', function () {
    $bloco = (new CndEstadualDiretaMgFonte)
        ->normalizar(['situacao' => 'Positiva com Efeito de Negativa'])['cnd_estadual_direta_mg'];

    expect($bloco['status'])->toBe('Positiva com efeito de negativa')
        ->and($bloco['mensagem'])->toContain('exigibilidade suspensa');
});

it('situação desconhecida vira INDETERMINADO, com o documento ainda anexado', function () {
    // 🔴 Nunca "Negativa" por descarte. Só `Positiva` e `Negativa` foram MEDIDAS; qualquer outra
    // palavra que a SEFAZ passe a usar tem de sair como indeterminada, não como regularidade.
    $bloco = (new CndEstadualDiretaMgFonte)->normalizar([
        'situacao' => 'Suspensa por decisão judicial',
        'certidao_pdf_base64' => 'QQ==',
    ])['cnd_estadual_direta_mg'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['mensagem'])->toContain('não foi reconhecida')
        ->and($bloco['comprovante_bytes_base64'])->toBe('QQ==');
});

it('não confunde relação de débitos ausente com relação vazia', function () {
    Http::fake(['cdt.test/api/consultar/cnpj/*' => Http::response(
        collect(corpoCdt())->except('debitos')->all()
    )]);

    $resposta = (new SefazMgCdtProvider(sessaoSefazMgFake('TOK')))
        ->consultar('sefaz-mg/cdt', ['documento' => '17155730000164', 'tipo' => 'cnpj']);

    // Chave ausente vira `null`, não `[]`: `[]` afirmaria que a origem disse "não há débito".
    expect($resposta->raw['debitos'])->toBeNull()
        ->and((new CndEstadualDiretaMgFonte)->normalizar($resposta->raw)['cnd_estadual_direta_mg'])
        ->not->toHaveKey('debitos');
});

it('403 de permissão é certidão restrita ao contribuinte, não falha', function () {
    Http::fake(['cdt.test/api/consultar/cnpj/*' => Http::response(['message' => 'Erro de permissão'], 403)]);

    $resposta = (new SefazMgCdtProvider(sessaoSefazMgFake('TOK')))
        ->consultar('sefaz-mg/cdt', ['documento' => '04648053000417', 'tipo' => 'cnpj']);

    // Regra publicada pela SEFAZ-MG: terceiro emite sem login a Negativa e a Positiva com efeito
    // de negativa; a Positiva só sai para o próprio contribuinte (sigilo fiscal). O 403 é essa
    // recusa — resposta do órgão sobre o alvo, não falha nossa. Mas não vira "Positiva": quem
    // afirma o débito é o documento, que só o contribuinte obtém.
    $bloco = (new CndEstadualDiretaMgFonte)->normalizar($resposta->raw)['cnd_estadual_direta_mg'];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe(\App\Support\CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)
        ->and($bloco['mensagem'])->toContain('próprio contribuinte')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')
        ->and($bloco)->not->toHaveKey('data_validade');
});

it('400 de validação também estorna, em vez de acusar o alvo', function () {
    Http::fake(['cdt.test/api/consultar/cnpj/*' => Http::response(['message' => 'Erro de validação'], 400)]);

    expect((new SefazMgCdtProvider(sessaoSefazMgFake('TOK')))
        ->consultar('sefaz-mg/cdt', ['documento' => '17155730000164', 'tipo' => 'cnpj'])->status)
        ->toBe('fatal');
});

it('resposta irreconhecível é retry, nunca nada consta', function () {
    Http::fake(['cdt.test/api/consultar/cnpj/*' => Http::response('<html>manutenção</html>', 200)]);

    expect((new SefazMgCdtProvider(sessaoSefazMgFake('TOK')))
        ->consultar('sefaz-mg/cdt', ['documento' => '17155730000164', 'tipo' => 'cnpj'])->status)
        ->toBe('retry');
});

it('token vencido no meio do lote reloga uma vez e entrega', function () {
    $chamadas = 0;
    Http::fake(['cdt.test/api/consultar/cnpj/*' => function () use (&$chamadas) {
        $chamadas++;

        return $chamadas === 1
            ? Http::response(['message' => 'Unauthorized'], 401)
            : Http::response(corpoCdt());
    }]);

    $sessao = sessaoSefazMgFake('TOK-VELHO', 'TOK-NOVO');
    $resposta = (new SefazMgCdtProvider($sessao))
        ->consultar('sefaz-mg/cdt', ['documento' => '17155730000164', 'tipo' => 'cnpj']);

    // O segundo pedido de token vem com `forcarNovo` — sem isso o cache devolveria o token morto
    // e a segunda tentativa falharia igual.
    expect($resposta->status)->toBe('sucesso')
        ->and($sessao->pedidos)->toBe([false, true]);
});

it('sem sessão a fonte não chama a origem e a falha é estornável', function () {
    Http::fake();

    $resposta = (new SefazMgCdtProvider(sessaoSefazMgFake(null)))
        ->consultar('sefaz-mg/cdt', ['documento' => '17155730000164', 'tipo' => 'cnpj']);

    expect($resposta->status)->toBe('retry')
        ->and(Http::recorded())->toHaveCount(0);
});

it('só roda em Minas e escolhe a porta pelo tamanho do documento', function () {
    $fonte = new CndEstadualDiretaMgFonte;

    expect($fonte->aplicavelPara(['documento' => '17155730000164', 'uf' => 'MG']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '17155730000164', 'uf' => 'SP']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '', 'uf' => 'MG']))->toBeFalse()
        ->and($fonte->motivoIndisponivel(['documento' => '17155730000164', 'uf' => 'SP']))
        ->toContain('apenas Minas Gerais')
        ->and($fonte->params(['documento' => '12345678909'])['tipo'])->toBe('cpf')
        ->and($fonte->params(['documento' => '17155730000164'])['tipo'])->toBe('cnpj')
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

it('fica fora do ar sem liberação de produto ou sem certificado', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new CndEstadualDiretaMgFonte(sessaoSefazMgFake('TOK')))->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['cnd_estadual_direta_mg']);
    expect((new CndEstadualDiretaMgFonte(sessaoSefazMgFake('TOK')))->pronta())->toBeTrue();

    // 🔴 Liberada mas SEM certificado continua fora: trocar a `cnd_estadual` do provedor por um
    // caminho que não tem como autenticar substituiria uma falha que explica por uma que não.
    config()->set('consultas.certificado_a1.caminho', '');
    expect((new CndEstadualDiretaMgFonte)->pronta())->toBeFalse();
});

it('entrega documento com prazo, o que a faz virar linha em certidoes', function () {
    $fonte = new CndEstadualDiretaMgFonte;

    expect($fonte->documentoComVigencia())->toBeTrue()
        ->and($fonte->blocoCertidao(['status' => 'Negativa']))->toBe(['status' => 'Negativa'])
        ->and($fonte)->toBeInstanceOf(App\Services\Consultas\Contracts\FonteDocumentoVigente::class);
});

it('é caminho de execução da cnd_estadual, não um produto à parte', function () {
    // A vitrine vende "CND Estadual". Se esta chave aparecesse lá, seriam dois cards com o mesmo
    // nome — o defeito que a `cnd_municipal_direta` teve até 2026-08-27.
    $vitrine = collect(config('advocacia.catalogo_grupos', []))
        ->flatMap(fn ($grupo) => $grupo['fontes'] ?? []);

    expect($vitrine)->not->toContain('cnd_estadual_direta_mg')
        ->and(config('consultas.rotulos_fontes.cnd_estadual_direta_mg'))
        ->toBe(config('consultas.rotulos_fontes.cnd_estadual'));
});
