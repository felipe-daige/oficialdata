<?php

namespace App\Services\Patrimonio;

use App\Services\Investigacao\GrafoService;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\Documento;

/**
 * A rede do alvo em forma de LISTA — as mesmas empresas, pessoas e contatos que o canvas desenha
 * como grafo, para quem está lendo o dossiê e não quer arrastar nós.
 *
 * 🔴 Não é uma segunda derivação da rede. Chama `GrafoService::derivarLocal()`, que é a autoridade
 * única sobre quem se liga a quem — QSA, participação societária, identidade confirmada e contato
 * cadastral saem todos de lá. Reimplementar a caminhada aqui faria o dossiê e o canvas discordarem
 * sobre a mesma pessoa, que num produto de execução é a divergência que decide petição.
 *
 * ⚠️ **Zero rede e zero cobrança.** `derivarLocal()` roda com orçamento ZERO de chamada pública
 * nova: usa o acervo e a ficha já cacheada, nunca vai à Minha Receita durante o render. Medido em
 * 2026-08-25: 16 queries / 141ms num CNPJ com 2 sócios, 59 / 205ms num CPF com 18 imóveis e 23 nós.
 * Quem quiser enriquecer o que falta abre o quadro em `/app/investigacao`, que tem o orçamento.
 *
 * Os nós de BEM são descartados aqui de propósito: o dossiê já os lista por classe, com vínculo e
 * confiança. Esta camada responde a outra pergunta — "com quem este documento se liga".
 *
 * Spec: docs/produtos/busca-de-bens/estado-atual.md · docs/produtos/investigacao/README.md
 */
class RelacoesDoAlvo
{
    public function __construct(private GrafoService $grafo) {}

