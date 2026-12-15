<?php

namespace App\Services\Consultas\Dto;

class ResultadoFonte
{
    /**
     * Vocabulário do bloco normalizado para "a fonte não chegou a consultar". Não é veredito sobre
     * o alvo — INDETERMINADO e NAO_ENCONTRADA ficam de fora de propósito: aqueles são desfechos.
     */
    private const STATUS_SEM_RESPOSTA = ['NAO_CONSULTADA', 'INDISPONIVEL'];

    public function __construct(
        public readonly string $chave,
        public readonly array $dados,
        public readonly string $status,
        public readonly float $custoCreditos = 0,
        public readonly ?string $mensagem = null,
        /** `header.billable` do provedor nesta tentativa. Ver RespostaProvider::$billable. */
        public readonly ?bool $billable = null,
        /** Código do provedor (ex.: 615). Necessário para separar falha permanente de transitória. */
        public readonly ?int $codigo = null,
        /**
         * A fonte pode ser retestada sozinha? `false` para fonte cuja repetição gasta dinheiro NA
         * ORIGEM (emolumento de cartório) — ver `FonteNaoIdempotente`. Default `true` porque é o
         * comportamento de todas as fontes anteriores a 2026-08-11.
         */
        public readonly bool $retestavel = true,
    ) {}

    /**
     * A fonte ENTREGOU uma resposta sobre o alvo?
     *
     * 🔴 Bloco não-vazio NÃO é resposta. Desde que `CndFederalDiretaFonte::normalizar()` passou a
     * produzir bloco também no `retry` (para a fonte não SUMIR da tela — lote 564), "tem bloco"
     * deixou de significar "entregou": o bloco existe para a TELA, o status é que diz se houve
     * resposta. Sem esta separação o lote 571 marcou a pendência como entregue, mandou o e-mail
     * "Resultado disponível" e escondeu o botão de reconsulta sobre uma CND que nunca foi emitida.
     *
     * `apenasNaoConsulta()` cobre o espelho disso nas fontes Direct Data (bloco `NAO_CONSULTADA`).
     */
    public function entregouResposta(): bool
    {
        return ! empty($this->dados)
            && ! $this->apenasNaoConsulta()
            && in_array($this->status, ['sucesso', 'nao_encontrado', 'indeterminado', 'erro_participante'], true);
    }

    public function ehFalhaEstornavel(): bool
    {
        // Classe `retry` (timeout/instabilidade do provedor, ex. código 600) também é estornável:
        // o cliente não recebeu o dado, então o valor volta no fechamento do lote (igual `fatal`).
        // Base econômica da reconsulta com desconto (docs/_arquivo/superpowers/specs/2026-06-24-reconsulta-fontes-falha-design.md).
        if (in_array($this->status, ['fatal', 'retry'], true)) {
            return true;
        }

        // 🔴 AUTORIZAÇÃO PENDENTE É FALHA NOSSA, e por isso estorna — mesmo sendo
        // `erro_participante`, que como regra NÃO estorna.
        //
        // A regra geral está certa: `erro_participante` significa que alguém respondeu recusando os
        // DADOS DO ALVO, e aí cobrar é justo. Este caso não é isso. O `620` de autorização diz que
        // a NOSSA credencial ainda não foi autorizada no portal do órgão — o alvo não tem defeito
        // nenhum, e o cliente não recebeu documento algum.
        //
        // Medido no lote 433 (2026-08-28, `sefaz/mg/certidao-debitos`): o cliente pagou R$ 0,40 e
        // recebeu "Autorize uma vez o acesso". Vale igual para o SIGEF, que tem o mesmo `620`.
        // Mesmo princípio do captcha não resolvido no `RpaTjmgProvider`: falha nossa devolve o
        // dinheiro e nunca vira veredito sobre o alvo.
        return $this->autorizacaoPendente();
    }

    /**
     * O bloco normalizado declarou AUTORIZAÇÃO PENDENTE?
     *
     * Lê do DADO já normalizado (a fonte é quem sabe distinguir o `620` de autorização do `620`
     * genérico de "o órgão recusou"), nunca do código sozinho — mandar "vá autorizar" a quem tem
     * outro problema é o erro-espelho deste.
     */
    public function autorizacaoPendente(): bool
    {
        foreach ($this->dados as $bloco) {
            if (is_array($bloco) && ($bloco['status'] ?? null) === 'AUTORIZACAO_PENDENTE') {
                return true;
            }
        }

        return false;
    }

