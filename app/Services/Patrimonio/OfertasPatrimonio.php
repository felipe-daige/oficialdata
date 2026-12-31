<?php

namespace App\Services\Patrimonio;

use App\Jobs\CotarCartoriosRiJob;
use App\Models\BemEncontrado;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Support\Bem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * O próximo passo vendável a partir de um bem já localizado — a mesma resposta para as duas telas
 * que a fazem (`/app/bens/{alvo}` e o canvas de investigação).
 *
 * Existe porque a regra estava partida ao meio: o catálogo das ofertas morava no
 * `BuscaBensController` e o filtro por bem mais a montagem da URL com prefill moravam DENTRO da
 * blade do dossiê. Um segundo consumidor copiaria a metade que está no template, e as duas cópias
 * divergiriam na primeira mudança de regra — que aqui não é cosmética: prefill errado protocola no
 * cartório errado, e emolumento pago não estorna ([[feedback-fonte-unica-entre-features]]).
 *
 * 🔴 **Nada aqui cobra.** Toda oferta é um LINK para `/app/consultas` com a fonte marcada e os
 * campos do imóvel preenchidos. Quem cota e debita é o painel à la carte.
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md · docs/produtos/investigacao/README.md
 */
class OfertasPatrimonio
{
    public function __construct(private CatalogoFontesAvulsas $catalogo) {}

    /**
     * Catálogo bruto das ofertas, com preço real e a URL base. Não filtra por bem.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * Catálogo já montado nesta requisição, por documento + conta.
     *
     * 🔴 Sem isto o /grafo do quadro 20 (149 nós) levava ~10 s: cada bem e cada resultado de
     * consulta remontavam o catálogo inteiro, e cada preço relê usuário, conta e assinatura
     * (~8 mil queries). A classe é `scoped` no AppServiceProvider — uma instância por requisição
     * ou job da fila —, então o memo nunca atravessa contas nem sobrevive a uma troca de plano.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    private array $catalogoMemo = [];

    /**
     * Preço de cartório já calculado nesta requisição. O emolumento depende de UF, município,
     * cartório e serviço — não da matrícula —, e o quadro tem dezenas de bens no mesmo cartório.
     *
     * @var array<string, float|null>
     */
    private array $precoCartorioMemo = [];

    public function catalogo(string $documento, ?int $userId = null): array
    {
        $userId ??= Auth::id();

        return $this->catalogoMemo[$documento.'|'.(int) $userId] ??= $this->montarCatalogo($documento, $userId);
    }

