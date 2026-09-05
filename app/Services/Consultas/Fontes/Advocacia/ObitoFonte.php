<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDirectDataBase;

/**
 * Óbito por CPF — Direct Data `GET /api/Obito`.
 *
 * Contrato: docs/provedores/directdata/README.md §6. Custo de tabela: R$ 0,36.
 *
 * É a TRIAGEM barata: responde *consta óbito para este CPF, e em que data*. Duas perguntas de
 * produto, a mesma chamada:
 *
 * 1. **Antifraude** — CPF de pessoa morta assinando contrato, procuração ou distrato.
 * 2. **Sucessão** — confirmar o óbito antes de abrir inventário.
 *
 * ⚠️ **Quem precisa dos HERDEIROS não para aqui.** `obito_parentescos` (`GET /api/AML`, R$ 1,44)
 * cobre esta mesma resposta e ainda devolve `parentescos[]` com CPF e grau. Comprar as duas para o
 * mesmo alvo é pagar R$ 0,36 a mais por um dado que já vem na outra — a `ObitoFonte` existe para
 * quem só quer o sim/não, e o catálogo tem de deixar isso claro na descrição.
 *
 * 🔴 **Já havia meio dado de óbito no catálogo, e ele não substitui este.** `cadastro_pf`
 * (Receita Federal via InfoSimples) devolve `ano_obito` — só o ANO, e exige `birthdate` do alvo
 * (`advocacia.requisitos_pf`). Aqui entra CPF puro e volta `dataObito` completa. Para datar a
 * abertura da sucessão (art. 1.784 CC, saisine) o ano sozinho não serve: é a data que fixa a
 * transmissão da herança e o termo dos prazos.
 *
 * ⚠️ **Fonte de DESCOBERTA, nunca de prova.** Marcada `🌐 Fornecedor Externo` no catálogo (base
 * revendida, não é o SIRC ao vivo) e **não aceita `GERARCOMPROVANTE`** (§5 do contrato) — sai
 * comprovante NOSSO, não certidão. **A certidão de óbito continua sendo pedida no cartório de
 * registro civil**, e é ela que instrui o inventário; esta consulta diz onde procurar e se vale a
 * pena. Nenhum dos dois provedores do catálogo tem registro civil.
 *
 * 📌 **NÃO MEDIDA em chamada paga.** O contrato acima é o do OpenAPI de homologação. Duas
 * perguntas seguem abertas e são as mesmas que a `HistoricoVeicularFonte` deixou em aberto:
 * "nada consta" volta `200` com `constaObito: false` ou `404`? E o `404` é billable? A
 * `ProtestosOnline` respondeu `200` no smoke de 2026-08-27 — por isso `consta()` trata os dois
 * caminhos em vez de assumir um. Fica gated em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS` até o smoke.
 */
class ObitoFonte extends FonteDirectDataBase implements FonteSemComprovanteDaOrigem
{
    public const CHAVE = 'obito';

    /**
     * Colunas do comprovante NOSSO. A origem não emite documento (`urlComprovante: null` em toda a
     * Direct Data, §5), então sem isto o cliente paga, lê "consta óbito" na tela e não tem o que
     * juntar ao parecer. No desfecho NEGATIVO não há registro nenhum e a tabela sai vazia de
     * propósito — quem carrega a evidência ali é o "nada consta" do bloco, como no `protestos`.
     */
    public function colunasComprovante(): array
    {
        return [
            'nome' => 'Nome',
            'cpf' => 'CPF',
            'data_obito' => 'Data do óbito',
            'ano_obito' => 'Ano do óbito',
            'situacao_origem' => 'Situação na origem',
        ];
    }

    public function chave(): string
    {
        return self::CHAVE;
    }

    public function slug(): string
    {
        return 'Obito';
    }

    /**
     * `CPF` é a ÚNICA entrada do endpoint (contrato §6). Declarar PJ faria o checkbox aparecer para
     * CNPJ e a chamada voltar `400` — erro que parece do alvo e é nosso.
     */
    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.obito', 0.36);
    }

    protected function mapearSucesso(array $retorno): array
    {
        $consta = $this->consta($retorno);

        // 🔴 Silêncio da origem NÃO é "está vivo". Sem nenhum dos três sinais o provedor não disse
        // que o CPF está sem óbito — disse que não respondeu a pergunta. Carimbar "nada consta"
        // aqui venderia, num dossiê de antifraude, uma negativa sobre ausência de resposta.
        if ($consta === null) {
            return [
                'status' => 'INDETERMINADO',
                'mensagem' => 'A origem respondeu sem informar se consta óbito para este CPF.',
            ];
        }

        $dataObito = $this->texto($retorno['dataObito'] ?? null);
        $anoObito = $this->ano($retorno['anoObito'] ?? null) ?? $this->anoDe($dataObito);

        return [
            'status' => $consta ? 'Positiva' : 'Negativa',
            'nada_consta' => ! $consta,
            'consta_obito' => $consta,
            'nome' => $this->texto($retorno['nome'] ?? null),
            'documento' => $this->texto($retorno['cpf'] ?? null),
            'data_obito' => $dataObito,
            'ano_obito' => $anoObito,
            // O `status` da origem é texto livre do fornecedor e colidiria com o NOSSO `status`,
            // que o `CertidaoBadge` lê. Renomeado, não descartado: é o único campo onde a base
            // explica de onde tirou a informação.
            'situacao_origem' => $this->texto($retorno['status'] ?? null),
            'total_registros' => $consta ? 1 : 0,

            // Uma linha só, e só quando consta: é o que a tabela do comprovante imprime.
            'registros' => $consta ? [array_filter([
                'nome' => $this->texto($retorno['nome'] ?? null),
                'cpf' => $this->texto($retorno['cpf'] ?? null),
                'data_obito' => $dataObito,
                'ano_obito' => $anoObito !== null ? (string) $anoObito : null,
                'situacao_origem' => $this->texto($retorno['status'] ?? null),
            ], fn ($v) => $v !== null)] : [],

            'mensagem' => $consta
                ? 'Consta óbito para este CPF'.($dataObito !== null ? " em {$dataObito}." : '.')
                    .' A certidão de óbito é emitida pelo cartório de registro civil.'
                : 'Não consta óbito para este CPF na base consultada.',
        ];
    }

    /**
     * Veredito por precedência de sinal: o booleano explícito vence a data, e a data vence o ano.
     * `null` = a origem não disse nada (ver `mapearSucesso`).
     */
    private function consta(array $retorno): ?bool
    {
        if (array_key_exists('constaObito', $retorno) && $retorno['constaObito'] !== null) {
            return filter_var($retorno['constaObito'], FILTER_VALIDATE_BOOL);
        }

        if ($this->texto($retorno['dataObito'] ?? null) !== null) {
            return true;
        }

        // ⚠️ Mesma armadilha do `cadastro_pf`: a Receita devolve `ano_obito = 0` para VIVO, não
        // `null`, e `filled(0)` é `true`. Aqui o ano só conta como sinal se for > 0.
        return $this->ano($retorno['anoObito'] ?? null) !== null ? true : null;
    }

    /** `0` e `""` são "sem ano", não ano zero. */
    private function ano(mixed $valor): ?int
    {
        return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
    }

    /** Fallback do ano quando só a data veio. Aceita `dd/mm/aaaa` e ISO. */
    private function anoDe(?string $data): ?int
    {
        return $data !== null && preg_match('/(\d{4})/', $data, $m) === 1 ? (int) $m[1] : null;
    }
}
