<?php

namespace App\Services\Consultas\Dto;

class RespostaProvider
{
    public function __construct(
        public readonly string $status,   // sucesso|nao_encontrado|indeterminado|erro_participante|retry|fatal|aguardando
        public readonly int $httpCode,
        public readonly array $raw,
        public readonly ?string $mensagem = null,
        /**
         * `header.billable` do provedor: a tentativa FOI faturada?
         *
         * É o sinal primário da saúde da origem (docs/plataforma/camada-consultas/saude-fontes.md), não o código:
         * `false` = o provedor admite que não entregou ⇒ a origem caiu; `true` = alguém do outro
         * lado respondeu ⇒ a origem está viva e o que não bate é o dado do alvo (606/607/608/619/
         * 620). `null` = o provedor não informou (resposta malformada, provedor gratuito): conta
         * como não-faturado, porque a única leitura segura de um erro sem cabeçalho é falha de
         * transporte/origem.
         *
         * ⚠️ Nunca inferir cobrança pelo código — regra canônica de docs/provedores/infosimples/README.md.
         */
        public readonly ?bool $billable = null,
        /** `header.price` do provedor, em R$ (o que a chamada custou de fato). */
        public readonly ?float $price = null,
        /**
         * Páginas que a ORIGEM devolveu, com a procedência de cada uma (URL, método, params,
         * HTTP, bytes, SHA-256 e o HTML cru).
         *
         * 🔴 **Não é `raw` e não vai para o banco.** `raw` é o que a Fonte normaliza e persiste em
         * `resultado_dados`; isto aqui é evidência bruta, que o `ProcessarConsultaJob` arquiva em
         * disco e transforma em comprovante. Guardar HTML de portal em jsonb incharia a linha do
         * resultado sem nenhum ganho de consulta.
         *
         * Preenche quem NÃO recebe documento da origem — quem tem `site_receipt` já entrega o
         * documento do próprio órgão e não precisa disto. São duas famílias, com formas diferentes:
         *
         *  - origem raspada (CETESB, SIAM/MG): a evidência é a TELA, na chave `html`;
         *  - origem que fala API (Portal da Transparência/CGU): não existe tela, a evidência é o
         *    payload, na chave `corpo`, com `formato: 'json'`.
         *
         * `formato` (default `html`) decide a extensão do arquivo e se a página pode virar imagem
         * — fotografar JSON e legendá-lo "a tela da origem" seria inventar uma tela.
         *
         * @var list<array<string, mixed>>
         */
        public readonly array $paginas = [],
        /**
         * A ORIGEM respondeu — dito pelo provider, não deduzido.
         *
         * 🔴 Existe porque `billable` só sabe responder isso para quem COMPRA a chamada. Robô
         * nosso não compra nada: `billable` é `false` em todo desfecho, inclusive quando a origem
         * atendeu na hora e recusou o ALVO ("O CNPJ / CPF informado é inválido"). O breaker lia
         * esse `false` como "a origem caiu" e tirava a fonte da venda para a base inteira porque
         * três documentos tinham dígito verificador ruim — foi o incidente da CNDT em 2026-09-14,
         * com 3 alvos derrubando a fonte em 3 segundos e a sonda mantendo-a fora o dia todo.
         *
         * `true` = alguém do outro lado falou, seja qual for o veredito ⇒ **não vota no breaker**.
         * `null` (default) = o provider não se pronuncia e vale a regra de sempre (`status` de
         * origem viva ou `billable`), para nenhum provider existente afrouxar sozinho.
         *
         * ⚠️ Só marque `true` quem tem PROVA de resposta da origem: um HTTP de erro do servidor,
         * um `504` do proxy ou um timeout não são resposta — são justamente a queda que o breaker
         * precisa enxergar.
         */
        public readonly ?bool $origemRespondeu = null,
        /**
         * Repetir agora dá o MESMO erro, e a repetição custa. Tira a falha do auto-retry e da fila de
         * pendências: o valor volta ao cliente na hora e reconsultar fica para quem quiser pedir.
         *
         * Só para falha determinística com prova. Nasceu do TJBA PJe (lote 1170, 23/11/2026): a soma
         * das fatias não fechou nas seis tentativas, R$ 1,50 de captcha cada.
         */
        public readonly bool $semRetentativa = false,
    ) {}

    /**
     * A tentativa foi faturada pelo provedor? `null` (não informado) conta como NÃO faturada —
     * ver a nota de `$billable`.
     */
    public function foiFaturada(): bool
    {
        return $this->billable === true;
    }
}
