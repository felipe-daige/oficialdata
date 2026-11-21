<?php

namespace App\Services\Advocacia;

use App\Models\ConsultaPauta;
use App\Support\Consultas\Pauta;
use App\Support\Consultas\Pergunta;
use App\Support\Uf;
use InvalidArgumentException;

/**
 * Traduz INTENÇÃO em perguntas. Leitura local e gratuita: preço e cota são de `ResumoPergunta`.
 * A ordem gravada na pauta é curadoria e nunca é reordenada.
 */
class CatalogoPautas
{
    public function __construct(private readonly CatalogoPerguntas $perguntas) {}

    /**
     * `$userId` é aceito por simetria com o catálogo de perguntas e ignorado: pauta não varia por
     * usuário.
     *
     * @return list<Pauta>
     */
    public function todas(?string $tipoPessoa = null, ?int $userId = null): array
    {
        $pautas = [];
        foreach (ConsultaPauta::ativas()->with('perguntas')->get() as $m) {
            if ($tipoPessoa !== null && $m->tipo_pessoa !== null && $m->tipo_pessoa !== $tipoPessoa) {
                continue;
            }
            $pautas[] = $this->paraPauta($m);
        }

        return $pautas;
    }

    public function de(string $chave): ?Pauta
    {
        $m = ConsultaPauta::ativas()->with('perguntas')->where('chave', $chave)->first();

        return $m ? $this->paraPauta($m) : null;
    }

    /**
     * `perguntas` = entregam; `sem_entrega` = existem mas não entregam agora (ou nem existem mais),
     * sempre nomeadas e com o motivo REAL do catálogo; `nao_se_aplica` = não serve a este tipo de
     * alvo — ou por `tipo_pessoa` marcado na linha, ou porque fonte nenhuma dela existe para este
     * tipo (frase diferente de "não entregamos"); `pendente_de_uf` = chaves `{uf}` cruas, porque a
     * UF não veio. `{uf}` vira o tribunal estadual (`SP` -> `tjsp`, `DF` -> `tjdft`); UF inválida
     * lança InvalidArgumentException.
     *
     * @return array{perguntas: list<Pergunta>, sem_entrega: list<Pergunta>, nao_se_aplica: list<Pergunta>, pendente_de_uf: list<string>}
     */
    public function resolver(Pauta $pauta, string $tipoPessoa, ?string $uf, ?int $userId): array
    {
        $uf = $uf !== null && trim($uf) !== '' ? Uf::normalizar($uf) : null;
        if ($uf !== null && ! Uf::valida($uf)) {
            throw new InvalidArgumentException("UF inválida: {$uf}.");
        }
        $uf = $uf !== null ? strtolower($uf) : null;

        $universo = $this->perguntas->indexadas();

        $naTela = $this->indexar($this->perguntas->todas($tipoPessoa, $userId));
        $sem = $this->indexar($this->perguntas->semEntrega($tipoPessoa, $userId));
        // Pergunta cuja fonte nenhuma existe para este tipo de alvo: o campo `tipo_pessoa` do banco
        // pega só a marcada à mão, e as derivadas de tribunal não o têm — `certidoes_tjmt_civel`
        // num CNPJ saía como "não entregamos" com as fontes vivas para PF.
        $foraDoTipo = $this->indexar($this->perguntas->naoSeAplica($tipoPessoa, $userId));

        $saida = ['perguntas' => [], 'sem_entrega' => [], 'nao_se_aplica' => [], 'pendente_de_uf' => []];
        foreach ($pauta->perguntas as $crua) {
            if (str_contains($crua, '{uf}')) {
                if ($uf === null) {
                    $saida['pendente_de_uf'][] = $crua;

                    continue;
                }
                $chave = str_replace('{uf}', $uf === 'df' ? 'tjdft' : 'tj'.$uf, $crua);
            } else {
                $chave = $crua;
            }

            $existe = $universo[$chave] ?? null;
            if ($existe !== null && $existe->tipoPessoa !== null && $existe->tipoPessoa !== $tipoPessoa) {
                $saida['nao_se_aplica'][] = $existe;
            } elseif (isset($foraDoTipo[$chave])) {
                $saida['nao_se_aplica'][] = $foraDoTipo[$chave];
            } elseif (isset($sem[$chave])) {
                $saida['sem_entrega'][] = $sem[$chave];
            } elseif (isset($naTela[$chave])) {
                $saida['perguntas'][] = $naTela[$chave];
            } else {
                $saida['sem_entrega'][] = $this->ausente($chave, $crua, $uf, $existe);
            }
        }

        return $saida;
    }

