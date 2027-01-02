<?php

namespace App\Support;

/**
 * Vocabulário canônico do bem rastreado (produto "Busca de Bens" — docs/produtos/busca-de-bens/README.md).
 *
 * Três eixos, e os três existem para a MESMA razão: a promessa do produto é "que bens deste
 * CPF/CNPJ conseguimos rastrear em base oficial", nunca "todos os bens da pessoa". Renderizar um
 * achado sem dizer QUE tipo de vínculo é e QUANTO ele vale como prova é afirmar o que a fonte não
 * disse — a mesma classe de defeito do falso "nada consta" ([[project-falso-nada-consta-lista]]).
 *
 * ⚠️ `VINCULO` não é lista de desejo: cada valor existe porque uma fonte JÁ EM PRODUÇÃO devolve
 * exatamente aquilo. A SPU devolve `tipo_ocupacao` (ocupante/foreiro, não proprietário), o SIGEF
 * certifica o DETENTOR da parcela e o INPI indexa por TITULAR da marca. Sem esses três valores toda
 * linha da busca cairia em `INDETERMINADO` e a tela viraria uma parede de "não sabemos" — que é
 * pior que não ter a tela, porque foi paga.
 */
class Bem
{
    // ---------------------------------------------------------------- tipos

    /**
     * Imóvel que TEM matrícula em registro de imóveis, sem que a fonte diga se é urbano ou rural.
     *
     * 🔴 É o tipo da Pesquisa Nacional de Bens do ONR, e ele existe porque o registro **não separa
     * zona**. O RI matricula o lote da cidade e a fazenda na mesma serventia, e o contrato medido
     * (`ConsultaPesquisaPrevia_v4`, docs/provedores/onr/onr-ridigital.md §1.3) devolve
     * `IDCartorio` · `NomeCartorio` · `Matricula` · `UltimaAtualizacao` · `QtdeOcorrencias` —
     * **nenhum campo de zona**.
     *
     * Até 2026-08-29 a projeção carimbava `imovel_urbano` em toda linha da prévia. Eram 722 linhas
     * em produção afirmando zona que a origem nunca disse, várias delas no 1º RI de Dourados/MS —
     * região agro. Advogado lendo "Imóvel urbano" sobre uma fazenda decide penhora errada, e é a
     * mesma classe de defeito do falso "nada consta" ([[project-falso-nada-consta-lista]]): a tela
     * conclui o que a fonte calou.
     *
     * A zona, quando outra fonte a prova, viaja em `detalhes.zona` — nunca no tipo. Ver
     * `PatrimonioService::marcarZonaRural()` e `Bem::ZONAS`.
     */
    public const TIPO_IMOVEL_MATRICULADO = 'imovel_matriculado';

    /**
     * @deprecated 2026-08-29 — nenhuma fonte produz mais este tipo; a prévia do ONR virou
     * `TIPO_IMOVEL_MATRICULADO` e o backfill (`bens:reclassificar-imoveis`) converteu o histórico.
     * A constante sobrevive porque linha antiga de banco ainda pode chegar aqui, e cair no rótulo
     * genérico "Bem" seria trocar um erro por outro.
     */
    public const TIPO_IMOVEL_URBANO = 'imovel_urbano';

    /** SIGEF/INCRA: parcela rural certificada. Aqui a zona é da PRÓPRIA base — o INCRA só cadastra rural. */
    public const TIPO_IMOVEL_RURAL = 'imovel_rural';

    /** Terreno de marinha, aforamento, ocupação de área da União (SPU) — não aparece em matrícula comum. */
    public const TIPO_IMOVEL_UNIAO = 'imovel_uniao';

    /** Imóvel no cadastro do IPTU em nome do alvo: tem inscrição e endereço, e a matrícula ainda não se conhece. */
    public const TIPO_IMOVEL_IPTU = 'imovel_iptu';

    public const TIPO_VEICULO = 'veiculo';

    public const TIPO_MARCA = 'marca';

    public const TIPO_EMPRESA = 'empresa';

    public const TIPO_POSTO = 'posto';

    /** Dinheiro a receber (BCB valores a receber, precatório, restituição). */
    public const TIPO_CREDITO = 'credito';

