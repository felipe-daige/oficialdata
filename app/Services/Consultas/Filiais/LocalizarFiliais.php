<?php

namespace App\Services\Consultas\Filiais;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Rfb\EstabelecimentosDaRaiz;
use App\Support\Cnpj;
use App\Support\Documento;

/**
 * Matriz e filiais de uma empresa, a partir de qualquer CNPJ dela ou do radical. Grátis: base local da
 * Receita + ficha cadastral pública cacheada. Só LÊ; quem cria alvo é `GuardarFiliais`.
 * docs/produtos/consulta-cnpj/filiais.md
 */
class LocalizarFiliais
{
    public const POR_PAGINA = 20;

    /** Acima disto a empresa é grande demais para completar lacuna a lacuna. */
    private const COMPLETA_ATE_ORDEM = 60;

    /** Ordens sondadas além da maior conhecida. */
    private const SONDAS_ADIANTE = 2;

    /** Idas NOVAS ao cadastro para confirmar lacunas; a ficha da página tem teto próprio (`POR_PAGINA`). */
    private const IDAS_NOVAS = 20;

    public function __construct(
        private readonly EstabelecimentosDaRaiz $base,
        private readonly FichaCadastralPublica $fichas,
    ) {}

    /** Radical (8) ou CNPJ completo válido (14) → raiz; qualquer outra coisa → null. */
    public function raizDe(string $entrada): ?string
    {
        $doc = Documento::normalizar($entrada) ?? '';

        if (strlen($doc) === 14) {
            return Cnpj::valido($doc) ? substr($doc, 0, 8) : null;
        }

        return strlen($doc) === 8 ? $doc : null;
    }

    /**
     * @return array{raiz: string, empresa: ?string, total: int, pagina: int, tem_mais: bool, completa: bool, itens: list<array<string, mixed>>}
     */
    public function buscar(User $dono, string $entrada, int $pagina = 1): array
    {
        $raiz = $this->raizDe($entrada);
        if ($raiz === null) {
            throw new \InvalidArgumentException('Informe um CNPJ ou os 8 primeiros caracteres dele.');
        }

        $pagina = max(1, $pagina);
        $idas = self::IDAS_NOVAS;
        $naBase = $this->base->total($raiz);

        if ((int) $naBase > self::COMPLETA_ATE_ORDEM) {
            $total = (int) $naBase;
            $cnpjs = $this->base->listar($raiz, self::POR_PAGINA, ($pagina - 1) * self::POR_PAGINA);
            $completa = false;
        } else {
            $informado = Documento::normalizar($entrada) ?? '';
            [$todos, $completa] = $this->completar($raiz, strlen($informado) === 14 ? $informado : null, (int) $naBase, $idas);
            $total = count($todos);
            $cnpjs = array_slice($todos, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA);
        }

        // Cidade e situação não podem faltar porque as lacunas gastaram o teto.
        $idasDaPagina = self::POR_PAGINA;
        $fichas = $this->fichas->respostasDeMuitas($cnpjs, $idasDaPagina);
        $refs = $this->refsNaCarteira($dono, $cnpjs);
        $itens = array_map(fn (string $cnpj) => $this->item($cnpj, $fichas[$cnpj] ?? null, $refs[$cnpj] ?? null), $cnpjs);

        return [
            'raiz' => $raiz,
            'empresa' => collect($itens)->pluck('razao_social')->filter()->first() ?? $this->nomeNaCarteira($dono, $raiz),
            'total' => $total,
            'pagina' => $pagina,
            'tem_mais' => $pagina * self::POR_PAGINA < $total,
            'completa' => $completa,
            'itens' => $itens,
        ];
    }

