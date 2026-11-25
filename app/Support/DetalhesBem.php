<?php

namespace App\Support;

use App\Models\BemEncontrado;
use App\Support\Reports\ReportTheme;

/**
 * O `detalhes` (jsonb) de um bem em forma de rótulo/valor — o que a fonte trouxe e a tela nunca
 * mostrou.
 *
 * 🔴 Existe porque o dossiê imprimia UMA linha por bem e descartava o resto. A participação
 * societária da RFB grava 20 campos por empresa (situação cadastral, porte, capital, CNAE,
 * endereço, quadro societário, entrada do alvo na sociedade) e a tela dizia apenas
 * `RAZÃO SOCIAL · Sócio-Administrador · CNPJ ...`. Dado pago e já em mãos, invisível: o mesmo
 * defeito que `BemEncontrado::registro()` corrigiu para o bloco registral em 2026-08-15, repetido
 * em todas as outras chaves do jsonb.
 *
 * ⚠️ **Renderizador genérico de propósito.** Metade das fontes (SPU, SIGEF, INPI) despeja o item
 * CRU da origem em `detalhes`, então a lista de chaves é aberta e cresce sem passar por aqui —
 * chave desconhecida vira rótulo humanizado em vez de sumir. O whitelist seria a garantia de que
 * o campo novo de amanhã nasce invisível, que é exatamente o defeito que este arquivo conserta.
 *
 * O que NÃO aparece está em `OCULTOS`, e só por um destes dois motivos: a tela já imprime o campo
 * em outro lugar (cartório, matrícula e situação registral têm bloco próprio; UF e município estão
 * na linha de meta) ou é plumbing interno sem leitura para o usuário (slug da pesquisa, flag de
 * orçamento). Nada é escondido por ser "detalhe demais".
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md
 */
final class DetalhesBem
{
    /**
     * Chaves que a tela já diz em outro lugar, ou que não são dado do bem.
     *
     * 🔴 `qualificacao` é o CÓDIGO da RFB ("49"), e `qualificacao_descricao` ("Sócio-Administrador")
     * já vai na descrição da linha — imprimir os dois viraria "49" numa coluna de dossiê jurídico.
     * `nome_socio`/`tipo_socio` descrevem o PRÓPRIO alvo, cujo nome é o título da página.
     */
    private const OCULTOS = [
        // Bloco registral (BemEncontrado::registro()).
        'cartorio', 'cartorio_numero', 'matricula', 'cns', 'registro_situacao', 'registro_confirmado',
        // Já impressos na linha ou no cabeçalho do grupo.
        'uf', 'municipio', 'razao_social', 'qualificacao', 'qualificacao_descricao',
        'nome_socio', 'tipo_socio', 'cnpj_basico',
        // Plumbing.
        'origem', 'fonte', 'consultado_em', 'pesquisa_slug', 'detalhada', 'nada_consta',
        'status', 'confianca', 'comprovante_arquivo', 'comprovante_sintetico',
        // 🔴 `pagina` é a paginação DA ORIGEM, não um atributo do bem: "PAGINA 1" ocupava uma
        // coluna do cabeçalho do grupo para dizer que o SIGEF devolveu a primeira página. Quem
        // precisa dessa informação já a recebe dita por extenso — a ressalva "relação truncada na
        // primeira página" e o "de 12 que a origem numera" do resumo —, e as duas explicam o que
        // o número sozinho não explicava.
        'pagina',
        // Zona e domínio do imóvel: a linha já os imprime como selo, com a origem ao lado
        // (`BemEncontrado::classificacao()`). Sem este corte a ficha repetiria "Zona: rural" logo
        // abaixo do selo e ainda despejaria o objeto cru da declaração do usuário.
        'zona', 'zona_origem', 'classificacao_usuario',
    ];

    /** Ordem de leitura. Quem não está aqui vai depois, na ordem em que a fonte gravou. */
    private const ORDEM = [
        'situacao_cadastral', 'data_situacao_cadastral', 'nome_fantasia', 'natureza_juridica',
        'porte', 'capital_social', 'cnae_principal', 'data_inicio_atividade', 'matriz_filial',
        'simples_nacional', 'mei', 'data_entrada', 'saida_detectada_em', 'faixa_etaria_socio',
        'total_socios', 'socios', 'endereco', 'competencia',
        // Veículo confirmado pela placa: quem é o dono HOJE e desde quando (no máximo) vem antes
        // da ficha técnica. Quem lê a linha decide penhora, não compra o carro — cor e combustível
        // são contexto, proprietário e data do CRV são o produto.
        'proprietario_nome', 'proprietario_documento', 'emissao_ultimo_crv', 'possuidor_nome',
        'possuidor_documento', 'restricoes', 'situacao_veiculo', 'placa', 'chassi', 'renavam',
        'marca_modelo', 'ano_fabricacao', 'ano_modelo', 'cor', 'tipo_veiculo', 'especie',
        'combustivel', 'origem_veiculo', 'atualizado_em',
    ];

