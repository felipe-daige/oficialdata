<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Support\Documento;

/**
 * SNCR — CCIR (Certificado de Cadastro de Imóvel Rural) do INCRA, por TITULAR.
 *
 * ⚠️ A doc PÚBLICA lista todos os params como opcionais e isso é FALSO. O smoke de 2026-07-28
 * (`cnpj_titular` sozinho) devolveu `606` FATURADO R$ 0,26 com:
 *   "Os parâmetros 'codigo_imovel', 'uf_sede' e 'municipio_sede' são obrigatórios".
 * Ou seja: o CCIR endereça um IMÓVEL, não um titular — `cpf_titular`/`cnpj_titular` só refinam a
 * busca. Não dá para atender esta fonte com o CPF/CNPJ do alvo sozinho.
 *
 * Params reais: `codigo_imovel`* + `uf_sede`* + `municipio_sede`* (+ `cpf_titular`/`cnpj_titular`
 * e `natureza_juridica`, opcionais). `data[0]`: `dados_imovel_rural`, `dados_titulares`,
 * `dados_declarante`, `dados_controle`, `situacao_ccir`, `situacao_pagamento`,
 * `taxa_servicos_cadastrais`, `numero_autenticidade`, `boleto_pdf`.
 *
 * ⚠️ Fonte de DADO: o CCIR é cadastral (e traz boleto de taxa), não atesta regularidade fiscal.
 * A `situacao_ccir` é reproduzida como veio, nunca traduzida em Positiva/Negativa.
 */
class SncrCcirFonte extends FonteDadosInfoSimples
{
    public function chave(): string
    {
        return 'sncr_ccir';
    }

    public function slug(): string
    {
        return 'sncr/ccir';
    }

    public function pronta(): bool
    {
        return parent::pronta() && $this->validadaParaPublico();
    }

    public function aceitaPessoa(): array
    {
        return $this->tiposPessoaComPfValidado();
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.sncr_ccir', 1.00);
    }

    /**
     * Trio obrigatório do imóvel + o titular como refinamento. O param do titular é nomeado por
     * tipo (`cpf_titular`/`cnpj_titular`), não o `cpf`/`cnpj` genérico da base.
     */
    /**
     * A opção de pessoa física do select do SNCR. A origem não oferece "Pessoa Física" solta —
     * quem detém imóvel rural como PF é "Produtor Rural (Pessoa Física)".
     */
    private const NATUREZA_FISICA = 'Produtor Rural (Pessoa Física)';

    /**
     * A natureza jurídica da RFB, na grafia que o SNCR publica. Vem do alvo (ficha cadastral
     * gratuita já consultada pelo lote); a limpeza tira o código numérico quando a origem do
     * cadastro o prefixa ("2054 - Sociedade Anônima Fechada"), porque o select da origem lista
     * só o texto e casa por termo exato.
     */
    private function naturezaDeclarada(array $alvo): string
    {
        $natureza = trim((string) ($alvo['natureza_juridica'] ?? ''));

        return trim((string) preg_replace('/^\d{3,4}\s*[-–]?\s*/u', '', $natureza));
    }