    /** @return list<array<string, mixed>> */
    private function montarCatalogo(string $documento, ?int $userId): array
    {
        $itens = [];
        $fontes = collect($this->catalogo->grupos(userId: $userId))->flatMap(fn ($g) => $g['fontes'])->keyBy('chave');

        foreach ([
            'spu_certidao_imoveis' => [
                'titulo' => 'Certidão da SPU',
                'explicacao' => 'Transforma a ficha do imóvel da União em documento oponível, com '
                    .'código de controle e data de emissão. Mesma relação de imóveis, o que muda é '
                    .'ter um documento na mão.',
                'tipos' => [Bem::TIPO_IMOVEL_UNIAO],
                // Preço de tabela: a certidão da SPU não é repasse de emolumento.
                'preco_variavel' => false,
            ],
            'sigef_detalhes_parcela' => [
                'titulo' => 'Onde a fazenda está registrada',
                'explicacao' => 'A busca acha a parcela certificada, mas não diz o município nem o '
                    .'cartório, e sem os dois não dá para pedir a matrícula. Este passo traz os dois, '
                    .'mais a situação do registro no INCRA.',
                'tipos' => [Bem::TIPO_IMOVEL_RURAL],
                // Preço de tabela: é chamada de API, não emolumento de cartório.
                'preco_variavel' => false,
                // 🔴 Sem a flag, a URL sai só com `?fonte=&documento=` e a fonte reprova em
                // `aplicavelPara()` (exige `parcela_codigo`) — oferta que nunca executa.
                'prefill_imovel' => true,
                // 🔴 Some quando o dado já está no bem. Sem isto o dossiê seguia oferecendo o
                // aprofundamento por R$ 1,00 com o cartório já impresso logo acima — vender de
                // novo o que já foi entregue (visto no render de 2026-08-15).
                'ja_entregue_se' => 'cartorio',
            ],
            'sncr_ccir' => [
                'titulo' => 'CCIR: o cadastro do imóvel no INCRA',
                'explicacao' => 'Certificado de Cadastro de Imóvel Rural: área declarada, titulares '
                    .'e situação das taxas. É o passo seguinte ao detalhe da parcela, o código do '
                    .'imóvel no SNCR, que só o INCRA publica, já vai preenchido.',
                'tipos' => [Bem::TIPO_IMOVEL_RURAL],
                // Preço de tabela: é chamada de API, não emolumento de cartório.
                'preco_variavel' => false,
                // 🔴 Só existe DEPOIS do detalhe da parcela. `SncrCcirFonte::aplicavelPara()` exige
                // `codigo_imovel`, e esse código NÃO vem da descoberta: nasce em
                // `area_georreferenciada.codigo_imovel` do `sigef_detalhes_parcela`. Sem este gate a
                // oferta apareceria em toda fazenda recém-descoberta como um botão que abre o painel
                // com o campo obrigatório em branco — e o usuário não tem de onde tirá-lo.
                'exige_detalhe' => 'codigo_imovel',
                // 🔴 Some quando a fonte não está vendável. As ofertas antigas ficam visíveis mesmo
                // indisponíveis porque o painel de destino explica sozinho; esta não pode: enquanto
                // `sncr_ccir` não estiver em `ADVOCACIA_FONTES_PUBLICAS_LIBERADAS`, o link levaria a
                // um card em manutenção, que não tem checkbox — botão que a tela desenha e nunca
                // executa, exatamente o defeito que o `disponivel` da oferta em linha resolveu.
                'exige_disponivel' => true,
                'prefill_sncr' => true,
            ],
            'registradores_matricula' => [
                'titulo' => 'Visualização da matrícula',
                'explicacao' => 'Cópia digital da matrícula para conferência. Mostra titulares, atos '
                    .'e ônus registrados, mas não tem fé pública. Para pedir, informe matrícula, UF, '
                    .'município e número do Registro de Imóveis.',
                'botao' => 'Cotar visualização',
                // 🔴 Imóvel da União fica FORA: terreno de marinha e área de ocupação não têm
                // matrícula no registro de imóveis — o domínio é da União e o cadastro é o RIP.
                // Oferecer a matrícula ali venderia um documento que não existe para aquele bem.
                // A lista é a canônica do vocabulário: com a cópia local, o achado do ONR
                // (`imovel_matriculado`, 2026-08-29) perderia a oferta de matrícula — que é o
                // encadeamento inteiro do produto.
                'tipos' => Bem::TIPOS_IMOVEL_COM_MATRICULA,
                // 🔴 Leva matrícula/UF/município/cartório do BEM para o formulário. Sem isto a
                // tela imprimia "Matrícula 4528 · 1º Serviço Registral..." e mandava o usuário
                // redigitar tudo — inclusive DERIVAR que o cartório é o inteiro 1 a partir do
                // nome. Errar ali protocola no cartório errado e queima emolumento que não
                // estorna. O JS já documenta um caso: "Taquatiringa" no lote 302.
                'prefill_imovel' => true,
                // 🔴 Emolumento por cartório: sem município+cartório o `precoDe` cai no
                // `precoReferencia()`, que é PISO DE VITRINE, não preço. Exibi-lo como valor firme
                // foi o que fez um cliente pagar o piso de Belo Horizonte por um documento nunca
                // pedido (lote 297). A tela mostra "a partir de" e manda cotar no painel.
                'preco_variavel' => true,
            ],
            'registradores_certidao' => [
                'titulo' => 'Certidão de inteiro teor',
                'explicacao' => 'Documento oficial com o conteúdo integral da matrícula, assinado '
                    .'digitalmente pelo Registro de Imóveis e com fé pública. Para pedir, informe '
                    .'matrícula, UF, município e número do Registro de Imóveis.',
                'botao' => 'Cotar certidão',
                'tipos' => Bem::TIPOS_IMOVEL_COM_MATRICULA,
                // Mesmo imóvel e mesmo prefill da visualização, mas outro produto: emissão em
                // horas úteis e emolumento próprio, cotado antes de qualquer protocolo.
                'prefill_imovel' => true,
                'preco_variavel' => true,
            ],
            'confirmacao_veicular' => [
                'titulo' => 'De quem é este veículo hoje',
                'explicacao' => 'A busca por CPF lê uma base anual que não separa dono de ex-dono: '
                    .'o carro vendido há anos aparece na mesma relação do que o alvo dirige hoje. '
                    .'Esta consulta entra pela placa e diz quem consta como proprietário agora, com '
                    .'as restrições do registro e a data do último CRV.',
                'tipos' => [Bem::TIPO_VEICULO],
                // Consulta do plano do bot, não repasse de emolumento: preço de tabela.
                'preco_variavel' => false,
                'prefill_veiculo' => true,
                // 🔴 **Executa DENTRO do canvas, não manda para `/app/consultas`.** As ofertas de
                // imóvel são link por dois motivos que aqui não valem: matrícula é repasse de
                // emolumento (precisa cotar com o cartório escolhido) e o formulário do imóvel é
                // do painel. Esta tem preço fixo e UM parâmetro — a placa —, que já está no bem
                // que o usuário clicou. Mandar para outra tela pediria ao usuário que digitasse
                // o que a tela já sabe, e o tiraria da investigação no meio da linha de raciocínio.
                'execucao_inline' => true,
                // 🔴 Some depois de confirmada. Sem isto o canvas seguiria vendendo a mesma
                // resposta ao lado do proprietário já impresso na linha — o defeito que o
                // `ja_entregue_se` do detalhe da parcela existe para não repetir.
                'ja_entregue_se' => 'proprietario_nome',
            ],
        ] as $chave => $meta) {
            $marca = $this->catalogo->marcaOrgao($chave);
            $coberturas = collect($this->catalogo->especificidades($chave))
                ->filter(fn (array $item) => trim((string) ($item['modal'] ?? '')) !== '')
                ->map(fn (array $item) => [
                    'modal' => (string) $item['modal'],
                    'rotulo' => (string) ($item['rotulo'] ?? 'Ver cobertura'),
                    'texto' => (string) ($item['texto'] ?? ''),
                ])
                ->values()
                ->all();

            $restrita = ($fontes[$chave]['estado'] ?? null) === 'restrita';
            $acesso = $restrita ? array_intersect_key($fontes[$chave], array_flip(['estado', 'estado_label', 'pedir_acesso_url', 'nome'])) : [];
            $itens[] = $acesso + $meta + [
                'chave' => $chave,
                // 🔴 A oferta que executa em linha PRECISA saber se a fonte está liberada, senão a
                // tela desenha um botão que só devolve erro. As ofertas de link viviam sem isto
                // porque o painel de destino explica sozinho; um botão que consulta, não.
                'disponivel' => (bool) ($fontes[$chave]['selecionavel'] ?? false),
                'cota' => $fontes[$chave]['cota'] ?? $fontes[$chave]['cota_cartorio'] ?? null,
                'sensivel' => in_array($chave, $this->catalogo->chavesSensiveis(), true),
                'preco' => $restrita ? null : $this->catalogo->precoDe($chave, ['documento' => $documento], $userId),
                'url' => $restrita ? null : '/app/consultas?fonte='.$chave.'&documento='.$documento,
                'orgao_nome' => $marca['nome'],
                'orgao_logo' => $marca['logo'],
                'orgao_logo_fundo' => $marca['logo_fundo'],
                'coberturas' => $coberturas,
            ];
        }

        return $itens;
    }

