<?php

namespace App\Services\Api;

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Fontes\CndEstadualApiIndisponivelFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Support\Consultas\MarcaCnd;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\EscopoConsulta;

/**
 * CND Estadual de UMA UF, num endpoint só dela — o que toda UF tem em comum.
 *
 * 🔴 **É a mesma fonte `cnd_estadual`, com a UF FIXADA NO SERVIDOR.** O endpoint por UF não é uma
 * fonte nova: ele é a `cnd_estadual` com `uf` decidido por quem publicou a rota, não por quem
 * chama. Quem fixa é {@see alvoFixo()}, lido por {@see \App\Support\Api\CamposDeAlvo} depois do
 * payload — a mesma ordem de `canal` e `user_id`, e pelo mesmo motivo: campo que decide O QUE se
 * executa não pode vir do corpo da requisição. Mandar `uf=SP` em `/v1/consultas/cnd-estadual-mg`
 * não muda nada; a UF da rota vence, em silêncio e de propósito.
 *
 * 🔴 **`integravel()` nasce DERIVADO, e isso é um PISO, não a decisão.** A base pergunta ao
 * {@see CaminhoDiretoResolver} se o caminho próprio desta UF está `pronta()` no canal API — a mesma
 * régua de {@see EspecificacaoCndEstadual::jurisdicao()} —, e o motivo é de honestidade: dos 17
 * caminhos escritos, **15 têm o gate FECHADO por decisão** (a virada é conjunta, decisão do Felipe
 * em 30/10/2026, e nove deles nunca emitiram um ato real). Sem o piso, publicar a família
 * anunciaria 15 endpoints que devolvem `602` sem cobrar — cobertura que ninguém tem, a Fase 7 do
 * playbook outra vez.
 *
 * 🔴 **A UF que a casa decide VENDER sobrescreve com `true`, e o motivo não é o teste.**
 * `integravel()` é afirmação COMERCIAL ("isto está no catálogo") e `pronta()` é OPERACIONAL ("roda
 * agora"). Deixar a venda pendurada em `pronta()` liga o catálogo a coisas que são indisponibilidade
 * passageira: o `pronta()` de MG exige `temCertificado()`, então um A1 expirado tiraria o produto da
 * vitrine, do OpenAPI e da documentação — quando o desfecho certo é a consulta falhar retentável. E
 * ela JÁ falha assim: com o gate fechado, a `CndEstadualApiFonte` desta UF não entra na matriz e a
 * chamada morre em `602` **sem cobrar**. O dinheiro está protegido pelo `pronta()`; o catálogo não
 * deve oscilar com ele. Hoje só MG e RS sobrescrevem, cada uma com o ato real no docblock.
 *
 * ⚠️ **Gate fechado não some: fica `somenteAdmin()`.** A rota existe para a conta de admin provar a
 * UF antes de ela ser vendida — é como `cnd-estadual-mg` viveu de 09/11 até aqui. Para o cliente é
 * "em breve" e responde 404.
 *
 * 🔴 **Não é a spec CANÔNICA da fonte** ({@see canonicaDaFonte()}): dezessete specs dividem a chave
 * `cnd_estadual`, e os mapas que vão de chave de fonte para UMA spec (peça comercial, PDF do
 * catálogo, vitrine pública, portal de chamadas, consumo, webhook, acompanhamento de protocolo)
 * precisam continuar apontando para a unificada {@see EspecificacaoCndEstadual} — ela é a que
 * aceita qualquer UF por parâmetro. Sem este `false`, a última spec do laço venceria e o material
 * comercial mandaria o cliente para a UF que por acaso ficasse no fim da lista.
 *
 * **As dez UFs de fora** (AC, ES, PA, PR, PE, PI, RJ, RN, RO, TO) não têm classe nesta família de
 * propósito: o ramo de API do resolver não as mapeia, então elas devolvem
 * {@see CndEstadualApiIndisponivelFonte} — `602`, sem cobrar. PR e PE até têm caminho escrito, e
 * ainda assim ficam fora: o do PR exige egresso residencial, e o do PE emite negativa de dívida
 * ativa, que não serve para licitação. Criar endpoint para elas seria vender a recusa.
 *
 * Preço: faixa PRÓPRIA, R$ 0,33 avulso / R$ 0,19 no Integrador. A chave `cnd_estadual` está em
 * `api.faixa_propria_chaves` porque este canal nunca revende — ver o docblock de
 * {@see \App\Support\Api\FaixaPrecoApi}.
 *
 * Cada UF declara só o que é DELA: `UF`, `ORGAO` e `ESTADO`.
 */
