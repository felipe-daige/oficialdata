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
        return \App\Support\RegistroImoveisApresentacao::marcaApi();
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
     * Os parâmetros que endereçam o pedido. Iguais nas duas APIs — o `matric/pedido` e o
     * `certid/pedido` divergem no resto, nunca aqui.
     *
     * 🔴 `cpf_cnpj` é o CONSULENTE (a quem a consulta fica associada na sua conta), não o dono do
     * imóvel. Quem endereça o documento são os campos `imovel_*`, e desde 29/10/2026 por quatro
     * caminhos ({@see \App\Services\Consultas\Cartorio\ResolvedorEnderecoImovel}): o número do RI
     * deixou de ser obrigatório porque exigi-lo de quem só tem o CNS forçava adivinhação — e
     * serventia adivinhada errado é emolumento pago no cartório errado, sem estorno.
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
                    .'sua conta e no seu extrato, o documento sai do imóvel, não deste CPF/CNPJ. Aceita com '
                    .'ou sem máscara.',
                // 🔴 CNPJ VÁLIDO no dígito verificador. Até 29/10/2026 o exemplo era
                // `12345678000190`, que o nosso `Cnpj::valido()` recusa: quem copiava a doc
                // literalmente levava `422 Documento inválido` e achava que a API estava fora.
                'exemplo' => '19131243000197',
            ],
            [
                'nome' => 'imovel_matricula',
                'tipo' => 'string',
                'obrigatorio' => true,
                // 🔴 Lote #1151 (20/11/2026): o CPF do consulente veio também neste campo, e o erro
                // só apareceu na confirmação do ONR. Hoje é recusado na entrada
                // (`Support\Consultas\MatriculaIgualDocumento`); a frase avisa antes da chamada.
                'descricao' => 'Número da matrícula OU o CNM (Código Nacional de Matrícula). Zeros à esquerda '
                    .'são aceitos. Não é o CPF/CNPJ: matrícula igual ao `cpf_cnpj` é recusada sem cobrança. '
                    // Medido em 21/11/2026 (`Support\Consultas\MatriculaVm`): o formulário da
                    // visualização lê mais de 7 caracteres como CNM; o do inteiro teor, não.
                    .'Na visualização, número com mais de 7 dígitos só vale como CNM completo (16 dígitos).',
                'exemplo' => '21916',
            ],
            [
                'nome' => 'imovel_cns',
                'tipo' => 'string(6)',
                'obrigatorio' => false,
                // 🔴 SEM `exemplo`, de propósito. O bloco de exemplos é copiado inteiro, e com um
                // valor aqui ele passaria a descrever um payload que mistura DOIS endereçamentos
                // (CNS + trio) — que é exatamente o que a chamada recusa. O formato vai no texto;
                // o exemplo executável continua sendo um só, o do trio.
                'descricao' => '🔴 **Alternativa ao trio, não um campo a mais.** Envie **ou** `imovel_cns` '
                    .'**ou** `imovel_cartorio` + `imovel_municipio` + `imovel_uf`: nunca os dois: se '
                    .'apontarem para serventias diferentes a chamada é recusada sem cobrança, em vez de '
                    .'escolhermos por você. CNS é o código do CNJ da serventia, 6 dígitos (formato '
                    .'`062661`), e endereça o pedido sozinho. Vem de `GET /v1/cartorios`, da Pesquisa Prévia '
                    .'de Bens ou do próprio CNM. Pelo mesmo motivo, não o combine com um CNM de outra '
                    .'serventia em `imovel_matricula`.',
            ],
            [
                'nome' => 'imovel_cartorio',
                'tipo' => 'integer',
                // Opcional desde 29/10/2026: o endereçamento virou quatro caminhos, e exigir o
                // número do RI obrigava quem só tem o CNS (ou o CNM) a adivinhá-lo — adivinhação
                // que, errada, é emolumento pago no cartório errado e sem estorno.
                'obrigatorio' => false,
                'descricao' => '🔴 O NÚMERO do registro de imóveis, inteiro: `1` para o 1º RI. Mandar '
                    .'"1º RI - Taquaritinga" é `607` faturado pela origem. Quatro maneiras de endereçar o '
                    .'pedido, nesta ordem de precedência: (1) este campo com `imovel_municipio` e '
                    .'`imovel_uf`, que é o contrato de sempre; (2) `imovel_cns`; (3) um CNM em '
                    .'`imovel_matricula`, que já carrega a serventia; (4) `imovel_municipio` + '
                    .'`imovel_uf` quando o município tem UMA só serventia. Para descobrir o número, e a '
                    .'grafia exata do município, , use `GET /v1/cartorios`, que é gratuito.',
                'exemplo' => 1,
            ],
            [
                'nome' => 'imovel_municipio',
                'tipo' => 'string',
                // Opcional desde 29/10/2026, pelo mesmo motivo do `imovel_cartorio`: quem endereça
                // por `imovel_cns` ou por CNM não manda nenhum dos três, e publicar "obrigatório"
                // seria publicar um contrato que a própria feature contradiz.
                'obrigatorio' => false,
                'descricao' => '🔴 Município DO CARTÓRIO, não do imóvel. Medido em 2026-08-11: um imóvel de '
                    .'Fernando Prestes está matriculado no RI de Taquaritinga. Errar aqui não protocola nada '
                    .', a cotação falha e a consulta fica indisponível sem cobrar. **Necessário em dois dos '
                    .'quatro caminhos**: com `imovel_cartorio` + `imovel_uf` (o contrato de sempre) e com '
                    .'`imovel_uf` sozinho, quando o município tem UMA só serventia. Endereçando por '
                    .'`imovel_cns` ou por CNM, não envie, nós preenchemos com a grafia medida, que é a que '
                    .'a origem aceita. A grafia exata de cada serventia está em `GET /v1/cartorios`.',
                'exemplo' => 'Taquaritinga',
            ],
            [
                'nome' => 'imovel_uf',
                'tipo' => 'string(2)',
                'obrigatorio' => false,
                'descricao' => 'UF do cartório. Mesma regra do `imovel_municipio`: necessário quando o '
                    .'endereçamento é pelo número do RI ou por município de serventia única, dispensável '
                    .'quando você manda `imovel_cns` ou um CNM.',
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
                    'Basta enviar token e dados. Cada POST inicia uma nova consulta, '
                        .'mesmo para o mesmo imóvel. As travas internas protegem o processamento do pedido aceito. '
                        .'Para acompanhar, use GET no protocolo recebido.',
                    'Cuidado com retry automático de biblioteca HTTP: um timeout do SEU lado não significa '
                        .'que o pedido não saiu do nosso, significa que você não viu a resposta. Confira o '
                        .'histórico antes de reenviar; se enviou uma chave opcional, mantenha a MESMA chave.',
                ],
            ],
            [
                'titulo' => 'Quatro maneiras de endereçar, e a ambiguidade é recusada, não chutada',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O pedido vai a UMA serventia. Diga qual por um destes caminhos, nesta ordem de '
                        .'precedência: `imovel_cartorio` com `imovel_municipio` e `imovel_uf` (o contrato de '
                        .'sempre); `imovel_cns`, sozinho; um CNM em `imovel_matricula`, que já carrega o CNS '
                        .'da serventia; ou `imovel_municipio` + `imovel_uf` quando o município tem UMA só '
                        .'serventia medida. Nos três últimos, nós preenchemos os campos do cartório e o '
                        .'`POST /v1/orcamento` enxerga exatamente o mesmo endereço que a consulta vai usar.',
                    '🔴 Quando não dá para decidir, município com várias serventias, CNS que não achamos, '
                        .'serventia sem número de ordem no portal: , a resposta é `602` SEM cobrança e '
                        .'`errors[]` diz o que fazer: o campo que falta, ou o motivo com os candidatos '
                        .'medidos quando o endereço veio completo e ainda assim não fecha. Não escolhemos '
                        .'por você, porque o emolumento do cartório errado não volta. Para ver as serventias '
                        .'de uma cidade, cada uma com o seu `imovel_cartorio` e a grafia exata de '
                        .'`imovel_municipio` para copiar, chame `GET /v1/cartorios`: é gratuito e não fala '
                        .'com o cartório.',
                    'O município é o da SERVENTIA, não o do imóvel, e não alargamos a busca para o '
                        .'vizinho: um imóvel de Fernando Prestes é registrado em Taquaritinga. Se você só '
                        .'tem o imóvel ou o dono, comece pela Pesquisa Prévia de Bens, que devolve o CNS e a '
                        .'matrícula, e com o CNS o endereçamento acaba.',
                ],
            ],
            [
                'titulo' => 'O preço só se sabe orçando: varia por cartório',
                'nivel' => 'critico',
                'paragrafos' => [
                    'Não existe tabela nacional. O emolumento muda por estado e por serventia, então o valor '
                        .'publicado no card é PISO ("a partir de"), nunca o preço do seu pedido.',
                    'Use `POST /v1/orcamento'.$this->caminhoSufixo().'` com os mesmos quatro campos do '
                        .'imóvel: ele cota na origem, não cobra e devolve `preco.total` com `estimado: true`. '
                        .'É o único número que bate com a fatura.',
                    '🔴 Cartório que não cota não é vendido. Município escrito errado, serventia inexistente '
                        .'ou tabela indisponível fazem a consulta responder `602` (indisponível) SEM chamar a '
                        .'origem e SEM cobrar, em vez de protocolar um pedido que ninguém sabe quanto custa.',
                ],
            ],
            [
                'titulo' => 'O bloqueio de pedido repetido é da CONTA, não da sua',
                'nivel' => 'critico',
                'paragrafos' => [
                    'O serviço de registro de imóveis recusa um segundo pedido da mesma matrícula, no mesmo cartório, enquanto o '
                        .'anterior estiver vigente. A recusa vem faturada pela origem e não entrega documento '
                        .'nenhum, por isso nós barramos antes, e a resposta é `602` sem cobrança.',
                    '🔴 A plataforma opera com UMA conta no portal para toda a carteira. Isso significa que '
                        .'um pedido feito por outro cliente nosso, do mesmo imóvel, bloqueia o seu enquanto '
                        .'estiver vigente. A janela em uso é de '
                        .(int) config('consultas.registradores.janela_bloqueio_dias', 7).' dias, e ela é '
                        .'estimativa: o portal não devolve o prazo real de vigência.',
                    'A resposta diz a data a partir da qual o pedido volta a ser aceito. Se o volume do seu '
                        .'produto tornar isso frequente, o caminho é uma credencial dedicada no portal, fale '
                        .'com o suporte antes de escalar.',
                ],
            ],
            [
                'titulo' => 'O link da origem morre em 7 dias: use o nosso',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'A URL do PDF que o cartório devolve é assinada e expira: medido em 2026-08-11, '
                        .'validade de 7 dias. Guardar essa URL e abrir semanas depois entrega link morto de '
                        .'um documento que já custou emolumento.',
                    'Nós arquivamos os bytes na entrega. Use `documento_url` da resposta, ela aponta para o '
                        .'nosso arquivo, autentica com o mesmo Bearer e não expira. `site_receipts[]` '
                        .'continua trazendo a URL da origem para conferência.',
                ],
            ],
        ];
    }

    /**
     * Preço de REFERÊNCIA por UF, no avulso do canal API: o menor emolumento medido na UF
     * ({@see \App\Services\Consultas\Cartorio\EmolumentosOnr}) + execução + taxa da requisição,
     * pela mesma conta que debita ({@see \App\Support\Consultas\PrecoOnr::detalhar()}).
     *
     * Existe para a doc das três APIs do registro de imóveis ter a MESMA seção "Preço por UF"
     * (Felipe, 13/11/2026). Não substitui `precos()`: o card e a vitrine seguem com o piso
     * nacional em `BR`, e o menor valor daqui é esse mesmo piso. `null` = UF sem medição — sem
     * referência, o que não é o mesmo que indisponível; quem decide é o orçamento do imóvel.
     *
     * Fora da interface, como `cobertura()`: a view checa antes de usar.
     *
     * @return array<string, float|null>
     */
    public function precosReferenciaPorUf(): array
    {
        $chave = (string) $this->chaveFonte();
        $servico = $chave === 'registradores_matricula' ? 'visualizacao' : 'certidao';
        $execucao = (float) app(\App\Services\Admin\ComercialParametroService::class)
            ->valor('custo_api_repasse_cartorio', 0.48);
        $alvo = ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API];

        $out = [];
        foreach (\App\Services\Consultas\Cartorio\EmolumentosOnr::ufs() as $uf => $dados) {
            $valores = array_filter(
                array_column((array) ($dados['municipios'] ?? []), $servico),
                fn ($valor) => is_numeric($valor) && $valor > 0,
            );

            $out[(string) $uf] = $valores === []
                ? null
                : (float) \App\Support\Consultas\PrecoOnr::detalhar($chave, (float) min($valores), $execucao, $alvo)['total'];
        }
        ksort($out);

        return $out;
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