    public const TIPOS = [
        self::TIPO_IMOVEL_MATRICULADO => 'Imóvel com matrícula',
        self::TIPO_IMOVEL_URBANO => 'Imóvel urbano',
        self::TIPO_IMOVEL_RURAL => 'Imóvel rural',
        self::TIPO_IMOVEL_UNIAO => 'Imóvel da União',
        self::TIPO_IMOVEL_IPTU => 'Imóvel no IPTU',
        self::TIPO_VEICULO => 'Veículo',
        self::TIPO_MARCA => 'Marca',
        self::TIPO_EMPRESA => 'Participação societária',
        self::TIPO_POSTO => 'Posto de combustível',
        self::TIPO_CREDITO => 'Crédito a receber',
    ];

    /**
     * Todo tipo que é imóvel — recorte de KPI, de card e de agrupamento.
     *
     * Existe como lista ÚNICA porque a mesma enumeração estava copiada em três lugares
     * (`BemEncontrado::aceitaAprofundamento`, `PainelImobiliariaService::TIPOS_IMOVEL`,
     * `OfertasPatrimonio`), e tipo novo entrando em duas delas é como o produto passa a contar
     * imóvel numa tela e não na outra ([[feedback-fonte-unica-entre-features]]).
     */
    public const TIPOS_IMOVEL = [
        self::TIPO_IMOVEL_MATRICULADO,
        self::TIPO_IMOVEL_URBANO,
        self::TIPO_IMOVEL_RURAL,
        self::TIPO_IMOVEL_UNIAO,
        self::TIPO_IMOVEL_IPTU,
    ];

    /**
     * Imóvel que tem matrícula em registro de imóveis — quem pode receber oferta de visualização
     * ou de certidão de inteiro teor.
     *
     * 🔴 `TIPO_IMOVEL_UNIAO` fica FORA: terreno de marinha e área de ocupação não têm matrícula, o
     * domínio é da União e o cadastro é o RIP. Oferecer ali venderia documento que não existe.
     */
    public const TIPOS_IMOVEL_COM_MATRICULA = [
        self::TIPO_IMOVEL_MATRICULADO,
        self::TIPO_IMOVEL_URBANO,
        self::TIPO_IMOVEL_RURAL,
    ];

    // ------------------------------------------------------------------ zona

    /**
     * Zona do imóvel — urbana ou rural — quando ALGUMA fonte a prova.
     *
     * 🔴 Não é tipo, é atributo, e a diferença é de dinheiro: o tipo entra na chave de dedup
     * (`alvo, tipo, identificador`), então promover o tipo fora da projeção faria o
     * `extrair()` seguinte recriar a linha original e o dossiê passaria a listar o mesmo imóvel
     * duas vezes. A zona mora em `detalhes.zona`, com `detalhes.zona_origem` dizendo quem provou.
     *
     * Ausência de zona é o estado NORMAL de quem veio do ONR — e a tela diz isso, em vez de chutar.
     */
    public const ZONA_URBANA = 'urbana';

    public const ZONA_RURAL = 'rural';

    public const ZONAS = [
        self::ZONA_URBANA => 'Zona urbana',
        self::ZONA_RURAL => 'Zona rural',
    ];

    public const ZONAS_EXPLICACAO = [
        self::ZONA_URBANA => 'O imóvel está em perímetro urbano.',
        self::ZONA_RURAL => 'O imóvel é rural.',
    ];

    /**
     * Regime de domínio — de quem é o terreno embaixo do imóvel.
     *
     * 🔴 **Não é zona, e não exclui zona.** Terreno de marinha é quase sempre URBANO (a orla das
     * capitais é o caso típico): tratar "União" como um terceiro valor de zona faria o apartamento
     * de frente para o mar perder o "urbana" ao ganhar o "União", e as duas coisas são verdadeiras
     * ao mesmo tempo. Por isso são dois eixos, e a tela mostra os dois.
     */
    public const DOMINIO_PARTICULAR = 'particular';

    public const DOMINIO_UNIAO = 'uniao';

    public const DOMINIOS = [
        self::DOMINIO_PARTICULAR => 'Domínio particular',
        self::DOMINIO_UNIAO => 'Terreno da União',
    ];

    public const DOMINIOS_EXPLICACAO = [
        self::DOMINIO_PARTICULAR => 'O terreno não é da União, propriedade plena, sem foro nem laudêmio.',
        self::DOMINIO_UNIAO => 'Terreno de marinha, aforamento ou ocupação: o domínio é da União, '
            .'e a transferência gera foro e laudêmio. Quem ocupa não é dono.',
    ];

