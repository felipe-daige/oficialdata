<?php

namespace App\Services\Consultas\Cartorio;

use Illuminate\Support\Facades\Log;

/**
 * O preparo gratuito do ONR chegou à tela de confirmação, e ela mostrou OUTRO imóvel: o robô
 * compara município, cartório e matrícula com o pedido e recusa antes do ato.
 *
 * Quase sempre é dado do imóvel errado — caso real do lote #1151 (20/11/2026): CPF no campo da
 * matrícula. A mensagem genérica de preparo ("a cotação não foi confirmada") não dizia o que
 * corrigir, e o cliente desconfiou de feriado.
 *
 * O que o robô manda, e de onde sai o campo:
 * - visualização, imagem a partir de 21/11/2026: `imóvel divergente (matrícula)` + `contexto`
 *   com `divergentes` e o que a TELA mostrou (logado aqui, nunca devolvido ao cliente);
 * - visualização, imagem anterior: `imóvel divergente`, sem campo → frase dos três campos;
 * - inteiro teor: `matrícula divergente` e `cartório divergente na confirmação`.
 *
 * Só as divergências de IMÓVEL entram: CNS × CNM, tipo de certidão, URL e protocolo divergentes
 * são falhas nossas ou da origem, e continuam com a mensagem genérica de quem chama.
 */
final class ImovelDivergenteOnr
{
    public const MOTIVO = 'O cartório mostrou na confirmação um imóvel diferente do pedido. Confira a matrícula, '
        .'o cartório e o município informados e peça de novo. Nenhum pedido foi enviado e nada foi cobrado.';

    public const NAO_ACEITO = 'O cartório não aceitou os dados do imóvel e não chegou a mostrar a confirmação. '
        .'Confira a matrícula, o cartório e o município informados e peça de novo. Nenhum pedido foi enviado e nada '
        .'foi cobrado.';

    public const CNM_INVALIDO = 'O cartório recusou o número da matrícula: número longo é lido pelo ONR como CNM '
        .'(Código Nacional de Matrícula), e este não é um CNM válido. Informe o número da matrícula do imóvel, como '
        .'aparece na certidão ou no registro, e peça de novo. Nenhum pedido foi enviado e nada foi cobrado.';

    private const FINAL = ' e peça de novo. Nenhum pedido foi enviado e nada foi cobrado.';

    /** Artigo definido, indefinido e o particípio no gênero do campo. */
    private const CAMPOS = [
        'município' => ['o', 'um', 'informado'],
        'cartório' => ['o', 'um', 'informado'],
        'matrícula' => ['a', 'uma', 'informada'],
    ];

    /** @param  array<string, mixed>  $preparo  resposta de `RpaClient::riVmPreparar`/`riCertidaoPreparar` */
    public static function motivo(array $preparo): ?string
    {
        if (($preparo['codigo'] ?? null) !== 'FORMA_INESPERADA') {
            return null;
        }

        $mensagem = (string) ($preparo['mensagem'] ?? '');
        if (! preg_match('/\b(im[oó]vel|matr[ií]cula|cart[oó]rio) divergente\b/iu', $mensagem, $m)) {
            return null;
        }

        $campos = self::campos($preparo, $mensagem, mb_strtolower($m[1]));
        $tela = (array) ($preparo['contexto']['tela'] ?? []);
        $motivoOrigem = trim((string) ($preparo['contexto']['motivo_origem'] ?? ''));
        Log::warning('ONR: imóvel divergente na confirmação', ['divergentes' => $campos, 'tela' => $tela,
            'motivo_origem' => $motivoOrigem, 'arquivo' => $preparo['contexto']['arquivo'] ?? null]);

        // O robô leu o aviso que a origem deu ao devolver o formulário (imagem `onr-zg`, 21/11/2026):
        // é a frase mais precisa que existe, então vai ao cliente, limitada pelo robô a 300 caracteres.
        if ($motivoOrigem !== '') {
            // Medido no #1151: o formulário do ONR lê número com mais de 7 caracteres como CNM e confere
            // o módulo 97. "CNM inválido!" cru não diz nada a quem mandou uma matrícula.
            if (preg_match('/\bCNM inv[aá]lido/iu', $motivoOrigem)) {
                return self::CNM_INVALIDO;
            }

            return 'O cartório recusou os dados do imóvel: '.rtrim($motivoOrigem, '.!; ').'. Confira a matrícula, o '
                .'cartório e o município informados'.self::FINAL;
        }

        // Rótulos todos vazios = o ONR devolveu o formulário, não uma confirmação (medido em
        // 21/11/2026 no preparo do lote #1151). Não houve "outro imóvel": houve recusa do informado.
        if ($tela !== [] && implode('', array_map(fn ($v) => trim((string) $v), $tela)) === '') {
            return self::NAO_ACEITO;
        }

        return self::frase($campos);
    }

    /** @return list<string> na ordem município, cartório, matrícula; vazia = não se sabe qual */
    private static function campos(array $preparo, string $mensagem, string $sujeito): array
    {
        $ditos = (array) ($preparo['contexto']['divergentes'] ?? []);
        if ($ditos === [] && preg_match('/divergente \(([^)]*)\)/u', $mensagem, $m)) {
            $ditos = array_map('trim', explode(',', $m[1]));
        }
        if ($ditos === [] && in_array($sujeito, ['matrícula', 'matricula'], true)) {
            $ditos = ['matrícula'];
        }
        if ($ditos === [] && in_array($sujeito, ['cartório', 'cartorio'], true)) {
            $ditos = ['cartório'];
        }

        return array_values(array_filter(array_keys(self::CAMPOS), fn ($c) => in_array($c, $ditos, true)));
    }

    /** @param  list<string>  $campos */
    private static function frase(array $campos): string
    {
        if ($campos === []) {
            return self::MOTIVO;
        }

        if (count($campos) === 1) {
            [$artigo, $um, $participio] = self::CAMPOS[$campos[0]];

            return "Na confirmação, o cartório mostrou {$um} {$campos[0]} diferente do pedido. "
                ."Confira {$artigo} {$campos[0]} {$participio}".self::FINAL;
        }

        $com = array_map(fn ($c) => self::CAMPOS[$c][0].' '.$c, $campos);

        return 'Na confirmação, o cartório mostrou um imóvel diferente do pedido ('.self::juntar($campos).'). '
            .'Confira '.self::juntar($com).' informados'.self::FINAL;
    }

    /** @param  list<string>  $itens */
    private static function juntar(array $itens): string
    {
        $ultimo = array_pop($itens);

        return $itens === [] ? $ultimo : implode(', ', $itens).' e '.$ultimo;
    }
}
