<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Providers\TjbaCertidoesProvider;
use App\Support\DataBr;
use App\Support\Documento;

/**
 * Certidões de distribuição do TJBA pelo Portal de Certidões — produto próprio, sem revenda.
 *
 * Medido em 2026-09-17 (ficha: `docs/verticais/advocacia/certidoes-distribuicao-tjba.md`). O
 * contrato, os desfechos e o porquê de não haver captcha nem custas estão no docblock do
 * `TjbaCertidoesProvider` — leia-o antes de mexer em `params()`.
 *
 * 🟢 **ESTADUAL, e isso foi medido, não suposto.** A spec nacional classificava a BA como praça
 * **por comarca**; o portal novo não tem campo de comarca em nenhum dos quatro formulários, e a
 * positiva devolve processos de comarcas diferentes num documento só (a da COELBA trouxe Porto
 * Seguro). `api/comarca/` existe e lista 261 comarcas, mas é a lista do console INTERNO, atrás de
 * autenticação — não entra no pedido público. Uma fonte cobre a Bahia inteira.
 *
 * 🟢 **Cobre os DOIS polos.** `tipoParticipacao` aceita passiva, ativa e **ambas**, e o produto
 * pede `ambas`. É mais do que o TJDFT entrega (só polo passivo, declarado com peso 4). ⚠️ Quando a
 * origem estoura em `Ambas` e responde em `Passiva`, o resultado **declara** o recorte — ver
 * `mensagem()`.
 *
 * 🔴 **`situacao` é o veredito, e tem campo próprio.** `0` = negativa, `1` = positiva. Não se
 * deduz veredito de lista vazia: as relações vêm `null` quando o acervo não se aplica ao modelo
 * pedido, e ler `null` como "nada consta" é o falso negativo de [[project-falso-nada-consta-lista]].
 * A trava do outro lado também vale: `situacao=1` sem nenhum processo listado vira INDETERMINADO,
 * porque acusar alguém sem poder mostrar o quê é pior que não responder
 * ([[feedback-flag-nada-consta-mente]]).
 *
 * 🔴 **A origem imprime o nome que recebe, sem conferir.** Por isso `aplicavelPara()` exige
 * `razao_social` no cadastro do alvo, e o alvo sem ela fica INDISPONÍVEL — declarado em
 * `foraDeCobertura()`, que o comprador lê ANTES do débito.
 *
 * ⚠️ **PF existe na origem e NÃO foi exercida.** O portal atende pessoa física, com modelos
 * próprios (inventário, interdição/curatela, insolvência). `aceitaPessoa()` devolver só PJ é
 * recorte NOSSO, não da origem.
 */
abstract class TjbaDistribuicaoFonteBase implements Fonte, FonteCoberturaAlvo, FonteDocumentoVigente
{
    /** O documento declara 30 dias a partir da emissão (`texto7` do template da origem). */
    private const VALIDADE_DIAS = 30;

    /** `modeloCertidao` da API — `1` cível, `2` criminal, `4` falência/recuperação/concordata. */
    abstract protected function modelo(): string;

    /**
     * Qual acervo do portal — `primeiro_grau`, `segundo_grau` ou `juizado`.
     *
     * São TRÊS endpoints distintos, não dois graus: os Juizados Especiais têm porta própria
     * (`api/pessoaJuridicaJuizado/`) e acervo próprio. Medido em 2026-09-17: a COELBA tem 15.423
     * processos no 1º grau cível e 5.310 no juizado cível, no mesmo polo — são documentos
     * diferentes, do mesmo tribunal.
     */
    abstract protected function instancia(): string;

