<?php

namespace App\Support;

use Illuminate\Support\Str;

final class SystemCriticalError
{
    public function forAsyncFailure(?string $internalMessage = null, ?string $internalCode = null, array $context = []): array
    {
        return [
            'title' => 'Falha no processamento',
            'message' => 'Ocorreu uma instabilidade interna ao processar sua solicitação. Nosso suporte pode ajudar você a concluir essa etapa.',
            'action_label' => config('support.contact_label', 'Falar com o suporte'),
            'action_url' => $this->buildSupportUrl($context),
            'action_target' => '_blank',
            'action_rel' => 'noopener noreferrer',
        ];
    }

    /**
     * Falha assíncrona cuja mensagem JÁ É de cliente — mostra o texto real, mantendo título e ação.
     *
     * 🔴 O `forAsyncFailure()` acima **descarta** o `$internalMessage` de propósito: ele nasceu para
     * exceção nossa, onde o texto interno pode ser stack trace, SQL ou nome de classe. Mas nem toda
     * falha assíncrona é interna. Em `consulta_resultados.error_message` o único escritor é
     * `PersistenciaCnpj::gravar()`, com a `mensagem` da própria FONTE — texto redigido para o
     * cliente ler, revisado, e que às vezes é a única explicação que ele tem sobre o dinheiro.
     *
     * Sintoma que expôs isso (lote **#354**, 2026-08-21): a linha da tabela dizia *"Ocorreu uma
     * instabilidade interna ao processar sua solicitação. Nosso suporte pode ajudar você"* — falso
     * (a instabilidade foi do cartório) e assustador — enquanto o card logo abaixo, na MESMA tela,
     * dizia *"o valor foi devolvido integralmente ao seu saldo, conferimos e nada foi cobrado"*.
     * Duas frases contraditórias sobre o mesmo evento, e a errada era a mais visível.
     *
     * Sem mensagem utilizável cai no genérico: um card vazio é pior que um genérico honesto.
     */
    public function forPublicFailure(?string $publicMessage = null, array $context = []): array
    {
        $ui = $this->forAsyncFailure(null, null, $context);
        $texto = trim((string) strip_tags((string) $publicMessage));

        if ($texto === '') {
            return $ui;
        }

        // O título genérico fala de instabilidade NOSSA; aqui a falha já vem explicada, então ele
        // vira só o rótulo neutro de "não deu certo" e quem informa é a mensagem da fonte.
        $ui['title'] = 'Não foi possível concluir';
        $ui['message'] = $texto;

        return $ui;
    }

    public function forTimeout(array $context = []): array
    {
        return [
            'title' => 'Processamento indisponível no momento',
            'message' => 'A solicitação levou mais tempo do que o esperado para ser concluída. Nosso suporte pode acompanhar esse caso com você.',
            'action_label' => config('support.contact_label', 'Falar com o suporte'),
            'action_url' => $this->buildSupportUrl($context),
            'action_target' => '_blank',
            'action_rel' => 'noopener noreferrer',
        ];
    }

    public function publicMessage(?string $internalMessage = null, ?string $internalCode = null, array $context = []): string
    {
        return $this->forAsyncFailure($internalMessage, $internalCode, $context)['message'];
    }

    public function buildSupportUrl(array $context = []): string
    {
        $baseUrl = (string) config('support.whatsapp_url', 'https://wa.me/5567999844366');
        $message = $this->buildSupportMessage($context);
        $separator = str_contains($baseUrl, '?') ? '&' : '?';

        return $baseUrl.$separator.'text='.rawurlencode($message);
    }

    private function buildSupportMessage(array $context = []): string
    {
        $lines = [
            'Olá, preciso de suporte com uma falha de processamento na OficialData.',
        ];

        $origin = $this->sanitizeContextValue($context['context'] ?? $context['action'] ?? null, 80);
        $url = $this->sanitizeContextValue($context['url'] ?? null, 240);
        $reference = $this->sanitizeContextValue($context['reference'] ?? null, 80);

        if ($origin !== '') {
            $lines[] = 'Contexto: '.$origin;
        }

        if ($reference !== '') {
            $lines[] = 'Referência: '.$reference;
        }

        if ($url !== '') {
            $lines[] = 'Página: '.$url;
        }

        return implode("\n", $lines);
    }

    private function sanitizeContextValue(mixed $value, int $maxLength): string
    {
        if (! is_scalar($value)) {
            return '';
        }

        $sanitized = strip_tags((string) $value);
        $sanitized = preg_replace('/\s+/u', ' ', $sanitized) ?? '';

        return Str::limit(trim($sanitized), $maxLength, '');
    }
}