    private const ROTULOS = [
        'acervo_incompleto' => 'Acervo do cartório incompleto',
        'ano_fabricacao' => 'Ano de fabricação',
        'ano_modelo' => 'Ano do modelo',
        'area_total_terreno' => 'Área total do terreno',
        'atualizado_em' => 'Base atualizada em',
        'baixada' => 'Empresa baixada',
        'capital_social' => 'Capital social',
        'cargo' => 'Cargo',
        'certidao_codigo' => 'Código da certidão',
        'chassi' => 'Chassi',
        'cnae_principal' => 'CNAE principal',
        'combustivel' => 'Combustível',
        'competencia' => 'Competência da base',
        'conceituacao' => 'Conceituação',
        'cor' => 'Cor',
        'data_abertura' => 'Abertura da empresa',
        'data_entrada' => 'Entrada na sociedade',
        'data_inicio_atividade' => 'Início da atividade',
        'data_pesquisa' => 'Data da pesquisa',
        'data_situacao_cadastral' => 'Data da situação cadastral',
        'detentores' => 'Detentores da parcela',
        'emissao_ultimo_crv' => 'Emissão do último CRV',
        'endereco' => 'Endereço',
        'especie' => 'Espécie',
        'faixa_etaria_socio' => 'Faixa etária do sócio',
        'fracao_ideal' => 'Fração ideal',
        'historicos' => 'Histórico do vínculo',
        'indisponivel' => 'Indisponibilidade registrada',
        'marca_modelo' => 'Marca e modelo',
        'matriz_filial' => 'Matriz ou filial',
        'mei' => 'MEI',
        'mensagem' => 'Mensagem da origem',
        'natureza' => 'Natureza',
        'natureza_juridica' => 'Natureza jurídica',
        'natureza_terreno' => 'Natureza do terreno',
        'nivel' => 'Nível na cadeia societária',
        'nome_fantasia' => 'Nome fantasia',
        'numero_processo' => 'Processo',
        'origem_veiculo' => 'Origem do veículo',
        'placa' => 'Placa',
        'porte' => 'Porte',
        'possuidor_documento' => 'CPF/CNPJ do possuidor',
        'possuidor_nome' => 'Possuidor',
        'proprietario_documento' => 'CPF/CNPJ do proprietário',
        'proprietario_nome' => 'Proprietário atual',
        'protocolo' => 'Protocolo da pesquisa',
        'recuperacao_judicial' => 'Recuperação judicial',
        'regime_utilizacao' => 'Regime de utilização',
        'renavam' => 'RENAVAM',
        'responsavel' => 'Responsável',
        'restricoes' => 'Restrições no registro',
        'saida_detectada_em' => 'Saída detectada em',
        'simples_nacional' => 'Simples Nacional',
        'situacao' => 'Situação',
        'situacao_cadastral' => 'Situação cadastral',
        'situacao_parcela' => 'Situação da parcela',
        'situacao_veiculo' => 'Situação do veículo',
        'socios' => 'Quadro societário',
        'tipo_ocupacao' => 'Tipo de ocupação',
        'tipo_veiculo' => 'Tipo de veículo',
        'total_socios' => 'Sócios no quadro',
    ];

    /** Valores monetários chegam como número puro da origem — sem `R$` viram "1000". */
    private const MOEDA = ['capital_social', 'valor', 'valor_total', 'valor_venal', 'emolumento'];

    /**
     * Os campos que DECIDEM, e por isso saem do corpo cinzento da grade.
     *
     * 🔴 Grade plana é grade não lida. Capital social é o que dimensiona a penhora da cota, o
     * tamanho do quadro diz se ela é de um dono só ou de um bloco, e a data de entrada é o que
     * situa a participação em relação à dívida (art. 792 CPC — fraude à execução se compara data
     * com data). Nenhum dos três pode ter o mesmo peso visual de "MEI: Não".
     */
    private const DESTAQUE = ['capital_social', 'total_socios', 'data_entrada', 'saida_detectada_em'];