    /**
     * Base + ordens que faltam, confirmadas no cadastro. Ordem é sequencial, então o CNPJ que falta se
     * calcula; só entra o que a Receita confirma. Origem fora do ar ou orçamento gasto = lista incompleta.
     *
     * @return array{0: list<string>, 1: bool}
     */
    private function completar(string $raiz, ?string $informado, int $naBase, int &$idas): array
    {
        $conhecidos = $naBase > 0 ? $this->base->listar($raiz, self::COMPLETA_ATE_ORDEM) : [];
        $completa = $naBase > 0;
        if ($informado !== null && ! in_array($informado, $conhecidos, true)) {
            $conhecidos[] = $informado;
        }

        $ordens = array_map(
            static fn (string $c) => (int) substr($c, 8, 4),
            array_filter($conhecidos, static fn (string $c) => ctype_digit(substr($c, 8, 4))),
        );
        $maior = $ordens === [] ? 1 : max($ordens);

        if ($maior > self::COMPLETA_ATE_ORDEM) {
            sort($conhecidos);

            return [$conhecidos, false];
        }

        $candidatos = [];
        foreach (range(1, $maior + self::SONDAS_ADIANTE) as $ordem) {
            if (! in_array($ordem, $ordens, true)) {
                $candidatos[] = Cnpj::daOrdem($raiz, $ordem);
            }
        }

        $respostas = $this->fichas->respostasDeMuitas($candidatos, $idas);
        foreach ($candidatos as $cnpj) {
            $status = (string) ($respostas[$cnpj]['status'] ?? 'indisponivel');
            if ($status === 'sucesso') {
                $conhecidos[] = $cnpj;
            } elseif ($status !== 'nao_encontrado') {
                $completa = false;
            }
        }

        $conhecidos = array_values(array_unique($conhecidos));
        sort($conhecidos);

        return [$conhecidos, $completa];
    }

    /** @return array<string, mixed> */
    private function item(string $cnpj, ?array $resposta, ?string $ref): array
    {
        $dados = ($resposta['status'] ?? null) === 'sucesso' && is_array($resposta['dados'] ?? null) ? $resposta['dados'] : [];
        $endereco = is_array($dados['endereco'] ?? null) ? $dados['endereco'] : [];
        $situacao = trim((string) ($dados['situacao_cadastral'] ?? '')) ?: null;

        return [
            'documento' => $cnpj,
            'formatado' => Cnpj::formatar($cnpj),
            // `matriz_filial` é da própria Receita e vence a ordem: já houve matriz com ordem ≠ 0001.
            'matriz' => isset($dados['matriz_filial']) ? $dados['matriz_filial'] === 'matriz' : ! Cnpj::ehFilial($cnpj),
            'razao_social' => trim((string) ($dados['razao_social'] ?? '')) ?: null,
            'nome_fantasia' => trim((string) ($dados['nome_fantasia'] ?? '')) ?: null,
            'situacao' => $situacao,
            'ativa' => $situacao === null ? null : mb_strtoupper($situacao) === 'ATIVA',
            'uf' => trim((string) ($endereco['uf'] ?? '')) ?: null,
            'municipio' => trim((string) ($endereco['municipio'] ?? '')) ?: null,
            'ref' => $ref,
        ];
    }

    /** @param list<string> $cnpjs @return array<string, string> */
    private function refsNaCarteira(User $dono, array $cnpjs): array
    {
        $refs = [];
        foreach (Participante::where('user_id', $dono->id)->whereIn('documento', $cnpjs)->pluck('id', 'documento') as $doc => $id) {
            $refs[(string) $doc] = "participante:{$id}";
        }
        // Cliente vence participante, a mesma precedência do resto da etapa Alvos.
        foreach (Cliente::where('user_id', $dono->id)->whereIn('documento', $cnpjs)->pluck('id', 'documento') as $doc => $id) {
            $refs[(string) $doc] = "cliente:{$id}";
        }

        return $refs;
    }

    private function nomeNaCarteira(User $dono, string $raiz): ?string
    {
        foreach ([Cliente::class, Participante::class] as $modelo) {
            $nome = $modelo::where('user_id', $dono->id)->where('documento', 'like', $raiz.'______')
                ->whereNotNull('razao_social')->orderBy('documento')->value('razao_social');
            if ($nome) {
                return (string) $nome;
            }
        }

        return null;
    }
}