    /**
     * Quem afirmou a classificação. A origem viaja SEMPRE junto do valor, porque "rural" dito pelo
     * INCRA e "rural" digitado por quem leu a matrícula não valem o mesmo em juízo.
     *
     * `ORIGEM_USUARIO` VENCE as demais: quem declara leu a matrícula, que é o documento; o SIGEF
     * cadastra e o registro sequer publica zona. O nome de quem declarou e a data ficam gravados
     * ao lado, para a tela nunca apresentar palpite de terceiro como fato da origem.
     */
    public const CLASSIFICACAO_ORIGEM_USUARIO = 'usuario';

    public static function rotuloZona(?string $zona): ?string
    {
        return self::ZONAS[$zona] ?? null;
    }

    public static function rotuloDominio(?string $dominio): ?string
    {
        return self::DOMINIOS[$dominio] ?? null;
    }

    public static function ehImovel(?string $tipo): bool
    {
        return in_array($tipo, self::TIPOS_IMOVEL, true);
    }

    // -------------------------------------------------------------- vínculos

    public const VINCULO_PROPRIETARIO = 'proprietario';

    public const VINCULO_EX_PROPRIETARIO = 'ex_proprietario';

    public const VINCULO_CREDOR = 'credor';

    public const VINCULO_USUFRUTUARIO = 'usufrutuario';

    public const VINCULO_LOCADOR = 'locador';

    /** SPU: quem ocupa área da União. O domínio é da União — ocupante não é dono. */
    public const VINCULO_OCUPANTE = 'ocupante';

    /** SIGEF/INCRA: quem detém a parcela certificada. Certificação georreferencia, não titula. */
    public const VINCULO_DETENTOR = 'detentor';

    /** INPI (marca), BCB (crédito): o registro está no nome do alvo. */
    public const VINCULO_TITULAR = 'titular';

    public const VINCULO_SOCIO = 'socio';

    /**
     * A Receita publica no QSA quem ADMINISTRA sem ser dono de cota: administrador, diretor,
     * presidente, conselheiro, procurador. Antes tudo isso virava `socio` — a linha dizia
     * "Administrador" e a legenda a contava como sociedade, afirmando participação no capital que
     * a fonte não afirma. Em execução isso é a diferença entre penhorar cota e não ter o que penhorar.
     */
    public const VINCULO_ADMINISTRADOR = 'administrador';

    /** Constava como administrador/representante e não consta mais — mesmo diff do `ex_socio`. */
    public const VINCULO_EX_ADMINISTRADOR = 'ex_administrador';

    /**
     * Constava no quadro societário e não consta mais. Sai do diff entre dois snapshots mensais
     * da Receita — a base não publica data de saída, quem sai simplesmente some do mês seguinte.
     * Não é patrimônio de hoje; é a linha do tempo que interessa em execução (art. 792 CPC).
     */
    public const VINCULO_EX_SOCIO = 'ex_socio';

    /** IPTU: de quem a prefeitura cobra o imposto. Pode ser o dono, o comprador com contrato ou o possuidor. */
    public const VINCULO_CONTRIBUINTE = 'contribuinte';

    public const VINCULO_INDETERMINADO = 'INDETERMINADO';

    public const VINCULOS = [
        self::VINCULO_PROPRIETARIO => 'Proprietário',
        self::VINCULO_EX_PROPRIETARIO => 'Ex-proprietário',
        self::VINCULO_CREDOR => 'Credor',
        self::VINCULO_USUFRUTUARIO => 'Usufrutuário',
        self::VINCULO_LOCADOR => 'Locador',
        self::VINCULO_OCUPANTE => 'Ocupante',
        self::VINCULO_DETENTOR => 'Detentor',
        self::VINCULO_TITULAR => 'Titular',
        self::VINCULO_SOCIO => 'Sócio',
        self::VINCULO_EX_SOCIO => 'Ex-sócio',
        self::VINCULO_ADMINISTRADOR => 'Administrador',
        self::VINCULO_EX_ADMINISTRADOR => 'Ex-administrador',
        self::VINCULO_CONTRIBUINTE => 'Contribuinte do IPTU',
        self::VINCULO_INDETERMINADO => 'Vínculo não informado',
    ];

