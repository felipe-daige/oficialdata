<?php

namespace App\Support\Consultas;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class AcordoComercial
{
    public static function corporativoAssinado(?int $userId): bool
    {
        $assinatura = $userId === null ? null : User::find($userId)?->accountOwner()->subscription;

        return $assinatura?->vigente() && $assinatura->plan?->codigo === 'enterprise';
    }

    public static function para(User|int|null $user): ?array
    {
        $user = is_int($user) ? User::find($user) : $user;
        $sub = $user?->accountOwner()->subscription;

        if ($sub?->plan?->codigo !== SubscriptionPlan::CODIGO_PERSONALIZADO || ! $sub->vigente()) {
            return null;
        }
        $acordo = $sub->acordo_personalizado ?? [];
        // Preserva somente a cortesia já concedida pelo plano legado persistido.
        $acordo['modo_consultas'] ??= $sub->plan->capability('consumo_gratuito', false) === true ? 'cortesia' : 'normal';

        return $acordo;
    }

    public static function validar(array $dados): array
    {
        $dados = Validator::make($dados, [
            // O nome que a conta vê no lugar de "Personalizado". É do ACORDO, não do plano: a
            // linha `personalizado` é a forma que toda a máquina reconhece (`para()`, `vigente()`,
            // `planFor()`, o comando de expiração), e duplicá-la por cliente multiplicaria planos
            // para trocar uma string.
            'rotulo' => ['sometimes', 'nullable', 'string', 'max:60'],
            'modo_consultas' => ['required', Rule::in(['normal', 'custo', 'cortesia'])],
            'cenprot_liberado' => ['required', 'boolean'],
            'beneficios' => ['sometimes', 'array'],
            'beneficios.assentos' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'beneficios.armazenamento_mb' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'beneficios.api_tokens' => ['nullable', 'boolean'],
            'beneficios.clearance_full' => ['nullable', 'boolean'],
            'beneficios.score_historico' => ['nullable', 'boolean'],
            'beneficios.agenda_ics' => ['nullable', 'boolean'],
            'fontes' => ['sometimes', 'array'],
            'fontes.*' => ['array:modo,valor'],
            'fontes.*.modo' => ['required', Rule::in(['herdar', 'normal', 'custo', 'cortesia', 'fixo'])],
            'fontes.*.valor' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
        ])->validate();
        $beneficios = [];
        foreach (['assentos', 'armazenamento_mb', 'api_tokens', 'clearance_full', 'score_historico', 'agenda_ics'] as $chave) {
            if (isset($dados['beneficios'][$chave])) {
                $beneficios[$chave] = in_array($chave, ['assentos', 'armazenamento_mb'], true)
                    ? (int) $dados['beneficios'][$chave] : (bool) $dados['beneficios'][$chave];
            }
        }
        $fontes = [];
        foreach ($dados['fontes'] ?? [] as $chave => $regra) {
            if (! app(FonteRegistry::class)->get($chave)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['condicoes' => 'Fonte desconhecida: '.$chave]);
            }
            if ($regra['modo'] === 'herdar') {
                continue;
            }
            if ($regra['modo'] === 'fixo' && ! isset($regra['valor'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['condicoes' => 'Informe o preço fixo de '.$chave]);
            }
            $fontes[$chave] = ['modo' => $regra['modo'], 'valor' => $regra['modo'] === 'fixo' ? round((float) $regra['valor'], 2) : null];
        }

        return [
            'rotulo' => self::rotuloLimpo($dados['rotulo'] ?? null),
            'modo_consultas' => $dados['modo_consultas'],
            'cenprot_liberado' => (bool) $dados['cenprot_liberado'],
            'beneficios' => $beneficios,
            'fontes' => $fontes,
        ];
    }

    /** Nome negociado do acordo, ou `null` quando ele herda o rótulo do plano. */
    public static function rotulo(?array $acordo): ?string
    {
        return self::rotuloLimpo($acordo['rotulo'] ?? null);
    }

    private static function rotuloLimpo(mixed $valor): ?string
    {
        $valor = trim((string) ($valor ?? ''));

        return $valor === '' ? null : $valor;
    }

    /**
     * A regra de cobrança que vale para esta fonte, neste acordo.
     *
     * 🔴 **Cortesia nunca cobre repasse de cartório.** Cortesia é benefício sobre a NOSSA margem;
     * emolumento não é margem — é dinheiro de terceiro, cotado no cartório e pago pela nossa conta
     * PJ (ver `MargemOnrResolver`). Zerar a fonte de preço dinâmico não daria desconto, transferiria
     * a fatura: cada matrícula ou pesquisa prévia sairia do nosso caixa, sem teto, enquanto o acordo
     * durasse. Ela degrada para `custo` — repasse puro, margem 0, que é o mais barato que existe
     * sem virar prejuízo.
     *
     * Degradar AQUI, e não em cada chamador, é o que mantém `precoDe()`, `inclusaNoPlano()`,
     * `precificar()` e `MargemOnrResolver` dizendo a mesma coisa: os quatro já leem esta regra.
     * Fonte de repasse NOVA entra coberta, sem ninguém lembrar de listá-la.
     *
     * ⚠️ O que degrada é a cobrança PADRÃO do acordo, jamais a exceção escrita por fonte. Quem
     * marca Cortesia naquela fonte específica está decidindo pagar aquele cartório — decisão
     * comercial legítima, tomada num campo que diz isso. Proteger o default sem trancar a exceção
     * é a diferença entre uma salvaguarda e uma regra que o operador não consegue contornar.
     */
    public static function regra(?array $acordo, string $chave): array
    {
        $excecao = $acordo['fontes'][$chave] ?? null;

        if ($excecao !== null) {
            return $excecao;
        }

        $modo = $acordo['modo_consultas'] ?? 'normal';

        return ['modo' => $modo === 'cortesia' && self::ehRepasse($chave) ? 'custo' : $modo];
    }

    /** A fonte cobra emolumento de terceiro (cartório), cotado por alvo — não preço de tabela. */
    public static function ehRepasse(string $chave): bool
    {
        return app(FonteRegistry::class)->get($chave)
            instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico;
    }

    /** Gratuidade pública exige fonte própria sem custo; dados sensíveis continuam cobrados. */
    public static function permiteGratuidade(string $chave): bool
    {
        return ! array_key_exists($chave, (array) config('advocacia.fontes_sensiveis', []))
            && ! self::ehRepasse($chave)
            && CustoFonte::de($chave) === 0.0;
    }

    public static function piso(string $chave, float $valor): float
    {
        return round(self::permiteGratuidade($chave) ? $valor : max(1.0, $valor), 2);
    }
}
