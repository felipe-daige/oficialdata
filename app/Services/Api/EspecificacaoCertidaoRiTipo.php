<?php

namespace App\Services\Api;

use App\Services\Api\Contracts\EspecificacaoRotaPropria;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoTipoFonte as Fonte;
use App\Support\Onr\AnexosOnr;
use App\Support\Onr\CertidoesRiTipo;
use App\Support\Onr\TabelaPublicaOnr;
use App\Support\RegistroImoveisApresentacao;

/**
 * Certidões por tipo do RI Digital pela API pública (05/12/2026), uma instância por certidão ({@see comTipo()}).
 *
 * Fluxo em dois passos, porque o preço só existe depois que o robô cota no cartório: `POST /v1/orcamento/{slug}`
 * abre a cotação (R$ 0), `GET /v1/orcamento/cotacoes/{id}` traz emolumento, taxa, total, `versao` e `vence_em`, e
 * `POST /v1/consultas/{slug}` com `cotacao` + `versao` debita uma vez e devolve o protocolo, acompanhado pelo GET
 * comum. Quem cota, cobra e envia é {@see \App\Services\Consultas\Cartorio\CertidaoRiTipoPedido} (o mesmo da tela,
 * com o canal API); os parâmetros saem do contrato medido em {@see CertidoesRiTipo}, nunca de lista à mão.
 *
 * Aberta quando a família está aberta a todos e a certidão está fora da trava por produto. A de usucapião (desde
 * 05/12/2026) leva os documentos do cliente: cada um sobe antes em `POST /v1/anexos` ({@see AnexosOnr}, o mesmo
 * guardado da tela) e a cotação recebe os códigos em `campos.anexos`, por caixa. Controllers:
 * `Api\V1\CertidoesRiTipoApiController` e `Api\V1\AnexosApiController`. Contrato: docs/provedores/onr/produtos-novos.md.
 */