    /**
     * Explicação por vínculo — vai para o tooltip da linha, não para a spec.
     * Advogado sabe o que é enfiteuse; o cliente da imobiliária não, e é ele quem lê a tela.
     */
    public const VINCULOS_EXPLICACAO = [
        self::VINCULO_PROPRIETARIO => 'O registro aponta o alvo como dono do bem.',
        self::VINCULO_EX_PROPRIETARIO => 'O alvo já foi dono, e o registro guarda essa passagem. Não é patrimônio atual.',
        self::VINCULO_CREDOR => 'O alvo tem garantia ou crédito sobre o bem, o dono é outro.',
        self::VINCULO_USUFRUTUARIO => 'O alvo usa e frui o bem; a propriedade é de terceiro.',
        self::VINCULO_LOCADOR => 'O alvo loca o bem. Locação registrada não transfere propriedade.',
        self::VINCULO_OCUPANTE => 'O terreno é da União e o alvo consta como ocupante/foreiro. '
            .'Ocupação e aforamento geram foro e laudêmio, mas o domínio continua da União.',
        self::VINCULO_DETENTOR => 'O INCRA certificou o georreferenciamento da parcela em nome do alvo. '
            .'Certificação confirma o limite do imóvel, não a titularidade registral.',
        self::VINCULO_TITULAR => 'O registro está no nome do alvo na base consultada.',
        self::VINCULO_SOCIO => 'O alvo consta no quadro societário da empresa.',
        self::VINCULO_EX_SOCIO => 'O alvo constava no quadro societário e deixou de constar. '
            .'A data é a competência em que a saída foi detectada, não a do arquivamento na junta.',
        self::VINCULO_ADMINISTRADOR => 'O alvo consta no quadro publicado pela Receita como quem '
            .'administra ou representa a empresa, administrador, diretor, presidente, conselheiro '
            .'ou procurador. Responde por atos de gestão; participação no capital é outra coisa e '
            .'esta linha não a afirma.',
        self::VINCULO_EX_ADMINISTRADOR => 'Constava como administrador ou representante e deixou de '
            .'constar. A data é a competência em que a saída foi detectada, não a do arquivamento na junta.',
        self::VINCULO_CONTRIBUINTE => 'A prefeitura cobra o IPTU deste imóvel do alvo. Costuma ser o dono, mas quem confirma é a matrícula.',
        self::VINCULO_INDETERMINADO => 'A fonte ligou o bem ao documento sem dizer a que título. '
            .'Pode ser dono, ex-dono, credor, usufrutuário ou locador, só a confirmação registral resolve.',
    ];

    // ------------------------------------------------------------- confiança

    /**
     * Vínculo ATIVO verificado no registro de imóveis — matrícula ou Pesquisa Qualificada do ONR.
     * É o único nível que autoriza a tela a dizer "é dele".
     */
    public const CONFIANCA_CONFIRMADO = 'CONFIRMADO';

    /**
     * O bem consta no cadastro oficial daquela classe, em nome do alvo (SPU, SIGEF/INCRA, INPI,
     * BCB). Diz o que aquele cadastro diz — e nada além. Não substitui matrícula.
     *
     * Este nível existe porque a spec original só previa CONFIRMADO/INDICIO/DECLARADO, e nenhum
     * dos três descreve honestamente as fontes que já estão no ar: chamar a SPU de "indício"
     * (rótulo da Pesquisa Prévia) subestima um cadastro nominal, e chamar de "confirmado"
     * afirmaria propriedade que a SPU justamente nega (o dono é a União).
     */
    public const CONFIANCA_REGISTRO_OFICIAL = 'REGISTRO_OFICIAL';

    /** Busca que liga documento a bem sem confirmar titularidade — Pesquisa Prévia do ONR (F2). */
    public const CONFIANCA_INDICIO = 'INDICIO';

    /** Autodeclaratório: quem cadastrou foi o próprio interessado, sem conferência (CAR). */
    public const CONFIANCA_DECLARADO = 'DECLARADO';

    public const CONFIANCAS = [
        self::CONFIANCA_CONFIRMADO => 'Confirmado em registro',
        self::CONFIANCA_REGISTRO_OFICIAL => 'Cadastro oficial',
        self::CONFIANCA_INDICIO => 'Indício',
        self::CONFIANCA_DECLARADO => 'Autodeclarado',
    ];

