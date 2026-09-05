<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\Fontes\Concerns\ProcessosDeRelacaoSimples;
use App\Services\Consultas\Fontes\Concerns\RelacaoProcessualCompleta;
use App\Services\Consultas\Fontes\FonteListaInfoSimples;
use App\Support\DataBr;

/**
 * TJRJ — processos por parte (`tribunal/tjrj/processo`). Segundo maior acervo estadual do país,
 * e o próximo tribunal depois do TJSP em volume de litigância.
 *
 * ⚠️ **NÃO LIBERAR.** 12 smokes em 2026-07-31 (R$ 1,92, preço real R$ 0,24 — não os R$ 0,04
 * listados) fecharam os params e o comportamento de erro, mas **nunca produziram um `200`**.
 * Detalhe e ledger em `docs/provedores/infosimples/README.md` §4.6.
 *
 * O que ficou MEDIDO:
 *
 * - obrigatórios `comarca_regional` **e** `competencia` (sem eles, `607` billable), com 100 e 23
 *   valores válidos que o `608` enumera — a lista está na doc canônica;
 * - a origem aplica defaults `origem=1`, `ano_inicial=2025`, `ano_final=2026` (janela de 2 anos);
 * - **a busca é por comarca, não estadual** — cobertura do estado custaria 100 chamadas;
 * - `612` "Nenhum registro encontrado" é billable e chega com comprovante `.html`.
 *
 * O que BLOQUEIA: toda combinação em que a parte de fato tem processo devolveu **`600`**
 * ("Um erro inesperado ocorreu e será analisado", `billable: false`, ~3,5s). Light em
 * CAPITAL/CIVEL, BARRA DA TIJUCA, NOVA IGUAÇU; Petrobras em CAPITAL/CIVEL e EMPRESARIAL. As
 * mesmas partes em comarca/competência onde não litigam devolvem `612` normal, e o `608` de
 * enumeração leva 11s contra os 3,5s do `600` — ou seja, a automação da InfoSimples quebra ao
 * montar a relação, não é a origem estando fora do ar.
 *
 * Enquanto isso não for resolvido pela InfoSimples, a fonte só sabe dizer "nada consta" — que é
 * exatamente o falso negativo que derrubou `trf2_processos`. Cobrar por isso é pior que não ter
 * a fonte. Gate: `pronta()` exige a chave em `advocacia.fontes_publicas_liberadas`, e ela não
 * está lá.
 *
 * O SHAPE da resposta segue desconhecido (nenhum `200`), então a classe é defensiva: lê a relação
 * por chaves CANDIDATAS, preserva o registro INTEIRO (`camposResumo() === []`) em vez de recortar
 * campos que podem não existir — recortar errado zera o registro, bug já pago no TJSP 2º grau — e
 * devolve `aceitaNumeroProcesso() === false` até haver prova.
 *
 * Irmão não implementado: `tribunal/tjrj/processo-eproc` (acervo eletrônico novo). Como no TRF2,
 * são acervos DIFERENTES e uma chamada não enxerga a outra — cobertura total custaria as duas.
 */
class TjrjProcessosFonte extends FonteListaInfoSimples implements FonteProcessual
{
    // `registrosDe()` e `dadosProcessoDe()` (contrato FonteProcessual) vêm do trait: varrem as
    // `chavesLista()` candidatas e traduzem os campos do registro para o acervo. Se o smoke
    // revelar formato fora do comum, sobrescrever aqui.
    use ProcessosDeRelacaoSimples;
    use RelacaoProcessualCompleta;

    public function chave(): string
    {
        return 'tjrj_processos';
    }

    public function slug(): string
    {
        return 'tribunal/tjrj/processo';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.tjrj_processos', 1.00);
    }

