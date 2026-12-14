<?php

namespace App\Services\Relatorios;

use App\Services\Cartorio\LeituraMatricula;
use Illuminate\Support\Str;

/**
 * R2 §4.3 — quem assina é o dono da matrícula? Regra pura, sem IA.
 *
 * Compara cada vendedor informado com os `proprietarios_atuais` da leitura: por CPF/CNPJ quando a
 * leitura traz documento válido; senão por NOME COMPLETO normalizado. 🔴 Nunca casa parcial:
 * "JOSE DA SILVA" × "JOSE SILVA" não confere — o comprador conclui o pior com segurança, e quem
 * tiver certeza do contrário confere o ato.
 */
class ConferenciaVendedor
{
    public const CONFERE = 'confere';

    public const NAO_CONFERE = 'nao_confere';

    public const NAO_VERIFICAVEL = 'nao_verificavel';

    /**
     * @param  list<array{documento: string, nome: string}>  $vendedores
     * @param  list<array<string,mixed>>  $proprietarios  `proprietarios_atuais` da leitura
     * @return array{vendedores: list<array{documento: string, nome: string, resultado: string, por: ?string}>, nao_informados: list<array{documento: ?string, nome: string}>}
     */
    public function conferir(array $vendedores, array $proprietarios): array
    {
        $donos = array_map(fn (array $p) => [
            'documento' => self::docValido($p['documento'] ?? null),
            'nome' => trim((string) ($p['nome'] ?? '')),
            'chave' => self::normalizarNome((string) ($p['nome'] ?? '')),
        ], array_values(array_filter($proprietarios, 'is_array')));

        $verificavel = array_filter($donos, fn ($d) => $d['documento'] !== null || $d['chave'] !== '') !== [];
        $casados = [];
        $saida = [];

        foreach ($vendedores as $v) {
            $doc = self::docValido($v['documento'] ?? null);
            $chave = self::normalizarNome((string) ($v['nome'] ?? ''));
            $resultado = $verificavel ? self::NAO_CONFERE : self::NAO_VERIFICAVEL;
            $por = null;

            foreach ($donos as $i => $d) {
                if ($doc !== null && $d['documento'] !== null) {
                    if ($doc === $d['documento']) {
                        [$resultado, $por] = [self::CONFERE, 'documento'];
                        $casados[$i] = true;
                        break;
                    }

                    continue;
                }
                if ($chave !== '' && $d['chave'] !== '' && $chave === $d['chave']) {
                    [$resultado, $por] = [self::CONFERE, 'nome'];
                    $casados[$i] = true;
                    break;
                }
            }

            // Nome quase igual (até 2 letras) e sem documento para desempatar: a diferença pode ser
            // da LEITURA (carimbo "para simples consulta" sobre o nome — "JOSELI" × "JOSENI",
            // matrícula 8.990 de Fartura). Não é "confere", mas também não acusa: manda conferir.
            if ($resultado === self::NAO_CONFERE && $chave !== '') {
                foreach ($donos as $d) {
                    if ($d['chave'] !== '' && levenshtein($chave, $d['chave']) <= 2) {
                        [$resultado, $por] = [self::NAO_VERIFICAVEL, 'nome_parecido'];
                        break;
                    }
                }
            }

            $saida[] = ['documento' => (string) ($v['documento'] ?? ''), 'nome' => (string) ($v['nome'] ?? ''), 'resultado' => $resultado, 'por' => $por];
        }

        // Dono atual com documento válido que ninguém informou como vendedor (cônjuge, condômino):
        // vira alerta. No Posso comprar? ele é consultado mesmo assim (`PessoasDaMatricula`, 14/12/2026);
        // nos outros modos, segue só o alerta.
        $naoInformados = [];
        foreach ($donos as $i => $d) {
            if (! isset($casados[$i]) && $d['documento'] !== null) {
                $naoInformados[] = ['documento' => $d['documento'], 'nome' => $d['nome']];
            }
        }

        return ['vendedores' => $saida, 'nao_informados' => $naoInformados];
    }

    /**
     * Sem acento, maiúsculas, sem pontuação, espaço único.
     *
     * ⚠️ As preposições FICAM. A spec pedia tirá-las, mas o próprio teste dela exige que "JOSE DA
     * SILVA" × "JOSE SILVA" não confira — e sem preposição os dois viram o mesmo nome. Entre as
     * duas leituras vale a que não declara dono quem pode não ser (decisão de 2026-10-08).
     */
    public static function normalizarNome(string $nome): string
    {
        $limpo = mb_strtoupper(Str::ascii($nome));
        $limpo = preg_replace('/[^A-Z ]/', ' ', $limpo) ?? '';

        return implode(' ', array_filter(explode(' ', $limpo), fn ($p) => $p !== ''));
    }

    private static function docValido(mixed $doc): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $doc) ?? '';

        return $digitos !== '' && LeituraMatricula::documentoValido($digitos) ? $digitos : null;
    }
}