    public const CONFIANCAS_EXPLICACAO = [
        self::CONFIANCA_CONFIRMADO => 'Vínculo ativo verificado no registro de imóveis.',
        self::CONFIANCA_REGISTRO_OFICIAL => 'O bem consta no cadastro oficial dessa classe de bem, '
            .'em nome do alvo. Vale o que o cadastro diz, não substitui a matrícula.',
        self::CONFIANCA_INDICIO => 'A busca ligou o bem ao documento, mas não confirmou a que título. '
            .'Confirmar exige pesquisa qualificada ou a matrícula.',
        self::CONFIANCA_DECLARADO => 'Cadastro preenchido pelo próprio interessado, sem conferência do órgão.',
    ];

    /**
     * Ordem de força da evidência (maior = mais forte). Usada para ordenar a tela e para decidir
     * quem vence quando duas fontes descrevem o MESMO bem — promover é permitido, rebaixar não:
     * a matrícula que confirmou não volta a ser indício porque uma prévia rodou depois.
     */
    public const FORCA_CONFIANCA = [
        self::CONFIANCA_DECLARADO => 1,
        self::CONFIANCA_INDICIO => 2,
        self::CONFIANCA_REGISTRO_OFICIAL => 3,
        self::CONFIANCA_CONFIRMADO => 4,
    ];

    // ---------------------------------------------------------------- medida

    public const MEDIDA_AREA_M2 = 'area_m2';

    public const MEDIDA_AREA_HA = 'area_ha';

    public const MEDIDA_VALOR_BRL = 'valor_brl';

    public static function rotuloTipo(?string $tipo): string
    {
        return self::TIPOS[$tipo] ?? 'Bem';
    }

    /**
     * Plural do rótulo do tipo — "10 imóveis rurais", não "10 Imóvel rural".
     *
     * Mora aqui, e não no template, porque o resumo do dossiê, o KPI do acervo e o nó do canvas
     * contam a mesma coisa: plural montado com `.'s'` numa view é como "Participação societárias"
     * chega a uma tela e não à outra.
     */
    public static function rotuloTipoPlural(?string $tipo): string
    {
        return match ($tipo) {
            self::TIPO_IMOVEL_MATRICULADO => 'imóveis com matrícula',
            self::TIPO_IMOVEL_URBANO => 'imóveis urbanos',
            self::TIPO_IMOVEL_RURAL => 'imóveis rurais',
            self::TIPO_IMOVEL_UNIAO => 'imóveis da União',
            self::TIPO_VEICULO => 'veículos',
            self::TIPO_MARCA => 'marcas',
            self::TIPO_EMPRESA => 'participações societárias',
            self::TIPO_POSTO => 'postos de combustível',
            self::TIPO_CREDITO => 'créditos a receber',
            default => 'bens',
        };
    }

    /**
     * Contagem já concordada: 1 vira o rótulo no singular, o resto vai para o plural.
     */
    public static function contagemTipo(?string $tipo, int $quantidade): string
    {
        return $quantidade === 1
            ? mb_strtolower(self::rotuloTipo($tipo))
            : self::rotuloTipoPlural($tipo);
    }

    public static function rotuloVinculo(?string $vinculo): string
    {
        return self::VINCULOS[$vinculo] ?? self::VINCULOS[self::VINCULO_INDETERMINADO];
    }

    /**
     * Marcas de qualificação que a Receita usa no quadro societário. A ordem importa: quem é
     * "Sócio-Administrador" é sócio E administrador, e o que vale para a tela é a cota — por isso
     * a lista de sócio é lida primeiro.
     */
    private const QUALIFICACAO_SOCIO = [
        'socio', 'titular', 'acionista', 'consorciad', 'comanditari', 'cotista', 'quotista',
        'fundador', 'empresario', 'produtor rural', 'proprietario',
    ];

    /** Quem responde pela empresa sem ser dono de cota. */
    private const QUALIFICACAO_ADMINISTRADOR = [
        'administrador', 'diretor', 'presidente', 'conselheiro', 'procurador', 'gerente',
        'inventariante', 'liquidante', 'interventor', 'sindico', 'curador', 'tutor',
        'representante', 'responsavel', 'ministro', 'tabeliao', 'oficial de registro',
        'protetor', 'membro do conselho',
    ];

