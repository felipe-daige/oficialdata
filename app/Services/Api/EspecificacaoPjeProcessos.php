<?php

namespace App\Services\Api;

use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\Contracts\FonteReconheceNumero;
use App\Services\Consultas\FonteRegistry;

/**
 * Base das APIs de processos pela consulta pública do PJe de um tribunal (21/11/2026).
 *
 * Estende a do e-SAJ porque o BLOCO é o mesmo (`status`, `total_registros`, `registros[]` com
 * `processo`), medido nos resultados guardados de TJDFT, TJPE, TJCE e TRF3. O que muda é o que a
 * doc promete: a chave é `{tribunal}_pje_{grau}_grau`, `processo` só é parâmetro quando a fonte
 * endereça por número (`FonteReconheceNumero`) e `pagina` só quando ela pagina.
 */
abstract class EspecificacaoPjeProcessos extends EspecificacaoEsajProcessos
{
    public function estado(): string
    {
        return self::BETA;
    }

    public function chaveFonte(): ?string
    {
        return sprintf('%s_pje_%s_grau', $this->tribunal(), $this->grau() === 2 ? 'segundo' : 'primeiro');
    }

    public function descricao(): array
    {
        return [
            sprintf(
                'Relação de processos em que o CPF/CNPJ figura como parte no %dº grau do %s, lida da '
                    .'consulta pública do PJe, com classe, assunto, partes e o último andamento.',
                $this->grau(),
                strtoupper($this->tribunal()),
            ),
            'Leitura direta do portal público do tribunal: não é certidão, não tem validade nem fé pública. '
                .'A origem é gratuita; o preço cobre a automação, a leitura e o arquivamento.',
        ];
    }

    public function parametros(): array
    {
        $fonte = $this->fonte();
        $porNumero = $fonte instanceof FonteReconheceNumero;

        $parametros = [[
            'nome' => 'cpf_cnpj',
            'tipo' => 'string',
            'obrigatorio' => ! $porNumero,
            'descricao' => 'CPF (11 dígitos) ou CNPJ (14 dígitos) da parte. Com ou sem máscara.'
                .($porNumero ? ' Obrigatório quando `processo` não for enviado.' : ''),
            'exemplo' => '02558157000162',
        ]];

        if ($porNumero) {
            $parametros[] = [
                'nome' => 'processo',
                'tipo' => 'string',
                'obrigatorio' => false,
                'descricao' => 'Número CNJ do processo. Quando presente vence o documento e não pagina.',
                'exemplo' => '0000000-00.2024.8.17.0001',
            ];
        }

        if ($fonte instanceof FontePaginada) {
            $parametros[] = [
                'nome' => 'pagina',
                'tipo' => 'integer',
                'obrigatorio' => false,
                'descricao' => 'Página da relação por documento; o padrão é 1. Cada página é uma consulta cobrada.',
                'exemplo' => 1,
            ];
        }

        return $parametros;
    }

    public function camposResposta(): array
    {
        return [
            ['caminho' => 'status', 'tipo' => 'string', 'descricao' => '`Positiva` (há processos), `Negativa` (nenhum) ou `INDETERMINADO` quando a origem não serviu a relação.'],
            ['caminho' => 'nada_consta', 'tipo' => 'boolean', 'descricao' => '`true` quando a relação veio vazia.'],
            ['caminho' => 'total_registros', 'tipo' => 'integer', 'descricao' => 'Total que a origem declara para o documento.'],
            ['caminho' => 'total_detalhados', 'tipo' => 'integer', 'descricao' => 'Quantos processos vieram nesta resposta, o tamanho de `registros[]`.'],
            ['caminho' => 'tem_mais_paginas', 'tipo' => 'boolean', 'descricao' => 'Há mais páginas na origem para este documento.'],
            ['caminho' => 'relacao_parcial', 'tipo' => 'boolean', 'descricao' => 'A origem cortou a relação; o que ficou de fora não aparece nesta consulta.'],
            ['caminho' => 'registros[].processo', 'tipo' => 'string', 'descricao' => 'Número CNJ do processo.'],
            ['caminho' => 'registros[].classe', 'tipo' => 'string', 'descricao' => 'Classe processual, como o tribunal a nomeia.'],
            ['caminho' => 'registros[].assunto', 'tipo' => 'string', 'descricao' => 'Assunto do feito.'],
            ['caminho' => 'registros[].partes', 'tipo' => 'string', 'descricao' => 'As partes numa string, com o rótulo que o tribunal usou.'],
            ['caminho' => 'registros[].ultima_movimentacao', 'tipo' => 'string', 'descricao' => 'Data e teor resumido do último ato.'],
            ['caminho' => 'registros[].total_movimentacoes', 'tipo' => 'string', 'descricao' => 'Quantos andamentos a ficha lista.'],
            ['caminho' => 'registros[].foro', 'tipo' => 'string', 'descricao' => 'Foro ou comarca, quando a origem publica.'],
            ['caminho' => 'registros[].vara', 'tipo' => 'string', 'descricao' => 'Órgão julgador, quando a origem publica.'],
            ['caminho' => 'registros[].distribuicao', 'tipo' => 'string', 'descricao' => 'Data de distribuição, quando a origem publica.'],
        ];
    }

    public function exemploResposta(): array
    {
        return [
            'status' => 'Positiva',
            'nada_consta' => false,
            'total_registros' => 2,
            'total_detalhados' => 2,
            'tem_mais_paginas' => false,
            'relacao_parcial' => false,
            'registros' => [[
                'processo' => '0000000-00.2024.8.17.0001',
                'classe' => 'Procedimento Comum Cível',
                'assunto' => 'Indenização por Dano Material',
                'partes' => 'Autor: Fulano de Tal; Réu: Empresa Exemplo S.A.',
                'ultima_movimentacao' => '14/08/2026: Juntada de Petição',
                'total_movimentacoes' => '12',
                'vara' => '3ª Vara Cível da Capital',
            ]],
        ];
    }

    public function notas(): array
    {
        return array_merge([
            [
                'titulo' => 'Não é certidão',
                'nivel' => 'critico',
                'paragrafos' => [
                    'É pesquisa processual: leitura do portal público, sem validade, assinatura ou fé '
                        .'pública. Não substitui a certidão de distribuição do tribunal.',
                ],
            ],
            [
                'titulo' => 'A relação pode vir parcial',
                'nivel' => 'atencao',
                'paragrafos' => [
                    'Compare `total_registros` com `total_detalhados` e leia `relacao_parcial` e '
                        .'`tem_mais_paginas` antes de concluir que a relação é completa.',
                ],
            ],
        ], $this->notasDoTribunal());
    }

    private function fonte(): ?\App\Services\Consultas\Contracts\Fonte
    {
        return app(FonteRegistry::class)->get((string) $this->chaveFonte());
    }
}
