<?php

namespace App\Services\Api;

/**
 * Base das duas APIs do RI Digital do ONR: a visualização de matrícula e a certidão de inteiro
 * teor. Mesmo portal, mesma conta pré-paga, mesmo endereçamento do imóvel — o que muda é a fé
 * pública, o prazo e o preço.
 *
 * 🔴 **Aqui a origem é o CARTÓRIO, e a InfoSimples é o transporte.** É a diferença que autoriza
 * estas duas a existirem no catálogo enquanto as 83 fontes revendidas ficam de fora: quem paga o
 * emolumento é a NOSSA conta no portal, quem carrega o bloqueio de duplicata da conta PJ é a
 * plataforma, quem arquiva o PDF antes de a URL expirar somos nós, e quem reconcilia pedido órfão
 * depois de um `605` é o nosso motor. O cliente não consegue comprar isso direto da InfoSimples
 * sem montar a mesma operação.
 *
 * Contratos medidos, autoridade sobre parâmetro:
 * - `docs/provedores/infosimples/registradores-matric.md`
 * - `docs/provedores/infosimples/registradores-certid.md`
 *
 * Fontes no motor: {@see \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte} e
 * {@see \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte}.
 */
abstract class EspecificacaoRiDigital extends EspecificacaoApiBase
{
    /** "a visualização" / "a certidão" — entra no texto corrido das notas compartilhadas. */
    abstract protected function artigoNome(): string;

    /**
     * Cobertura é POR CARTÓRIO, não por UF: quem decide se atende é a cotação da tabela daquele
     * RI. Publicar 27 UFs seria prometer 3.567 serventias que ninguém mediu — por isso `BR`, com
     * a nota "quem responde é o orçamento".
     */
    protected function jurisdicao(): array
    {
        return ['BR'];
    }

    public function orgao(): array
    {
        return \App\Support\RegistroImoveisApresentacao::marca();
    }

    protected function nomeOrgao(): string
    {
        return 'Registro de Imóveis (Registro de Imóveis)';
    }

    protected function siteOrgao(): ?string
    {
        return 'https://www.registradores.onr.org.br/';
    }