    /**
     * ⚠️ **Não é fonte de cobertura nacional por documento.** `comarca_regional` e `competencia`
     * são OBRIGATÓRIOS (medido: `607` billable sem eles) e NÃO se derivam de um CNPJ — a comarca
     * do processo não é a do domicílio da parte, e a competência é a matéria da ação.
     *
     * Sem os dois no alvo, a fonte fica INDISPONÍVEL em vez de queimar um `607` pago. É o mesmo
     * gate da CND Municipal sem inscrição municipal: chamada fadada não se faz, se evita.
     */
    public function aplicavelPara(array $alvo): bool
    {
        return trim((string) ($alvo['comarca_regional'] ?? '')) !== ''
            && trim((string) ($alvo['competencia'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O TJRJ exige comarca regional e competência na busca por parte — a consulta não '
            .'cobre o estado inteiro numa chamada. Informe as duas para consultar.';
    }

    /** Justiça Estadual do Rio de Janeiro no CNJ: `J=8` (estadual), `TR=19` (RJ). */
    public function tribunaisAtendidos(): array
    {
        return ['8.19'];
    }

    /**
     * O endpoint expõe `origem` (1/2/3) e o significado de cada valor **não está documentado**.
     * Enquanto não for medido, não enviamos o param: a origem aplica o default dela e a consulta
     * cobre o que o portal cobre por padrão. Declarar aqui os dois graus seria prometer cobertura
     * de 2ª instância que ninguém verificou.
     */
    public function grausAtendidos(): array
    {
        return [1];
    }

    /**
     * ⚠️ `false` de propósito. `numero_processo` está entre os params publicados, mas o contrato
     * do `FonteProcessual` exige prova por smoke — presumir aqui entrega ao monitoramento uma
     * fonte que ele acha capaz de reconsultar um processo isolado e que talvez exija o documento
     * da parte junto. Vira `true` no mesmo commit que registrar o smoke `200`.
     */
    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    /**
     * O `cnpj` foi ACEITO pela origem nos smokes de 2026-07-31 (o `607` reclamou de comarca, não
     * do documento) — a busca por parte é o modo do endpoint. O que bloqueia a fonte é o `600` na
     * montagem da relação, não o modo de endereçamento.
     */
    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function chaveParamProcesso(): string
    {
        return 'numero_processo';
    }

    /**
     * ⚠️ A CONFIRMAR no smoke. `numero_processo` é a grafia usada pelo TRF2 (`processos_lista[]`)
     * e o param de entrada do próprio TJRJ tem esse nome, o que a torna o palpite menos ruim.
     * O TJSP usa `processo` — a divergência entre tribunais é a norma, não a exceção.
     */
    public function chaveNumeroNoRegistro(): string
    {
        return 'numero_processo';
    }

    /**
     * Chaves candidatas da relação: a doc não registra qual delas o TJRJ usa, e os três tribunais
     * já implementados usam três nomes diferentes (`processos` no TJSP, `processos_lista` no TRF2,
     * `lista_processos_encontrados` no TRF5). `FonteListaInfoSimples::mapearSucesso()` percorre em
     * ordem e fica com a primeira NÃO-VAZIA, então listar candidatas é seguro: chave inexistente é
     * ignorada, e a relação ausente cai no guard de `relacaoAusente()` como INDETERMINADO — nunca
     * como "nada consta".
     */
    protected function chavesLista(): array
    {
        return [
            'processos',
            'processos_lista',
            'lista_processos',
            'lista_processos_encontrados',
        ];
    }

    /**
     * Vazio = preserva o registro inteiro. Recortar campos antes de conhecer o shape é como o
     * resumo do TJSP 2º grau zerou 24 registros: `array_intersect_key` com chaves erradas devolve
     * `[]`. O teto de `RelacaoProcessualCompleta` (200 registros) segura o tamanho do jsonb.
     * Trocar por um subset enxuto assim que a fixture do smoke existir.
     */
    protected function camposResumo(): array
    {
        return [];
    }

    /**
     * ⚠️ **A busca do TJRJ é POR COMARCA, não estadual.** Medido no smoke pago de 2026-07-31
     * (R$ 0,24, `607` billable): enviar só o `cnpj` devolve
     * `errors: ["Comarca regional é obrigatório para o tipo de origem"]`.
     *
     * O mesmo `header.parameters` da resposta mostrou a origem aplicando os defaults dela —
     * `origem=1`, `ano_inicial=2025`, `ano_final=2026`. Duas consequências de produto:
     *
     * 1. cobertura estadual custaria **1 chamada por comarca regional**, não uma só (é o mesmo
     *    problema da paginação do TJSP: cobertura completa é fan-out pago, nunca automático);
     * 2. a janela default cobre **2 anos**. Processo mais antigo não aparece sem `ano_inicial`
     *    explícito — silenciosamente, que é a forma cara de errar numa fonte paga.
     *
     * O `code_message` do `607` lista os params ENVOLVIDOS (`ano_final, ano_inicial, cnpj,
     * origem`), não os inválidos: o `cnpj` foi aceito. Ler o `errors[]`, não o `code_message`.
     */
    public function params(array $alvo): array
    {
        $params = parent::params($alvo);

        // Endereçamento por NÚMERO do processo — usado só pelo monitoramento (reconsulta de um
        // processo), nunca pelo lote normal, cuja chave é o documento da parte.
        $processo = preg_replace('/\D/', '', (string) ($alvo['processo'] ?? ''));
        if ($processo !== '') {
            $params[$this->chaveParamProcesso()] = $processo;
        }

        // Repassados só quando o alvo traz: sem valor conhecido, deixar a origem aplicar o default
        // dela é melhor que chutar um código de comarca e pagar um 607.
        foreach (['comarca_regional', 'competencia', 'origem', 'ano_inicial', 'ano_final'] as $chave) {
            $valor = trim((string) ($alvo[$chave] ?? ''));
            if ($valor !== '') {
                $params[$chave] = $valor;
            }
        }

        return $params;
    }

    /**
     * `registrosDe()`/`dadosProcessoDe()` vêm de `ProcessosDeRelacaoSimples`. Só os polos ganham
     * grafia extra: o TJRJ não tem o vocabulário do e-SAJ (`reqte`/`exectdo`) e usa os rótulos
     * longos. Confirmar contra a fixture do smoke e podar o que não aparecer.
     */
    protected function chavesPolo(): array
    {
        return [
            'autor', 'reu', 'requerente', 'requerido', 'exequente', 'executado',
            'partes', 'polo_ativo', 'polo_passivo', 'advogado', 'advogados',
        ];
    }

    /**
     * ⚠️ Shape das movimentações NÃO documentado. O leitor abaixo é tolerante: aceita as grafias
     * de coleção e de campo já vistas nos outros tribunais e devolve `[]` quando nada casa.
     *
     * `[]` é a falha SEGURA para o monitoramento: significa "nada a comparar", que não gera alerta.
     * O oposto — inventar movimentação a partir de um campo desconhecido — geraria alerta falso
     * para toda a carteira na primeira varredura.
     *
     * Data sai em ISO via `DataBr::parse`: a origem manda `dd/mm/aaaa` e `Carbon::parse` lê
     * `03/08/2026` como 8 de março, o que vira movimentação "nova" no diff.
     */
    public function movimentacoesDe(array $registro): array
    {
        $movs = null;
        foreach (['movimentacoes', 'ultimas_movimentacoes', 'andamentos', 'movimentos'] as $chave) {
            if (is_array($registro[$chave] ?? null)) {
                $movs = $registro[$chave];
                break;
            }
        }

        if ($movs === null) {
            return [];
        }

        $saida = [];
        foreach ($movs as $mov) {
            if (! is_array($mov)) {
                continue;
            }

            $texto = '';
            foreach (['movimento', 'descricao', 'texto', 'andamento', 'tipo'] as $chave) {
                $valor = trim((string) ($mov[$chave] ?? ''));
                if ($valor !== '') {
                    $texto = $valor;
                    break;
                }
            }

            $bruta = null;
            foreach (['data', 'data_movimento', 'datahora_movimento'] as $chave) {
                if (is_string($mov[$chave] ?? null) && trim($mov[$chave]) !== '') {
                    $bruta = $mov[$chave];
                    break;
                }
            }

            // `DataBr::parse` só reconhece `dd/mm/aaaa` EXATO; com hora junto ("01/02/2026 14:30",
            // como no `datahora_movimento` do TRF5) ele cai no Carbon e volta a ler mês/dia
            // trocados. Extrair a data antes de entregar.
            if (is_string($bruta) && preg_match('#(\d{2}/\d{2}/\d{4})#', $bruta, $m) === 1) {
                $bruta = $m[1];
            }

            $data = $bruta !== null ? DataBr::parse($bruta) : null;

            if ($texto === '' || $data === null) {
                continue;
            }

            $saida[] = ['data' => $data->toDateString(), 'texto' => $texto];
        }

        return $saida;
    }
}