class EspecificacaoCertidaoRiTipo extends EspecificacaoRiDigital implements EspecificacaoRotaPropria
{
    /**
     * slug (os mesmos endereços das páginas em breve de 30/11/2026) → chave, serviço da tabela pública e texto.
     *
     * @var array<string, array{chave: string, servico: string, nome: string, resumo: string, descricao: list<string>}>
     */
    public const TIPOS = [
        'certidao-onus-reais' => [
            'chave' => 'registradores_certidao_onus', 'servico' => 'certidao_onus', 'nome' => 'Certidão de Ônus Reais',
            'resumo' => 'Diz, com fé pública, se a matrícula tem hipoteca, alienação fiduciária, penhora, usufruto ou ação sobre o imóvel.',
            'descricao' => [
                'Certidão do registro de imóveis que informa os ônus em vigor sobre o imóvel (hipoteca, alienação fiduciária, penhora, usufruto, indisponibilidade) e as ações reais ou reipersecutórias registradas.',
                'É a certidão que o tabelião pede para lavrar a escritura de compra e venda, com validade de 30 dias (Decreto 93.240/1986). Sai com fé pública e assinatura digital do cartório.',
            ],
        ],
        'certidao-vintenaria' => [
            'chave' => 'registradores_certidao_vintenaria', 'servico' => 'certidao_vintenaria', 'nome' => 'Certidão Vintenária',
            'resumo' => 'O histórico de 20 anos do imóvel: titulares, transmissões e ônus, com fé pública.',
            'descricao' => [
                'Certidão que reúne os atos praticados sobre o imóvel nos últimos 20 anos: quem foi dono, como o imóvel passou de um para outro e os ônus do período.',
                'Usada em compra e venda para afastar risco de quem foi dono antes do vendedor, e em usucapião e inventário.',
            ],
        ],
        'certidao-transcricao' => [
            'chave' => 'registradores_certidao_transcricao', 'servico' => 'certidao_transcricao', 'nome' => 'Certidão de Transcrição',
            'resumo' => 'A certidão de imóvel registrado no sistema antigo, antes de 1976, que ainda não tem matrícula.',
            'descricao' => [
                'Até 1976 os imóveis eram registrados em livros de transcrição, e não em matrícula. Imóvel que não mudou de dono desde então continua nesse livro, e a certidão sai pelo número da transcrição.',
                'Documento com fé pública e assinatura digital do cartório. A Pesquisa Prévia não alcança este acervo.',
            ],
        ],
        'certidao-documento-arquivado' => [
            'chave' => 'registradores_documento_arquivado', 'servico' => 'certidao_documento_arquivado', 'nome' => 'Certidão de Documento Arquivado',
            'resumo' => 'Cópia certificada de um documento guardado no cartório, como a escritura, o contrato ou a planta do imóvel.',
            'descricao' => [
                'Todo registro na matrícula nasce de um documento que fica arquivado no cartório: escritura, contrato de financiamento, formal de partilha, planta, memorial de incorporação. Esta certidão devolve a cópia certificada dele.',
            ],
        ],
        'certidao-propriedade' => [
            'chave' => 'registradores_certidao_propriedade', 'servico' => 'certidao_propriedade', 'nome' => 'Certidão de Propriedade',
            'resumo' => 'Certifica se a pessoa tem ou não imóvel registrado em seu nome no cartório.',
            'descricao' => [
                'Certidão do registro de imóveis que diz se a pessoa é proprietária de algum imóvel na área daquele cartório. Positiva quando há imóvel, negativa quando não há.',
                'A resposta vale só para o cartório consultado: para uma cidade com vários, é um pedido por cartório.',
            ],
        ],
        'certidao-pacto-antenupcial' => [
            'chave' => 'registradores_certidao_pacto', 'servico' => 'certidao_pacto', 'nome' => 'Certidão de Pacto Antenupcial',
            'resumo' => 'O pacto que define o regime de bens do casal, registrado no cartório de imóveis.',
            'descricao' => [
                'Certidão do pacto antenupcial registrado no Livro 3. Mostra o regime de bens combinado pelo casal, que define quem precisa assinar a venda do imóvel.',
            ],
        ],
        'certidao-convencao-condominio' => [
            'chave' => 'registradores_certidao_condominio', 'servico' => 'certidao_condominio', 'nome' => 'Certidão de Convenção de Condomínio',
            'resumo' => 'A convenção registrada do condomínio, com as regras do prédio ou do loteamento.',
            'descricao' => [
                'Certidão da convenção de condomínio registrada no Livro 3: frações ideais, uso das áreas e regras que o comprador passa a seguir.',
            ],
        ],
        'certidao-livro3-garantias' => [
            'chave' => 'registradores_certidao_livro3_garantias', 'servico' => 'certidao_livro3_garantias', 'nome' => 'Certidão de Garantias do Livro 3',
            'resumo' => 'As garantias registradas em nome da pessoa no Livro 3 do cartório de imóveis.',
            'descricao' => [
                'Certidão das garantias registradas no Livro 3, o registro auxiliar do cartório de imóveis, em nome da pessoa pesquisada.',
            ],
        ],
        'certidao-livro3-auxiliar' => [
            'chave' => 'registradores_certidao_livro3_auxiliar', 'servico' => 'certidao_livro3_auxiliar', 'nome' => 'Certidão de Outros Registros do Livro 3',
            'resumo' => 'Os demais atos do Livro 3, o registro auxiliar do cartório, em nome da pessoa.',
            'descricao' => [
                'Certidão dos atos do Livro 3 que não são garantia, em nome da pessoa pesquisada.',
            ],
        ],
        'certidao-agronegocio' => [
            'chave' => 'registradores_certidao_agronegocio', 'servico' => 'certidao_agronegocio', 'nome' => 'Certidão do Agronegócio',
            'resumo' => 'As garantias rurais registradas em nome do produtor, por safra e produto.',
            'descricao' => [
                'Certidão das garantias do agronegócio registradas no Livro 3 em nome do devedor, com busca por safra e produto.',
            ],
        ],
        'certidao-por-quesitos' => [
            'chave' => 'registradores_certidao_quesitos', 'servico' => 'certidao_quesitos', 'nome' => 'Certidão por Quesitos',
            'resumo' => 'O cartório responde, com fé pública, às perguntas que você fizer sobre o imóvel.',
            'descricao' => [
                'Em vez da matrícula inteira, o cartório certifica a resposta às perguntas enviadas em `campos.quesitos` (de 10 a 1.500 caracteres).',
            ],
        ],
        'certidao-negativa-penhor' => [
            'chave' => 'registradores_certidao_negativa_penhor', 'servico' => 'certidao_negativa_penhor', 'nome' => 'Certidão Negativa de Penhor',
            'resumo' => 'Certifica se há penhor registrado em nome da pessoa no cartório.',
            'descricao' => [
                'Certidão que diz se existe penhor registrado em nome da pessoa pesquisada naquele cartório.',
            ],
        ],
        'certidao-situacao-juridica' => [
            'chave' => 'registradores_certidao_situacao_juridica', 'servico' => 'certidao_situacao_juridica', 'nome' => 'Certidão da Situação Jurídica do Imóvel',
            'resumo' => 'O retrato atual do imóvel: descrição, proprietário, direitos, ônus e restrições em vigor.',
            'descricao' => [
                'Certidão que reúne só o que está em vigor: descrição do imóvel, proprietário, direitos, ônus e restrições judiciais e administrativas, sem o histórico (Lei 6.015/1973, art. 19, § 9º).',
            ],
        ],
        'certidao-usucapiao' => [
            'chave' => 'registradores_certidao_usucapiao', 'servico' => 'certidao_usucapiao', 'nome' => 'Certidão para Usucapião',
            'resumo' => 'A certidão do cartório de imóveis usada para instruir o pedido de usucapião, com os seus documentos.',
            'descricao' => [
                'Certidão emitida para instruir o pedido de usucapião, judicial ou no cartório. O cartório trabalha sobre os documentos que você envia: requerimento, planta, memorial, histórico de posse e os demais que tiver.',
            ],
        ],
    ];

