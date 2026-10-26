<?php

namespace App\Services\Investigacao;

use App\Support\CsvExport;
use App\Support\Investigacao\GrafoImagem;

/**
 * A rede em DADO, não em desenho: entidades e vínculos para importar em outra ferramenta.
 *
 * 🔴 **É o formato mais barato de produzir e o mais difícil de copiar.** O grafo já é estrutura
 * aqui dentro — sair em CSV/JSON custa uma volta de `foreach`. Do outro lado, nenhum concorrente
 * brasileiro exporta grafo: eDossiê, Kronoos e as revendas de tela entregam PDF e painel. Quem
 * trabalha com i2 Analyst's Notebook ou Maltego hoje redigita.
 *
 * Duas tabelas, que é como as duas ferramentas importam: uma de entidades (o nó) e uma de vínculos
 * (a aresta, apontando para os ids da primeira). O JSON leva as duas juntas mais o cabeçalho do
 * caso, para quem for consumir por API em vez de importar na mão.
 *
 * ⚠️ **O CSV carrega a confiança e a fonte em coluna própria.** Exportar vínculo sem elas
 * entregaria, do outro lado, um grafo onde apontamento do ONR e registro da Receita têm o mesmo
 * peso — e o analista que importou não teria como saber.
 */
final class DossieDados
{
    private const COLUNAS_ENTIDADE = [
        'id', 'tipo', 'rotulo', 'complemento', 'documento', 'documento_tipo',
        'municipio', 'uf', 'ficha', 'raiz',
    ];

    private const COLUNAS_VINCULO = [
        'de', 'de_rotulo', 'para', 'para_rotulo', 'vinculo', 'qualificacao',
        'confianca', 'fonte', 'desde', 'nao_afirma',
    ];

