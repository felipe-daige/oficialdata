<?php

namespace App\Support\Telegram;

use Stringable;

/**
 * Corpo de uma notificação de Telegram, em `parse_mode: HTML`.
 *
 * Irmã pobre de {@see \App\Support\Mail\Blocos} — e de propósito. O e-mail é o documento: explica
 * a causa, o que fazer e em que ordem. O Telegram é o CUTUCÃO: chega no bolso, cabe na notificação
 * da tela de bloqueio e existe para o operador decidir se levanta agora ou lê o e-mail depois.
 * Repetir o e-mail aqui só faria o aviso ser deslizado sem leitura.
 *
 * 🔴 Todo valor que entra é ESCAPADO. A API recusa a mensagem inteira (`400 can't parse entities`)
 * quando um `<` cru aparece no meio do HTML — e o que alimenta estas mensagens é evidência de
 * origem externa (mensagem de erro do provedor, seletor de portal), justamente o texto mais
 * provável de trazer um sinal desses.
 */
final class Mensagem implements Stringable
{
    /** Teto da API do Telegram por mensagem (caracteres, já contando as tags). */
    public const LIMITE = 4096;

    /** @var list<string> */
    private array $blocos = [];

    private function __construct(private readonly string $titulo, private readonly string $etiqueta) {}

    public static function make(string $titulo, string $etiqueta = ''): self
    {
        return new self($titulo, $etiqueta);
    }

    /** Parágrafo corrido. */
    public function linha(string $texto): self
    {
        $texto = trim($texto);

        if ($texto !== '') {
            $this->blocos[] = self::esc($texto);
        }

        return $this;
    }

    /**
     * Bloco `Rótulo: valor`, um por linha. Campo nulo ou vazio é DESCARTADO — campo presente e
     * vazio manda o operador investigar um dado que não existe.
     *
     * @param  array<string, string|int|float|null>  $campos
     */
    public function ficha(array $campos): self
    {
        $linhas = [];

        foreach ($campos as $rotulo => $valor) {
            $valor = trim((string) ($valor ?? ''));

            if ($valor !== '') {
                $linhas[] = '<b>'.self::esc($rotulo).':</b> '.self::esc($valor);
            }
        }

        if ($linhas !== []) {
            $this->blocos[] = implode("\n", $linhas);
        }

        return $this;
    }

    /** Botão-de-pobre: o destino fica a um toque, sem o operador caçar a URL. */
    public function link(string $rotulo, string $url): self
    {
        $this->blocos[] = '<a href="'.self::esc($url).'">'.self::esc($rotulo).'</a>';

        return $this;
    }

    public function render(): string
    {
        $cabecalho = $this->etiqueta === ''
            ? '<b>'.self::esc($this->titulo).'</b>'
            : self::esc($this->etiqueta)."\n".'<b>'.self::esc($this->titulo).'</b>';

        $texto = implode("\n\n", [$cabecalho, ...$this->blocos]);

        // Corta no limite em vez de deixar a API recusar: mensagem truncada ainda avisa,
        // mensagem recusada não avisa nada. O reticente marca que houve corte.
        if (mb_strlen($texto) > self::LIMITE) {
            $texto = mb_substr($texto, 0, self::LIMITE - 1).'…';
        }

        return $texto;
    }

    public function __toString(): string
    {
        return $this->render();
    }

    /** Só os três caracteres que o `parse_mode: HTML` do Telegram trata como marcação. */
    public static function esc(string $valor): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $valor);
    }
}