    /**
     * @return array{empresas: list<array<string, mixed>>, pessoas: list<array<string, mixed>>, contatos: list<array<string, mixed>>, ficha_origem: array{itens: array<string, string>, situacao: string|null}, totais: array{empresas: int, pessoas: int, contatos: int}, truncado: bool}
     */
    public function paraAlvo(int $userId, string $documento): array
    {
        $documento = Documento::normalizar($documento) ?? '';

        if ($documento === '' || ! $this->grafo->documentoValido($documento)) {
            return $this->vazio();
        }

        $rede = $this->grafo->derivarLocal($userId, $documento);

        // 🔴 `$rede['raiz']` é o DOCUMENTO ("01540022838"), não o id do nó ("pf_01540022838"), e
        // comparar os dois fazia o próprio alvo aparecer na sua lista de relacionados — com
        // "via" apontando para ele mesmo e a qualificação puxada da primeira aresta que tocasse o
        // nó (o dossiê da empresa saía com o sócio rotulado "Contato telefônico"). O id vem do nó
        // que o grafo marcou como raiz.
        $raiz = '';
        $porId = [];
        foreach ($rede['nos'] as $no) {
            $porId[(string) $no['id']] = $no;

            if (($no['estado'] ?? '') === 'raiz') {
                $raiz = (string) $no['id'];
            }
        }

        $empresas = [];
        $pessoas = [];
        $contatos = [];
        $fichaOrigem = ['itens' => [], 'situacao' => null];

        foreach ($rede['nos'] as $no) {
            if ((string) $no['id'] === $raiz) {
                $fichaOrigem = $this->fichaDaRaiz($no);
            }

            $id = (string) $no['id'];
            $estado = (string) ($no['estado'] ?? '');

            // A raiz é o próprio alvo (a ficha acima da lista) e o bem já é o corpo do dossiê.
            if ($id === $raiz || $estado === 'bem') {
                continue;
            }

            if ($estado === 'informacao') {
                $contatos[] = [
                    'tipo' => (string) ($no['tipo_informacao'] ?? ''),
                    'rotulo' => (string) ($no['rotulo'] ?? ''),
                    'valor' => (string) ($no['sub'] ?? ''),
                    'de' => $this->rotuloDe($porId, $this->outroLado($rede['arestas'], $id, $porId, 'informacao')),
                    // Satélite e fachada já resolvidos pela prévia de endereço — sem nova chamada
                    // ao Google: o que não estiver pronto simplesmente não aparece.
                    'previa' => $no['previa'] ?? null,
                ];

                continue;
            }

            if (($no['documento'] ?? null) === null && ($no['mascara'] ?? null) === null) {
                continue;
            }

            $linha = $this->pessoaOuEmpresa($no, $rede['arestas'], $porId, $raiz);

            if (($no['tipo_pessoa'] ?? '') === 'PJ') {
                $empresas[] = $linha;
            } else {
                $pessoas[] = $linha;
            }
        }

        // 🔴 O link para o dossiê de cada relacionado é resolvido AQUI, para todos de uma vez. O
        // grafo anota `alvo` só onde a caminhada precisou dele, e sem esta passada um sócio que o
        // usuário TEM cadastrado aparecia como texto morto — a lista de nomes só vira investigação
        // quando cada nome é uma porta. Uma query, o mesmo mapa do canvas.
        $documentos = collect($empresas)->concat($pessoas)->pluck('documento')->filter()->unique()->values()->all();
        $alvos = $documentos === [] ? [] : $this->grafo->alvosPorDocumento($userId, $documentos);
        $ligarAlvo = function (array &$linhas) use ($alvos) {
            foreach ($linhas as &$linha) {
                $encontrado = $alvos[$linha['documento']] ?? null;
                $linha['alvo'] ??= $encontrado === null
                    ? null
                    : ['tipo' => $encontrado['tipo'], 'id' => $encontrado['id']];
            }
        };
        $ligarAlvo($empresas);
        $ligarAlvo($pessoas);

        // Vínculo direto primeiro, depois o de segundo grau: quem liga na raiz é o que o leitor
        // veio conferir; o resto é contexto. Dentro do nível, ordem alfabética — a de inserção é a
        // da caminhada em largura, que não diz nada para quem procura um nome.
        $ordenar = function (array &$linhas) {
            usort($linhas, fn (array $a, array $b) => ($a['nivel'] <=> $b['nivel'])
                ?: strnatcasecmp($a['nome'], $b['nome']));
        };
        $ordenar($empresas);
        $ordenar($pessoas);

        return [
            'empresas' => $empresas,
            'pessoas' => $pessoas,
            'contatos' => $contatos,
            // A ficha que a RFB já publicou sobre a RAIZ, para completar a do cadastro local —
            // ver `FichaCadastralAlvo::completar()`.
            'ficha_origem' => $fichaOrigem,
            'totais' => [
                'empresas' => count($empresas),
                'pessoas' => count($pessoas),
                'contatos' => count($contatos),
            ],
            // A caminhada tem teto de nós. Uma rede cortada que não se declara cortada é a mesma
            // classe de erro da relação truncada na página 1 — a lista parece completa.
            'truncado' => (bool) ($rede['truncado'] ?? false),
        ];
    }

    /**
     * O que a RFB já publicou sobre o próprio alvo, nos rótulos que a ficha do cadastro usa.
     *
     * 🔴 Existe porque as duas fichas leem fontes diferentes: `FichaCadastralAlvo` lê as colunas de
     * `clientes`/`participantes` (que só a consulta cadastral paga preenche) e o grafo lê o cache
     * gratuito da Minha Receita. Num CNPJ nunca consultado por aqui, o dossiê abria com "Cadastro
     * ainda sem dados da Receita para este documento" LOGO ACIMA de uma rede que exibia razão
     * social, situação ATIVA, capital e CNAE da mesma empresa. Dado que se contradiz na mesma tela
     * é pior que dado ausente.
     *
     * @param  array<string, mixed>  $no
     * @return array{itens: array<string, string>, situacao: string|null}
     */
    private function fichaDaRaiz(array $no): array
    {
        $meta = (array) ($no['meta'] ?? []);

        $itens = [
            'Nome fantasia' => $meta['nome_fantasia'] ?? null,
            'Natureza jurídica' => $meta['natureza_juridica'] ?? null,
            'Porte' => $meta['porte'] ?? null,
            // Vem formatado ("R$ 5.000,00") na ficha da raiz e cru (5000) no vínculo societário.
            'Capital social' => isset($meta['capital_social']) && is_numeric($meta['capital_social'])
                ? \App\Support\Dinheiro::brl((float) $meta['capital_social'])
                : ($meta['capital_social'] ?? null),
            'Início de atividade' => $meta['data_inicio_atividade'] ?? null,
            'CNAE principal' => $meta['cnae_principal'] ?? null,
        ];

        return [
            'itens' => array_filter(
                array_map(static fn ($valor) => trim((string) $valor), $itens),
                static fn (string $valor) => $valor !== '',
            ),
            'situacao' => trim((string) ($meta['situacao_cadastral'] ?? '')) ?: null,
        ];
    }