abstract class EspecificacaoCndEstadualPorUfBase extends EspecificacaoApiBase
{
    /** @var string Sigla da UF que este endpoint atende — e a que ele fixa no alvo. */
    public const UF = '';

    /** @var string Como o órgão se chama na frase ao cliente: "SEFAZ-GO". */
    protected const ORGAO = '';

    /** @var string O estado por extenso, para o texto do card e da documentação. */
    protected const ESTADO = '';

    /**
     * @var bool|null Memo de `integravel()`.
     *
     * Por INSTÂNCIA, não `static`. `precos()`, `roteavel()`, `abertaPara()` e a geração do OpenAPI
     * chamam `integravel()` várias vezes sobre a mesma instância (o catálogo memoiza as specs), e
     * cada chamada constrói o resolver inteiro — que instancia as dezenove fontes de UF no próprio
     * construtor. 🔴 Um `static` resolveria o mesmo e envelheceria: o gate vive em config, então um
     * `config()->set()` de teste, ou um `config:cache` + `queue:restart` num worker, ficariam
     * invisíveis para o resto do processo. Memo de instância morre com o request.
     */
    private ?bool $aberturaMemo = null;

    public function slug(): string
    {
        return 'cnd-estadual-'.strtolower(static::UF);
    }

    /**
     * 🔴 A chave da fonte VENDIDA, não a do caminho da UF.
     *
     * As classes de UF (`CndEstadualDiretaScFonte` e irmãs) não estão no `FonteRegistry` — quem as
     * devolve é o resolver, para o alvo daquela UF. O bloco é gravado, precificado e lido sob
     * `cnd_estadual`, e é por isso que a tela, o estorno e a renovação continuam funcionando sem
     * saber que existe endpoint por UF.
     */
    public function chaveFonte(): ?string
    {
        return 'cnd_estadual';
    }

    /** A UF é da ROTA. Ver o docblock da classe. */
    public function alvoFixo(): array
    {
        return [EscopoConsulta::CAMPO_UF => static::UF];
    }

    /**
     * Brasão do estado como marca (12/11/2026, pedido do Felipe): o emissor é o fisco DESTA UF,
     * e o brasão sai do mesmo acervo que o card de resultado usa ({@see MarcaCnd}, com procedência
     * em `resources/data/marcas-cnd.json`). A unificada `cnd-estadual` segue sem logo — ela são
     * 27 órgãos, não um.
     */
    public function orgao(): array
    {
        $orgao = parent::orgao();
        $marca = MarcaCnd::para('cnd_estadual', ['uf' => static::UF]);
        $orgao['logo'] = $marca['logo'] ?? $orgao['logo'];

        return $orgao;
    }

    /** A unificada `cnd-estadual` é que representa a fonte. Ver o docblock da classe. */
    public function canonicaDaFonte(): bool
    {
        return false;
    }

    public function integravel(): bool
    {
        return $this->aberturaMemo ??= $this->caminhoProprioPronto();
    }

    /** Gate fechado = rota de admin, não rota ausente. Ver o docblock da classe. */
    public function somenteAdmin(): bool
    {
        return ! $this->integravel() && $this->temCaminhoProprio();
    }

    public function estado(): string
    {
        return self::BETA;
    }

    public function nome(): string
    {
        return 'CND Estadual: '.static::ESTADO;
    }

    public function resumo(): string
    {
        return sprintf(
            'Certidão de débitos estaduais de %s para CPF ou CNPJ, emitida pela nossa própria credencial '
                .'na %s, com o PDF oficial do estado.',
            static::ESTADO,
            static::ORGAO,
        );
    }

