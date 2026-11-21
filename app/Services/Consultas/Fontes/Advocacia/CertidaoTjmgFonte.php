<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteCoberturaAlvo;
use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Services\Consultas\Contracts\FonteDocumentoVigente;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Support\CertidaoBadge;
use App\Support\Cnpj;
use App\Support\ComarcaTjmg;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Documento;

/**
 * Certidão judicial do TJMG (portal RUPE) — base das duas naturezas, cível e criminal.
 *
 * Provada em produção em 2026-08-27: solicitação `202608270035507109`, **liberada no mesmo minuto**,
 * PDF de 15 KB com o brasão do tribunal e código de autenticação. Custo de origem: **R$ 0,00**.
 * Contrato completo: `docs/verticais/advocacia/certidao-tjmg-rupe.md`.
 *
 * 🔴 **A certidão é POR COMARCA, não estadual** — o próprio PDF diz: *"abrange os processos… apenas
 * da comarca pesquisada"*. Não existe "certidão cível de Minas Gerais". A comarca é PARÂMETRO, como
 * a UF na CND Estadual; `ComarcaTjmg::resolver()` decide pelo município do alvo (os 853 de MG,
 * mapa do Guia Judiciário) e devolve `null` — "não sei qual" — no que não conhece. Chutar a comarca vizinha entrega um
 * documento inútil que o cliente pagou.
 *
 * 🔴 **Negativa aqui NÃO é "nunca teve processo".** O PDF cita o Provimento 355/2018: a certidão
 * *"somente se refere à existência de feitos judiciais em andamento (processos ativos)"*. A tela
 * precisa dizer isso, ou o cliente lê como ficha limpa histórica.
 *
 * 🔴 **`FonteNaoIdempotente`:** depois do `iniciar`, existe uma solicitação real num tribunal,
 * assinada em nome de uma pessoa nossa. Reexecução do job pergunta o ANDAMENTO, jamais reprotocola.
 */
abstract class CertidaoTjmgFonte implements Fonte, FonteCoberturaAlvo, FonteDocumentoOficialDaOrigem, FonteDocumentoVigente, FonteNaoIdempotente
{
    /** `CIVEL` ou `CRIMINAL` — o `tipoNaturezaCertidao` do formulário. */
    abstract public function natureza(): string;

    public function fornece(): array
    {
        // A fonte se anuncia pela própria chave: o `FonteRegistry` indexa por ATRIBUTO, e devolver
        // `[]` a tornaria invisível para o motor enquanto o catálogo seguiria cobrando (foi o lote
        // 339, ver `PesquisaPreviaBensFonte::fornece`).
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rpa_tjmg';
    }

    public function slug(): string
    {
        return 'tjmg/certidao';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    /**
     * Origem gratuita: o preço ao cliente paga a automação, o arquivamento e o alerta de
     * vencimento — não o dado. Mesmo argumento da CETESB, do SIAM e da CND direta, e ele precisa
     * estar claro na oferta.
     */
    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.'.$this->chave(), 1.00);
    }

