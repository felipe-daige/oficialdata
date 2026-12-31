<?php

namespace App\Services\Correcao;

use App\Models\CalculoAtualizacao;
use App\Models\Cliente;
use App\Models\Processo;
use App\Services\Monitoramento\PolosProcesso;
use App\Support\Pdf\Calculo;
use Illuminate\Database\Eloquent\Builder;

class DadosAssistenteCalculo
{
    public function __construct(private PolosProcesso $polos) {}

    public function fluxo(CalculoAtualizacao $modelo): string
    {
        $editor = $modelo->rascunho['editor'] ?? null;
        if (in_array($editor, ['sentenca', 'atualizacao'], true)) {
            return $editor;
        }

        return ! $modelo->rascunho && AssistenteSentenca::versaoValida($modelo->respostas_assistente)
            ? $modelo->respostas_assistente['fluxo']
            : 'memoria';
    }

    /** @return array<string,mixed> */
    public function montar(int $usuario, ?CalculoAtualizacao $modelo, ?Processo $processo): array
    {
        return [
            'processoVinculado' => $this->resumoDoProcesso($processo),
            'salvo' => $modelo === null ? null : [
                'id' => $modelo->id,
                'rascunho' => $modelo->rascunho,
                'revisao' => $modelo->revisao,
                'titulo' => $modelo->titulo,
                'cliente_id' => $modelo->cliente_id,
                'parte_autora' => $modelo->parte_autora,
                'parte_re' => $modelo->parte_re,
                'numero_processo' => $modelo->numero_processo,
                'respostas_assistente' => $modelo->respostas_assistente,
                // O rascunho local só vale se for MAIS NOVO que o registro — senão um rascunho
                // antigo de outro navegador (ou abandonado) mostraria número que não é o salvo.
                'atualizado_em' => $modelo->updated_at?->getTimestampMs(),
            ],
            // A caixa "Incluir Bens à Penhora" só aparece quando o executado tem caso no Estúdio com algo levantado.
            'bensPenhora' => Calculo::bens($usuario, $processo) !== null,
            // Só SUGESTÕES: o valor da causa não é a condenação, e a tela diz de onde veio.
            'sugestoes' => $processo === null ? null : $this->resumoParaAssistente($processo),
            'clientes' => $this->clientes($usuario),
            'descricoes' => [
                'particular' => PresetSentenca::descricao('particular'),
                'fazenda' => PresetSentenca::descricao('fazenda'),
            ],
        ];
    }

    /** @return \Illuminate\Support\Collection<int,array{id:int,nome:string}> */
    private function clientes(int $usuario)
    {
        return Cliente::where('user_id', $usuario)
            ->where('ativo', true)
            ->orderBy('nome')
            ->get(['id', 'nome', 'razao_social', 'nome_fantasia'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'nome' => $c->nome ?: ($c->nome_fantasia ?: $c->razao_social),
            ])
            ->values();
    }

    /** @return array<string,mixed> */
    private function resumoParaAssistente(Processo $p): array
    {
        return $this->resumoDoProcesso($p) + [
            'classe' => $p->classe,
            'autora' => $this->polos->autora($p) ?? '',
            're' => $this->polos->re($p) ?? '',
            'valor_cents' => (int) round(((float) $p->valor_acao) * 100),
            'distribuicao' => $p->distribuicao_em?->toDateString(),
            'cliente_id' => $p->cliente_id,
        ];
    }

    /**
     * Processo do acervo cujo número casa com o do cálculo, comparando só dígitos — que é como o
     * resto do sistema compara número de processo (`Processo::normalizarNumero`).
     *
     * Exige os 20 dígitos do padrão CNJ: número parcial digitado à mão casaria por prefixo com
     * processo alheio ao caso e criaria link errado entre duas peças jurídicas.
     */
    public function processoPeloNumero(Builder $processos, ?string $numero): ?Processo
    {
        $digitos = Processo::normalizarNumero($numero);

        if (strlen($digitos) !== 20) {
            return null;
        }

        return $processos->where('numero_cnj', $digitos)->first();
    }

    /** @return array{id:int,numero:string}|null */
    public function resumoDoProcesso(?Processo $processo): ?array
    {
        return $processo === null ? null : [
            'id' => $processo->id,
            'numero' => $processo->numero_formatado ?: $processo->numero_cnj,
        ];
    }
}
