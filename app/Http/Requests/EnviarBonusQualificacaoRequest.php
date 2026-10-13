<?php

namespace App\Http\Requests;

use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Whitelist do formulário do bônus. Perguntas, opções e horários saem de
 * config/bonus_qualificacao.php — a view desenha a partir da mesma lista.
 */
class EnviarBonusQualificacaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // gate de dono: EnforceAccountAccess (rota app.saldo.*)
    }

    public function rules(): array
    {
        $regras = [];
        $areas = (array) $this->input('area_atuacao', []);

        foreach ((array) config('bonus_qualificacao.perguntas') as $campo => $p) {
            $validas = array_map('strval', array_keys($p['opcoes']));
            // Pergunta de uma área que não foi marcada nem entra nas respostas.
            $base = isset($p['se'])
                ? [Rule::excludeIf(! in_array($p['se'], $areas, true)), 'required']
                : ['required'];

            if (! empty($p['multipla'])) {
                $regras[$campo] = [...$base, 'array', 'min:1'];
                $regras[$campo.'.*'] = ['string', Rule::in($validas)];
            } else {
                $regras[$campo] = [...$base, Rule::in($validas)];
            }
        }

        [$primeiro, $ultimo] = self::janelaReuniao();

        return $regras + [
            'site_ou_instagram' => ['nullable', 'string', 'max:200'],
            'resolver_agora' => ['required', 'string', 'max:1000'],
            'reuniao_data' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$primeiro, 'before_or_equal:'.$ultimo,
                function (string $attr, mixed $valor, \Closure $falha) {
                    if (CarbonImmutable::createFromFormat('!Y-m-d', (string) $valor, HoraBr::FUSO)?->isWeekend()) {
                        $falha('Escolha um dia útil, de segunda a sexta.');
                    }
                }],
            'reuniao_hora' => ['nullable', Rule::in((array) config('bonus_qualificacao.reuniao_horarios'))],
        ];
    }

    /** Respostas como ficam gravadas: data e hora viram um só `reuniao_sugerida` (horário de Brasília). */
    public function respostas(): array
    {
        $dados = $this->validated();
        if (filled($dados['reuniao_data'] ?? null) && filled($dados['reuniao_hora'] ?? null)) {
            $dados['reuniao_sugerida'] = $dados['reuniao_data'].' '.$dados['reuniao_hora'];
        }
        unset($dados['reuniao_data'], $dados['reuniao_hora']);

        return $dados;
    }

    /** @return array{0: string, 1: string} primeiro e último dia aceitos, em Y-m-d de Brasília. */
    public static function janelaReuniao(): array
    {
        $hoje = CarbonImmutable::now(HoraBr::FUSO)->startOfDay();

        return [
            $hoje->addDay()->format('Y-m-d'),
            $hoje->addDays((int) config('bonus_qualificacao.reuniao_janela_dias'))->format('Y-m-d'),
        ];
    }

    public function messages(): array
    {
        return [
            'required' => 'Responda esta pergunta.',
            'min' => 'Escolha pelo menos uma opção.',
            'in' => 'Escolha uma das opções.',
            'reuniao_data.after_or_equal' => 'Escolha um dia a partir de amanhã.',
            'reuniao_data.before_or_equal' => 'Escolha um dia nos próximos '.(int) config('bonus_qualificacao.reuniao_janela_dias').' dias.',
            'reuniao_data.date_format' => 'Escolha um dia.',
        ];
    }
}