    /**
     * Uma linha de pessoa ou empresa, com o vínculo já em português e o caminho até a raiz.
     *
     * @param  list<array<string, mixed>>  $arestas
     * @param  array<string, array<string, mixed>>  $porId
     * @return array<string, mixed>
     */
    private function pessoaOuEmpresa(array $no, array $arestas, array $porId, string $raiz): array
    {
        $meta = (array) ($no['meta'] ?? []);
        $qualificacao = trim((string) ($meta['qualificacao'] ?? ''));
        $documento = (string) ($no['documento'] ?? '');
        $ehPj = ($no['tipo_pessoa'] ?? '') === 'PJ';

        // 🔴 O grafo cola a qualificação no rótulo do nó ("EMPRESA X · Sócio-Administrador") porque
        // no canvas o nó é uma caixa só. Aqui ela tem coluna própria — deixar as duas imprimiria
        // "Sócio-Administrador" duas vezes na mesma linha.
        $nome = trim((string) ($no['rotulo'] ?? ''));
        if ($qualificacao !== '' && str_ends_with($nome, ' · '.$qualificacao)) {
            $nome = trim(substr($nome, 0, -strlen(' · '.$qualificacao)));
        }

        $aresta = $this->arestaDaRaiz($arestas, (string) $no['id'], $raiz)
            ?? $this->outroLadoAresta($arestas, (string) $no['id'], $porId);

        $ligaNaRaiz = $aresta !== null
            && ((string) $aresta['de'] === $raiz || (string) $aresta['para'] === $raiz);

        return [
            'documento' => $documento,
            'documento_fmt' => $documento === ''
                ? (string) ($no['mascara'] ?? '')
                : (strlen($documento) === 11 ? Cpf::formatar($documento) : Cnpj::formatar($documento)),
            'nome' => $nome !== '' ? $nome : ($no['sub'] ?? $documento),
            'tipo_pessoa' => $ehPj ? 'PJ' : 'PF',
            'nivel' => (int) ($no['nivel'] ?? 1),
            'qualificacao' => $qualificacao !== '' ? $qualificacao : trim((string) ($aresta['rotulo'] ?? '')),
            'desde' => $meta['data_entrada'] ?? ($aresta['desde'] ?? null),
            'ate' => $aresta['ate'] ?? null,
            'situacao' => $meta['situacao_cadastral'] ?? null,
            'natureza' => $meta['natureza_juridica'] ?? null,
            'porte' => $meta['porte'] ?? null,
            'capital' => $meta['capital_social'] ?? null,
            'cnae' => $meta['cnae_principal'] ?? null,
            'nome_fantasia' => $meta['nome_fantasia'] ?? null,
            'competencia' => $meta['competencia'] ?? null,
            'identificado' => $meta['identificado'] ?? null,
            'socios' => isset($no['qsa_total']) ? (int) $no['qsa_total'] : null,
            'qsa_exterior' => (bool) ($no['qsa_exterior'] ?? false),
            // 🔴 Segundo grau precisa dizer POR ONDE passa. "LENITA DE CAMPOS · Sócio-Administrador"
            // solto num dossiê de outra pessoa sugere um vínculo direto que não existe: ela é sócia
            // da empresa, não do alvo.
            'via' => $ligaNaRaiz ? null : $this->rotuloDe($porId, $this->outroLado($arestas, (string) $no['id'], $porId)),
            // Quando o documento também é cadastro do usuário, a linha vira porta para o dossiê
            // dele — é a navegação que transforma uma lista de nomes em investigação.
            'alvo' => is_array($no['alvo'] ?? null) ? $no['alvo'] : null,
        ];
    }

