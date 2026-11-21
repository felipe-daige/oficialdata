<?php

namespace App\Services\Assistente;

use App\Models\AssistenteConversa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Rascunhos privados da conversa; motores e salvamento final pertencem às calculadoras. */
class CalculadorasAssistente
{
    public const TIPOS = ['atualizacao' => 'Atualizar um valor', 'sentenca' => 'Cumprimento de sentença',
        'custo' => 'Custo de processo', 'tributario' => 'Regimes tributários'];

    public function ler(AssistenteConversa $conversa, string $tipo): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404);
        $m = $conversa->mensagens()->where('papel', 'ferramenta')->where('texto', 'calculadora:'.$tipo)->latest('id')->first();

        return ['revisao' => $m?->id ?? 0, 'estado' => $m?->payload ?? []];
    }

    public function guardar(AssistenteConversa $conversa, string $tipo, array $estado, ?int $revisao = null): array
    {
        abort_unless(isset(self::TIPOS[$tipo]), 404);
        abort_if(strlen(json_encode($estado)) > 40000, 422, 'Cálculo muito extenso.');

        return DB::transaction(function () use ($conversa, $tipo, $estado, $revisao) {
            $ativa = AssistenteConversa::whereKey($conversa->id)->lockForUpdate()->firstOrFail();
            abort_if($ativa->encerrada_em !== null || $ativa->arquivada_em !== null, 403);
            $anterior = $this->ler($ativa, $tipo);
            abort_if($revisao !== null && $anterior['revisao'] !== $revisao, 409, 'O cálculo mudou em outra aba ou mensagem. Reabra o cartão para continuar.');
            if ($anterior['estado'] === $estado) {
                return $anterior;
            }
            $m = $ativa->mensagens()->create(['papel' => 'ferramenta', 'texto' => 'calculadora:'.$tipo, 'payload' => $estado]);

            return ['revisao' => $m->id, 'estado' => $estado];
        });
    }

    /** Só identifica cartões ativos; nenhum valor ou texto de cliente vira instrução. */
    public function contexto(AssistenteConversa $conversa): string
    {
        $tipos = $conversa->mensagens()->where('papel', 'ferramenta')->whereIn('texto', array_map(fn ($tipo) => 'calculadora:'.$tipo, array_keys(self::TIPOS)))
            ->orderByDesc('id')->pluck('texto')->unique()->values()->all();

        return $tipos === [] ? '' : "\nCartões de cálculo nesta conversa, mais recentemente editado primeiro: ".implode(', ', $tipos).'. Ajustes sem nome de calculadora referem-se ao mais recente; se houver dúvida, pergunte qual.';
    }

    public function preparar(AssistenteConversa $conversa, array $args): array
    {
        $in = Validator::make($args, ['calculadora' => ['required', Rule::in([...array_keys(self::TIPOS), 'escolher'])],
            'dados_json' => 'nullable|string|max:16000'])->validate();
        $tipo = $in['calculadora'];
        if ($tipo === 'escolher') {
            return ['tipo' => 'calculadora', 'opcoes' => self::TIPOS];
        }
        $dados = json_decode($in['dados_json'] ?? '{}', true);
        abort_unless((is_array($dados) && ! array_is_list($dados)) || $dados === [], 422, 'Informe um objeto de campos.');
        $atual = $this->ler($conversa, $tipo);
        if ($dados !== []) {
            // Lista fechada: a IA não escolhe dono, id salvo, revisão ou destino de execução.
            $campos = match ($tipo) {
                'custo' => ['titulo', 'duracao_meses', 'dias_uteis_mes', 'semanas_mes', 'itens'],
                'tributario' => ['ativ', 'ano', 'fat', 'luc', 'folha', 'comp', 'aloc', 'cbs', 'ibs', 'enc', 'cpp4', 'fSocioPJ', 'fExt', 'fGrupo', 'fDeb', 'fVed', 'fFin', 'fLExt', 'fBen'],
                default => ['valor_cents', 'data_base', 'data_calculo', 'indice', 'juros', 'data_juros', 'juros_taxa_mensal', 'pagamento', 'quantidade_parcelas', 'primeiro_vencimento', 'vencimentos', 'personalizar_vencimentos', 'reu', 'verbas', 'sentenca_fixou', 'virada_legal', 'intimado_523', 'data_intimacao', 'sucumbencia', 'sucumbencia_pct', 'sucumbencia_fixo_cents', 'custas_base_523'],
            };
            $dados = array_intersect_key($dados, array_flip($campos));
            // Entradas podem estar incompletas, mas o formato nunca pode quebrar o editor.
            $regras = [];
            foreach ($campos as $campo) {
                $regras[$campo] = 'sometimes|nullable|string|max:255';
            }
            foreach (['valor_cents', 'sucumbencia_fixo_cents', 'duracao_meses', 'dias_uteis_mes', 'quantidade_parcelas', 'ano'] as $campo) {
                if (in_array($campo, $campos, true)) {
                    $regras[$campo] = 'sometimes|nullable|integer|min:0|max:100000000000';
                }
            }
            foreach (['semanas_mes', 'juros_taxa_mensal', 'sucumbencia_pct', 'fat', 'luc', 'folha', 'comp', 'aloc', 'cbs', 'ibs', 'enc', 'cpp4'] as $campo) {
                if (in_array($campo, $campos, true)) {
                    $regras[$campo] = 'sometimes|nullable|numeric|between:-1000000000000,1000000000000';
                }
            }
            foreach (['personalizar_vencimentos', 'sentenca_fixou', 'virada_legal', 'intimado_523', 'custas_base_523', 'fSocioPJ', 'fExt', 'fGrupo', 'fDeb', 'fVed', 'fFin', 'fLExt', 'fBen'] as $campo) {
                if (in_array($campo, $campos, true)) {
                    $regras[$campo] = 'sometimes|nullable|boolean';
                }
            }
            foreach (['itens', 'verbas', 'vencimentos'] as $campo) {
                if (in_array($campo, $campos, true)) {
                    $regras[$campo] = 'sometimes|array|list|max:100';
                }
            }
            if ($tipo === 'custo') {
                $regras['itens.*'] = 'required|array';
            }
            if (in_array($tipo, ['sentenca', 'atualizacao'], true)) {
                $regras['verbas.*'] = 'required|array';
                $regras['vencimentos.*'] = 'required|date_format:Y-m-d';
            }
            $dados = Validator::make($dados, $regras)->validate();
            $estado = $atual['estado'];
            if (in_array($tipo, ['sentenca', 'atualizacao'], true)) {
                $respostas = $estado['dados']['respostas_assistente']['respostas'] ?? [];
                $estado['dados']['respostas_assistente'] = ['versao' => 1, 'fluxo' => $tipo, 'respostas' => array_replace($respostas, $dados)];
                $estado['editor'] = $tipo;
                $estado['etapa'] = $tipo === 'sentenca' ? 'partes' : 'valor';
            } else {
                $estado['dados'] = array_replace($estado['dados'] ?? [], $dados);
                $estado['editor'] = $tipo;
                $estado['etapa'] = '1';
            }
            unset($estado['validado']);
            $atual = $this->guardar($conversa, $tipo, $estado, $atual['revisao']);
        }

        if ($atual['revisao'] === 0) {
            $atual = $this->guardar($conversa, $tipo, ['editor' => $tipo,
                'etapa' => match ($tipo) {
                    'sentenca' => 'partes', 'atualizacao' => 'valor', default => '1'
                },
                'dados' => []], 0);
        }

        return ['tipo' => 'calculadora', 'calculadora' => $tipo, 'titulo' => self::TIPOS[$tipo],
            'revisao' => $atual['revisao'], 'url' => '/app/assistente/calculos/'.$conversa->id.'/'.$tipo,
            'orientacao' => 'O cartão permite preencher, revisar e calcular em etapas. Não peça novamente os campos: a pessoa pode editar no cartão ou por mensagem. Só o motor do cartão calcula; nunca estime totais.'];
    }
}