    /** Como o card fala do que esta certidão pesquisa, em português. */
    abstract protected function objeto(): string;

    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'tjba_certidoes';
    }

    public function slug(): string
    {
        return 'tjba-certidoes/emitir';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function pronta(): bool
    {
        return (string) config('consultas.providers.tjba_certidoes.url', '') !== ''
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function aplicavelPara(array $alvo): bool
    {
        return ! $this->ehPf($alvo)
            && $this->documento($alvo) !== ''
            && $this->razaoSocial($alvo) !== ''
            && $this->endereco($alvo) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->ehPf($alvo)) {
            return 'A certidão do TJBA ainda não foi provada para pessoa física — o tribunal atende CPF, '
                .'com modelos próprios, mas o fluxo não foi exercido aqui.';
        }

        if ($this->documento($alvo) === '') {
            return 'O TJBA identifica o consultado pelo CNPJ — indisponível neste alvo.';
        }

        return 'O TJBA imprime a razão social e o endereço exatamente como os recebe, sem conferir na '
            .'Receita. Sem esses dados no cadastro do alvo, a certidão sairia identificando outra pessoa — '
            .'por isso ela não é oferecida aqui. Complete o cadastro e a fonte volta.';
    }

    public function foraDeCobertura(array $alvo): ?string
    {
        return $this->aplicavelPara($alvo) ? null : $this->motivoIndisponivel($alvo);
    }

    public function params(array $alvo): array
    {
        return [
            'instancia' => $this->instancia(),
            'modelo' => $this->modelo(),
            // Os dois polos: é o que diferencia esta praça do DF. A degradação para só-passivo
            // acontece no provider, quando a origem estoura, e o resultado a declara.
            // ⚠️ O 2º grau NÃO tem o parâmetro; mandá-lo lá é inofensivo, mas o provider o descarta.
            'tipo_participacao' => '3',
            'documento' => $this->documento($alvo),
            'razao_social' => $this->razaoSocial($alvo),
            'endereco' => $this->endereco($alvo),
        ];
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status === 'nao_aplicavel') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $raw['_motivo'] ?? 'Certidão não solicitada ao TJBA.',
            ]);
        }

        if ($status !== 'sucesso') {
            return $this->bloco([
                'status' => 'INDISPONIVEL',
                'status_consulta' => 'INDISPONIVEL',
                'mensagem' => $this->recusa($raw),
            ]);
        }

        $dados = (array) ($raw['data'][0] ?? []);
        $divergencia = $this->divergencia($dados);

        if ($divergencia !== null) {
            return $this->bloco([
                'status' => 'INDETERMINADO',
                'status_consulta' => 'INDETERMINADO',
                'mensagem' => $divergencia,
            ]);
        }

        $situacao = (string) ($dados['situacao'] ?? '');
        $processos = (array) ($dados['processos'] ?? []);
        $emissao = trim((string) ($dados['emissao_data'] ?? ''));

        return $this->bloco([
            'status' => $situacao === TjbaCertidoesProvider::POSITIVA ? 'Positiva' : 'Negativa',
            'nada_consta' => $situacao === TjbaCertidoesProvider::NEGATIVA,
            'certidao_codigo' => $dados['certidao_numero'] ?? null,
            'certidao_url_verificacao' => $dados['verificacao_url'] ?? null,
            'emissao_data' => $emissao !== '' ? $emissao : null,
            'data_validade' => $this->validade($emissao),
            'quantidade_processos' => count($processos),
            'processos' => $processos,
            'comprovante' => null,
            'mensagem' => $this->mensagem($situacao, $dados, count($processos)),
        ]);
    }

    public function documentoComVigencia(): bool
    {
        return true;
    }

    public function blocoCertidao(array $bloco): array
    {
        return $bloco;
    }

    /** O que o card diz, por veredito. */
    private function mensagem(string $situacao, array $dados, int $quantos): string
    {
        $detalha = $quantos > 0
            ? " Em {$quantos} processo".($quantos > 1 ? 's' : '').', listados com classe, assunto, comarca e vara.'
            // 🔴 O 2º grau diz que consta e NÃO diz o quê — ver `divergencia()`. Sem esta frase o
            // cliente procura uma relação que a origem não publica e conclui que a tela falhou.
            : ' ⚠️ A origem não publica a relação de processos nesta certidão: ela afirma que consta, '
                .'sem detalhar o quê. O documento no portal do tribunal traz o mesmo teor.';

        $texto = $situacao === TjbaCertidoesProvider::POSITIVA
            ? 'O TJBA certificou que CONSTAR possíveis ações de '.$this->objeto().' em nome da parte.'.$detalha
            : 'O TJBA certificou NADA CONSTAR de distribuição de '.$this->objeto().' em nome da parte, '
                .'em toda a Bahia.';

        // 🔴 A degradação de polo muda o que o documento RESPONDE, então ela é dita no card — e
        // não só na ressalva. Sem isto, "nada consta" sobre metade da pergunta parece resposta
        // inteira.
        if (($dados['polo_degradado'] ?? false) === true) {
            $texto .= ' ⚠️ A pesquisa nos dois polos não concluiu no tempo da origem e foi refeita apenas '
                .'no POLO PASSIVO: este documento responde se a parte é ré, não se ela é autora.';
        }

        return $texto;
    }

    /** Emissão + os 30 dias que o documento declara; null quando a origem não datou. */
    private function validade(string $emissao): ?string
    {
        $data = DataBr::parse($emissao);

        return $data?->addDays(self::VALIDADE_DIAS)->format('d/m/Y');
    }

    /** O que desautoriza ler a resposta como veredito deste produto, ou null quando confere. */
    private function divergencia(array $dados): ?string
    {
        $naCertidao = Documento::normalizar((string) ($dados['documento_certidao'] ?? ''));
        $consultado = Documento::normalizar((string) ($dados['documento_consultado'] ?? ''));

        if ($naCertidao !== '' && $consultado !== '' && $naCertidao !== $consultado) {
            return 'O TJBA devolveu uma certidão em nome de outro documento. Ela não é apresentada como '
                .'resultado, e nada foi cobrado.';
        }

        // Positiva que não mostra o que consta não acusa ninguém: o campo pode estar certo e a
        // relação ter vindo vazia, e nesse caso a resposta honesta é "não sei".
        //
        // 🔴 **Menos no 2º grau, onde a ausência de relação é o CONTRATO, não defeito.** Medido em
        // 2026-09-17: aquele endpoint devolve `processoList` nulo no POST e `[]` na recuperação,
        // mesmo com `situacao = 1`. Aplicar a trava ali transformava TODA positiva de 2º grau em
        // INDETERMINADO — foi o que o primeiro smoke ponta a ponta pegou, numa positiva real. A
        // regra de um acervo não vale no outro; o que a positiva de 2º grau não traz é declarado
        // em `mensagem()`, para o cliente não procurar uma lista que não existe.
        if ($this->instancia() !== 'segundo_grau'
            && (string) ($dados['situacao'] ?? '') === TjbaCertidoesProvider::POSITIVA
            && count((array) ($dados['processos'] ?? [])) === 0) {
            return 'O TJBA marcou a certidão como positiva mas não listou nenhum processo. Sem poder '
                .'mostrar o que consta, o resultado não é apresentado como veredito.';
        }

        return null;
    }

    private function recusa(array $raw): string
    {
        $recado = trim((string) (array_filter((array) ($raw['errors'] ?? []))[0] ?? ''));

        return $recado !== ''
            ? $recado
            : 'O TJBA não emitiu a certidão. Isso não diz nada sobre existirem processos contra a parte. Nada foi cobrado.';
    }

    private function ehPf(array $alvo): bool
    {
        $documento = $this->documento($alvo);

        return $documento !== ''
            ? Documento::ehCpf($documento)
            : strtoupper((string) ($alvo['tipo_pessoa'] ?? 'PJ')) === 'PF';
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    private function razaoSocial(array $alvo): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) ($alvo['razao_social'] ?? '')));
    }

    /**
     * O endereço que a origem exige — vazio ela recusa com `400`.
     *
     * O alvo do motor não carrega logradouro; carrega `municipio` e `uf`, e a origem aceita
     * `CANAPOLIS/MG` (medido). Vai o que o cadastro tem, e nada é inventado: sem município a fonte
     * fica indisponível em vez de imprimir endereço falso num documento com fé pública.
     */
    private function endereco(array $alvo): string
    {
        $municipio = trim((string) ($alvo['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($municipio === '') {
            return '';
        }

        return $uf !== '' ? $municipio.'/'.$uf : $municipio;
    }

    /** @return array<string, mixed> */
    private function bloco(array $dados): array
    {
        return [$this->chave() => $dados, 'consultas_realizadas' => [$this->chave()]];
    }
}