    public function descricao(): array
    {
        return [
            sprintf(
                'Emite a certidão de débitos da Fazenda de %s para pessoa física ou jurídica e devolve o '
                    .'veredito já lido, com o PDF oficial do estado quando você pede o documento.',
                static::ESTADO,
            ),
            sprintf(
                'A UF é deste endpoint: não existe parâmetro de estado e não existe caminho para outra UF. '
                    .'Quem entra no portal da %s é a NOSSA credencial, você não envia certificado, login '
                    .'nem procuração. Para escolher a UF em tempo de chamada existe o endpoint unificado '
                    .'`/v1/consultas/cnd-estadual`, que aceita `uf` como parâmetro.',
                static::ORGAO,
            ),
            'Escopo, identidade, prazo e ressalvas são os do documento deste estado: uma negativa não '
                .'comprova cobertura integral, e "positiva com efeitos de negativa" não é negativa.',
        ];
    }

    protected function jurisdicao(): array
    {
        return [static::UF];
    }

    protected function nomeOrgao(): string
    {
        return static::ORGAO;
    }

    /**
     * 🔴 Sem `uf`, e é o ponto do endpoint.
     *
     * Publicar o parâmetro faria o cliente acreditar que ele decide, quando `alvoFixo()` o
     * sobrescreve depois do payload. Pior: `CamposDeAlvo::nomes()` acrescentaria `uf` como campo de
     * alvo lido do corpo, e a diferença entre o que a doc promete e o que o servidor faz é
     * exatamente o defeito que a doc existe para não ter.
     */
    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => true,
                'descricao' => $this->descricaoDoDocumento(),
                'exemplo' => '63112970000107',
            ],
            [
                'nome' => 'documento_oficial',
                'tipo' => 'boolean',
                'obrigatorio' => false,
                'descricao' => 'Arquiva o PDF oficial do estado e devolve `documento_url`. Soma R$ 0,10 à '
                    .'consulta. Sem ele, você recebe o veredito lido e nenhum arquivo é guardado.',
                'exemplo' => true,
            ],
        ];
    }

    /**
     * O MESMO contrato de resposta da unificada, menos nada — e isso é obrigatório, não estético.
     *
     * Quem integra as duas (a unificada para escolher a UF, a por UF para fixá-la) lê o mesmo JSON,
     * e dois contratos para o mesmo bloco divergiriam no primeiro campo novo. `uf` continua na
     * resposta mesmo sendo constante aqui: o cliente que loga o retorno não precisa saber de qual
     * endpoint ele veio.
     */
    public function camposResposta(): array
    {
        return app(EspecificacaoCndEstadual::class)->camposResposta();
    }

    public function projetarResposta(array $dados): array
    {
        return app(EspecificacaoCndEstadual::class)->projetarResposta($dados);
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '63112970000107'];
    }

    public function exemploResposta(): array
    {
        return ['code' => 202, 'code_message' => 'Consulta aceita e em execução.',
            'data' => [['protocolo' => '123', 'estado' => 'processando', 'consultar_em' => '/v1/consultas/123']]];
    }

    public function notas(): array
    {
        return [
            [
                'titulo' => 'Uma UF só, e de propósito',
                'nivel' => 'critico',
                'paragrafos' => [
                    sprintf(
                        'Este endpoint é %s. Não há parâmetro de UF e não há fallback para outro estado: cada '
                            .'Fazenda é um sistema diferente, com login diferente. UF enviada no corpo é '
                            .'ignorada, a do endereço vence.',
                        static::ESTADO,
                    ),
                    'Precisa de várias UFs na mesma integração? Use `/v1/consultas/cnd-estadual` e mande `uf`. '
                        .'O preço, o contrato de resposta e o desfecho são os mesmos.',
                ],
            ],
            [
                'titulo' => '"Positiva com efeitos de negativa" não é negativa',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Existe débito, e ele está com exigibilidade suspensa, parcelado, garantido ou discutido. '
                        .'O documento serve para quase tudo que uma negativa serve, mas o texto é outro e há '
                        .'contratante que recusa.',
                    'Por isso o veredito e a situação literal da origem são campos separados. Ler só o primeiro '
                        .'perde a distinção que decide se o edital aceita.',
                ],
            ],
            [
                'titulo' => 'Consultar é emitir',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Cada chamada aceita gera uma certidão real, com número e autenticação novos, no portal do '
                        .'estado. Não é leitura de cache: é um ato na origem, e é por isso que um parâmetro '
                        .'errado custa uma consulta nova, a certidão seguinte sai com data nova.',
                    'Orçar não emite. `POST` aceito inicia a operação; o `GET` do protocolo acompanha e baixa o '
                        .'documento sem emitir outra vez.',
                ],
            ],
        ];
    }

    /**
     * 🔴 **Quem aceita CPF é a ORIGEM, e nove das dezessete não aceitam** — medido em 10/11/2026
     * contra `aceitaPessoa()` de cada fonte: AL, AM, AP, CE, DF, PB, RR, SC e SE são **só
     * CNPJ**; BA, GO, MA, MS, MT, MG, RS e SP (desde 08/12/2026) aceitam os dois.
     *
     * Por isso a frase é DERIVADA da fonte, nunca escrita na subclasse: prometer CPF numa UF que só
     * atende CNPJ faria o integrador montar o pedido, receber `602` e descobrir pela recusa — e o
     * dia em que a origem passar a aceitar PF, a página muda sozinha. Dezessete cópias à mão
     * divergiriam na primeira.
     */
    private function descricaoDoDocumento(): string
    {
        $pessoas = $this->fonteDaUf()?->aceitaPessoa() ?? ['PF', 'PJ'];

        if (! in_array('PF', $pessoas, true)) {
            return 'CNPJ (14 dígitos) do contribuinte, com ou sem máscara. 🔴 Esta UF atende SOMENTE '
                .'pessoa jurídica na origem: CPF é recusado na entrada, com código próprio e SEM cobrança.';
        }

        if (! in_array('PJ', $pessoas, true)) {
            return 'CPF (11 dígitos) do contribuinte, com ou sem máscara. 🔴 Esta UF atende SOMENTE '
                .'pessoa física na origem: CNPJ é recusado na entrada, com código próprio e SEM cobrança.';
        }

        return 'CPF (11 dígitos) ou CNPJ (14 dígitos) do contribuinte. Com ou sem máscara; o tipo de '
            .'pessoa é deduzido pelo tamanho, e esta UF atende os dois.';
    }

    /**
     * A fonte que o canal API roda nesta UF, ou `null` quando a UF não tem caminho nosso.
     *
     * Pergunta ao resolver com `canal = api` porque é o ramo que importa: ali uma UF sem caminho
     * próprio devolve {@see CndEstadualApiIndisponivelFonte} em vez de cair na revenda herdada.
     */
    private function fonteDaUf(): ?Fonte
    {
        $alvo = [EscopoConsulta::CAMPO_UF => static::UF, 'canal' => MargemOnrResolver::CANAL_API];

        $efetiva = app(CaminhoDiretoResolver::class)->efetiva(new CndEstadualFonte, $alvo);

        return $efetiva instanceof CndEstadualApiIndisponivelFonte ? null : $efetiva;
    }

    private function temCaminhoProprio(): bool
    {
        return $this->fonteDaUf() !== null;
    }

    /**
     * O caminho desta UF está liberado E aplicável?
     *
     * As duas perguntas, porque são duas coisas: `pronta()` é o gate de produto (a liberação em
     * `advocacia.fontes_publicas_liberadas`) e `aplicavelPara()` é a origem aceitar este alvo. O
     * CNPJ do exemplo é o do Banco do Brasil, público e de DV válido — serve só para a fonte poder
     * responder se o FORMATO do alvo a aplica, e nenhuma chamada sai daqui.
     */
    private function caminhoProprioPronto(): bool
    {
        $fonte = $this->fonteDaUf();

        if ($fonte === null) {
            return false;
        }

        $alvo = [
            EscopoConsulta::CAMPO_UF => static::UF,
            'canal' => MargemOnrResolver::CANAL_API,
            'documento' => '00000000000191',
        ];

        return $fonte->pronta() && $fonte->aplicavelPara($alvo);
    }
}