    /** Exemplo de valor por campo do contrato, para a documentação. */
    private const EXEMPLOS = [
        'matricula' => '21916', 'transcricao' => '12345', 'ato' => 'R-3', 'protocolo' => '98765', 'registro' => '1234',
        'data' => '1975-03-10', 'livro' => '3-B', 'tipo_pessoa' => 'J', 'nome' => 'Empresa Exemplo Ltda', 'documento' => '19131243000197',
        'conjuge1_nome' => 'Maria Exemplo', 'conjuge1_cpf' => '52998224725', 'conjuge2_nome' => 'João Exemplo', 'conjuge2_cpf' => '11144477735',
        'data_casamento' => '2015-05-20', 'condominio' => 'Edifício Exemplo', 'produto' => 'Soja', 'safra' => '2025/2026',
        'quesitos' => 'O imóvel tem algum ônus ou ação registrada em nome do atual proprietário?',
        'anexos' => ['requerimento' => '0b6f2c1e-4c3a-4f7e-9a2b-1c2d3e4f5a6b'],
    ];

    private string $tipo = 'certidao-onus-reais';

    public function comTipo(string $slug): static
    {
        if (! isset(self::TIPOS[$slug])) {
            throw new \LogicException("Certidão por tipo desconhecida na API: \"{$slug}\".");
        }
        $this->tipo = $slug;

        return $this;
    }

    /** slug da API para a chave do produto, ou `null`. */
    public static function slugDa(string $chave): ?string
    {
        foreach (self::TIPOS as $slug => $linha) {
            if ($linha['chave'] === $chave) {
                return $slug;
            }
        }

        return null;
    }

    public function slug(): string
    {
        return $this->tipo;
    }

    public function chaveFonte(): ?string
    {
        return self::TIPOS[$this->tipo]['chave'];
    }

    public function nome(): string
    {
        return self::TIPOS[$this->tipo]['nome'];
    }

    public function resumo(): string
    {
        return self::TIPOS[$this->tipo]['resumo'];
    }

    protected function artigoNome(): string
    {
        return 'a certidão';
    }

    /** Família aberta a todos e a certidão fora da trava por produto; a tela e a API abrem juntas. */
    public function integravel(): bool
    {
        return Fonte::habilitada()
            && ! config('consultas.registradores.certidoes_tipo.somente_admin', true)
            && CertidoesRiTipo::aberta((string) $this->chaveFonte());
    }

    public function estado(): string
    {
        return $this->integravel() ? self::BETA : self::EM_CONSTRUCAO;
    }

    /** O preço só existe depois da cotação no cartório: a doc mostra a faixa da tabela pública nas notas. */
    public function precos(array $contexto = []): array
    {
        return array_fill_keys($this->jurisdicao(), null);
    }

    /** @return array<string, string> pedido_por → rótulo */
    public function formasDePedir(): array
    {
        return CertidoesRiTipo::pedidosDe((string) $this->chaveFonte());
    }