    /**
     * Estado que muda a conclusão inteira — vira selo colorido, não linha de grade.
     *
     * Cota de empresa BAIXADA não sustenta penhora, e a diferença entre isso e ATIVA estava
     * saindo em cinza-400 do mesmo tamanho do nome fantasia. Cor pelo `ReportTheme::statusHex`,
     * que é a mesma tabela do resto do produto ([[feedback-fonte-unica-entre-features]]).
     */
    private const SELO = ['situacao_cadastral', 'situacao', 'situacao_parcela'];

    /** Texto acima disto ocupa a linha inteira: endereço e CNAE quebravam a grade em 3 colunas. */
    private const LARGURA_FULL = 60;

    /** Lista com mais que isto vira "… +N": o jsonb do QSA cabe em 12 nomes, a célula não. */
    private const MAX_ITENS_LISTA = 6;

    /** @return list<array{chave: string, label: string, valor: string, tipo: string, itens: list<string>, destaque: bool, largura: string, hex: string|null}> */
    public static function itens(BemEncontrado $bem): array
    {
        return self::de($bem->detalhes);
    }

    /**
     * @param  array<string, mixed>|null  $detalhes
     * @return list<array{chave: string, label: string, valor: string, tipo: string, itens: list<string>, destaque: bool, largura: string, hex: string|null}>
     */
    public static function de(?array $detalhes): array
    {
        $detalhes = (array) ($detalhes ?? []);

        if ($detalhes === []) {
            return [];
        }

        $ordenadas = array_keys($detalhes);
        usort($ordenadas, function (string $a, string $b) use ($ordenadas) {
            $pa = array_search($a, self::ORDEM, true);
            $pb = array_search($b, self::ORDEM, true);
            $pa = $pa === false ? count(self::ORDEM) + (int) array_search($a, $ordenadas, true) : $pa;
            $pb = $pb === false ? count(self::ORDEM) + (int) array_search($b, $ordenadas, true) : $pb;

            return $pa <=> $pb;
        });

        $itens = [];

        foreach ($ordenadas as $chave) {
            if (in_array($chave, self::OCULTOS, true)) {
                continue;
            }

            $valor = self::valor((string) $chave, $detalhes[$chave]);

            if ($valor === null) {
                continue;
            }

            $chave = (string) $chave;
            $lista = is_array($detalhes[$chave]) ? self::partes($detalhes[$chave]) : [];
            $tipo = self::tipo($chave, $valor, $lista !== []);

            $itens[] = [
                'chave' => $chave,
                'label' => self::rotulo($chave),
                'valor' => $valor,
                'tipo' => $tipo,
                // A lista chega inteira (sem o corte de `+N` do texto): quem desenha decide se
                // vira chip por sócio ou uma linha só. Nome de sócio é material de trabalho.
                'itens' => $lista,
                'destaque' => in_array($chave, self::DESTAQUE, true),
                'largura' => $tipo === 'lista' || mb_strlen($valor) > self::LARGURA_FULL ? 'full' : 'auto',
                'hex' => $tipo === 'selo' ? ReportTheme::statusHex($valor) : null,
            ];
        }

        return $itens;
    }

    /**
     * Como o valor se lê na tela: selo colorido, número de destaque, data, dinheiro ou texto.
     * Quem desenha não repete esta decisão — ela é a mesma no cabeçalho do grupo e na linha.
     */
    private static function tipo(string $chave, string $valor, bool $ehLista): string
    {
        return match (true) {
            $ehLista => 'lista',
            in_array($chave, self::SELO, true) => 'selo',
            in_array($chave, self::MOEDA, true) => 'moeda',
            // Data reconhecida pela FORMA já formatada (d/m/Y ou m/Y) — a origem manda ISO e
            // texto livre no mesmo campo, e só o formato distingue os dois.
            (bool) preg_match('#^\d{2}/(\d{2}/)?\d{4}$#', $valor) => 'data',
            default => 'texto',
        };
    }