    /**
     * Os 5 parâmetros que endereçam o pedido. Iguais nas duas APIs — o `matric/pedido` e o
     * `certid/pedido` divergem no resto, nunca aqui.
     *
     * 🔴 `cpf_cnpj` é o CONSULENTE (a quem a consulta fica associada na sua conta), não o dono do
     * imóvel. Quem endereça o documento são os quatro campos `imovel_*`.
     *
     * @return list<array{nome: string, tipo: string, obrigatorio: bool, descricao: string, exemplo?: mixed}>
     */
    protected function parametrosDoImovel(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 O CONSULENTE, não o dono do imóvel. É a quem a consulta fica associada na '
                    .'sua conta e no seu extrato — o documento sai do imóvel, não deste CPF/CNPJ. Aceita com '
                    .'ou sem máscara.',
                'exemplo' => '12345678000190',
            ],
            [
                'nome' => 'imovel_matricula',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => 'Número da matrícula OU o CNM (Código Nacional de Matrícula). Zeros à esquerda '
                    .'são aceitos.',
                'exemplo' => '21916',
            ],
            [
                'nome' => 'imovel_cartorio',
                'tipo' => 'integer',
                'obrigatorio' => true,
                'descricao' => '🔴 O NÚMERO do registro de imóveis, inteiro: `1` para o 1º RI. Mandar '
                    .'"1º RI - Taquaritinga" é `607` faturado pela origem.',
                'exemplo' => 1,
            ],
            [
                'nome' => 'imovel_municipio',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => '🔴 Município DO CARTÓRIO, não do imóvel. Medido em 2026-08-11: um imóvel de '
                    .'Fernando Prestes está matriculado no RI de Taquaritinga. Errar aqui não protocola nada '
                    .'— a cotação falha e a consulta fica indisponível sem cobrar.',
                'exemplo' => 'Taquaritinga',
            ],
            [
                'nome' => 'imovel_uf',
                'tipo' => 'string(2)',
                'obrigatorio' => true,
                'descricao' => 'UF do cartório.',
                'exemplo' => 'SP',
            ],
        ];
    }

    /**
     * Notas que valem para as duas: dinheiro, endereçamento e o bloqueio que é da conta.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    protected function notasDoRiDigital(): array
    {
        return [
            [
                'titulo' => 'Quando consultar novamente',
                'nivel' => 'info',
                'paragrafos' => [
                    'Enquanto a resposta for 202, aguarde `data[0].intervalo_consulta_segundos` '
                        .'(10 segundos) e faça GET /v1/consultas/{protocolo}. A recomendação também '
                        .'vale quando o documento estiver em emissão e no download ainda não disponível.',
                    'O GET lê o pedido existente, sem cobrar novamente. Não repita o POST para '
                        .'acompanhar. O intervalo de checagem não é o prazo de emissão do cartório.',
                ],
            ],
            [
                'titulo' => 'Cada chamada gasta emolumento de cartório, e não tem desfazer',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O preço não é tarifa nossa: é o emolumento que o registro de imóveis cobra, fixado por '
                        .'tabela estadual, mais a nossa margem. Ele sai da nossa conta pré-paga no portal no '
                        .'momento do pedido, e ato registral não estorna.',
                    $this->slug() === 'certidao-inteiro-teor'
                        ? 'O cabeçalho `Idempotency-Key` é opcional no inteiro teor. Sem ele, o mesmo corpo '
                            .'na mesma conta reaproveita o pedido por '.(int) config('api.idempotencia.janela_horas', 24)
                            .' horas, sem outra emissão ou cobrança. Um UUID novo pede outra emissão.'
                        : '🔴 Por isso `Idempotency-Key` é obrigatória. Mesma chave devolve a mesma resposta, sem '
                            .'protocolar de novo e sem cobrar de novo. Chave nova é pedido novo, ainda que o '
                            .'imóvel seja o mesmo.',
                    'Cuidado com retry automático de biblioteca HTTP: um timeout do SEU lado não significa '
                        .'que o pedido não saiu do nosso — significa que você não viu a resposta. Reenvie os '
                        .'mesmos dados e, se enviou uma chave, mantenha a MESMA chave.',
                ],
            ],
            [
                'titulo' => 'O preço só se sabe orçando — varia por cartório',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Não existe tabela nacional. O emolumento muda por estado e por serventia, então o valor '
                        .'publicado no card é PISO ("a partir de"), nunca o preço do seu pedido.',
                    'Use `POST /v1/orcamento'.$this->caminhoSufixo().'` com os mesmos quatro campos do '
                        .'imóvel: ele cota na origem, não cobra e devolve `preco.total` com `estimado: true`. '
                        .'É o único número que bate com a fatura.',
                    '🔴 Cartório que não cota não é vendido. Município escrito errado, serventia inexistente '
                        .'ou tabela indisponível fazem a consulta responder `602` (indisponível) SEM chamar a '
                        .'origem e SEM cobrar — em vez de protocolar um pedido que ninguém sabe quanto custa.',
                ],
            ],
            [
                'titulo' => 'O bloqueio de pedido repetido é da CONTA, não da sua',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O serviço de registro de imóveis recusa um segundo pedido da mesma matrícula, no mesmo cartório, enquanto o '
                        .'anterior estiver vigente. A recusa vem faturada pela origem e não entrega documento '
                        .'nenhum — por isso nós barramos antes, e a resposta é `602` sem cobrança.',
                    '🔴 A plataforma opera com UMA conta no portal para toda a carteira. Isso significa que '
                        .'um pedido feito por outro cliente nosso, do mesmo imóvel, bloqueia o seu enquanto '
                        .'estiver vigente. A janela em uso é de '
                        .(int) config('consultas.registradores.janela_bloqueio_dias', 7).' dias, e ela é '
                        .'estimativa: o portal não devolve o prazo real de vigência.',
                    'A resposta diz a data a partir da qual o pedido volta a ser aceito. Se o volume do seu '
                        .'produto tornar isso frequente, o caminho é uma credencial dedicada no portal — fale '
                        .'com o suporte antes de escalar.',
                ],
            ],
            [
                'titulo' => 'O link da origem morre em 7 dias — use o nosso',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A URL do PDF que o cartório devolve é assinada e expira: medido em 2026-08-11, '
                        .'validade de 7 dias. Guardar essa URL e abrir semanas depois entrega link morto de '
                        .'um documento que já custou emolumento.',
                    'Nós arquivamos os bytes na entrega. Use `documento_url` da resposta — ela aponta para o '
                        .'nosso arquivo, autentica com o mesmo Bearer e não expira. `site_receipts[]` '
                        .'continua trazendo a URL da origem para conferência.',
                ],
            ],
        ];
    }

    /** `/visualizacao-matricula` — sufixo comum ao caminho da consulta e ao do orçamento. */
    private function caminhoSufixo(): string
    {
        return '/'.$this->slug();
    }

    /**
     * Teto de espera da origem, medido: o slug do pedido roda com 540 s
     * (`consultas.infosimples.timeout_por_slug`). Latência típica NÃO foi medida por nós — o
     * painel da InfoSimples publica média de 155,3 s para o `matric/pedido`, que é número deles.
     *
     * @return array{latencia_p50_s: int|null, latencia_p95_s: int|null, teto_hora: int|null, timeout_maximo_s: int|null, intervalo_consulta_segundos: int}
     */
    public function limites(): array
    {
        // Latência MEDIDA vem da base (`LatenciaFonteService`); aqui só o teto, que é decisão nossa
        // e não observação: 540 s é o timeout do slug do pedido em
        // `consultas.infosimples.timeout_por_slug`, e subir dele faz o worker matar o job — que com
        // retry protocolaria um SEGUNDO ato registral, pago.
        // ⚠️ `array_merge`, nunca o operador `+`: o `+` NÃO sobrescreve chave que já existe, e a do
        // pai vem com `timeout_maximo_s => null` — o 540 era silenciosamente descartado.
        return array_merge(parent::limites(), [
            'timeout_maximo_s' => 540,
            // Reconsulta local do mesmo protocolo; não repete o pedido no cartório.
            'intervalo_consulta_segundos' => 10,
        ]);
    }
}