    /**
     * @param  array<string,mixed>  $dados  payload de `DossieExport::montar()`
     * @return array{entidades:string,vinculos:string,json:string}
     */
    public function gerar(array $dados): array
    {
        $entidades = $this->entidades($dados);
        $vinculos = $this->vinculos($dados);

        return [
            'entidades' => CsvExport::build(self::COLUNAS_ENTIDADE, array_map('array_values', $entidades)),
            'vinculos' => CsvExport::build(self::COLUNAS_VINCULO, array_map('array_values', $vinculos)),
            'json' => (string) json_encode([
                'caso' => [
                    'investigacao' => $dados['investigacao']->id,
                    'nome' => $dados['investigacao']->nome,
                    'alvo_raiz' => $dados['investigacao']->alvo_documento,
                    'emitido_em' => $dados['emitidoEm'] ?? null,
                    'hash_documento' => $dados['hashDoc'] ?? null,
                    'totais' => $dados['totais'] ?? [],
                ],
                // 🔴 O limite viaja junto com o dado. Quem importar isto num i2 vai desenhar uma
                // rede idêntica à nossa — e sem esta linha desenharia sem saber que metade das
                // arestas é apontamento, não propriedade.
                'limites' => [
                    'confianca' => 'INDICIO nunca afirma titularidade; REGISTRO_OFICIAL é o que a origem publica como ato.',
                    'mascara' => 'CPF de sócio vem mascarado da origem e assim permanece: casamento por máscara + nome é repetição, não identidade.',
                    'cobertura' => 'A ausência de uma entidade não é prova de inexistência — ver a cobertura declarada do dossiê.',
                ],
                'entidades' => array_values($entidades),
                'vinculos' => array_values($vinculos),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * A rede em resolução cheia, sem o teto da página.
     *
     * A figura do relatório é limitada pelo que o papel resolve; quem quer ler a rede grande na
     * tela precisa do PNG inteiro — e é ele que vai para o pacote, não uma ampliação do impresso.
     *
     * @param  array<string,mixed>  $dados
     */
    public function png(array $dados): ?string
    {
        $figura = GrafoImagem::completa($dados['rede'] ?? [], $dados['investigacao']->grafo ?? []);

        return $figura['png'] ?? null;
    }

    /**
     * @param  array<string,mixed>  $dados
     * @return array<string,array<string,mixed>>
     */
    private function entidades(array $dados): array
    {
        $fichaPorDocumento = [];

        foreach (($dados['fichas'] ?? []) as $ficha) {
            $fichaPorDocumento[(string) $ficha['documento']] = $ficha['numero'] ?? null;
        }

        $raiz = (string) $dados['investigacao']->alvo_documento;
        $entidades = [];

        foreach (($dados['rede']['nos'] ?? []) as $no) {
            $id = (string) $no['id'];
            $documento = (string) ($no['documento'] ?? '');

            $entidades[$id] = [
                'id' => $id,
                'tipo' => $this->tipo($no),
                'rotulo' => (string) ($no['rotulo'] ?? ''),
                'complemento' => (string) ($no['sub'] ?? ''),
                'documento' => $documento,
                'documento_tipo' => match (strlen($documento)) {
                    11 => 'CPF', 14 => 'CNPJ', default => ''
                },
                'municipio' => (string) ($no['meta']['municipio'] ?? ''),
                'uf' => (string) ($no['meta']['uf'] ?? ''),
                'ficha' => $fichaPorDocumento[$documento] ?? '',
                'raiz' => $documento !== '' && $documento === $raiz ? 'sim' : 'nao',
            ];
        }

        return $entidades;
    }

    /**
     * @param  array<string,mixed>  $dados
     * @return list<array<string,mixed>>
     */
    private function vinculos(array $dados): array
    {
        $rotulos = [];

        foreach (($dados['rede']['nos'] ?? []) as $no) {
            $rotulos[(string) $no['id']] = trim((string) ($no['rotulo'] ?? '').' '.(string) ($no['sub'] ?? ''));
        }

        $vinculos = [];

        foreach (($dados['rede']['arestas'] ?? []) as $aresta) {
            $de = (string) ($aresta['de'] ?? '');
            $para = (string) ($aresta['para'] ?? '');

            $vinculos[] = [
                'de' => $de,
                'de_rotulo' => $rotulos[$de] ?? $de,
                'para' => $para,
                'para_rotulo' => $rotulos[$para] ?? $para,
                'vinculo' => (string) ($aresta['vinculo_rotulo'] ?? $aresta['rotulo'] ?? ''),
                'qualificacao' => (string) ($aresta['qualificacao'] ?? ''),
                'confianca' => (string) ($aresta['confianca_rotulo'] ?? $aresta['confianca'] ?? ''),
                'fonte' => (string) ($aresta['fonte_rotulo'] ?? $aresta['fonte'] ?? ''),
                'desde' => (string) ($aresta['desde'] ?? ''),
                'nao_afirma' => (string) ($aresta['confianca_explicacao'] ?? $aresta['explicacao'] ?? ''),
            ];
        }

        return $vinculos;
    }

    /** @param  array<string,mixed>  $no */
    private function tipo(array $no): string
    {
        $id = (string) ($no['id'] ?? '');

        return match (true) {
            ($no['estado'] ?? '') === 'raiz' => 'Alvo',
            ($no['estado'] ?? '') === 'grupo', str_starts_with($id, 'grp_') => 'Agrupamento',
            // Pessoa citada sem CPF (filiação ou parente) não é dado de cadastro como telefone.
            ($no['tipo_informacao'] ?? '') === 'pessoa_relacionada' => 'Pessoa relacionada (sem CPF)',
            str_starts_with($id, 'info_') => 'Cadastro',
            str_starts_with($id, 'masc_') => 'Pessoa sem CPF',
            ! empty($no['bem']) => 'Bem',
            ($no['tipo_pessoa'] ?? '') === 'PF' => 'Pessoa física',
            default => 'Pessoa jurídica',
        };
    }
}