    /**
     * As ofertas que fazem sentido PARA ESTE BEM, já com a URL preenchida.
     *
     * O filtro é por bem e não por tipo: o aprofundamento já comprado precisa sumir, senão o dossiê
     * vende de novo o detalhe da parcela com o cartório impresso logo acima.
     *
     * @param  list<array<string, mixed>>|null  $catalogo  reaproveite entre bens do mesmo alvo
     * @return list<array<string, mixed>>
     */
    public function paraBem(BemEncontrado $bem, string $documento, ?array $catalogo = null): array
    {
        if (! $bem->aceitaAprofundamento()) {
            return [];
        }

        $detalhes = (array) ($bem->detalhes ?? []);
        $registro = $bem->registro() ?? [];
        $saida = [];

        foreach ($catalogo ?? $this->catalogo($documento, $bem->user_id ? (int) $bem->user_id : null) as $oferta) {
            if (! in_array($bem->tipo, $oferta['tipos'], true)) {
                continue;
            }

            $chave = (string) $oferta['chave'];

            $jaEntregue = $oferta['ja_entregue_se'] ?? null;

            if ($jaEntregue !== null && trim((string) ($detalhes[$jaEntregue] ?? '')) !== '') {
                continue;
            }

            // Espelho do `ja_entregue_se`: oferta que depende de um identificador trazido por OUTRA
            // consulta só aparece quando esse dado já está no bem. É o encadeamento do produto
            // (descoberta → detalhe → documento) escrito como condição, e não como texto de ajuda.
            $exigeDetalhe = $oferta['exige_detalhe'] ?? null;

            if ($exigeDetalhe !== null && trim((string) ($detalhes[$exigeDetalhe] ?? '')) === '') {
                continue;
            }

            if (($oferta['estado'] ?? null) === 'restrita') {
                $saida[] = $oferta;

                continue;
            }

            if (($oferta['exige_disponivel'] ?? false) && ($oferta['disponivel'] ?? false) !== true) {
                continue;
            }

            $oferta['url'] = $this->url($oferta, $bem, $registro);

            if (isset(CartorioDaPrevia::servicos()[$chave])) {
                $oferta = $this->comPrecoDoCartorio($oferta, $chave, $bem, $registro, $documento);
            }

            // O que a execução em linha precisa mandar no POST canônico: a chave da fonte e o
            // parâmetro que o painel perguntaria. Sai do BEM, nunca de digitação — é o identificador
            // que a descoberta gravou, já canônico.
            if ($oferta['execucao_inline'] ?? false) {
                $oferta['chaves'] = [$chave];
                $oferta['parametros_automaticos'] = array_filter([
                    'placa' => $bem->tipo === Bem::TIPO_VEICULO ? trim((string) $bem->identificador) : null,
                ], fn ($v) => $v !== null && $v !== '');

                // Sem parâmetro não há execução em linha: cai para o link, onde o painel pergunta.
                // Silenciar isto desenharia um botão que chama a fonte sem o que ela exige — a
                // fonte reprovaria em `aplicavelPara()`, o lote cobraria e o job estornaria.
                if ($oferta['parametros_automaticos'] === []) {
                    $oferta['execucao_inline'] = false;
                }
            }

            // Rótulo com ressalva quando o INCRA certificou o georreferenciamento mas NÃO confirma
            // o vínculo com o cartório. Quem age lê o botão, não o parágrafo acima dele — e a
            // matrícula descreve o imóvel por confrontações antigas, que é justamente o que o
            // INCRA não conseguiu casar com o polígono.
            //
            // 🔴 Só a MATRÍCULA leva a ressalva. A condição era `prefill_imovel`, que o
            // `sigef_detalhes_parcela` também tem — e com um bem sem cartório as duas ofertas
            // saíam rotuladas "Ver a matrícula 45281 assim mesmo", uma delas prometendo um
            // documento que ela não entrega. Visto no render de 2026-08-23.
            $incraNaoConfirma = $chave === 'registradores_matricula' && ($registro['confirmado'] ?? null) === false;

            // 🔴 A ressalva mora no BOTÃO, não no título (2026-09-05). Ela ficava no `rotulo`, e o
            // rótulo é o TÍTULO da oferta nas duas telas — o que produzia "Ver a matrícula 4528
            // assim mesmo" como nome de um produto que se chama "Visualização da matrícula", e
            // deixava o canvas com um CTA genérico ("Cotar visualização") justamente no caso em
            // que o clique aposta emolumento. Separando os dois, o título volta a nomear o produto
            // (com o número da matrícula, que é o que o usuário procura) e a advertência vai para
            // onde a regra sempre quis que ela estivesse: quem age lê o botão.
            $oferta['rotulo'] = $oferta['titulo'].($incraNaoConfirma
                ? ' '.trim((string) ($registro['matricula'] ?? ''))
                : '');

            if ($incraNaoConfirma) {
                $oferta['botao'] = 'Cotar assim mesmo';
                // Versão curta para selo. A frase inteira continua em `ressalva`, ao lado do botão;
                // esta é a que cabe num chip sem virar parágrafo dentro de um chip.
                $oferta['alerta'] = 'O INCRA não confirma este registro';
            }

            // A frase mora aqui, não no template: as duas telas que vendem esta oferta precisam
            // dizer a MESMA coisa, e é ela que separa "documento que esclarece" de "documento que
            // pode descrever outro imóvel".
            $oferta['ressalva'] = match (true) {
                $incraNaoConfirma => 'O INCRA não confirma que esta matrícula é desta parcela: o '
                    .'documento pode descrever outro imóvel, e o emolumento não volta.',
                // 🔴 O município que o CCIR pede é o da SEDE DO IMÓVEL; o que este bem guarda é o do
                // CARTÓRIO (`registro.municipio_uf` do SIGEF), e a comarca do registro nem sempre é
                // o município da fazenda. Por isso ele NÃO viaja preenchido (ver `url()`) e a
                // ressalva diz por quê: `606` na InfoSimples é FATURADO.
                $chave === 'sncr_ccir' => 'O município do CCIR é o da sede do imóvel, não o do '
                    .'cartório: confira antes de executar: consulta recusada por município errado '
                    .'é cobrada do mesmo jeito.',
                default => null,
            };

            $saida[] = $oferta;
        }

        return $saida;
    }

