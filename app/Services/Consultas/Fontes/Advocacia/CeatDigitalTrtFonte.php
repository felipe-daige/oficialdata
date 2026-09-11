<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Support\Documento;

/**
 * CEAT **DIGITAL** — o acervo ELETRÔNICO (PJe) do TRT, irmão da `ceat_trt`, que traz o FÍSICO.
 *
 * 🔴 **Não é redundância: são dois acervos, e a certidão de um não fala do outro.** O TRT manteve
 * as ações em papel num sistema e as eletrônicas noutro; o checklist de due diligence paulista
 * pede as DUAS linhas ("Certidão Forense Trabalhista – Processos Físicos" e "– Processos
 * Eletrônicos"). Vender só a física é cobertura parcial não declarada — o alvo com execução
 * trabalhista nascida no PJe sai "nada consta" numa certidão que nunca olhou o acervo dele.
 *
 * ⚠️ **Só três TRTs publicam o endpoint** (`tribunal/trt{2,7,10}/ceat-digital`, conferido no
 * catálogo do painel autenticado em 2026-09-09): **TRT2** (Grande São Paulo e Baixada Santista),
 * **TRT7** (CE) e **TRT10** (DF/TO). Em qualquer outra região a fonte fica INDISPONÍVEL **sem
 * cobrar** — a `ceat_trt` física continua respondendo lá, e o eletrônico daquele tribunal
 * simplesmente não tem porta. `SLUG_EXCECAO`/`SEM_CEAT` da mãe não se aplicam: a lista curta manda.
 *
 * 🔴 **O param NÃO é `cnpj`, é `cnpj_raiz` — 8 posições.** Contrato colado do painel
 * (`docs/provedores/infosimples/README.md` §"CEAT digital do TRT2"). Duas consequências que o
 * vendedor precisa saber, e que a vitrine declara:
 *   1. a consulta é do **grupo econômico inteiro** (matriz + filiais), não do estabelecimento —
 *      não dá para pedir só a filial, e um positivo pode ser de outra unidade;
 *   2. mandar o CNPJ de 14 devolveria `606`/`607` **billable**, então a raiz é montada aqui.
 *
 * ⚠️ **`nome` e `cpf_solicitante` NÃO vão.** O contrato desta origem publica exatamente um
 * identificador (`cpf` **ou** `cnpj_raiz`), e mandar param a mais é o que fez o TRT23 devolver
 * `607` billable na física (ver `CeatTrtFonte::TRT_IDENTIFICADOR_EXCLUSIVO`). Por isso
 * `aplicavelPara()` também não exige razão social nem CPF do dono da conta: exigir um dado que a
 * origem não pede deixaria a fonte indisponível sem motivo.
 *
 * ✅ **SMOKE PAGO 2026-09-09** (`60872504000123`, Itaú Unibanco Holding, TRT2): `200` billable,
 * **`price: "0.24"`**, `nada_consta: false`, **76 ações em 57 varas**, comprovante `.html`. Ele
 * derrubou TRÊS declarações do doc do provedor, todas corrigidas lá:
 *
 * 1. 💰 **Não custa R$ 0,04 — custa R$ 0,24**, o mesmo do CEAT físico. O "0,04" do painel era
 *    listagem, não cobrança; declarar 0,04 em `advocacia.custos_provedor` inventaria gasto menor
 *    que o real no ledger ([[feedback-price-billable-e-custo-do-provedor]]).
 * 2. 📐 **O agrupamento vem em `grupos_processos` na RAIZ de `data[0]`**, não dentro de
 *    `processos_encontrados_cpf_cnpj.lista_processos` como o doc dizia. É exatamente o shape PJe
 *    que a mãe já lê — por isso a herança funciona sem uma linha de reescrita.
 * 3. 🔴 **`total_processos` da origem conta VARAS, não processos.** Medido: `total_processos: 57`
 *    e `processos_encontrados_cpf_cnpj.quantidade: 57` sobre uma relação de **76 números
 *    distintos** em 57 grupos. Aceitar o número da origem colocaria "57 processos" ao lado de uma
 *    tabela com 76 — e, pior, subdeclararia risco trabalhista num produto de due diligence.
 *    `mapearSucesso()` recontagem a partir do que a certidão de fato LISTA.
 *
 * ⚠️ O ramo que lê `lista_processos` aninhada permanece como defesa: é o shape que o painel
 * publica e que a origem não produziu neste alvo. Se ela voltar a produzi-lo, o número sobrevive
 * em vez de virar falso vazio.
 */
