<?php

namespace App\Services\Api;

/**
 * Base das APIs de CONSULTA PROCESSUAL sobre o e-SAJ — a relação de processos de uma parte, lida
 * direto do portal público do tribunal.
 *
 * 🔴 **Integração nossa ponta a ponta, sem provedor no caminho.** O portal responde a HTTP direto:
 * não há navegador, credencial nem contrato de terceiro. O que se vende é o que a
 * {@see \App\Services\Api\CatalogoApisProprias} chama de próprio — o teste do "trocar a base URL
 * pela do provedor" não passa, porque provedor não existe deste lado.
 *
 * 🔴 **Entrega ESTRITAMENTE MAIS que a fonte paga do mesmo acervo.** Medição de 2026-09-01, mesmo
 * processo nas duas origens: campos idênticos, movimentações de **5 para 105**, atos com teor de
 * **1 para 8**. O teto de 5 é do endpoint do provedor, não do portal.
 *
 * ⚠️ **Uma spec por tribunal E por grau, não um parâmetro.** 1º e 2º graus são acervos distintos
 * (`cpopg` / `cposg`), com URL e disponibilidade próprias, e cada host precisou do seu smoke —
 * na medição de 2026-09-01 três portais da mesma família recusaram conexão ou devolveram `403`.
 * Publicar um parâmetro `tribunal` prometeria cobertura que ninguém mediu.
 *
 * Contrato e armadilhas do parsing: {@see \App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase}.
 */
abstract class EspecificacaoEsajProcessos extends EspecificacaoApiBase
{
    /** Sigla do tribunal em minúsculas, como em `consultas.providers.esaj.portais` (ex.: `tjsp`). */
    abstract protected function tribunal(): string;

    /** UF do tribunal, para `jurisdicao()`. */
    abstract protected function uf(): string;

    /** Estado por extenso COM a preposição (`de São Paulo`, `do Acre`) — ver a fonte homônima. */
    abstract protected function estadoPorExtenso(): string;

    /** 1 ou 2. Decide `cpopg`/`cposg` lá embaixo e o rótulo aqui em cima. */
    abstract protected function grau(): int;