    /**
     * A trava do job único mora no cache do Postgres. Pedida dentro da transação de quem monta o
     * quadro, uma trava já tomada abortava a transação inteira e a abertura do caso respondia 500
     * (caso 6 do Estúdio, 22/12/2026). Fora de transação, o pedido sai na hora.
     *
     * @param  array{uf: string, nome?: string, municipio?: string, numero?: int}  $local
     */
    private function cotar(array $local): void
    {
        DB::afterCommit(function () use ($local) {
            CotarCartoriosRiJob::dispatch([$local]);
        });
    }

    /**
     * Troca o piso nacional pelo preço REAL do cartório deste bem, quando dá para saber qual é.
     *
     * 🔴 Até 2026-09-24 as três telas que vendem visualização e inteiro teor (dossiê, canvas,
     * resultado da prévia) mostravam o `precoReferencia()` como "a partir de" — e o piso da certidão
     * era UM cartório de SP, acima do preço real no MS. Agora:
     *   - cartório identificado (município + nº do RI conferidos em `CartorioDaPrevia`) e cotação em
     *     cache → o valor do `precificar()`, o MESMO do checkout, com a margem do plano do dono;
     *     `preco_variavel = false`, e a URL leva município e cartório;
     *   - identificado mas sem cotação → segue o piso (agora o mínimo MEDIDO no país) e a cotação
     *     vai para a fila; a tela seguinte já mostra o valor;
     *   - não identificado → piso, e o painel cota depois da escolha. Nunca um número inventado.
     *
     * @param  array<string, mixed>  $oferta
     * @param  array<string, mixed>  $registro
     * @return array<string, mixed>
     */
    private function comPrecoDoCartorio(array $oferta, string $chave, BemEncontrado $bem, array $registro, string $documento): array
    {
        $uf = strtoupper(trim((string) $bem->uf));
        $municipio = trim((string) $bem->municipio);
        $numero = (int) ($registro['cartorio_numero'] ?? 0);

        if ($uf === '' || $municipio === '' || $numero <= 0) {
            $local = app(CartorioDaPrevia::class)->resolver($uf, (string) ($registro['cartorio'] ?? ''));
            if ($local['estado'] === CartorioDaPrevia::PENDENTE) {
                $this->cotar(['uf' => $uf, 'nome' => (string) ($registro['cartorio'] ?? '')]);
            }
            if ($local['estado'] !== CartorioDaPrevia::RESOLVIDO) {
                return $oferta;
            }
            [$municipio, $numero] = [(string) $local['municipio'], (int) $local['numero']];
        }

        $query = [];
        parse_str((string) parse_url((string) $oferta['url'], PHP_URL_QUERY), $query);
        $query += ['imovel_municipio' => $municipio, 'imovel_cartorio' => $numero];
        $oferta['url'] = strtok((string) $oferta['url'], '?').'?'.http_build_query($query);

        $servico = CartorioDaPrevia::servicos()[$chave];
        if (! app(CotacaoRiDigital::class)->jaCotado($uf, $municipio, $numero, $servico['servico'], $servico['tipo'])) {
            $this->cotar(['uf' => $uf, 'municipio' => $municipio, 'numero' => $numero]);

            return $oferta;
        }

        if (! $bem->user_id) {
            return $oferta;
        }

        $chaveMemo = implode('|', [$chave, (int) $bem->user_id, $documento, $uf, $municipio, $numero]);

        if (! array_key_exists($chaveMemo, $this->precoCartorioMemo)) {
            try {
                $this->precoCartorioMemo[$chaveMemo] = $this->catalogo->precificar([$chave], (int) $bem->user_id, [
                    'documento' => $documento,
                    'imovel_uf' => $uf,
                    'imovel_municipio' => $municipio,
                    'imovel_cartorio' => $numero,
                    'imovel_matricula' => (string) ($registro['matricula'] ?? ''),
                ])['precos'][$chave] ?? null;
            } catch (\Throwable) {
                $this->precoCartorioMemo[$chaveMemo] = null;
            }
        }

        $preco = $this->precoCartorioMemo[$chaveMemo];

        if ($preco !== null) {
            $oferta['preco'] = (float) $preco;
            $oferta['preco_variavel'] = false;
        }

        return $oferta;
    }