class CeatDigitalTrtFonte extends CeatTrtFonte
{
    /**
     * TRTs que publicam `ceat-digital`. Lista MEDIDA (dump do painel autenticado,
     * `docs/provedores/infosimples/catalogo.md`) — não inferir por parentesco com a física, que
     * existe em 24 tribunais. O README dizia "TRT10 e TRT12"; o catálogo diz 2, 7 e 10, e o
     * catálogo é o artefato medido.
     */
    public const COM_DIGITAL = [2, 7, 10];

    public function chave(): string
    {
        return 'ceat_trt_digital';
    }

    /**
     * 🔴 Gate explícito, que a MÃE não tem: `CeatTrtFonte` é anterior ao
     * `validadaParaPublico()` e por isso nasce vendendo assim que o token existe. Fonte nova não
     * pode herdar essa isenção — enquanto a chave não entrar em
     * `advocacia.fontes_publicas_liberadas`, o card não aparece e nenhum lote a roteia. Entra
     * depois do smoke, e só para o tipo de pessoa que o smoke cobriu (rito, passo 9).
     */
    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function slug(): string
    {
        return 'tribunal/trt{n}/ceat-digital';
    }

    public function slugPara(array $alvo): string
    {
        $trt = $this->trtPara($alvo);

        return $trt === null ? $this->slug() : "tribunal/trt{$trt}/ceat-digital";
    }

    /**
     * O TRT competente é o MESMO da física (UF, e em SP por município) — só que aqui ele precisa
     * ainda estar entre os que publicam o digital. Devolver `null` mantém a fonte INDISPONÍVEL
     * sem chamada nem cobrança, como manda a regra 7 do rito.
     *
     * ⚠️ **Herda também a pausa de `consultas.ceat.trts_indisponiveis`**, que hoje inclui o TRT7 —
     * ou seja, dos três com endpoint digital, CE está fechado. A lista foi medida no endpoint
     * FÍSICO e os dois são portas separadas, então é possível que o digital esteja de pé com o
     * físico fora. Fica compartilhada de propósito: a alternativa é uma segunda lista de env que
     * ninguém mediu, e o custo do conservadorismo é R$ 0 (indisponível), enquanto o do otimismo é
     * uma chamada cobrada contra origem fora do ar. Separar só com medição do digital em mãos.
     */
    public function trtPara(array $alvo): ?int
    {
        $trt = parent::trtPara($alvo);

        return $trt !== null && in_array($trt, self::COM_DIGITAL, true) ? $trt : null;
    }