    /**
     * Fontes que um kit nascido desta pauta congela: união do `padrao` (o que vem marcado, curado
     * para excluir o caro) das perguntas que ENTREGAM; kit tem preço fechado e não carrega fonte de
     * emolumento variável. UF desconhecida deixa de fora as perguntas `{uf}`. Nunca inclui
     * `sem_entrega`, `nao_se_aplica` nem `pendente_de_uf`.
     *
     * 🔴 O kit é de UM tipo de alvo, sempre. `CatalogoFontesAvulsas::kitPara()` casa o desconto por
     * igualdade EXATA da seleção, e um conjunto que soma fonte de PF com fonte de PJ não é
     * selecionável por alvo nenhum: o card anunciaria um preço que ninguém chega a pagar. Pauta sem
     * `tipo_pessoa` serve aos dois, então aqui o tipo é obrigatório — um kit por tipo de alvo.
     *
     * O `padrao` da pergunta é curadoria, não estado: fonte que parou de entregar continua lá, e
     * congelá-la faria o preço do kit SUBIR sozinho quando ela voltasse. Daí o filtro por
     * `estadoDasQueEntregam()`.
     *
     * @return list<string>
     */
    public function fontesDoKit(Pauta $pauta, ?string $tipoPessoa = null): array
    {
        $tipo = $pauta->tipoPessoa ?? ($tipoPessoa !== null ? strtoupper($tipoPessoa) : null);
        if ($tipo === null) {
            throw new InvalidArgumentException(
                "A pauta {$pauta->chave} não declara tipo de pessoa: informe PF ou PJ, porque o kit congela o conjunto de um tipo só."
            );
        }

        $fontes = [];
        foreach ($this->resolver($pauta, $tipo, null, null)['perguntas'] as $p) {
            foreach ($this->perguntas->estadoDasQueEntregam($p->padrao, $tipo, null) as $f => $estado) {
                $fontes[$f] = true;
            }
        }

        return array_keys($fontes);
    }

    /**
     * O catálogo de perguntas que esta pauta resolve. Exposto para quem precisa do estado das
     * fontes no mesmo turno (o roteiro do assistente): a instância é a mesma, então a memória de
     * `grupos()` é compartilhada e não se paga a varredura do catálogo duas vezes.
     */
    public function perguntas(): CatalogoPerguntas
    {
        return $this->perguntas;
    }

    /** Pergunta que a pauta cita mas o catálogo não mostra: nomeada, nunca silêncio. */
    private function ausente(string $chave, string $crua, ?string $uf, ?Pergunta $existe): Pergunta
    {
        $resposta = match (true) {
            $existe === null && $crua !== $chave => 'Não temos esta pergunta para o estado '.strtoupper((string) $uf).': nenhum tribunal ou fonte integrada responde por ela.',
            $existe === null => 'Esta pergunta não está mais no catálogo.',
            default => 'Esta pergunta não está disponível para este perfil de alvo ou de conta.',
        };

        return new Pergunta(
            chave: $chave,
            rotulo: $existe->rotulo ?? $chave,
            texto: $existe->texto ?? '',
            fontes: $existe->fontes ?? [],
            padrao: [],
            uf: $existe->uf ?? ($crua !== $chave ? strtoupper((string) $uf) : null),
            cobertura: 'sem_entrega',
            resposta: $resposta,
            tipoPessoa: $existe->tipoPessoa ?? null,
        );
    }

    /**
     * @param  list<Pergunta>  $lista
     * @return array<string, Pergunta>
     */
    private function indexar(array $lista): array
    {
        $porChave = [];
        foreach ($lista as $p) {
            $porChave[$p->chave] = $p;
        }

        return $porChave;
    }

    private function paraPauta(ConsultaPauta $m): Pauta
    {
        return new Pauta(
            chave: $m->chave,
            rotulo: $m->rotulo,
            texto: $m->texto,
            perguntas: $m->perguntas->pluck('pergunta_chave')->all(),
            tipoPessoa: $m->tipo_pessoa,
        );
    }
}