    /**
     * A aresta que liga este nó DIRETAMENTE à raiz, se existir.
     *
     * @param  list<array<string, mixed>>  $arestas
     * @return array<string, mixed>|null
     */
    private function arestaDaRaiz(array $arestas, string $id, string $raiz): ?array
    {
        foreach ($arestas as $aresta) {
            $de = (string) $aresta['de'];
            $para = (string) $aresta['para'];

            if (($de === $raiz && $para === $id) || ($para === $raiz && $de === $id)) {
                return $aresta;
            }
        }

        return null;
    }

    /**
     * Qualquer aresta que toque este nó e cujo outro lado NÃO seja um bem.
     *
     * @param  list<array<string, mixed>>  $arestas
     * @param  array<string, array<string, mixed>>  $porId
     * @return array<string, mixed>|null
     */
    private function outroLadoAresta(array $arestas, string $id, array $porId): ?array
    {
        foreach ($arestas as $aresta) {
            $outro = $this->outroDaAresta($aresta, $id);

            if ($outro !== null && ($porId[$outro]['estado'] ?? '') !== 'bem') {
                return $aresta;
            }
        }

        return null;
    }

    /**
     * O id do nó do outro lado da primeira aresta que toca `$id`.
     *
     * @param  list<array<string, mixed>>  $arestas
     * @param  array<string, array<string, mixed>>  $porId
     */
    private function outroLado(array $arestas, string $id, array $porId, ?string $ignorarEstado = null): ?string
    {
        foreach ($arestas as $aresta) {
            $outro = $this->outroDaAresta($aresta, $id);

            if ($outro === null) {
                continue;
            }

            $estado = (string) ($porId[$outro]['estado'] ?? '');

            if ($estado === 'bem' || ($ignorarEstado !== null && $estado === $ignorarEstado)) {
                continue;
            }

            return $outro;
        }

        return null;
    }

    /** @param array<string, mixed> $aresta */
    private function outroDaAresta(array $aresta, string $id): ?string
    {
        $de = (string) $aresta['de'];
        $para = (string) $aresta['para'];

        return match ($id) {
            $de => $para,
            $para => $de,
            default => null,
        };
    }

    /**
     * Nome LIMPO do nó, sem a qualificação que o grafo cola no rótulo.
     *
     * "por meio de DEVECCHI & CAMPOS LTDA · Sócio-Administrador" atribui à ponte o cargo de quem
     * atravessa por ela — aqui só interessa por ONDE o vínculo passa.
     *
     * @param  array<string, array<string, mixed>>  $porId
     */
    private function rotuloDe(array $porId, ?string $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $rotulo = trim((string) ($porId[$id]['rotulo'] ?? ''));
        $qualificacao = trim((string) (((array) ($porId[$id]['meta'] ?? []))['qualificacao'] ?? ''));

        if ($qualificacao !== '' && str_ends_with($rotulo, ' · '.$qualificacao)) {
            $rotulo = trim(substr($rotulo, 0, -strlen(' · '.$qualificacao)));
        }

        return $rotulo !== '' ? $rotulo : null;
    }

    /** @return array{empresas: list<array<string, mixed>>, pessoas: list<array<string, mixed>>, contatos: list<array<string, mixed>>, totais: array{empresas: int, pessoas: int, contatos: int}, truncado: bool} */
    private function vazio(): array
    {
        return [
            'empresas' => [],
            'pessoas' => [],
            'contatos' => [],
            'ficha_origem' => ['itens' => [], 'situacao' => null],
            'totais' => ['empresas' => 0, 'pessoas' => 0, 'contatos' => 0],
            'truncado' => false,
        ];
    }
}