    public function descricao(): array
    {
        $formas = [];
        foreach ($this->formasDePedir() as $codigo => $rotulo) {
            $campos = array_map(fn (array $c) => '`'.$c['campo'].'`'.($c['obrigatorio'] ? '' : ' (opcional)'),
                CertidoesRiTipo::campos((string) $this->chaveFonte(), (string) $codigo));
            $formas[] = '`pedido_por` = `'.$codigo.'` ('.$rotulo.'): '.implode(', ', $campos).'.';
        }

        return array_values(array_filter([
            ...self::TIPOS[$this->tipo]['descricao'],
            'O preço é cotado no cartório antes de qualquer cobrança: `POST /v1/orcamento/'.$this->slug().'` abre a cotação sem custo, '
                .'`GET /v1/orcamento/cotacoes/{cotacao}` traz o valor em cerca de um minuto, e `POST /v1/consultas/'.$this->slug()
                .'` com `cotacao` e `versao` faz o pedido e debita uma vez.',
            RegistroImoveisApresentacao::PRAZO_CERTIDAO.' Consulte `orcamento.prazo` antes de confirmar.',
            'Formas de pedir, com os campos de `campos`: '.implode(' ', $formas),
            $this->pedeAnexos() ? self::comoAnexar() : null,
        ]));
    }

    /** Alguma forma de pedir desta certidão leva documentos do cliente (hoje, a usucapião). */
    public function pedeAnexos(): bool
    {
        foreach (array_keys($this->formasDePedir()) as $codigo) {
            if (in_array('anexos', array_column(CertidoesRiTipo::campos((string) $this->chaveFonte(), (string) $codigo), 'campo'), true)) {
                return true;
            }
        }

        return false;
    }

    private static function comoAnexar(): string
    {
        $caixas = array_map(fn ($c, $r) => '`'.$c.'` ('.$r.')', array_keys(AnexosOnr::CAIXAS), AnexosOnr::CAIXAS);

        return 'Documentos: envie cada um antes em `POST /v1/anexos` (multipart, campo `arquivo`, PDF ou JPG de até '
            .AnexosOnr::LIMITE_ARQUIVO_MB.' MB; até '.AnexosOnr::LIMITE_TOTAL_MB.' MB no pedido). A resposta traz o código em `anexo`, '
            .'que vai em `campos.anexos` na caixa do documento: '.implode(', ', $caixas).'. Pelo menos um documento; o envio não cobra.';
    }

    public function parametros(): array
    {
        $cartorio = [
            ['nome' => 'cpf_cnpj', 'tipo' => 'string', 'obrigatorio' => false,
                'descricao' => 'O CONSULENTE: o cliente seu a quem o pedido fica associado na sua conta e no extrato. Não é o dono do imóvel nem '
                    .'quem o cartório pesquisa. Sem ele, o pedido fica na sua própria empresa.', 'exemplo' => '19131243000197'],
            ['nome' => 'imovel_uf', 'tipo' => 'string(2)', 'obrigatorio' => true, 'descricao' => 'UF do cartório.', 'exemplo' => 'SP'],
            ['nome' => 'imovel_municipio', 'tipo' => 'string', 'obrigatorio' => true,
                'descricao' => 'Município do cartório, com a grafia de `GET /v1/cartorios` (gratuito).', 'exemplo' => 'São Paulo'],
            ['nome' => 'imovel_cartorio', 'tipo' => 'integer', 'obrigatorio' => true,
                'descricao' => 'O número do registro de imóveis na cidade: `1` para o 1º RI.', 'exemplo' => 1],
        ];
        $formas = $this->formasDePedir();
        $primeira = (string) array_key_first($formas);

        return [
            ...$cartorio,
            ['nome' => 'pedido_por', 'tipo' => 'string', 'obrigatorio' => count($formas) > 1,
                'descricao' => 'Como pedir: '.implode('; ', array_map(fn ($c, $r) => '`'.$c.'` = '.$r, array_keys($formas), $formas))
                    .(count($formas) > 1 ? '.' : '. É a única forma e pode ser omitida.'),
                'exemplo' => $primeira],
            ['nome' => 'campos', 'tipo' => 'object', 'obrigatorio' => true,
                'descricao' => 'Os dados da forma escolhida, listados na descrição. Campo que a forma não usa é recusado sem cobrança.',
                'exemplo' => $this->camposExemplo($primeira)],
            ['nome' => 'imovel_finalidade', 'tipo' => 'string', 'obrigatorio' => false,
                'descricao' => 'Declaração ao cartório: `1` avaliação de crédito ou solvência; `2` investigação jurídica sobre o imóvel (padrão); '
                    .'`3` instrução de processo; `4` titular de direito real sobre o imóvel; `5` não declarar.', 'exemplo' => '2'],
        ];
    }

    /** @return array<string, mixed> */
    private function camposExemplo(string $pedidoPor): array
    {
        $out = [];
        foreach (CertidoesRiTipo::campos((string) $this->chaveFonte(), $pedidoPor) as $c) {
            if ($c['obrigatorio']) {
                $out[$c['campo']] = self::EXEMPLOS[$c['campo']] ?? 'valor';
            }
        }

        return $out;
    }