    public function slug(): string
    {
        return sprintf('processos-%s-%s-grau', $this->tribunal(), $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function chaveFonte(): ?string
    {
        return sprintf('%s_esaj_%s_grau', $this->tribunal(), $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function nome(): string
    {
        return sprintf('Processos judiciais — %s %dº grau', strtoupper($this->tribunal()), $this->grau());
    }

    public function resumo(): string
    {
        return sprintf(
            'Relação de processos de um CPF/CNPJ no %dº grau do %s, com partes, andamento e teor dos atos.',
            $this->grau(),
            strtoupper($this->tribunal()),
        );
    }

    public function descricao(): array
    {
        return [
            sprintf(
                'Responde "o que existe contra ou a favor deste documento no %s": a relação de processos em '
                    .'que ele figura como parte no %dº grau, com classe, assunto, foro, vara, valor da causa, '
                    .'partes e a linha do tempo do feito.',
                strtoupper($this->tribunal()),
                $this->grau(),
            ),
            'Aceita os dois endereçamentos: o CPF/CNPJ da parte (devolve a relação, paginada) ou o número '
                .'CNJ de um processo (devolve a ficha daquele feito, sem paginar).',
            'Leitura direta do portal público do tribunal — não é certidão, não tem validade nem fé pública. '
                .'A origem é gratuita; o preço cobre a automação, o parsing e o arquivamento.',
        ];
    }

    protected function jurisdicao(): array
    {
        return [$this->uf()];
    }

    protected function nomeOrgao(): string
    {
        return sprintf('Tribunal de Justiça %s (%s)', $this->estadoPorExtenso(), strtoupper($this->tribunal()));
    }

    public function parametros(): array
    {
        return [
            [
                'nome' => 'cpf_cnpj',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da parte. Com ou sem máscara. '
                    .'Obrigatório quando `processo` não for enviado.',
                'exemplo' => '02558157000162',
            ],
            [
                'nome' => 'processo',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Número CNJ do processo. Quando presente VENCE o documento: endereçar um '
                    .'processo é exato e não pagina. Obrigatório quando `cpf_cnpj` não for enviado.',
                'exemplo' => '0041913-62.2006.8.26.0224',
            ],
            [
                'nome' => 'pagina',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'Página da relação por documento. O portal devolve 25 processos por página; '
                    .'o padrão é 1.',
                'exemplo' => 1,
            ],
        ];
    }

    /**
     * 🔴 **Corrigida em 09/11/2026 contra a resposta REAL, medida em produção.**
     *
     * Esta tabela publicava `status_consulta`, `total_processos` e `processos[]`. O motor nunca
     * devolveu nada disso: o bloco de `EsajProcessosFonteBase` é `status`, `nada_consta`,
     * `total_registros` e `registros[]`, e cada linha de `registros[]` tem `processo` (não
     * `numero`). Medido no smoke de `processos-tjmg-primeiro-grau` (protocolo 1092): veio
     * `{"status":"Negativa","registros":[],"total_registros":0,"nada_consta":true}`.
     *
     * É a mesma classe de defeito do `422` de 29/10/2026 — doc que o cliente lê e payload que o
     * servidor manda em desacordo —, só que na SAÍDA. Nenhuma das 7 specs da família estava aberta,
     * então ninguém tinha batido nisso; as duas do eproc iam abrir herdando o erro.
     */
    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva` (há processos), `Negativa` (nenhum) ou `INDETERMINADO` quando a origem não serviu a relação. Parte sem processo é resposta, não falha.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => 'Atalho do veredito: `true` quando a relação veio vazia.'],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => '⚠️ O total que a ORIGEM declara para o documento, não o que coube nesta página.'],
            ['caminho' => 'total_detalhados', 'tipo' => 'integer', 'descricao' => 'Quantos processos tiveram a ficha aberta nesta consulta — é o tamanho de `registros[]`.'],
            ['caminho' => 'registros[].processo', 'tipo' => 'string', 'descricao' => 'Número CNJ do processo.'],
            ['caminho' => 'registros[].classe', 'tipo' => 'string', 'descricao' => 'Classe processual, como o tribunal a nomeia.'],
            ['caminho' => 'registros[].assunto', 'tipo' => 'string', 'descricao' => 'Assunto do feito.'],
            ['caminho' => 'registros[].foro', 'tipo' => 'string', 'descricao' => 'Foro/comarca onde o processo tramita.'],
            ['caminho' => 'registros[].vara', 'tipo' => 'string', 'descricao' => 'Vara do feito.'],
            ['caminho' => 'registros[].valor_acao', 'tipo' => 'string', 'descricao' => 'Valor da causa, como publicado.'],
            ['caminho' => 'registros[].distribuicao', 'tipo' => 'string', 'descricao' => 'Data de distribuição (1º grau).'],
            ['caminho' => 'registros[].recebido_em', 'tipo' => 'string', 'descricao' => '⚠️ Só no 2º grau, e de propósito: a 2ª instância não tem distribuição, tem ingresso do recurso no tribunal.'],
            ['caminho' => 'registros[].juiz', 'tipo' => 'string', 'descricao' => 'Magistrado do feito (1º grau).'],
            ['caminho' => 'registros[].relator', 'tipo' => 'string', 'descricao' => 'Relator (2º grau) — chave separada de `juiz` porque chamar desembargador de juiz é errado.'],
            ['caminho' => 'registros[].partes', 'tipo' => 'string', 'descricao' => 'As partes numa string, com o RÓTULO que o tribunal usou (`Agravante: Fulano; Agravado: Sicrano`), não uma lista fechada de polos.'],
            ['caminho' => 'registros[].parte_consultada', 'tipo' => 'string', 'descricao' => '🔴 Quem foi consultado e em que polo (`Impetrado: …`) — responde "meu alvo processa ou é processado?". Vazia quando a origem não publica a parte naquela linha, e silêncio da origem é silêncio nosso.'],
            ['caminho' => 'registros[].situacao', 'tipo' => 'string', 'descricao' => 'Desfecho do cabeçalho ("Extinto", "Remetido a Outro Tribunal"). Não existe na fonte paga do mesmo acervo.'],
            ['caminho' => 'registros[].apensos', 'tipo' => 'string', 'descricao' => 'Processos apensados, quando a ficha os conta.'],
            ['caminho' => 'registros[].processo_principal', 'tipo' => 'string', 'descricao' => 'O principal, quando este é incidente. Não é a mesma relação que `apensos`.'],
            ['caminho' => 'registros[].ultima_movimentacao', 'tipo' => 'string', 'descricao' => 'Data e teor resumido do último ato.'],
            ['caminho' => 'registros[].total_movimentacoes', 'tipo' => 'string', 'descricao' => '⚠️ String, não inteiro: quando a origem não serve a trilha, vem a FRASE "não servidas pela origem nesta consulta" em vez de um `0` que seria afirmação falsa.'],
            ['caminho' => 'pagina_atual', 'tipo' => 'integer', 'descricao' => 'Página que esta consulta leu.'],
            ['caminho' => 'total_paginas', 'tipo' => 'integer', 'descricao' => 'Páginas que a origem declara para a relação.'],
            ['caminho' => 'tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Há continuação a pedir. Cada página é uma consulta à parte, cobrada.'],
            ['caminho' => 'relacao_limitada', 'tipo' => 'boolean', 'descricao' => '🔴 A relação bateu no TETO da origem: `total_registros` é limite, não acervo, e acima dele não existe página a comprar.'],
            ['caminho' => 'fichas_truncadas', 'tipo' => 'integer', 'descricao' => 'Quantas fichas a origem serviu incompletas nesta consulta.'],
            ['caminho' => 'mensagem', 'tipo' => 'string', 'descricao' => 'Frase pronta para tela e laudo, já com as ressalvas de teto e de outro sistema quando elas valem.'],
        ];
    }

    public function exemploRequisicao(): array
    {
        return ['cpf_cnpj' => '02558157000162'];
    }

    public function exemploResposta(): array
    {
        // 🔴 Forma MEDIDA (ver o docblock de `camposResposta()`), não desenhada: `registros[]` com
        // `processo`, e as partes numa STRING com o rótulo da origem.
        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 12,
            'total_detalhados' => 12,
            'registros' => [
                [
                    'processo' => '0041913-62.2006.8.26.0224',
                    'classe' => 'Procedimento Comum Cível',
                    'assunto' => 'Prestação de Serviços',
                    'foro' => 'Foro de Guarulhos',
                    'vara' => '3ª Vara Cível',
                    'valor_acao' => 'R$ 48.300,00',
                    'distribuicao' => '14/03/2024',
                    'partes' => 'Reqte: Fulano de Tal; Reqda: Empresa Exemplo S.A.',
                    'parte_consultada' => 'Reqda: Empresa Exemplo S.A.',
                    'situacao' => 'Extinto',
                    'ultima_movimentacao' => '14/08/2026 — Certidão de Publicação Expedida',
                    'total_movimentacoes' => '37',
                ],
            ],
            'pagina_atual' => 1,
            'total_paginas' => 1,
            'tem_mais_paginas' => false,
            'relacao_limitada' => false,
            'fichas_truncadas' => 0,
            'mensagem' => 'Foram localizados 12 processo(s) para o documento consultado.',
        ];
    }

    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'É PESQUISA processual: leitura do portal público, sem número de validade, sem '
                        .'assinatura e sem fé pública. Não substitui a certidão de distribuição do tribunal, '
                        .'e apresentá-la como tal em processo ou due diligence é erro do integrador.',
                ],
            ],
            [
                'titulo' => 'A relação é da PARTE, e o portal casa o documento como texto',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'O portal indexa por documento de QUALQUER parte do processo — inclusive terceiros, '
                        .'peritos e interessados. Um processo devolvido não significa que o alvo é autor ou réu: '
                        .'confira `partes[].rotulo` antes de atribuir posição.',
                    'A relação vem paginada de 25 em 25. Documento de parte grande passa de mil processos: '
                        .'pagine até `total_processos`, não pare na primeira página.',
                ],
            ],
        ], $this->notasDoTribunal());
    }

    /**
     * Notas próprias do tribunal — cobertura aberta, grau ausente, saída por proxy.
     *
     * @return list<array{titulo: string, nivel: string, paragrafos: list<string>}>
     */
    protected function notasDoTribunal(): array
    {
        return [];
    }
}
