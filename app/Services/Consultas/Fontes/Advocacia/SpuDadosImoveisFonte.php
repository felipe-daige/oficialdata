<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;

/**
 * SPU — Imóveis da União ocupados pelo alvo (Secretaria de Patrimônio da União).
 *
 * Diligência patrimonial que nenhuma outra fonte cobre: terreno de marinha, aforamento e ocupação de
 * área da União **não aparecem em matrícula comum nem no CAR**. Quem tem galpão em terreno de
 * marinha, quiosque em orla ou área portuária responde à SPU, e a taxa/laudêmio acompanha o imóvel.
 *
 * 🔑 **Parte do DOCUMENTO do alvo.** Contrato da doc pública InfoSimples
 * (`infosimples.com/consultas/sefaz-spu-dados-imoveis/`, colhida em 2026-07-30): params `cnpj`,
 * `cpf` e `rip`. Isso derrubou a premissa anterior da fase, que dizia depender de um RIP real: o
 * **RIP é campo de RESPOSTA** (`rip_imovel`), não de entrada. Consulta-se por CPF/CNPJ e a origem
 * devolve os imóveis daquele titular.
 *
 * `data[0]`: `lista_imoveis`, `rip_imovel`, `situacao`, `area_terreno_total`, `area_terreno_uniao`,
 * `fracao_terreno`, `natureza_terreno`, `tipo_terreno`, `tipo_ocupacao`, `conceituacao`,
 * `denominacao_area`, `nome_responsavel`, `cpf_cnpj_responsavel`, `grpu_responsavel`,
 * `numero_processo`, `numero_cartografia_spu`, `numero_coordenadas_utm`, `situacao_area{nome,situacao}`,
 * `testadas{logradouro,trecho}`, endereços e `quantidade_fotos_terreno`.
 *
 * Fonte de **DADO**: ocupar imóvel da União não é irregularidade — é situação patrimonial. O achado
 * é o inverso (existe vínculo com a União que o alvo não declarou), e a leitura é do usuário.
 *
 * ⚠️ A doc pública não diz o que é obrigatório — ela nunca diz, e já custou `606` FATURADO duas
 * vezes na `sncr/ccir`. O guard local exige o documento do alvo; o `rip` fica como refinamento
 * opcional quando o usuário já o tiver em mãos.
 *
 * **Dois caminhos, trocados por env sem deploy** (`CONSULTAS_SPU_DADOS_IMOVEIS_PROVIDER`):
 * - `infosimples` (default): a revenda, R$ 0,19 por chamada, com `site_receipt`.
 * - `spu_cadastro`: o ASP público do SPUnet, R$ 0, mesmo envelope (`SpuCadastroProvider`). A origem
 *   não emite documento, então o comprovante é o NOSSO (ficha + relação + páginas com procedência),
 *   pelos dois contratos abaixo — que não fazem nada enquanto a revenda entrega `site_receipt`.
 *   Recon: docs/provedores/spu/spu-dados-imoveis.md.
 */
class SpuDadosImoveisFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'spu_dados_imoveis';
    }

    public function slug(): string
    {
        return 'sefaz/spu/dados-imoveis';
    }

    /** A origem publica `cpf` E `cnpj`: pessoa física ocupa terreno de marinha tanto quanto empresa. */
    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.spu_dados_imoveis', 1.00);
    }

    public function provider(): string
    {
        return (string) config('consultas.spu_dados_imoveis_provider', 'infosimples');
    }

    /** No caminho próprio não há token de revenda a exigir — só a liberação ao público. */
    public function pronta(): bool
    {
        if ($this->provider() === 'spu_cadastro') {
            return $this->validadaParaPublico();
        }

        return parent::pronta() && $this->validadaParaPublico();
    }

    /** A relação sai na ficha (`fichasComprovante`), não em tabela de `registros[]`. */
    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $dados = (array) ($bloco['dados'] ?? []);
        $ids = (array) ($bloco['identificadores'] ?? []);
        $rotulos = [
            'situacao' => 'Situação',
            'tipo_ocupacao' => 'Tipo de ocupação',
            'conceituacao' => 'Conceituação',
            'natureza_terreno' => 'Natureza do terreno',
            'tipo_terreno' => 'Tipo de terreno',
            'area_terreno_total' => 'Área do terreno (m²)',
            'area_terreno_uniao' => 'Área da União (m²)',
            'fracao_terreno' => 'Fração do terreno',
            'situacao_area' => 'Situação da área',
            'endereco' => 'Endereço',
            'responsavel' => 'Responsável',
        ];

        $itens = [
            ['rotulo' => 'RIP', 'valor' => (string) ($ids['rip'] ?? ''), 'mono' => true],
            ['rotulo' => 'Processo', 'valor' => (string) ($ids['numero_processo'] ?? '')],
            ['rotulo' => 'Denominação da área', 'valor' => (string) ($ids['denominacao_area'] ?? '')],
        ];
        foreach ($rotulos as $chave => $rotulo) {
            $valor = $dados[$chave] ?? null;
            $itens[] = ['rotulo' => $rotulo, 'valor' => is_scalar($valor) ? (string) $valor : ''];
        }

        $linhas = array_map(
            fn ($i) => trim(implode(' - ', array_filter([
                (string) (((array) $i)['rip'] ?? ''),
                (string) (((array) $i)['endereco'] ?? ''),
            ]))),
            array_values((array) ($bloco['imoveis'] ?? [])),
        );

        return [[
            'titulo' => 'Imóvel da União (SPU)',
            'meta' => $bloco['mensagem'] ?? null,
            'itens' => $itens,
            'listas' => [['titulo' => 'Imóveis vinculados ao documento', 'linhas' => array_values(array_filter($linhas))]],
        ]];
    }

    /** RIP do imóvel, quando o usuário já o tem — refinamento, nunca requisito (é saída, não entrada). */
    public function params(array $alvo): array
    {
        $params = parent::params($alvo);

        $rip = trim((string) ($alvo['rip'] ?? ''));
        if ($rip !== '') {
            $params['rip'] = $rip;
        }

        return $params;
    }

    protected function mapearSucesso(array $data): array
    {
        // ⚠️ `situacao_area` é LISTA, não objeto — o smoke da Petrobras (2026-07-30) devolveu 2
        // entradas `{nome, situacao}`. Lida como objeto, a linha saía vazia.
        $areas = array_values(array_filter(
            (array) ($data['situacao_area'] ?? []),
            fn ($a) => is_array($a),
        ));

        // `total_imoveis` é o TOTAL declarado pela origem, e só o caminho próprio manda: a SPU
        // pagina de 60 em 60, e contar a relação recebida subestimaria o acervo do responsável.
        $relacao = is_array($data['lista_imoveis'] ?? null) ? $data['lista_imoveis'] : [];
        $total = is_numeric($data['total_imoveis'] ?? null) ? (int) $data['total_imoveis'] : count($relacao);

        return [
            'identificadores' => array_filter([
                'rip' => $data['rip_imovel'] ?? null,
                'numero_processo' => $data['numero_processo'] ?? null,
                'denominacao_area' => $data['denominacao_area'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
            'dados' => array_filter([
                'situacao' => $data['situacao'] ?? null,
                'situacao_area' => $this->areasResumidas($areas),
                'tipo_ocupacao' => $data['tipo_ocupacao'] ?? null,
                'natureza_terreno' => $data['natureza_terreno'] ?? null,
                'tipo_terreno' => $data['tipo_terreno'] ?? null,
                'conceituacao' => $data['conceituacao'] ?? null,
                // Área da UNIÃO dentro do terreno é o número que importa: é sobre ela que incidem
                // foro e laudêmio. Guardada ao lado da área total, nunca no lugar dela.
                // ⚠️ Preferir SEMPRE o `normalizado_*`: a string crua vem com o "m²" quebrado em
                // latin-1 ("64.802,58 m?" no smoke de 2026-07-30). Texto sujo em card pago é
                // mojibake na cara do cliente; o normalizado é numérico e limpo.
                'area_terreno_total' => $data['normalizado_area_terreno_total'] ?? $this->semMojibake($data['area_terreno_total'] ?? null),
                'area_terreno_uniao' => $data['normalizado_area_terreno_uniao'] ?? $this->semMojibake($data['area_terreno_uniao'] ?? null),
                'fracao_terreno' => $data['normalizado_fracao_terreno'] ?? ($data['fracao_terreno'] ?? null),
                'responsavel' => $data['nome_responsavel'] ?? null,
                'endereco' => $data['endereco_prefeitura'] ?? ($data['endereco_comunidade'] ?? null),
                'total_imoveis' => is_array($data['lista_imoveis'] ?? null) ? $total : null,
            ], fn ($v) => $v !== null && $v !== ''),
            // Relação de imóveis do titular: é o que transforma a consulta em diligência (um alvo
            // pode ocupar vários). Preservada inteira; o presenter formata linha a linha.
            'imoveis' => $relacao,
            // Lido pelo aviso de "relação truncada" do dossiê de bens (`PatrimonioService`).
            'tem_mais_paginas' => $total > count($relacao),
            'mensagem' => $this->mensagemDe($data, $total, count($relacao)),
        ];
    }

    /** Situações da área em uma linha: o mesmo terreno pode ter situação distinta por trecho. */
    private function areasResumidas(array $areas): ?string
    {
        $linhas = [];
        foreach ($areas as $area) {
            $nome = trim((string) ($area['nome'] ?? ''));
            $situacao = trim((string) ($area['situacao'] ?? ''));
            $linha = trim($nome !== '' && $situacao !== '' ? "{$nome}: {$situacao}" : $nome.$situacao);
            if ($linha !== '') {
                $linhas[] = $linha;
            }
        }

        return $linhas === [] ? null : implode(' · ', $linhas);
    }

    /**
     * Texto da origem em latin-1 mal convertido (o "m²" chega como caractere de substituição). Só
     * remove o caractere inválido — adivinhar o resto em dado pago é pior do que cortar.
     */
    private function semMojibake(mixed $valor): mixed
    {
        // Número não passa por limpeza de texto: converter para string aqui trocaria 400.0 por
        // "400" e quebraria qualquer conta/ordenação lá na frente.
        if (is_int($valor) || is_float($valor)) {
            return $valor;
        }

        $texto = trim((string) ($valor ?? ''));
        if ($texto === '') {
            return null;
        }

        $limpo = trim(str_replace(["\xEF\xBF\xBD", 'ï¿½'], '', $texto));

        return $limpo === '' ? null : $limpo;
    }

    private function mensagemDe(array $data, int $total, int $recebidos): string
    {
        $base = $this->mensagemBase($data, $total, $recebidos);

        // Aviso do caminho próprio quando a ficha do imóvel principal não abriu: a relação está
        // completa, mas os campos do imóvel vêm vazios — e o cliente precisa saber por quê.
        $aviso = trim((string) ($data['mensagem'] ?? ''));

        return $aviso === '' ? $base : "{$base} {$aviso}";
    }

    private function mensagemBase(array $data, int $total, int $recebidos): string
    {
        $rip = trim((string) ($data['rip_imovel'] ?? ''));

        if ($total > $recebidos && $recebidos > 0) {
            return "A SPU registra {$total} imóveis da União vinculados a este documento; esta consulta trouxe os {$recebidos} primeiros.";
        }

        if ($total > 1) {
            return "A SPU registra {$total} imóveis da União vinculados a este documento.";
        }

        return $rip === ''
            ? 'A SPU retornou dados de imóvel da União para este documento.'
            : "Imóvel da União RIP {$rip} vinculado a este documento.";
    }
}