    /**
     * Só o identificador, na grafia que a origem publica: `cpf` em PF, `cnpj_raiz` (8) em PJ.
     * Não chama `parent::params()` de propósito — ele monta `cnpj` de 14 e acrescenta `nome` e
     * `cpf_solicitante`, os três recusados por este endpoint.
     */
    public function params(array $alvo): array
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        return Documento::ehCpf($documento)
            ? ['cpf' => $documento]
            : ['cnpj_raiz' => substr($documento, 0, 8)];
    }

    /**
     * Duas pré-condições, as duas billable-safe: TRT com endpoint digital, e documento do alvo.
     * A raiz sai de qualquer CNPJ (inclusive o alfanumérico, via `Documento::normalizar`), mas um
     * documento truncado no cadastro geraria raiz curta e `606` pago — por isso o tamanho é
     * conferido aqui e não lá na frente.
     */
    public function aplicavelPara(array $alvo): bool
    {
        if ($this->trtPara($alvo) === null) {
            return false;
        }

        $documento = Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? ''));

        return strlen($documento) === 11 || strlen($documento) === 14;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        $uf = strtoupper(trim((string) ($alvo['uf'] ?? '')));

        if ($this->trtPara($alvo) === null) {
            if ($uf === 'SP' && trim((string) ($alvo['municipio'] ?? '')) === '') {
                return 'A CEAT eletrônica em SP depende do município da sede para separar TRT2 '
                    .'(Grande São Paulo e Baixada Santista) de TRT15 (interior) — município '
                    .'indisponível no cadastro deste CNPJ.';
            }

            return 'O acervo ELETRÔNICO da Justiça do Trabalho só é consultável no TRT2 (Grande São '
                .'Paulo e Baixada Santista), no TRT7 (CE) e no TRT10 (DF/TO) — os demais tribunais '
                .'não publicam o serviço. A CEAT (processos físicos) e a CNDT seguem disponíveis.';
        }

        return 'A CEAT eletrônica exige o CPF ou CNPJ do consultado.';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.ceat_trt_digital', 1.00);
    }

    /**
     * Duas correções sobre a mãe, as duas MEDIDAS no smoke de 2026-09-09:
     *
     * 1. Se o agrupamento vier aninhado (o shape que o painel publica e a origem não produziu),
     *    reduz para `grupos_processos[]`, que é o que a mãe lê.
     * 2. **A contagem passa a descrever o que a certidão LISTA.** A origem mandou `57` em dois
     *    campos sobre 76 números distintos — o `57` é a contagem de VARAS. A mãe confia no campo
     *    da origem (`$data['total_processos'] ?? count(...)`) porque no CEAT físico ele não existe;
     *    aqui ele existe e mente, e num produto de due diligence subdeclarar ação trabalhista é
     *    pior que não responder. O comprovante arquivado preserva o texto original da origem.
     */
    protected function mapearSucesso(array $data): array
    {
        $doCnpj = is_array($data['processos_encontrados_cpf_cnpj'] ?? null)
            ? $data['processos_encontrados_cpf_cnpj']
            : [];

        $grupos = [];
        foreach ((array) ($doCnpj['lista_processos'] ?? []) as $grupo) {
            // Só reagrupa o que VEM agrupado. Se a origem um dia devolver a lista plana do
            // físico, o `else` preserva o número e a mãe segue lendo — degradar para "sem
            // processo" seria falso vazio sobre alvo positivo, o pior desfecho da CEAT.
            if (is_array($grupo)) {
                $grupos[] = [
                    'vara' => $grupo['vara'] ?? '',
                    'processos' => (array) ($grupo['processos'] ?? []),
                ];

                continue;
            }

            $grupos[] = ['vara' => '', 'processos' => [(string) $grupo]];
        }

        if ($grupos !== []) {
            $data['grupos_processos'] = $grupos;
            unset($data['processos_encontrados_cpf_cnpj']['lista_processos']);
        }

        $bloco = parent::mapearSucesso($data);

        // Reconta pelo que está na relação, e só quando há relação: sem grupos não há o que
        // recontar, e zerar aqui transformaria um nada-consta legítimo em "0 processos" onde a
        // origem talvez nem tenha respondido a contagem.
        $listados = $this->numerosListados($bloco['processos_por_vara'] ?? []);

        if ($listados > 0) {
            $bloco['total_processos'] = $listados;
            $bloco['processos_cnpj_quantidade'] = $listados;
        }

        return $bloco;
    }

    /**
     * Números de processo DISTINTOS na relação por vara. Distintos porque o mesmo processo pode
     * aparecer em dois grupos quando a ação muda de vara — contar repetido inflaria o risco, que
     * é o erro simétrico ao de subdeclarar.
     *
     * @param  list<array{vara: string, processos: list<string>}>  $porVara
     */
    private function numerosListados(array $porVara): int
    {
        $numeros = [];

        foreach ($porVara as $grupo) {
            foreach ((array) ($grupo['processos'] ?? []) as $processo) {
                $numeros[trim((string) $processo)] = true;
            }
        }

        unset($numeros['']);

        return count($numeros);
    }
}