    /**
     * Todo bloco que esta fonte produziu diz que ela NÃO consultou?
     *
     * `FonteDirectDataBase::normalizar()` (e irmãs) mapeiam status não-sucesso para um bloco
     * `NAO_CONSULTADA` — que é conteúdo, mas não é resposta sobre o alvo. Sem esta pergunta, um
     * `400` da Direct Data num CPF malformado gravava a linha como `sucesso` (o bloco não é vazio)
     * e ainda pulava o `error_message`, então a tela mostrava verde sobre uma consulta que não
     * aconteceu. Lê do DADO normalizado, como `autorizacaoPendente()`.
     */
    public function apenasNaoConsulta(): bool
    {
        $blocos = 0;

        foreach ($this->dados as $chave => $bloco) {
            // `consultas_realizadas` é lista de chaves, não bloco de fonte.
            if ($chave === 'consultas_realizadas' || ! is_array($bloco)) {
                continue;
            }

            $blocos++;

            $morto = in_array($bloco['status'] ?? null, self::STATUS_SEM_RESPOSTA, true)
                || in_array($bloco['status_consulta'] ?? null, self::STATUS_SEM_RESPOSTA, true);

            if (! $morto) {
                return false;
            }
        }

        return $blocos > 0;
    }

    /**
     * A falha deve ser PENDURADA (retém o dinheiro e retesta sozinha) em vez de estornada na hora?
     * Spec: docs/plataforma/camada-consultas/saude-fontes.md.
     *
     * Só entra o que o provedor NÃO faturou: aí ele mesmo admite que não entregou, a culpa é da
     * origem e retestar tem chance real de virar `200`. Falha faturada (606/607/608/619/620)
     * significa que alguém respondeu recusando os dados do alvo — retestar sozinho queimaria
     * R$ 0,24 por rodada para sempre sem nunca mudar de resposta, então segue no caminho de hoje
     * (estorno + reconsulta manual paga).
     *
     * Código permanente (602/603: slug fora do catálogo, serviço não habilitado na conta) também
     * fica de fora: não se cura por sonda, e pendurar só atrasaria o estorno do cliente em 2 dias.
     */
    public function ehPenduravel(): bool
    {
        // Fonte não idempotente NUNCA pendura: pendurar é justamente autorizar o reteste sozinho, e
        // repetir um `matric/pedido` protocola outro ato no cartório e paga o emolumento de novo.
        // O `605` é o caso perigoso — volta `billable: false` (parece reteste seguro) mas só diz
        // que a RESPOSTA não chegou, não que o cartório deixou de processar.
        if (! $this->retestavel) {
            return false;
        }

        // Fonte com custo por tentativa e taxa baixa (SIGEF, 15/12/2026): repete no job e para ali.
        // Oito retestes de pendência passariam do que o cliente paga no plano de maior desconto.
        if (in_array($this->chave, (array) config('consultas.saude.sem_pendencia', []), true)) {
            return false;
        }

        // 🔴 `fatal` NUNCA pendura — é a classe do que NÃO se cura sozinho.
        //
        // O critério da pendura é "retestar tem chance real de virar 200", e por construção `fatal`
        // não tem: contrato da origem mudou, documento recusado, trava de ato fechada. O que a
        // pendura cobre é `retry`, a instabilidade transitória.
        //
        // Medido na CNDT em 2026-09-14: 5 CNPJs de dígito verificador inválido viraram pendência e
        // a sonda passou o dia batendo numa porta que jamais abriria — segurando R$ 0,40 de cada
        // cliente por 63 h antes de estornar, e derrubando a fonte a cada volta. Estornar na hora é
        // o desfecho honesto: o cliente recebe o dinheiro agora e a mensagem do que corrigir.
        //
        // Mesma razão pela qual o código permanente (602/603) já ficava de fora, logo abaixo.
        if ($this->status === 'fatal') {
            return false;
        }

        // Autorização pendente NÃO se cura por sonda: só o titular do login resolve, no portal do
        // órgão. Pendurar queimaria R$ 0,28 por rodada para sempre — estorna e acabou.
        if (! $this->ehFalhaEstornavel() || $this->billable === true || $this->autorizacaoPendente()) {
            return false;
        }

        $permanentes = (array) config('consultas.saude.codigos_permanentes', [602, 603]);

        return $this->codigo !== null && ! in_array($this->codigo, $permanentes, true);
    }
}