    public function exemploRequisicao(): array
    {
        $primeira = (string) array_key_first($this->formasDePedir());

        return ['imovel_uf' => 'SP', 'imovel_municipio' => 'São Paulo', 'imovel_cartorio' => 1,
            'pedido_por' => $primeira, 'campos' => $this->camposExemplo($primeira)];
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'cotacao', 'tipo' => 'integer', 'descricao' => 'No orçamento: identificador da cotação, lido em `GET /v1/orcamento/cotacoes/{cotacao}`.'],
            ['caminho' => 'orcamento', 'tipo' => 'object', 'descricao' => 'Na cotação pronta: `emolumento`, `taxa`, `total` (R$), `prazo`, `versao` (mande no pedido) e `vence_em` (ISO 8601).', 'nulo' => true],
            ['caminho' => 'protocolo', 'tipo' => 'string', 'descricao' => 'No pedido: o protocolo, acompanhado em `GET /v1/consultas/{protocolo}`.'],
            ['caminho' => 'status_consulta', 'tipo' => 'string', 'descricao' => '`ENVIANDO` até o cartório protocolar; `EM_EMISSAO` com o protocolo; `SUCESSO` com o PDF; `CANCELADO` com o valor devolvido.'],
            ['caminho' => 'identificadores.numero_pedido', 'tipo' => 'string', 'descricao' => 'Protocolo no portal do registro de imóveis.', 'nulo' => true],
            ['caminho' => 'documento_url', 'tipo' => 'string (URL)', 'descricao' => 'O PDF entregue, no nosso arquivo. Mesmo Bearer, não expira.', 'nulo' => true],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela, em cada etapa.'],
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'code' => 202, 'code_message' => 'Pedido aceito.',
            'header' => ['billable' => true, 'price' => 99.0, 'api_version' => 'v1'],
            'data_count' => 1,
            'data' => [['protocolo' => '4712', 'estado' => 'enviando', 'status_consulta' => 'ENVIANDO', 'consultar_em' => '/v1/consultas/4712',
                'mensagem' => 'Enviando o pedido ao cartório.']],
            'site_receipts' => [], 'errors' => [],
        ];
    }

    public function notas(): array
    {
        $valores = TabelaPublicaOnr::valores(self::TIPOS[$this->tipo]['servico']);
        $faixa = $valores === [] ? null : 'Na tabela pública do registro de imóveis, medida em '.TabelaPublicaOnr::MEDIDO_EM
            .', o cartório vai de R$ '.number_format(min($valores), 2, ',', '.').' a R$ '.number_format(max($valores), 2, ',', '.').'.';
        $orcados = TabelaPublicaOnr::orcadosDepois(self::TIPOS[$this->tipo]['servico']);

        return array_merge([
            [
                'titulo' => 'O preço vem da cotação no cartório, e você confirma antes',
                'nivel' => 'critico',
                'paragrafos' => array_values(array_filter([
                    'O orçamento não cobra nada. A cotação vale 60 minutos; vencida, peça outra. O pedido com `cotacao` e `versao` '
                        .'debita uma vez: repetir devolve o mesmo protocolo. Sem saldo, a resposta é `402` e nada muda.',
                    $faixa,
                    $orcados !== [] ? 'Onde o cartório só calcula o valor depois do pedido ('.implode(', ', $orcados).'), ainda não '
                        .'atendemos: a cotação termina sem preço e nada é cobrado.' : null,
                    'O prazo começa com o protocolo no cartório. Quando a origem não informa o prazo, a cotação usa '
                        .'a referência de até '.Fonte::PRAZO_DIAS_UTEIS.' dias úteis.',
                ])),
            ],
            [
                'titulo' => 'Quando consultar novamente',
                'nivel' => 'info',
                'paragrafos' => [
                    'Na cotação, consulte `GET /v1/orcamento/cotacoes/{cotacao}` a cada 10 segundos até `status` sair de `cotando`. '
                        .'Depois do pedido, `GET /v1/consultas/{protocolo}` responde `202` até a certidão chegar, e `200` com o PDF. '
                        .'Nenhum GET cobra.',
                    'Endereçamento só pelo cartório (`imovel_uf`, `imovel_municipio`, `imovel_cartorio`): cartório fora da lista de '
                        .'`GET /v1/cartorios` é recusado sem cobrança.',
                ],
            ],
        ]);
    }
}