    public function params(array $alvo): array
    {
        $documento = Documento::normalizar((string) ($alvo['documento'] ?? ''));

        $params = [
            'codigo_imovel' => trim((string) ($alvo['codigo_imovel'] ?? '')),
            'uf_sede' => strtoupper(trim((string) ($alvo['uf_sede'] ?? ''))),
            'municipio_sede' => trim((string) ($alvo['municipio_sede'] ?? '')),
        ];

        if (strlen($documento) === 11) {
            $params['cpf_titular'] = $documento;
        } elseif (strlen($documento) === 14) {
            $params['cnpj_titular'] = $documento;
        }

        // 🔴 `natureza_juridica` é o select "Pessoa Titular Declarante" do SNCR, obrigatório junto do
        // documento e conferido contra o cadastro. Três medições de 2026-08-31, todas FATURADAS:
        //
        //   1. sem o campo, com `cnpj_titular` → `606` "O campo 'natureza_juridica' é obrigatório
        //      para pesquisa usando o parâmetro 'cnpj'";
        //   2. com `Pessoa Jurídica` → `612` "A 'natureza_juridica' informada ('PESSOA JURIDICA')
        //      não está disponível no site";
        //   3. com `Sociedade Anônima Fechada` (o rótulo da RFB) → `200` com o CCIR inteiro.
        //
        // Ou seja: **não é "PF ou PJ", é a natureza jurídica da RFB**, escrita como o SNCR a
        // publica (o `<select id="selectNaturezaJuridica">` da origem tem 96 opções, e elas são a
        // tabela de natureza jurídica da Receita). Por isso o valor NÃO é perguntado ao usuário: ele
        // vem da ficha cadastral que o lote já consultou de graça (`ProcessarConsultaJob` injeta
        // `natureza_juridica` no alvo depois do `cadastro`). Perguntar seria pedir que o cliente
        // acertasse, de cabeça, um termo cuja recusa cobra R$ 0,26.
        if (isset($params['cpf_titular'])) {
            // Única opção de pessoa física do select — a origem não tem "Pessoa Física" solta.
            $params['natureza_juridica'] = self::NATUREZA_FISICA;
        } elseif (isset($params['cnpj_titular'])) {
            $params['natureza_juridica'] = $this->naturezaDeclarada($alvo);
        }

        return $params;
    }

    /**
     * Sem o trio obrigatório + o TITULAR a fonte fica INDISPONÍVEL. Guard caro de omitir: cada
     * ausência devolve `606` FATURADO (R$ 0,26 medidos, duas vezes).
     *
     * ⚠️ **O titular também é obrigatório na origem** — provado no smoke de 2026-07-30, que mandou o
     * trio completo (código `4330202739290`, MG, Caparaó) sem documento e recebeu
     * `606: "Um dos parâmetros deve ser informado: 'cpf_titular' ou 'cnpj_titular'."` (R$ 0,26).
     * Em produção o alvo SEMPRE tem documento, então isso não chegou a cobrar ninguém — o guard é
     * defesa em profundidade e, principalmente, uma mensagem honesta na tela. A doc pública da
     * InfoSimples lista TODOS estes params como opcionais; ela serve para grafia, nunca para decidir
     * obrigatoriedade (2ª vez que essa lição custa R$ 0,26 nesta mesma fonte).
     */
    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return $params['codigo_imovel'] !== ''
            && $params['uf_sede'] !== ''
            && $params['municipio_sede'] !== ''
            && (isset($params['cpf_titular']) || isset($params['cnpj_titular']))
            // 🔴 PJ sem natureza jurídica no alvo é `606` FATURADO na origem. A ficha cadastral
            // gratuita a entrega, mas o alvo pode chegar sem ela (cadastro fora do ar, lote
            // montado só com esta fonte) — e aí a resposta honesta é não chamar.
            && trim((string) ($params['natureza_juridica'] ?? '')) !== '';
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if ($this->params($alvo)['codigo_imovel'] !== '' && $this->naturezaDeclarada($alvo) === ''
            && strlen((string) Documento::normalizar((string) ($alvo['documento'] ?? ''))) === 14) {
            return 'O CCIR precisa da natureza jurídica do titular como o SNCR a publica, e ela vem '
                .'da ficha cadastral da Receita — consulte os dados cadastrais deste CNPJ antes.';
        }