    /**
     * A lista item a item, para virar chip na tela.
     *
     * @param  array<mixed>  $valores
     * @return list<string>
     */
    private static function partes(array $valores): array
    {
        $partes = [];

        foreach ($valores as $item) {
            $texto = is_array($item)
                ? self::doItem($item)
                : (is_bool($item) ? ($item ? 'Sim' : 'Não') : trim((string) $item));

            if ($texto !== null && $texto !== '') {
                $partes[] = $texto;
            }
        }

        return $partes;
    }

    /** Chave sem rótulo cadastrado vira texto legível — nunca desaparece. */
    private static function rotulo(string $chave): string
    {
        if (isset(self::ROTULOS[$chave])) {
            return self::ROTULOS[$chave];
        }

        return ucfirst(str_replace('_', ' ', $chave));
    }

    private static function valor(string $chave, mixed $valor): ?string
    {
        if ($valor === null || $valor === '' || $valor === []) {
            return null;
        }

        // Enum do registro de veículos vira texto aqui, e não no jsonb: o que está gravado é o que
        // a origem respondeu, e o dossiê é leitura. Chave que não é de veículo passa direto.
        $valor = Veiculo::detalhesLegiveis([$chave => $valor])[$chave];

        // Booleano é resposta, e `false` é uma delas: "não é do Simples" é dado, não ausência.
        if (is_bool($valor)) {
            return $valor ? 'Sim' : 'Não';
        }

        if (is_int($valor) || is_float($valor)) {
            return in_array($chave, self::MOEDA, true)
                ? Dinheiro::brl((float) $valor)
                : trim(rtrim(rtrim(number_format((float) $valor, 4, ',', '.'), '0'), ','));
        }

        if (is_array($valor)) {
            return self::lista($valor);
        }

        $texto = trim((string) $valor);

        if ($texto === '') {
            return null;
        }

        // Número monetário que a origem mandou como string ("1000.00").
        if (in_array($chave, self::MOEDA, true) && is_numeric($texto)) {
            return Dinheiro::brl((float) $texto);
        }

        // 🔴 `DataBr::formatar` reconhece por FORMA e devolve intacto o que não é data — a origem
        // publica ISO (`2022-03-16`) e o dossiê é lido em pt-BR ([[project-databr-parse-icone-painel]]).
        return mb_substr((string) DataBr::formatar($texto), 0, 300);
    }

    /**
     * Lista da origem em uma linha. Sócio, detentor e histórico chegam como array de arrays; sem
     * isto a célula sairia "Array" ou o campo inteiro sumiria do dossiê.
     *
     * @param  array<mixed>  $valores
     */
    private static function lista(array $valores): ?string
    {
        $partes = [];

        foreach ($valores as $item) {
            if (is_array($item)) {
                $texto = self::doItem($item);
            } elseif (is_bool($item)) {
                $texto = $item ? 'Sim' : 'Não';
            } else {
                $texto = trim((string) $item);
            }

            if ($texto !== null && $texto !== '') {
                $partes[] = $texto;
            }
        }

        if ($partes === []) {
            return null;
        }

        $sobra = count($partes) - self::MAX_ITENS_LISTA;
        $partes = array_slice($partes, 0, self::MAX_ITENS_LISTA);

        return implode(' · ', $partes).($sobra > 0 ? ' · +'.$sobra : '');
    }

    /**
     * Um elemento de lista composta: nome primeiro, qualificação depois.
     *
     * @param  array<string, mixed>  $item
     */
    private static function doItem(array $item): ?string
    {
        $texto = fn (string $chave) => is_scalar($item[$chave] ?? null) ? trim((string) $item[$chave]) : '';

        $principal = '';
        foreach (['nome', 'razao_social', 'denominacao', 'titulo', 'descricao', 'cargo'] as $chave) {
            if (($principal = $texto($chave)) !== '') {
                break;
            }
        }

        if ($principal === '') {
            // Sem campo conhecido, o item ainda é dado: sai a lista dos escalares que ele tem.
            $escalares = array_filter($item, fn ($v) => is_scalar($v) && trim((string) $v) !== '');

            return $escalares === [] ? null : implode(' · ', array_map(
                fn ($v) => (string) DataBr::formatar(trim((string) $v)),
                $escalares
            ));
        }

        $complemento = '';
        foreach (['qualificacao', 'cargo', 'cpf_cnpj', 'documento'] as $chave) {
            $candidato = $texto($chave);

            if ($candidato !== '' && $candidato !== $principal) {
                $complemento = $candidato;
                break;
            }
        }

        return $principal.($complemento !== '' ? ' - '.$complemento : '');
    }
}