    /**
     * Anexa os dados do imóvel à URL da oferta que os aceita.
     *
     * 🔴 Só o que EXISTE viaja. Cartório sem ordinal derivável ("Serviço de Registro de Imóveis de
     * Caeté-MG") fica de fora e quem escolhe é o usuário: chutar o número protocola no cartório
     * errado, e emolumento pago não volta.
     *
     * @param  array<string, mixed>  $oferta
     * @param  array<string, mixed>  $registro
     */
    private function url(array $oferta, BemEncontrado $bem, array $registro): string
    {
        // 🔴 A placa é o identificador do bem, e é ela que torna a `confirmacao_veicular`
        // aplicável. Sai canônica (sem hífen) porque é assim que o `identificador` é guardado
        // desde a migration de 2026-08-27 — e é assim que o bot espera receber.
        if ($oferta['prefill_veiculo'] ?? false) {
            $placa = trim((string) $bem->identificador);

            return $placa === '' ? $oferta['url'] : $oferta['url'].'&'.http_build_query(['placa' => $placa]);
        }

        // 🔴 O CCIR entra pelo CÓDIGO DO IMÓVEL NO SNCR, que é outro espaço de nomes: não é o
        // `codigo_parcela` do SIGEF, não é a matrícula. Ele vem do detalhe da parcela e por isso a
        // oferta só existe quando o bem já o tem (`exige_detalhe`).
        if ($oferta['prefill_sncr'] ?? false) {
            $detalhes = (array) ($bem->detalhes ?? []);

            $params = array_filter([
                'codigo_imovel' => trim((string) ($detalhes['codigo_imovel'] ?? '')),
                // A UF viaja: o registro corre na circunscrição onde o imóvel está, então a UF do
                // cartório é a do imóvel.
                //
                // 🔴 `municipio_sede` NÃO viaja, e a ausência é a decisão. O município guardado no
                // bem é o do CARTÓRIO, e o CCIR quer o da SEDE DO IMÓVEL — preencher com um pelo
                // outro entregaria valor errado com cara de conferido, e o `606` cobra. Quem
                // escolhe é o usuário, no painel, avisado pela ressalva da oferta.
                'uf_sede' => trim((string) $bem->uf),
            ], fn ($v) => $v !== null && $v !== '');

            return $params === [] ? $oferta['url'] : $oferta['url'].'&'.http_build_query($params);
        }

        if (! ($oferta['prefill_imovel'] ?? false)) {
            return $oferta['url'];
        }

        $params = array_filter([
            // 🔴 O identificador do bem rural É o `codigo_parcela`. Sem mandá-lo, o
            // `sigef_detalhes_parcela` reprova em `aplicavelPara()` e a oferta vira INDISPONIVEL —
            // um clique que nunca executa.
            'parcela_codigo' => $bem->tipo === Bem::TIPO_IMOVEL_RURAL ? $bem->identificador : null,
            'imovel_matricula' => $registro['matricula'] ?? null,
            'imovel_uf' => $bem->uf,
            'imovel_municipio' => $bem->municipio,
            'imovel_cartorio' => $registro['cartorio_numero'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        return $params === [] ? $oferta['url'] : $oferta['url'].'&'.http_build_query($params);
    }
}
