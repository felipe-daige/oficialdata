<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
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
 * a UF na CND Estadual; `ComarcaTjmg::resolver()` sugere pelo município do alvo (só acerta as 298
 * sedes) e devolve `null` — "não sei qual" — nos demais. Chutar a comarca vizinha entrega um
 * documento inútil que o cliente pagou.
 *
 * 🔴 **Negativa aqui NÃO é "nunca teve processo".** O PDF cita o Provimento 355/2018: a certidão
 * *"somente se refere à existência de feitos judiciais em andamento (processos ativos)"*. A tela
 * precisa dizer isso, ou o cliente lê como ficha limpa histórica.
 *
 * 🔴 **`FonteNaoIdempotente`:** depois do `iniciar`, existe uma solicitação real num tribunal,
 * assinada em nome de uma pessoa nossa. Reexecução do job pergunta o ANDAMENTO, jamais reprotocola.
 */
abstract class CertidaoTjmgFonte implements Fonte, FonteDocumentoVigente, FonteNaoIdempotente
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
                : "A certidão do TJMG é por comarca, e {$municipio} não é sede de comarca — escolha a comarca competente em \"Onde consultar\".";
        }

        return 'Certidão do TJMG indisponível para este alvo.';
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
                // 🔴 Nunca `null`: as duas ressalvas de leitura viajam com o resultado. Ver
                // `ressalvasDeLeitura()`.
                'mensagem' => trim(($baixado
                    ? ''
                    : 'A certidão foi liberada pelo TJMG, mas o arquivo não pôde ser baixado agora. ')
                    .$this->ressalvasDeLeitura($comarca)),
            ],
        ];
    }

    /**
     * As duas ressalvas que mudam a LEITURA do documento do TJMG, e que precisam viajar com o
     * RESULTADO — não só ficar no card.
     *
     * 🔴 **O card não sobrevive à compra.** `advocacia.catalogo_fontes.especificidades` é lido pela
     * vitrine e pela tela de seleção; o `ResultadoDetalhePresenter` não o enxerga, e o e-mail de
     * entrega leva só `chave` + `status`. Enquanto isto aqui devolvia `null`, o desfecho entregue
     * era a palavra "Negativa" sozinha — e "Negativa" do TJMG NÃO quer dizer "não tem processo em
     * Minas Gerais":
     *
     *  1. **É por COMARCA.** O próprio PDF diz "abrange os processos apenas da comarca pesquisada".
     *     São 298 comarcas no estado (`ComarcaTjmg::todas()`), e esta certidão responde por UMA.
     *     Por isso a frase NOMEIA a comarca: sem o nome, o cliente não tem como saber o que ficou
     *     de fora nem o que pedir em seguida.
     *  2. **Só processos ATIVOS.** O PDF cita o Provimento 355/2018: a certidão "somente se refere
     *     à existência de feitos judiciais em andamento (processos ativos)". Feito já arquivado não
     *     consta, então ela não é histórico.
     *
     * ⚠️ Vale nos DOIS vereditos, não só na negativa — uma positiva também é só daquela comarca.
     */
    private function ressalvasDeLeitura(?string $comarca): string
    {
        $onde = ($comarca ?? '') !== ''
            ? 'apenas a comarca de '.$comarca
            : 'apenas a comarca pesquisada';

        return '⚠️ A certidão do TJMG é POR COMARCA: esta cobre '.$onde.' — uma das '
            .count(ComarcaTjmg::todas()).' de Minas Gerais —, e não o estado inteiro. Processo '
            .'distribuído em outra comarca não aparece neste documento. ⚠️ Ela também se refere '
            .'somente a processos ATIVOS (Provimento 355/2018 do TJMG): feito já arquivado não consta, '
            .'então ela não responde pelo histórico da parte.';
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
     * Comarca escolhida pelo usuário; sem ela, a sede do município do alvo. `null` = "não sei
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

        // Sugestão pelo município: só acerta as 298 sedes, e é honesto sobre o resto.
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($uf !== '' && $uf !== 'MG') {
            return null;
        }

        return ComarcaTjmg::resolver((string) ($alvo['municipio'] ?? ''))['id'] ?? null;
    }
}