        return 'O CCIR exige o código do imóvel no SNCR, a UF e o município da sede do imóvel, '
            .'mais o CPF ou CNPJ do titular.';
    }

    /**
     * 🔴 **A origem entrega um PDF, e o extrator derrama a PÁGINA INTEIRA em alguns campos.**
     * Medido no primeiro `200` (2026-08-31, Fazenda Sonora Estancia): `nacionalidade` veio com
     * "BRASILEIRA" seguido de 900 caracteres de rodapé legal, e `numero_autenticidade` com o número
     * certo seguido de "COMPLEMENTAR - PÁG.: 2 / 2 ÁREA CERTIFICADA…". Guardar isso cru põe o
     * rodapé do INCRA dentro do card do cliente — e, pior, faz um campo NOMEADO ("nacionalidade")
     * afirmar coisa que ele não é. Cada campo derramado é recortado pelo que ele deveria conter; o
     * que não casa vira `null`, nunca texto pela metade.
     */
    private function autenticidade(mixed $valor): ?string
    {
        return preg_match('/\d{4,6}(?:\.\d{4,6}){2,3}/u', (string) $valor, $m) === 1 ? $m[0] : null;
    }

    /**
     * Declarante sem o derrame: nome e documento vêm limpos da origem; `nacionalidade` fica só com
     * a primeira palavra e `total_pessoas_relacionadas_imovel` só com o número da frente.
     */
    private function limparDeclarante(array $declarante): array
    {
        if ($declarante === []) {
            return [];
        }

        $nacionalidade = trim((string) ($declarante['nacionalidade'] ?? ''));
        $nacionalidade = preg_match('/^\p{L}+/u', $nacionalidade, $m) === 1 ? $m[0] : null;

        $pessoas = trim((string) ($declarante['total_pessoas_relacionadas_imovel'] ?? ''));
        $pessoas = preg_match('/^\d+/', $pessoas, $m) === 1 ? $m[0] : null;

        return array_filter([
            'nome' => trim((string) ($declarante['nome'] ?? '')) ?: null,
            'cpf_cnpj' => trim((string) ($declarante['cpf_cnpj'] ?? '')) ?: null,
            'nacionalidade' => $nacionalidade,
            'total_pessoas_relacionadas_imovel' => $pessoas,
        ], fn ($valor) => $valor !== null && $valor !== '');
    }

    /**
     * O CCIR lista, em COLUNAS PARALELAS, cada matrícula que compõe o imóvel — e o extrator as
     * entrega como sete strings de valores separados por espaço, uma por coluna. Lidas soltas, elas
     * são um paredão ("4971 4847 515 599 …"); zipadas, são a tabela de registros do imóvel, que é
     * exatamente o que interessa a quem investiga patrimônio.
     *
     * 🔴 Só zipa quando TODAS as colunas presentes têm o mesmo número de itens. Contagem diferente
     * significa coluna com valor contendo espaço (ou extração truncada), e alinhar assim mesmo
     * casaria a matrícula de um registro com a área de outro — inventar dado registral é pior que
     * mostrar o paredão. Nesse caso as colunas cruas ficam como vieram.
     *
     * @return array{registros: list<array<string, string>>, restante: array<string, mixed>}
     */
    private function registrosDoImovel(array $imovel): array
    {
        $colunas = [
            'matricula' => 'matricula_transcricao',
            'cartorio_uf_municipio' => 'uf_municipio_cartorio',
            'cns_oficio' => 'cns_oficio',
            'data_registro' => 'data_registro',
            'registro' => 'registro',
            'livro_ficha' => 'livro_ficha',
            'area' => 'area',
        ];

        $listas = [];
        foreach ($colunas as $destino => $origem) {
            $bruto = trim((string) ($imovel[$origem] ?? ''));
            if ($bruto === '') {
                continue;
            }
            $listas[$destino] = preg_split('/\s+/u', $bruto) ?: [];
        }

        $tamanhos = array_unique(array_map('count', $listas));

        if ($listas === [] || count($tamanhos) !== 1 || (int) reset($tamanhos) < 1) {
            return ['registros' => [], 'restante' => $imovel];
        }

        $registros = [];
        for ($i = 0; $i < (int) reset($tamanhos); $i++) {
            $registros[] = array_map(fn (array $lista) => $lista[$i], $listas);
        }

        return [
            'registros' => $registros,
            'restante' => array_diff_key($imovel, array_flip(array_values($colunas))),
        ];
    }

    protected function mapearSucesso(array $data): array
    {
        $imovel = (array) ($data['dados_imovel_rural'] ?? []);
        $porRegistro = $this->registrosDoImovel($imovel);
        $imovel = $porRegistro['restante'];
        $declarante = $this->limparDeclarante((array) ($data['dados_declarante'] ?? []));
        $controle = (array) ($data['dados_controle'] ?? []);
        $taxa = (array) ($data['taxa_servicos_cadastrais'] ?? []);
        $titulares = array_values(array_filter(
            (array) ($data['dados_titulares'] ?? []),
            fn ($titular) => is_array($titular),
        ));

        // 🔴 **Achatado de propósito.** O `ResultadoDetalhePresenter` lê `dados.<campo>` escalar —
        // é assim que TODA fonte de dado renderiza. Enquanto o CCIR guardava o imóvel aninhado
        // (`dados.imovel.area_total`), o card do cliente saía com duas linhas ("Status" e
        // "Consultado em") sobre uma consulta paga que trouxe 15.979 ha, a classificação fundiária
        // e 28 matrículas — o defeito de [[project-fonte-dado-sem-veredito]], visto no lote 459.
        return [
            'identificadores' => array_filter([
                'codigo_imovel' => $imovel['codigo_imovel'] ?? ($data['codigo_imovel'] ?? null),
                'numero_ccir' => $controle['numero_ccir'] ?? null,
                'numero_autenticidade' => $this->autenticidade($data['numero_autenticidade'] ?? null),
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'dados' => array_filter([
                'denominacao_imovel' => $imovel['denominacao_imovel'] ?? null,
                'municipio_sede' => $imovel['municipio_sede'] ?? null,
                'uf' => $imovel['uf'] ?? null,
                'localizacao_imovel' => $imovel['indicacoes_localizacao_imovel'] ?? null,
                'classificacao_fundiaria' => $imovel['classificacao_fundiaria'] ?? null,
                'area_total_ha' => $imovel['area_total'] ?? null,
                // Área com georreferenciamento CERTIFICADO pelo INCRA. `0,0000` num imóvel de
                // 15 mil ha não é erro: é o recado de que nada ali foi certificado ainda.
                'area_certificada_ha' => $imovel['area_certificada'] ?? null,
                'modulo_fiscal_ha' => $imovel['modulo_fiscal'] ?? null,
                'numero_modulos_fiscais' => $imovel['numero_modulos_fiscais'] ?? null,
                'modulo_rural_ha' => $imovel['modulo_rural'] ?? null,
                'numero_modulos_rurais' => $imovel['numero_modulos_rurais'] ?? null,
                'fracao_minima_parcelamento_ha' => $imovel['fracao_minima_pacelamento'] ?? null,
                'ultima_declaracao' => $imovel['data_processamento_ultima_declaracao'] ?? null,
                // Situação do CERTIFICADO (quitado/pendente), não regularidade fiscal do titular.
                'situacao_ccir' => $data['situacao_ccir'] ?? null,
                'situacao_pagamento' => $data['situacao_pagamento'] ?? ($data['siuacao_pagamento'] ?? null),
                'data_lancamento' => $controle['data_lancamento'] ?? null,
                'data_geracao_ccir' => $controle['data_geracao_ccir'] ?? null,
                'data_vencimento' => $controle['data_vencimento'] ?? null,
                'declarante_nome' => $declarante['nome'] ?? null,
                'declarante_documento' => $declarante['cpf_cnpj'] ?? null,
                'total_pessoas_relacionadas' => $declarante['total_pessoas_relacionadas_imovel'] ?? null,
                'taxa_valor_total' => $taxa['valor_total'] ?? null,
                'taxa_debitos_anteriores' => $taxa['debitos_anteriores'] ?? null,
                'taxa_multa' => $taxa['multa'] ?? null,
                'taxa_juros' => $taxa['juros'] ?? null,
                // Uma linha por matrícula que compõe o imóvel, quando as colunas do PDF alinham.
                'registros' => $porRegistro['registros'] !== [] ? $porRegistro['registros'] : null,
                'titulares' => $titulares !== [] ? $titulares : null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'documentos' => array_filter([
                'boleto_pdf' => $data['boleto_pdf'] ?? null,
            ], fn ($valor) => $valor !== null && $valor !== ''),
            'mensagem' => 'Cadastro de imóvel rural localizado no SNCR/INCRA.',
        ];
    }
}