    /**
     * O vínculo que a QUALIFICAÇÃO publicada descreve, ou `null` quando ela não diz nada de
     * conclusivo (aí quem chamou mantém o padrão da própria fonte).
     *
     * Existe porque o QSA da Receita mistura, na MESMA lista, quem tem cota e quem só administra:
     * "Administrador" (qualificação 05) e "Diretor" (10) não são sócios, e tratá-los como sócio
     * escreve na tela uma participação societária que a fonte nunca afirmou.
     */
    public static function vinculoPorQualificacao(?string $qualificacao): ?string
    {
        $texto = self::semAcento(mb_strtolower(trim((string) $qualificacao)));

        if ($texto === '') {
            return null;
        }

        foreach (self::QUALIFICACAO_SOCIO as $marca) {
            if (str_contains($texto, $marca)) {
                return self::VINCULO_SOCIO;
            }
        }

        foreach (self::QUALIFICACAO_ADMINISTRADOR as $marca) {
            if (str_contains($texto, $marca)) {
                return self::VINCULO_ADMINISTRADOR;
            }
        }

        return null;
    }

    /** A versão encerrada do mesmo vínculo — o diff da Receita só diz que a pessoa saiu. */
    public static function vinculoEncerrado(string $vinculo): string
    {
        return match ($vinculo) {
            self::VINCULO_ADMINISTRADOR => self::VINCULO_EX_ADMINISTRADOR,
            self::VINCULO_PROPRIETARIO => self::VINCULO_EX_PROPRIETARIO,
            default => self::VINCULO_EX_SOCIO,
        };
    }

    private static function semAcento(string $texto): string
    {
        return strtr($texto, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'ê' => 'e', 'è' => 'e',
            'í' => 'i', 'ì' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
    }

    public static function rotuloConfianca(?string $confianca): string
    {
        return self::CONFIANCAS[$confianca] ?? self::CONFIANCAS[self::CONFIANCA_INDICIO];
    }

    public static function explicacaoVinculo(?string $vinculo): string
    {
        return self::VINCULOS_EXPLICACAO[$vinculo] ?? self::VINCULOS_EXPLICACAO[self::VINCULO_INDETERMINADO];
    }

    public static function explicacaoConfianca(?string $confianca): string
    {
        return self::CONFIANCAS_EXPLICACAO[$confianca] ?? self::CONFIANCAS_EXPLICACAO[self::CONFIANCA_INDICIO];
    }

    public static function forca(?string $confianca): int
    {
        return self::FORCA_CONFIANCA[$confianca] ?? 0;
    }

    /**
     * Cor do badge de confiança. Hex inline — classe Tailwind de cor para background de badge é
     * proibida no projeto (v4 compila `oklch()` e não renderiza em todo browser).
     * O âmbar de atenção é o token #b45309 ([[project-cor-ambar-atencao-token]]).
     */
    public static function corConfianca(?string $confianca): string
    {
        return match ($confianca) {
            self::CONFIANCA_CONFIRMADO => '#15803d',
            self::CONFIANCA_REGISTRO_OFICIAL => '#1d4ed8',
            self::CONFIANCA_DECLARADO => '#b45309',
            default => '#57534e',
        };
    }

    /**
     * Medida legível. Área numérica sem unidade é armadilha: 400 hectares e 400 m² viram a mesma
     * string e o usuário compara patrimônio errado.
     */
    public static function medidaFormatada(?string $tipo, int|float|string|null $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $numero = is_string($valor) ? (float) str_replace(',', '.', $valor) : (float) $valor;

        return match ($tipo) {
            self::MEDIDA_AREA_M2 => number_format($numero, 2, ',', '.').' m²',
            self::MEDIDA_AREA_HA => number_format($numero, 4, ',', '.').' ha',
            self::MEDIDA_VALOR_BRL => Dinheiro::brl($numero),
            default => null,
        };
    }

    /**
     * A mesma medida, para TOTAL de resumo: duas casas, não quatro.
     *
     * As quatro casas do hectare existem porque é assim que o INCRA publica a parcela, e arredondar
     * o registro individual seria divergir da certidão. Um total somado não é registro de nada — ele
     * responde "quanto de terra ao todo", e "2.061,8829 ha" em corpo de destaque gasta a atenção do
     * leitor com quatro dígitos que não mudam decisão nenhuma.
     */
    public static function medidaSomada(?string $tipo, int|float|string|null $valor): ?string
    {
        if ($tipo !== self::MEDIDA_AREA_HA) {
            return self::medidaFormatada($tipo, $valor);
        }

        if ($valor === null || $valor === '') {
            return null;
        }

        $numero = is_string($valor) ? (float) str_replace(',', '.', $valor) : (float) $valor;

        return number_format($numero, 2, ',', '.').' ha';
    }
}
