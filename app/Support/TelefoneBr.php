<?php

namespace App\Support;

/**
 * Telefone brasileiro na forma CANÔNICA — a resposta para "estes dois números são o mesmo?".
 *
 * 🔴 O problema que esta classe existe para resolver: o celular brasileiro ganhou um **nono
 * dígito** entre 2012 e 2016, e base agregada guarda as duas formas do MESMO aparelho. Medido na
 * investigação 4 (2026-08-26): `(67) 98162-5058` e `(67) 8162-5058` viraram dois nós no canvas,
 * com operadoras diferentes (CLARO e VIVO) para um número só — e o investigador ligaria duas vezes
 * para a mesma pessoa achando que eram contatos distintos.
 *
 * A regra é da Anatel e vale pela FAIXA do assinante, não pelo tamanho:
 * - 10 dígitos com assinante começando em **6-9** → celular antigo → ganha o `9`.
 * - 10 dígitos com assinante começando em **2-5** → FIXO → fica com 10. Enfiar um `9` num fixo
 *   inventaria um número que não existe.
 * - 11 dígitos → já canônico.
 *
 * ⚠️ Normalizar é diferente de validar: {@see \App\Rules\TelefoneBr} recusa o que está errado num
 * formulário; aqui o que não tem forma de telefone volta como veio, porque o dado é de origem
 * externa e descartá-lo perderia informação que alguém ainda pode aproveitar.
 */
final class TelefoneBr
{
    public static function dddValido(string $ddd): bool
    {
        $ddds = [
            11, 12, 13, 14, 15, 16, 17, 18, 19, 21, 22, 24, 27, 28, 31, 32, 33, 34, 35, 37, 38, 41,
            42, 43, 44, 45, 46, 47, 48, 49, 51, 53, 54, 55, 61, 62, 63, 64, 65, 66, 67, 68, 69, 71,
            73, 74, 75, 77, 79, 81, 82, 83, 84, 85, 86, 87, 88, 89, 91, 92, 93, 94, 95, 96, 97, 98,
            99,
        ];

        return strlen($ddd) === 2 && in_array((int) $ddd, $ddds, true);
    }

    /** Só os dígitos, com o nono acrescentado quando o número é um celular na forma antiga. */
    public static function canonico(?string $telefone): string
    {
        $digitos = preg_replace('/\D/', '', (string) $telefone) ?? '';

        // Número colado com o código do país.
        if (strlen($digitos) === 13 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        if (strlen($digitos) === 12 && str_starts_with($digitos, '55')) {
            $digitos = substr($digitos, 2);
        }

        if (strlen($digitos) !== 10) {
            return $digitos;
        }

        // O 3º dígito é o primeiro do assinante: 6-9 era celular antes do nono dígito.
        return in_array($digitos[2], ['6', '7', '8', '9'], true)
            ? substr($digitos, 0, 2).'9'.substr($digitos, 2)
            : $digitos;
    }

    /** Celular? Decidido sobre a forma canônica, para o número antigo não passar por fixo. */
    public static function ehCelular(?string $telefone): bool
    {
        $canonico = self::canonico($telefone);

        return strlen($canonico) === 11 && $canonico[2] === '9';
    }

    /**
     * Link `wa.me` para abrir a conversa no aparelho de quem clicou.
     *
     * Devolve `null` quando o número não tem forma de telefone brasileiro — botão que abre o
     * WhatsApp num número inventado gasta o tempo de quem clicou e some com o erro.
     *
     * O `55` entra aqui e não no canônico: o código do país é do LINK, não do número guardado.
     */
    public static function linkWhatsapp(?string $telefone, ?string $texto = null): ?string
    {
        $canonico = self::canonico($telefone);

        if (! in_array(strlen($canonico), [10, 11], true)) {
            return null;
        }

        $url = 'https://wa.me/55'.$canonico;

        return $texto === null || trim($texto) === ''
            ? $url
            : $url.'?text='.rawurlencode(trim($texto));
    }

    /** Abre a consulta com o contato preenchido; o documento apenas organiza o pedido. */
    public static function linkTitularidade(?string $telefone, ?string $documento): ?string
    {
        $numero = self::canonico($telefone);
        $alvo = Documento::normalizar((string) $documento);

        if (! preg_match('/^[1-9]\d{9,10}$/', $numero) || ! in_array(strlen($alvo), [11, 14], true)) {
            return null;
        }

        return '/app/consultas?'.http_build_query([
            'fonte' => 'titular_telefone',
            'documento' => $alvo,
            'telefone' => $numero,
        ]);
    }

    /** Pronto para leitura. Formata sobre o canônico: o antigo é EXIBIDO na forma de hoje. */
    public static function formatar(?string $telefone): string
    {
        $canonico = self::canonico($telefone);

        return match (strlen($canonico)) {
            10 => preg_replace('/^(\d{2})(\d{4})(\d{4})$/', '($1) $2-$3', $canonico) ?: (string) $telefone,
            11 => preg_replace('/^(\d{2})(\d{5})(\d{4})$/', '($1) $2-$3', $canonico) ?: (string) $telefone,
            default => trim((string) $telefone),
        };
    }
}