    /** O formulário tem `DOCUMENTO_CPF` e `DOCUMENTO_CNPJ` nativos. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Pronta = contêiner de RPA configurado + solicitante definido + a fonte liberada ao público.
     *
     * **Não** amarra na trava de protocolo: assim a fonte aparece no catálogo com o preço certo, e
     * quem tenta executar com a trava fechada recebe um "indisponível" explícito em vez de um card
     * que some sem explicação (mesma escolha da `PesquisaPreviaBensFonte`).
     */
    public function pronta(): bool
    {
        return (bool) config('rpa.ativo', false)
            && filled(config('rpa.token'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    /**
     * Precisa de documento válido, do NOME exato e de uma comarca.
     *
     * ⚠️ O nome é obrigatório e tem de ser o do cadastro: o PDF avisa que *"a informação do número
     * do CPF/CNPJ é de responsabilidade do solicitante, sendo pesquisados o nome e o CPF/CNPJ
     * **exatamente como digitados**"*. Nome errado devolve certidão inútil, e a culpa é nossa.
     */
    public function aplicavelPara(array $alvo): bool
    {
        $doc = $this->documento($alvo);
        $valido = strlen($doc) === 14 ? Cnpj::valido($doc) : Cpf::valido($doc);

        return $valido && $this->nome($alvo) !== '' && $this->comarcaId($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->nome($alvo) === '') {
            return 'O TJMG pesquisa pelo nome exatamente como informado — o cadastro deste alvo está sem nome.';
        }

        if ($this->comarcaId($alvo) === null) {
            $municipio = trim((string) ($alvo['municipio'] ?? ''));

            // O texto aponta o CAMPO, não só o problema: desde o seletor de comarca na tela
            // (`EscopoConsulta::CAMPO_COMARCA`) isto deixou de ser um beco — há onde escolher.
            return $municipio === ''
                ? 'A certidão do TJMG é por comarca: escolha a comarca em "Onde consultar".'
                : "A certidão do TJMG é por comarca, e não reconhecemos {$municipio} como município de Minas Gerais — escolha a comarca competente em \"Onde consultar\".";
        }

        return 'Certidão do TJMG indisponível para este alvo.';
    }

    /**
     * A recusa que a PORTA da API pode dar de graça — e que faltava nos lotes #1105/#1106 e
     * #1111–#1114 (2026-11-11, integração da LM Corretora).
     *
     * 🔴 A `AplicabilidadeMatriz` **não chama `aplicavelPara()`**: ela pergunta
     * `advocacia.requisitos_alvo`, `FonteRecusaDefinitiva` e este contrato. Esta fonte não
     * declarava nenhum dos três, então a comarca — que `aplicavelPara()` exige — não era cobrada na
     * entrada: seis pedidos saíram com `202`, R$ 0,33 debitados em cada, o job recusou dentro do
     * lote e o fechamento estornou. O dinheiro voltou; o que não voltou foi o tempo do integrador,
     * que leu "Não se aplica" seis vezes sem saber que o payload precisava de `comarca_id`.
     *
     * ⚠️ **Só no canal API, e é deliberado.** Na tela a comarca se escolhe em "Onde consultar", e
     * aquele bloco só é desenhado para fonte MARCADA (`EscopoConsulta::campos`): recusar na matriz
     * antes da escolha esconderia o card de quem ainda ia preencher o campo — alarme falso que
     * fecha a venda, exatamente o que o contrato manda evitar devolvendo `null` no "ainda não sei".
     * Na API não existe esse segundo momento: o payload é tudo o que haverá, e nenhuma fonte grátis
     * roda antes para preencher o município (ver `CatalogoFontesAvulsas::fontesExecutaveisPara`
     * com `modoApi`), então aqui "não sei" é "nunca vou saber".
     */
    public function foraDeCobertura(array $alvo): ?string
    {
        // 🔴 Julga a COMARCA e só ela, nunca `aplicavelPara()` inteiro. O alvo do
        // `OrcamentoController` não carrega `nome` por construção (está em `CamposDeAlvo::PROPRIOS`,
        // porque lá ele alimenta o cadastro do alvo, que o orçamento não cria): perguntar
        // `aplicavelPara()` aqui faria TODO orçamento do TJMG sair `disponivel: false`, inclusive o
        // do pedido que a execução aceitaria. O `nome` tem porta própria — `obrigatorio_pf` no
        // parâmetro da spec, lido pelo `ExecutarConsultaController` antes de cobrar.
        if (($alvo['canal'] ?? '') !== \App\Support\Consultas\MargemOnrResolver::CANAL_API
            || $this->comarcaId($alvo) !== null) {
            return null;
        }

        // Nomeia o CAMPO do payload, não o seletor da tela: quem lê isto está montando um JSON.
        $municipio = trim((string) ($alvo['municipio'] ?? ''));

        return $municipio === ''
            ? 'A certidão do TJMG é por comarca: envie `municipio` com a cidade mineira da pessoa '
                .'(qualquer município de Minas Gerais; a comarca competente é identificada '
                .'automaticamente) ou, se preferir, `comarca_id`. Nada foi protocolado nem cobrado.'
            : "A certidão do TJMG é por comarca, e `municipio` \"{$municipio}\" não foi reconhecido "
                .'como município de Minas Gerais — confira a grafia ou envie `comarca_id`. Nada foi '
                .'protocolado nem cobrado.';
    }

    /**
     * A comarca que ESTE alvo pesquisaria, para o `/v1/orcamento` dizer antes de protocolar.
     *
     * Existe no lugar de um endpoint "município → comarca_id" (decisão de 2026-11-11): o integrador
     * manda `municipio`, e o orçamento, que é grátis, devolve a comarca deduzida para conferência.
     * Publicar a lista de ids transformaria o `value` do select do RUPE em contrato nosso.
     *
     * @return array{id: int, nome: string}|null
     */
    public function comarcaDoAlvo(array $alvo): ?array
    {
        $comarca = ComarcaTjmg::porId($this->comarcaId($alvo));

        return $comarca ? ['id' => (int) $comarca['id'], 'nome' => (string) $comarca['nome']] : null;
    }

    /** @return array<string, mixed> */
    public function params(array $alvo): array
    {
        return [
            'natureza' => $this->natureza(),
            'documento' => $this->documento($alvo),
            'nome' => $this->nome($alvo),
            'comarca_id' => $this->comarcaId($alvo),
            'comarca_nome' => ComarcaTjmg::porId($this->comarcaId($alvo))['nome'] ?? null,
        ];
    }

    /**
     * A resposta do provider virando bloco de certidão.
     *
     * Três desfechos, e o do meio é o que não pode virar veredito: **pedido protocolado e ainda não
     * liberado é `EM ANDAMENTO`**, nunca Positiva. A regra é a mesma do `FonteCertidaoInfoSimples`
     * e do `CertidaoRegistro::STATUS_NAO_EMITIDA` — documento que não saiu não acusa ninguém.
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // 🔴 NADA foi perguntado ao tribunal: o `ProcessarConsultaJob` recusou o par (fonte, alvo)
        // antes da chamada e injetou o `_motivo`. Caindo no bloco genérico abaixo, o card dizia
        // "Não foi possível consultar o TJMG agora" — que descreve uma tentativa que falhou e
        // esconde a única informação acionável, a comarca que falta (lotes #1105 em diante).
        // Vocabulário `INDISPONIVEL` = `ResultadoFonte::STATUS_SEM_RESPOSTA`, como na
        // `CertidaoStjDiretaFonte` e na `FonteCertidaoInfoSimples`.
        if ($status === 'nao_aplicavel') {
            return [
                $this->chave() => [
                    'status' => 'INDISPONIVEL',
                    'status_consulta' => 'INDISPONIVEL',
                    'mensagem' => (string) ($raw['_motivo'] ?? 'Certidão do TJMG indisponível para este alvo.'),
                    'numero_solicitacao' => null,
                ],
            ];
        }

        if ($status !== 'sucesso' || ($raw['status_consulta'] ?? '') !== 'sucesso') {
            return [
                $this->chave() => [
                    'status' => 'Indeterminada',
                    'mensagem' => (string) ($raw['mensagem'] ?? 'Não foi possível consultar o TJMG agora.'),
                    'numero_solicitacao' => $raw['numero_solicitacao'] ?? null,
                ],
            ];
        }

        $numero = (string) ($raw['numero_solicitacao'] ?? '');

        if (! ($raw['liberada'] ?? false)) {
            return [
                $this->chave() => [
                    'status' => CertidaoBadge::STATUS_EM_ANDAMENTO,
                    'certidao_codigo' => null,
                    'numero_solicitacao' => $numero,
                    'mensagem' => 'Solicitação protocolada no TJMG sob o número '.$numero.'. '
                        .'A maioria sai na hora; quando o sistema encontra inconsistência, o tribunal '
                        .'analisa em até 2 dias úteis e avisamos assim que ficar pronta.',
                ],
            ];
        }

        $documento = (array) ($raw['documento'] ?? []);
        $baixado = (bool) ($documento['baixado'] ?? false);
        $texto = (string) ($raw['texto'] ?? '');

        // 🔴 O VEREDITO MORA DENTRO DO PDF, e só lá. Medido em 2026-08-28 no pedido
        // `202608280035512616`: a tela de andamento traz situação, validade e solicitante — e nada
        // mais. Nem "NEGATIVA", nem a natureza, nem o Código de Autenticação. Enquanto isto lia só a
        // tela, uma certidão limpa saía como `Indeterminada`: o cliente pagava e não recebia
        // resposta. Quem extrai o texto do arquivo é o RPA (`textoDoPdf`), que já o tem em mãos.
        $doTexto = trim(($documento['titulo'] ?? '').' '.($documento['texto'] ?? ''));

        // Sem PDF não há veredito: fica INDETERMINADO, jamais Negativa por omissão.
        $veredito = $this->vereditoDoTexto($doTexto.' '.$texto.' '.($documento['nomeArquivo'] ?? ''));

        $comarca = ComarcaTjmg::porId((int) ($raw['comarca_id'] ?? 0))['nome'] ?? null;

        return [
            $this->chave() => [
                'status' => $veredito,
                'nada_consta' => $veredito === 'Negativa',
                'numero_solicitacao' => $numero,
                'certidao_codigo' => $this->codigoAutenticacao($doTexto.' '.$texto),
                'emissao_data' => $this->paraIso($raw['liberada_em'] ?? null),
                'data_validade' => $this->paraIso($raw['valida_ate'] ?? null),
                'comarca' => $comarca,
                // 🔴 O caminho RELATIVO, nunca o absoluto do contêiner. O volume é compartilhado,
                // o endereço não: o RPA o monta em `/dados`, o Laravel em `storage/`. Guardar o
                // absoluto de lá dava um `arquivo_path` que não abria em tela nenhuma (lote 432).
                // Quem adota o arquivo para `comprovantes/{user}/` é o `ProcessarConsultaJob`, que
                // é onde existe `userId`.
                'arquivo_rpa' => $baixado ? ($documento['caminhoRelativo'] ?? null) : null,
                'arquivo_path' => null,
                'comprovante' => $raw['comprovante']['imagem'] ?? null,
                // A COMARCA é dado do documento e vai aqui, nomeada: sem o nome o cliente não sabe o
                // que ficou de fora. As ressalvas de LEITURA (por comarca, só processos ativos)
                // moram no chip e chegam à tela, ao PDF e aos e-mails por `RessalvaDeLeitura` —
                // escritas também aqui, o card as mostrava duas vezes (render de 2026-09-16).
                'mensagem' => trim(($baixado
                    ? ''
                    : 'A certidão foi liberada pelo TJMG, mas o arquivo não pôde ser baixado agora. ')
                    .(($comarca ?? '') !== '' ? 'Certidão emitida para a comarca de '.$comarca.'.' : '')) ?: null,
            ],
        ];
    }

    /** Documento com vigência: alimenta a tabela `certidoes` e os alertas de vencimento. */
    public function documentoComVigencia(): bool
    {
        return true;
    }

    /**
     * O bloco já nasce no vocabulário do `CertidaoRegistro` (`status`, `emissao_data`,
     * `data_validade`, `certidao_codigo`) — só falta apontar o arquivo, que este fluxo baixa
     * sozinho em vez de receber uma URL do provedor.
     *
     * ⚠️ **Só registra o que TEM PDF.** Pedido protocolado e ainda não liberado não é documento
     * vigente: virar linha em `certidoes` faria o alerta de vencimento contar prazo de uma certidão
     * que não existe.
     */
    public function blocoCertidao(array $bloco): array
    {
        if (blank($bloco['arquivo_path'] ?? null)) {
            return [];
        }

        return $bloco + ['comprovante_arquivo' => $bloco['arquivo_path']];
    }

    /**
     * Onde o contêiner de RPA deixou o PDF, relativo a `storage/app`. O job adota o arquivo e
     * escreve o `arquivo_path` de verdade — só ele tem o `userId`.
     */
    public function arquivoDoRpa(array $bloco): ?string
    {
        return $bloco['arquivo_rpa'] ?? null;
    }

    /**
     * 🔴 Depois do `iniciar`, existe uma solicitação REAL num tribunal, assinada em nome de uma
     * pessoa nossa, e um servidor público pode já estar analisando. Repetir o job criaria uma
     * segunda — e o TJMG não tem como saber que é a mesma. A recuperação passa pelo ANDAMENTO, com
     * o número que já foi gravado, nunca por um novo pedido.
     */
    public function motivoSemReteste(): string
    {
        return 'A solicitação ao TJMG não é repetida automaticamente para não abrir um segundo '
            .'pedido do mesmo documento no tribunal. O valor foi devolvido ao seu saldo; se a '
            .'certidão sair, ela aparece aqui sem nova cobrança.';
    }

    /**
     * Veredito pelo título do documento.
     *
     * Conservador de propósito: sem a palavra NEGATIVA nem POSITIVA, o resultado é INDETERMINADO.
     * Tela ilegível virando "nada consta" é o defeito mais caro deste produto — sai num parecer que
     * o advogado leva para negócio.
     */
    private function vereditoDoTexto(string $texto): string
    {
        $t = mb_strtoupper($texto);

        if (str_contains($t, 'NEGATIVA')) {
            return 'Negativa';
        }

        if (str_contains($t, 'POSITIVA')) {
            return 'Positiva';
        }

        return 'Indeterminada';
    }

    /** Código de Autenticação do rodapé do PDF — 5 grupos de 4 dígitos, como o código do e-mail. */
    private function codigoAutenticacao(string $texto): ?string
    {
        return preg_match('/\b\d{4}-\d{4}-\d{4}-\d{4}-\d{4}\b/', $texto, $m) ? $m[0] : null;
    }

    /**
     * A origem escreve em d/m/Y, e a data de LIBERAÇÃO vem com o ano de 2 dígitos ("27/08/26",
     * medido na tela de andamento) enquanto a validade vem com 4 ("25/11/2026").
     *
     * `DataBr::parse` — o parse canônico, que existe justamente porque `Carbon::parse` lê d/m/Y
     * como m/d/Y — cobre o formato de 4 dígitos. O de 2 é expandido aqui antes, para o século não
     * ficar por conta de heurística: `26` é 2026, não 1926.
     */
    private function paraIso(?string $data): ?string
    {
        $data = trim((string) $data);

        if ($data === '') {
            return null;
        }

        if (preg_match('#^(\d{2})/(\d{2})/(\d{2})$#', $data, $m)) {
            $data = "{$m[1]}/{$m[2]}/20{$m[3]}";
        }

        return DataBr::parse($data)?->format('Y-m-d');
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cnpj'] ?? $alvo['cpf'] ?? ''));
    }

    /** O nome vai EXATAMENTE como está no cadastro — a origem casa por nome, não por documento. */
    private function nome(array $alvo): string
    {
        return trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));
    }

    /**
     * Comarca escolhida pelo usuário; sem ela, a que julga o município do alvo. `null` = "não sei
     * qual", e a consulta fica indisponível em vez de sair na comarca errada.
     */
    private function comarcaId(array $alvo): ?int
    {
        $escolhida = $alvo['comarca_id'] ?? $alvo['comarca'] ?? null;

        if (filled($escolhida)) {
            $comarca = is_numeric($escolhida)
                ? ComarcaTjmg::porId((int) $escolhida)
                : ComarcaTjmg::porSlug((string) $escolhida);

            if ($comarca) {
                return (int) $comarca['id'];
            }
        }

        // Pelo município: os 853 de MG resolvem (`ComarcaTjmg::resolver`); o resto é `null`.
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf !== '' && $uf !== 'MG') {
            return null;
        }

        return ComarcaTjmg::resolver((string) ($alvo['municipio'] ?? ''))['id'] ?? null;
    }
}
